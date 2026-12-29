<?php
// Disposable local site only. Require fake tokens, block external HTTP and intercept all Mux operations.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type()
	|| ! current_user_can( 'manage_options' ) || ! defined( 'WP_HTTP_BLOCK_EXTERNAL' ) || ! WP_HTTP_BLOCK_EXTERNAL
	|| array( 'fixture-id', 'fixture-secret' ) !== hw_video_credentials() || defined( 'HW_VIDEO_MUX_TEST' ) ) {
	throw new RuntimeException( 'Use the isolated fixture setup in the README.' );
}
define( 'HW_VIDEO_MUX_TEST', false );
$check = static function ( $ok, $message ) {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
};
$created = array();
$deletes = array();
$failure = false;
$wrong_asset = false;
$mock = static function ( $response, $args, $url ) use ( &$deletes, &$failure, &$wrong_asset ) {
	if ( ! str_starts_with( $url, 'https://api.mux.com/' ) ) {
		return $response;
	}
	$key = basename( $url );
	if ( 'GET' === $args['method'] ) {
		$upload = array( 'id' => $key, 'asset_id' => $wrong_asset ? 'another' : str_replace( 'upload', 'asset', $key ) );
		return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( array( 'data' => $upload ) ) );
	}
	if ( 'DELETE' !== $args['method'] || ! str_starts_with( $key, 'asset' ) ) {
		throw new RuntimeException( 'Unexpected Mux call' );
	}
	$deletes[] = $key;
	return array( 'response' => array( 'code' => $failure ? 503 : 204 ), 'body' => '' );
};
$make = static function ( $type = 'product' ) use ( &$created ) {
	$id = $created[] = wp_insert_post( array(
		'post_title' => 'Cleanup fixture', 'post_type' => $type, 'post_status' => 'hw_video' === $type ? 'private' : 'draft',
	) );
	if ( 'hw_video' === $type ) {
		foreach ( array(
			'provider' => 'mux', 'origin' => home_url(), 'upload' => "upload$id",
			'asset' => "asset$id", 'playback' => "preview$id", 'status' => 'ready',
		) as $key => $value ) {
			update_post_meta( $id, '_hw_video_' . $key, $value );
		}
	}
	return $id;
};
$job = static function ( $id ) {
	return get_post_meta( $id, '_hw_video_cleanup', true );
};
$run = static function ( $id ) use ( $job, $check ) {
	$queued = $job( $id );
	$check( $queued && wp_next_scheduled( 'hw_video_cleanup', array( $id, $queued['token'] ) ), 'Expected scheduled cleanup' );
	wp_clear_scheduled_hook( 'hw_video_cleanup', array( $id, $queued['token'] ) );
	$queued['due'] = time() - 1;
	update_post_meta( $id, '_hw_video_cleanup', $queued );
	do_action( 'hw_video_cleanup', $id, $queued['token'] );
};
$orphan = static function () use ( $make, $check ) {
	$post = $make();
	$video = $make( 'hw_video' );
	$check( true === hw_video_attach( $post, $video ), 'Attach failed' );
	wp_delete_post( $post, true );
	return $video;
};

$original = get_option( 'hw_video_settings' );
add_filter( 'pre_http_request', $mock, 10, 3 );
try {
	delete_option( 'hw_video_settings' );
	$check( ! $job( $orphan() ), 'Cleanup enabled by default' );
	$settings = array( 'policy' => wp_generate_uuid4(), 'site' => home_url() );
	update_option( 'hw_video_settings', $settings );
	$first = $make();
	$second = $make();
	$page = $make( 'page' );
	$video = $make( 'hw_video' );
	foreach ( array( $first, $second, $page ) as $post ) {
		$check( true === hw_video_attach( $post, $video ), 'Shared link failed' );
	}
	wp_trash_post( $second );
	wp_delete_post( $first, true );
	$check( ! $job( $video ) && 2 === count( hw_video_uses( $video ) ), 'Lost Trash reference' );
	wp_delete_post( $second, true );
	$check( ! $job( $video ) && array( $page ) === hw_video_uses( $video ), 'Ignored other post type' );
	wp_delete_post( $page, true );
	$queued = $job( $video );
	$check( $queued && $queued['due'] >= time() + DAY_IN_SECONDS - 5, 'Missing grace period' );
	$check( ! empty( hw_video_summary( $video )['cleanup'] ), 'Library did not show pending cleanup' );
	do_action( 'hw_video_cleanup', $video, $queued['token'] );
	$check( ! $deletes, 'Early deletion' );
	$post = $make();
	hw_video_attach( $post, $video );
	hw_video_detach( $post, $video );
	wp_delete_post( $post, true );
	do_action( 'hw_video_cleanup', $video, $queued['token'] );
	$check( ! $deletes && ! $job( $video ) && get_post( $video ), 'Library clip was not protected' );

	foreach ( array( 'failed', 'waiting', 'processing', 'pending' ) as $state ) {
		$v = $make( 'hw_video' );
		update_post_meta( $v, '_hw_video_status', $state );
		hw_video_queue_cleanup( $v );
		$check( ! $job( $v ), "Queued $state upload" );
	}
	$reused = $orphan();
	// Simulate a link added outside the normal attach path during the grace period.
	hw_video_insert_link( $make( 'page' ), $reused );
	$run( $reused );
	$check( ! $deletes && ! $job( $reused ), 'Missed a link added during the grace period' );
	$copy = $orphan();
	update_post_meta( $make( 'hw_video' ), '_hw_video_asset', "asset$copy" );
	$run( $copy );
	$foreign = $orphan();
	update_post_meta( $foreign, '_hw_video_origin', 'https://another.invalid' );
	$run( $foreign );
	$wrong_asset = true;
	$run( $orphan() );
	$wrong_asset = false;
	$disabled = $orphan();
	delete_option( 'hw_video_settings' );
	$run( $disabled );
	$check( ! $deletes, 'Unsafe remote delete' );
	update_option( 'hw_video_settings', $settings );

	$last = $orphan();
	$failure = true;
	$run( $last );
	$check( get_post( $last ) && 1 === $job( $last )['retries'], 'Transient error did not preserve the record' );
	$failure = false;
	$run( $last );
	$check( ! get_post( $last ) && array( "asset$last", "asset$last" ) === $deletes, 'Unexpected deletion result' );
	WP_CLI::success( 'Cleanup checks passed with intercepted Mux responses.' );
} finally {
	delete_option( 'hw_video_settings' );
	foreach ( array_reverse( $created ) as $id ) {
		if ( get_post( $id ) ) {
			wp_delete_post( $id, true );
		}
	}
	if ( false !== $original ) {
		update_option( 'hw_video_settings', $original );
	}
	remove_filter( 'pre_http_request', $mock, 10 );
}
