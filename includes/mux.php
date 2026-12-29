<?php
defined( 'ABSPATH' ) || exit;

// Configuration stays on the server. A partial configuration must never look like a working simulator.
function hw_video_credentials() {
	$saved = get_option( 'hw_video_connection' );
	if ( false !== $saved ) {
		// Never silently revert to a different account if decryption fails.
		return hw_video_read_connection( $saved ) ?: array( '', '' );
	}
	return array(
		defined( 'HW_VIDEO_MUX_TOKEN_ID' ) ? HW_VIDEO_MUX_TOKEN_ID : getenv( 'MUX_TOKEN_ID' ),
		defined( 'HW_VIDEO_MUX_TOKEN_SECRET' ) ? HW_VIDEO_MUX_TOKEN_SECRET : getenv( 'MUX_TOKEN_SECRET' ),
	);
}

function hw_video_provider() {
	list( $id, $secret ) = hw_video_credentials();
	if ( $id && $secret ) {
		if ( defined( 'HW_VIDEO_MUX_TEST' ) ) {
			return false === HW_VIDEO_MUX_TEST ? 'mux' : 'mux-test';
		}
		// A database copy must not enable billable uploads on another site.
		$settings = hw_video_settings();
		return false === $settings['test_mode'] && home_url() === $settings['site'] ? 'mux' : 'mux-test';
	}
	return ! $id && ! $secret && false === get_option( 'hw_video_connection' ) && in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) ? 'simulated' : '';
}

function hw_video_mux_error( $status = 0 ) {
	$message = __( 'Mux did not complete the request. Try again.', 'hw-video' );
	if ( in_array( $status, array( 401, 403 ), true ) ) {
		$message = __( 'Check the Mux token and its Video read and write permissions.', 'hw-video' );
	} elseif ( 429 === $status ) {
		$message = __( 'Mux is busy. Wait a minute and retry.', 'hw-video' );
	}
	return new WP_Error( 'hw_video_mux', $message, array( 'status' => 502 ) );
}

function hw_video_mux_request( $method, $path, $body = null ) {
	$args = array(
		'method'      => $method,
		'timeout'     => 15,
		'redirection' => 0,
		'headers'     => array(
			'Authorization' => 'Basic ' . base64_encode( implode( ':', hw_video_credentials() ) ),
			'Content-Type'  => 'application/json',
		),
	);
	if ( null !== $body ) {
		$args['body'] = wp_json_encode( $body );
	}
	$response = wp_remote_request( 'https://api.mux.com/video/v1/' . $path, $args );
	$code = wp_remote_retrieve_response_code( $response );
	if ( 'DELETE' === $method ) {
		return 204 === $code ? true : hw_video_mux_error( $code );
	}
	$json = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( $code < 200 || $code >= 300 || ! isset( $json['data']['id'] ) ) {
		// Never forward upstream bodies, headers or transport errors to editors.
		return hw_video_mux_error( $code );
	}
	return $json['data'];
}

function hw_video_mux_schedule( $id ) {
	$args = array( (int) $id );
	if ( ! wp_next_scheduled( 'hw_video_mux_check', $args ) ) {
		wp_schedule_single_event( time() + 120, 'hw_video_mux_check', $args );
	}
}

function hw_video_mux_start( $id ) {
	// Bind the signed upload URL to the configured admin origin, never a request header.
	$admin = wp_parse_url( admin_url() );
	$origin = $admin['scheme'] . '://' . $admin['host'] . ( isset( $admin['port'] ) ? ':' . $admin['port'] : '' );
	$upload = hw_video_mux_request( 'POST', 'uploads', array(
		'cors_origin' => $origin,
		'test' => 'mux-test' === hw_video_provider(),
		'new_asset_settings' => array(
			'video_quality'     => 'basic',
			'playback_policies' => array( 'public' ),
			'meta'              => array( 'title' => get_post_field( 'post_title', $id, 'raw' ) ),
		),
	) );
	if ( is_wp_error( $upload ) ) {
		return $upload;
	}
	if ( empty( $upload['url'] ) || 'https' !== wp_parse_url( $upload['url'], PHP_URL_SCHEME ) ) {
		return hw_video_mux_error();
	}
	// Save the identifiers only. Signed upload URLs are short-lived bearer credentials.
	update_post_meta( $id, '_hw_video_upload', $upload['id'] );
	update_post_meta( $id, '_hw_video_origin', home_url() );
	delete_post_meta( $id, '_hw_video_asset' );
	delete_post_meta( $id, '_hw_video_playback' );
	update_post_meta( $id, '_hw_video_status', 'waiting' );
	update_post_meta( $id, '_hw_video_started', time() );
	hw_video_mux_schedule( $id );
	$response = rest_ensure_response( array( 'url' => $upload['url'] ) );
	$response->header( 'Cache-Control', 'private, no-store' );
	return $response;
}

