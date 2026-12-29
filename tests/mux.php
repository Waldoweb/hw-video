<?php
// Local WordPress integration test. Use dummy credentials and intercept every Mux call.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type()
	|| ! current_user_can( 'manage_options' ) || 'mux-test' !== hw_video_provider()
	|| array( 'fixture-id', 'fixture-secret' ) !== hw_video_credentials() ) {
	throw new RuntimeException( 'Use the local fixture setup in the README.' );
}

$check = static function ( $ok, $message ) {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
};
$call = static function ( $method, $path, $data = array(), $expected = 200 ) use ( $check ) {
	$request = new WP_REST_Request( $method, '/hw-video/v1/products/' . $path );
	$request->set_body_params( $data );
	$response = rest_do_request( $request );
	$check( $response->get_status() === $expected, "$method $path expected $expected, got " . $response->get_status() );
	$check( false === strpos( wp_json_encode( $response->get_data() ), 'fixture-secret' ), 'Leaked credentials' );
	return $response->get_data();
};

$state = 'unauthorized';
$titles = array();
$mock = static function ( $response, $args, $url ) use ( $check, &$state, &$titles ) {
	if ( ! str_starts_with( $url, 'https://api.mux.com/' ) ) {
		return $response;
	}
	$check( 'Basic ' . base64_encode( 'fixture-id:fixture-secret' ) === $args['headers']['Authorization'], 'Missing authorization' );
	$check( 0 === $args['redirection'], 'Credentialed redirects enabled' );
	$body = json_decode( (string) $args['body'], true );
	$code = 200;
	switch ( $args['method'] . ' ' . wp_parse_url( $url, PHP_URL_PATH ) ) {
		case 'POST /video/v1/uploads':
			$check( true === $body['test'] && '*' !== $body['cors_origin'], 'Unsafe upload settings' );
			$check( 'Original' === $body['new_asset_settings']['meta']['title'], 'Missing initial title' );
			if ( 'unauthorized' === $state ) {
				$code = 401;
				$data = array( 'error' => 'fixture-secret' );
			} else {
				$data = array( 'id' => 'upload', 'url' => 'https://upload.invalid/signed' );
			}
			break;
		case 'GET /video/v1/uploads/upload':
			$data = in_array( $state, array( 'waiting', 'timed_out' ), true )
				? array( 'id' => 'upload', 'status' => $state )
				: array( 'id' => 'upload', 'status' => 'asset_created', 'asset_id' => 'asset' );
			break;
		case 'GET /video/v1/assets/asset':
			$data = array(
				'id'           => 'asset',
				'status'       => $state,
				'meta'         => array( 'title' => 'Original' ),
				'playback_ids' => array( array( 'policy' => 'public', 'id' => 'preview' ) ),
			);
			break;
		case 'PATCH /video/v1/assets/asset':
			$titles[] = $body['meta']['title'];
			$data = array( 'id' => 'asset' );
			break;
		default:
			throw new RuntimeException( 'Unexpected Mux operation' );
	}
	return array( 'response' => array( 'code' => $code ), 'body' => wp_json_encode( array( 'data' => $data ) ) );
};

add_filter( 'pre_http_request', $mock, 10, 3 );
$created = array();
try {
	$a = $created[] = wp_insert_post( array( 'post_type' => 'product', 'post_title' => 'Test A', 'post_status' => 'draft' ) );
	$b = $created[] = wp_insert_post( array( 'post_type' => 'product', 'post_title' => 'Test B', 'post_status' => 'draft' ) );
	$id = $created[] = $call( 'POST', "$a/videos", array( 'title' => 'Original', 'token' => bin2hex( random_bytes( 16 ) ) ) )['id'];
	$path = "$a/videos/$id";
	$call( 'POST', "$b/videos/$id/upload", array(), 403 );
	$call( 'PUT', "$b/videos/$id", array(), 403 );
	$call( 'POST', "$path/upload", array(), 502 );
	$state = 'waiting';
	$grant = $call( 'POST', "$path/upload" );
	$check( 'https://upload.invalid/signed' === $grant['url'], 'Missing signed URL' );
	$check( false === strpos( wp_json_encode( get_post_meta( $id ) ), 'upload.invalid' ), 'Stored signed URL' );
	$check( 'waiting' === $call( 'POST', "$path/sync" )['state'], 'Expected waiting' );
	$state = 'timed_out';
	$check( 'failed' === $call( 'POST', "$path/sync" )['state'], 'Expected failure' );
	$call( 'POST', "$path/upload" );
	$call( 'PATCH', $path, array( 'title' => 'During upload', 'uses' => 1 ) );
	$state = 'preparing';
	$check( 'processing' === $call( 'POST', "$path/sync" )['state'], 'Expected processing' );
	$check( wp_next_scheduled( 'hw_video_mux_check', array( $id ) ), 'No background check' );
	$state = 'ready';
	do_action( 'hw_video_mux_check', $id );
	$check( ! wp_next_scheduled( 'hw_video_mux_check', array( $id ) ), 'Background check not cleared' );
	$check( 'preview' === $call( 'GET', "$a/videos" )[0]['playback'], 'Missing playback ID' );
	$check( 'ready' === $call( 'POST', "$path/upload" )['video']['state'], 'Retry replaced ready video' );
	$call( 'PUT', "$b/videos/$id" );
	$call( 'POST', "$path/upload", array(), 403 );
	$call( 'PATCH', $path, array( 'title' => 'Shared', 'uses' => 2 ) );
	$check( array( 'During upload', 'Shared' ) === $titles, 'Incorrect remote title changes' );
	$call( 'DELETE', $path );
	$check( array( $b ) === hw_video_uses( $id ), 'Shared clip lost' );
	$check( in_array( $id, wp_list_pluck( $call( 'GET', "$a/videos/library" )['videos'], 'id' ), true ), 'Ready clip missing' );
	update_post_meta( $id, '_hw_video_expires', time() - 1 );
	$check( 'expired' === $call( 'GET', "$b/videos" )[0]['state'], 'Expired clip still playable' );
	$check( ! in_array( $id, wp_list_pluck( $call( 'GET', "$a/videos/library" )['videos'], 'id' ), true ), 'Expired clip listed' );
	WP_CLI::success( 'Mux integration checks passed.' );
} finally {
	remove_filter( 'pre_http_request', $mock, 10 );
	foreach ( array_reverse( $created ) as $id ) {
		if ( $id ) {
			wp_delete_post( $id, true );
		}
	}
}
