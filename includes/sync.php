<?php
defined( 'ABSPATH' ) || exit;

// Public playback works across Mux environments. A management API error with
// the current token tells us nothing about an older environment's assets.
function hw_video_playback_state( $playback ) {
	if ( ! $playback ) {
		return null;
	}
	$response = wp_remote_get( 'https://stream.mux.com/' . rawurlencode( $playback ) . '.m3u8', array(
		'redirection'         => 0,
		'timeout'             => 4,
		'limit_response_size' => 8192,
	) );
	$code = wp_remote_retrieve_response_code( $response );
	$body = wp_remote_retrieve_body( $response );
	if ( 200 === $code && 0 === strpos( $body, '#EXTM3U' ) ) {
		return 'ready';
	}
	if ( 404 === $code ) {
		$error = json_decode( $body, true )['error'] ?? array();
		if ( 'not_found' === ( $error['type'] ?? '' ) && in_array( 'Invalid Playback ID', (array) ( $error['messages'] ?? array() ), true ) ) {
			return 'unavailable';
		}
	}
	// Generic 404s, permission errors, timeouts and unexpected responses are inconclusive.
	return null;
}

function hw_video_sync_playback( $id ) {
	$before = hw_video_state( $id );
	if ( ! in_array( $before, array( 'ready', 'unavailable' ), true ) ) {
		return 'skipped';
	}
	$playback = get_post_meta( $id, '_hw_video_playback', true );
	$state = hw_video_playback_state( $playback );
	if ( ! $state ) {
		return 'skipped';
	}
	if ( $state === $before ) {
		return 'unchanged';
	}
	// The network request runs outside the lock. Recheck before changing a shared record.
	$result = hw_video_with_lock( $id, static function () use ( $id, $before, $playback, $state ) {
		if ( 'private' !== get_post_status( $id ) || $before !== hw_video_state( $id )
			|| $playback !== get_post_meta( $id, '_hw_video_playback', true )
			|| ! update_post_meta( $id, '_hw_video_status', $state, $before ) ) {
			return 'skipped';
		}
		if ( 'unavailable' === $state ) {
			hw_video_cancel_cleanup( $id );
			return 'hidden';
		}
		return 'restored';
	} );
	if ( is_wp_error( $result ) ) {
		return 'skipped';
	}
	if ( 'skipped' !== $result ) {
		foreach ( hw_video_uses( $id ) as $product_id ) {
			clean_post_cache( $product_id );
		}
	}
	return $result;
}

function hw_video_sync_library( $request ) {
	global $wpdb;
	$provider = hw_video_provider();
	if ( $request['provider'] !== $provider ) {
		return new WP_Error( 'hw_video_mode_changed', __( 'The Mux connection or upload mode changed. Check your settings and try again.', 'hw-video' ), array( 'status' => 409 ) );
	}
	// Keep each request bounded even if Mux is slow. Paging by ID also survives removals.
	$ids = $wpdb->get_col( $wpdb->prepare(
		"SELECT DISTINCT p.ID FROM {$wpdb->posts} p
		 INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_hw_video_provider'
		 INNER JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = '_hw_video_status'
		 WHERE p.post_type = 'hw_video' AND p.post_status = 'private' AND p.ID > %d
		 AND m.meta_value = %s AND s.meta_value IN ('ready', 'unavailable')
		 ORDER BY p.ID LIMIT 6",
		$request['after'], $provider
	) );
	if ( $wpdb->last_error ) {
		return new WP_Error( 'hw_video_library', __( 'Could not read the video library.', 'hw-video' ), array( 'status' => 500 ) );
	}
	$counts = array( 'hidden' => 0, 'restored' => 0, 'unchanged' => 0, 'skipped' => 0, 'next' => 0 );
	if ( count( $ids ) > 5 ) {
		array_pop( $ids );
		$counts['next'] = (int) end( $ids );
	}
	foreach ( $ids as $id ) {
		if ( 'mux-test' === $provider && time() >= (int) get_post_meta( $id, '_hw_video_expires', true ) ) {
			continue;
		}
		$counts[ hw_video_sync_playback( (int) $id ) ]++;
	}
	return $counts;
}