function hw_video_mux_title( $id, $title ) {
	$asset = get_post_meta( $id, '_hw_video_asset', true );
	if ( ! $asset ) {
		return true; // Sync the latest saved title when Mux creates the asset.
	}
	return hw_video_mux_request( 'PATCH', 'assets/' . rawurlencode( $asset ), array( 'meta' => array( 'title' => $title ) ) );
}

function hw_video_mux_refresh( $id ) {
	$upload_id = get_post_meta( $id, '_hw_video_upload', true );
	$asset_id = get_post_meta( $id, '_hw_video_asset', true );
	if ( ! $asset_id ) {
		if ( ! $upload_id ) {
			return 'pending';
		}
		$upload = hw_video_mux_request( 'GET', 'uploads/' . rawurlencode( $upload_id ) );
		if ( is_wp_error( $upload ) ) {
			return $upload;
		}
		if ( 'waiting' === $upload['status'] ) {
			return 'waiting';
		}
		if ( empty( $upload['asset_id'] ) ) {
			return 'failed';
		}
		$asset_id = $upload['asset_id'];
	}
	$asset = hw_video_mux_request( 'GET', 'assets/' . rawurlencode( $asset_id ) );
	if ( is_wp_error( $asset ) ) {
		return $asset;
	}
	if ( $upload_id !== get_post_meta( $id, '_hw_video_upload', true ) ) {
		return hw_video_mux_error();
	}
	if ( 'errored' === $asset['status'] ) {
		return 'failed';
	}
	update_post_meta( $id, '_hw_video_asset', $asset_id );
	if ( 'ready' !== $asset['status'] ) {
		return 'processing';
	}
	$title = get_post_field( 'post_title', $id, 'raw' );
	if ( $title !== ( $asset['meta']['title'] ?? '' ) ) {
		$result = hw_video_mux_title( $id, $title );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
	}
	foreach ( $asset['playback_ids'] ?? array() as $playback ) {
		if ( 'public' === $playback['policy'] && ! empty( $playback['id'] ) ) {
			if ( 'mux-test' === hw_video_provider() ) {
				$created = (int) ( $asset['created_at'] ?? time() );
				update_post_meta( $id, '_hw_video_expires', $created + DAY_IN_SECONDS );
			}
			update_post_meta( $id, '_hw_video_playback', $playback['id'] );
			return 'ready';
		}
	}
	return hw_video_mux_error();
}

// Both the editor and WP-Cron can complete processing after a product tab closes.
function hw_video_mux_check( $id ) {
	if ( ! in_array( hw_video_provider(), array( 'mux-test', 'mux' ), true )
		|| get_post_meta( $id, '_hw_video_provider', true ) !== hw_video_provider() ) {
		return hw_video_mux_error();
	}
	$state = get_post_meta( $id, '_hw_video_status', true );
	if ( ! in_array( $state, array( 'waiting', 'processing' ), true ) ) {
		return $state;
	}
	$result = hw_video_mux_refresh( $id );
	if ( ! is_wp_error( $result ) ) {
		update_post_meta( $id, '_hw_video_status', $result );
	}
	if ( in_array( $result, array( 'ready', 'failed' ), true ) ) {
		wp_clear_scheduled_hook( 'hw_video_mux_check', array( (int) $id ) );
	} elseif ( time() - (int) get_post_meta( $id, '_hw_video_started', true ) < 6 * HOUR_IN_SECONDS ) {
		hw_video_mux_schedule( $id );
	}
	return $result;
}
