<?php
defined( 'ABSPATH' ) || exit;

// Serialize a last-use check and a new attachment, including across PHP workers.
function hw_video_with_lock( $id, $callback ) {
	global $wpdb;
	$name = 'hw-video-' . md5( DB_NAME . ':' . $wpdb->prefix . ':' . (int) $id );
	if ( '1' !== $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 2)', $name ) ) ) {
		return new WP_Error( 'hw_video_busy', __( 'Video is busy. Try again.', 'hw-video' ), array( 'status' => 409 ) );
	}
	try {
		// A worker may have waited while another request changed or deleted this video.
		clean_post_cache( $id );
		wp_cache_delete( $id, 'post_meta' );
		return $callback();
	} finally {
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
	}
}

function hw_video_cancel_cleanup( $id ) {
	$job = get_post_meta( $id, '_hw_video_cleanup', true );
	if ( ! empty( $job['token'] ) ) {
		delete_post_meta( $id, '_hw_video_cleanup' );
		wp_clear_scheduled_hook( 'hw_video_cleanup', array( (int) $id, $job['token'] ) );
	}
}

function hw_video_unused_asset( $id ) {
	global $wpdb;
	$asset = get_post_meta( $id, '_hw_video_asset', true );
	$playback = get_post_meta( $id, '_hw_video_playback', true );
	if ( ! $asset || ! $playback || ! get_post_meta( $id, '_hw_video_upload', true )
		|| 'hw_video' !== get_post_type( $id ) || 'private' !== get_post_status( $id )
		|| 'mux' !== get_post_meta( $id, '_hw_video_provider', true )
		|| home_url() !== get_post_meta( $id, '_hw_video_origin', true )
		|| 'ready' !== get_post_meta( $id, '_hw_video_status', true ) ) {
		return false;
	}
	// Count every link, including Trash, and protect duplicate records for the same asset.
	// An error or missing result must never be interpreted as a zero count.
	$count = $wpdb->get_var( $wpdb->prepare(
		"SELECT (SELECT COUNT(*) FROM {$wpdb->prefix}hw_video_links WHERE video_id = %d)
		 + (SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id <> %d AND
		    ((meta_key = '_hw_video_asset' AND meta_value = %s)
		     OR (meta_key = '_hw_video_playback' AND meta_value = %s)))",
		$id, $id, $asset, $playback
	) );
	return '0' === $count ? $asset : false;
}

function hw_video_queue_cleanup( $id ) {
	$policy = hw_video_cleanup_policy();
	if ( ! $policy ) {
		return;
	}
	hw_video_with_lock( $id, static function () use ( $id, $policy ) {
		$asset = hw_video_unused_asset( $id );
		if ( ! $asset ) {
			return;
		}
		hw_video_cancel_cleanup( $id );
		$job = array(
			'token'   => wp_generate_uuid4(),
			'policy'  => $policy,
			'asset'   => $asset,
			'due'     => time() + DAY_IN_SECONDS,
			'retries' => 0,
		);
		update_post_meta( $id, '_hw_video_cleanup', $job );
		if ( ! wp_schedule_single_event( $job['due'], 'hw_video_cleanup', array( $id, $job['token'] ) ) ) {
			delete_post_meta( $id, '_hw_video_cleanup' );
		}
	} );
}

function hw_video_run_cleanup( $id, $token ) {
	hw_video_with_lock( $id, static function () use ( $id, $token ) {
		$job = get_post_meta( $id, '_hw_video_cleanup', true );
		if ( ! $job || $token !== $job['token'] || time() < $job['due'] ) {
			return;
		}
		if ( ! $job['policy'] || $job['policy'] !== hw_video_cleanup_policy() || $job['asset'] !== hw_video_unused_asset( $id ) ) {
			hw_video_cancel_cleanup( $id );
			return;
		}
		// Verify that the original direct upload in this Mux environment created this exact asset.
		$upload_id = get_post_meta( $id, '_hw_video_upload', true );
		$upload = hw_video_mux_request( 'GET', 'uploads/' . rawurlencode( $upload_id ) );
		if ( ! is_wp_error( $upload ) ) {
			if ( $upload_id !== $upload['id'] || $job['asset'] !== ( $upload['asset_id'] ?? '' )
				|| ! empty( $upload['test'] ) || $job['asset'] !== hw_video_unused_asset( $id ) ) {
				hw_video_cancel_cleanup( $id );
				return;
			}
			$result = hw_video_mux_request( 'DELETE', 'assets/' . rawurlencode( $job['asset'] ) );
			if ( true === $result ) {
				update_post_meta( $id, '_hw_video_status', 'deleted' );
				hw_video_cancel_cleanup( $id );
				wp_delete_post( $id, true );
				return;
			}
		}
		// Retain the record on errors. Stop after three hourly retries.
		if ( $job['retries'] < 3 ) {
			$job['retries']++;
			$job['due'] = time() + HOUR_IN_SECONDS;
			update_post_meta( $id, '_hw_video_cleanup', $job );
			wp_schedule_single_event( $job['due'], 'hw_video_cleanup', array( $id, $token ) );
		} else {
			hw_video_cancel_cleanup( $id );
		}
	} );
}
