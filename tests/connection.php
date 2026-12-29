<?php
// A private WP-CLI session with a virtual option and a stubbed Mux identity endpoint.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! current_user_can( 'manage_options' ) || ! hw_video_connection_key() ) {
	throw new RuntimeException( 'Use a test administrator and a site with credential storage available.' );
}
$check = static function ( $ok, $message ) {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
};
$stored = 'unreadable';
$read = static function () use ( &$stored ) {
	return $stored;
};
$write = static function ( $new, $old ) use ( &$stored ) {
	$stored = $new;
	return $old;
};
$http = static function ( $response, $args, $url ) use ( $check ) {
	$check( 'https://api.mux.com/system/v1/whoami' === $url && 0 === $args['redirection'], 'Unexpected outbound call' );
	list( $id, $password ) = explode( ':', base64_decode( substr( $args['headers']['Authorization'], 6 ) ), 2 );
	$check( 'fixture-secret' === $password, 'Unexpected authorization' );
	$env = 'different' === $id ? 'B' : 'A';
	$data = array(
		'environment_id' => $env, 'environment_name' => "Environment $env", 'organization_id' => 'example',
		'permissions' => 'readonly' === $id ? array( 'video:read' ) : array( 'video:read', 'video:write' ),
	);
	return array( 'response' => array( 'code' => 'invalid' === $id ? 401 : 200 ), 'body' => wp_json_encode( array( 'data' => $data, 'debug' => $password ) ) );
};
$call = static function ( $data, $expected = 200 ) use ( $check ) {
	$request = new WP_REST_Request( 'POST', '/hw-video/v1/connection' );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( wp_json_encode( $data ) );
	$response = rest_do_request( $request );
	$check( $expected === $response->get_status(), "Expected $expected, got " . $response->get_status() );
	$check( false === strpos( wp_json_encode( $response->get_data() ), 'fixture-secret' ), 'Secret in response' );
	return $response->get_data();
};
// Model an existing library without creating any video records.
$existing = static function ( $query ) {
	return false !== strpos( $query, "WHERE meta_key = '_hw_video_provider' AND meta_value IN" ) ? 'SELECT 1' : $query;
};
$admin = get_current_user_id();
$https = $_SERVER['HTTPS'] ?? '';
add_filter( 'pre_option_hw_video_connection', $read );
add_filter( 'pre_update_option_hw_video_connection', $write, PHP_INT_MAX, 2 );
add_filter( 'pre_http_request', $http, PHP_INT_MAX, 3 );
add_filter( 'query', $existing );
try {
	$_SERVER['HTTPS'] = 'on';
	$check( ! hw_video_provider(), 'Unreadable value did not fail closed' );
	$check( hw_video_store_connection( array( 'initial', 'fixture-secret' ) ), 'Could not store credentials' );
	$check( false === strpos( $stored, 'fixture-secret' ), 'Plaintext storage' );
	$start = $stored;
	$status = array( 'operation' => 'status' );
	wp_set_current_user( 0 );
	$call( $status, 401 );
	wp_set_current_user( $admin );
	$check( 'Environment A' === $call( $status )['environment'], 'Wrong active environment' );
	$input = array( 'operation' => 'test', 'secret' => 'fixture-secret' );
	$call( $input + array( 'tokenId' => 'invalid' ), 502 );
	$call( $input + array( 'tokenId' => 'readonly' ), 400 );
	$input['tokenId'] = 'rotation';
	$rotation = $call( $input );
	$check( ! $rotation['warning'], 'Same environment warned' );
	$input['tokenId'] = 'different';
	$candidate = $call( $input );
	$check( $candidate['warning'] && 'Environment B' === $candidate['environment'], 'Missing switch warning' );
	$input['operation'] = 'save';
	$input['approval'] = $candidate['approval'];
	$call( $input, 409 );
	$input['confirm'] = true;
	$call( array_merge( $input, array( 'approval' => $rotation['approval'] ) ), 409 );
	$check( $stored === $start, 'Changed credentials before confirmation' );
	$call( $input );
	$check( 'Environment B' === $call( $status )['environment'], 'Save did not replace credentials' );
	$stored = 'broken';
	$input['operation'] = 'test';
	$check( $call( $input )['warning'], 'Unknown previous environment did not warn' );
	WP_CLI::success( 'Credential protection, Mux checks, permissions and environment confirmation passed.' );
} finally {
	wp_set_current_user( $admin );
	$_SERVER['HTTPS'] = $https;
	remove_filter( 'pre_option_hw_video_connection', $read );
	remove_filter( 'pre_update_option_hw_video_connection', $write, PHP_INT_MAX );
	remove_filter( 'pre_http_request', $http, PHP_INT_MAX );
	remove_filter( 'query', $existing );
}
