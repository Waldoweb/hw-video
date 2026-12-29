<?php
// Keep settings in memory and intercept Mux requests before they leave WordPress.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! current_user_can( 'manage_options' )
	|| defined( 'HW_VIDEO_MUX_TEST' ) || 'mux-test' !== hw_video_provider() ) {
	throw new RuntimeException( 'Run as an administrator in Mux test mode with no server override.' );
}
$check = static function ( $ok, $message ) {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
};
$settings = array();
$read = static function () use ( &$settings ) {
	return $settings;
};
$write = static function ( $new, $old ) use ( &$settings ) {
	$settings = $new;
	return $old;
};
$upload_mode = null;
$intercept = static function ( $response, $args, $url ) use ( &$upload_mode ) {
	if ( 'https://api.mux.com/video/v1/uploads' === $url ) {
		$upload_mode = json_decode( $args['body'], true )['test'];
	}
	return new WP_Error( 'offline' );
};
$save = static function ( $mode, $cleanup = false, $expected = 200 ) use ( $check ) {
	$request = new WP_REST_Request( 'POST', '/hw-video/v1/settings' );
	$data = array( 'mother' => 'mom', 'birthday' => 'dob', 'cleanup' => $cleanup );
	if ( null !== $mode ) {
		$data['testMode'] = $mode;
	}
	$request->set_body_params( $data );
	$check( $expected === rest_do_request( $request )->get_status(), 'Unexpected settings response' );
};
$admin = get_current_user_id();
add_filter( 'pre_option_hw_video_settings', $read );
add_filter( 'pre_update_option_hw_video_settings', $write, PHP_INT_MAX, 2 );
add_filter( 'pre_http_request', $intercept, PHP_INT_MAX, 3 );
try {
	$check( 'mux-test' === hw_video_provider(), 'Unsafe default' );
	wp_set_current_user( 0 );
	$save( false, false, 401 );
	wp_set_current_user( $admin );
	$save( true, true, 400 );
	$save( false );
	$check( 'mux' === hw_video_provider() && ! hw_video_cleanup_policy(), 'Permanent mode must not enable cleanup' );
	$save( null );
	$check( 'mux' === hw_video_provider(), 'Missing field changed the mode' );
	$save( false, true );
	$check( hw_video_cleanup_policy(), 'Cleanup unavailable in permanent mode' );
	hw_video_mux_start( 0 );
	$check( false === $upload_mode, 'Expected permanent upload' );
	foreach ( array( null, 'mux-test' ) as $provider ) {
		$request = new WP_REST_Request( 'POST' );
		$request['provider'] = $provider;
		$result = hw_video_create( $request );
		$check( is_wp_error( $result ) && 'hw_video_mode_changed' === $result->get_error_code(), 'Stale editor accepted' );
	}
	$settings['site'] = 'https://other.invalid';
	$check( 'mux-test' === hw_video_provider() && ! hw_video_cleanup_policy(), 'Copied settings enabled billing' );
	$settings['site'] = home_url();
	$save( true );
	$check( 'mux-test' === hw_video_provider() && ! $settings['policy'], 'Test mode retained cleanup' );
	hw_video_mux_start( 0 );
	$check( true === $upload_mode, 'Expected test upload' );
	WP_CLI::success( 'Mode switching, permissions, cleanup, upload flags and stale editor checks passed.' );
} finally {
	wp_set_current_user( $admin );
	remove_filter( 'pre_option_hw_video_settings', $read );
	remove_filter( 'pre_update_option_hw_video_settings', $write, PHP_INT_MAX );
	remove_filter( 'pre_http_request', $intercept, PHP_INT_MAX );
}
