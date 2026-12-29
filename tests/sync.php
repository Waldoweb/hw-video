<?php
// Disposable local WordPress installation with a simulated public Mux endpoint.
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
$call = static function ( $method, $path, $params = array(), $expected = 200 ) use ( $check ) {
	$request = new WP_REST_Request( $method, '/hw-video/v1/' . $path );
	$request->set_body_params( $params );
	$response = rest_do_request( $request );
	$check( $expected === $response->get_status(), $path . ' returned ' . $response->get_status() );
	return $response->get_data();
};
$created = $calls = $ids = array();
$admin = get_current_user_id();
$missing = array( 404, '{"error":{"type":"not_found","messages":["Invalid Playback ID"]}}' );
$responses = array(
	'gone'    => $missing,
	'working' => array( 200, "#EXTM3U\n" ),
	'generic' => array( 404, 'Not Found' ),
	'denied'  => array( 403, $missing[1] ),
	'busy'    => array( 429, '' ),
	'outage'  => array( 503, '' ),
	'timeout' => null,
	'bad'     => array( 200, '<html>Unavailable</html>' ),
);
$mock = static function ( $response, $args, $url ) use ( &$responses, &$calls, $check ) {
	$check( 'GET' === $args['method'] && ! isset( $args['headers']['Authorization'] ) && 0 === $args['redirection'], 'Unsafe request' );
	$check( preg_match( '~^https://stream\.mux\.com/([a-z]+)\.m3u8$~', $url, $match ) && array_key_exists( $match[1], $responses ), 'Unexpected playback check' );
	$calls[] = $match[1];
	$reply = $responses[ $match[1] ];
	return $reply ? array( 'response' => array( 'code' => $reply[0] ), 'body' => $reply[1] ) : new WP_Error( 'timeout' );
};
add_filter( 'pre_http_request', $mock, PHP_INT_MAX, 3 );
try {
	$products = array();
	foreach ( array( 'A', 'B', 'C' ) as $name ) {
		$products[] = $created[] = wp_insert_post( array( 'post_type' => 'product', 'post_title' => $name, 'post_status' => 'draft' ) );
	}
	list( $a, $b, $c ) = $products;
	foreach ( array_merge( array_keys( $responses ), array( 'expired', 'pending', 'permanent' ) ) as $name ) {
		$ids[ $name ] = $created[] = wp_insert_post( array(
			'post_type' => 'hw_video', 'post_status' => 'private', 'post_title' => $name,
			'meta_input' => array(
				'_hw_video_playback' => $name,
				'_hw_video_provider' => 'permanent' === $name ? 'mux' : 'mux-test',
				'_hw_video_status'   => 'pending' === $name ? 'waiting' : 'ready',
				'_hw_video_expires'  => 'expired' === $name ? time() - 60 : time() + 600,
			),
		) );
	}
	$id = $ids['gone'];
	hw_video_attach( $a, $id );
	hw_video_attach( $a, $ids['working'] );
	hw_video_attach( $b, $id );
	$fields = array( 'mother' => 'Mother', 'birthday' => '2026-07-01' );
	$litter = hw_video_litter_identity( $c, hw_video_settings(), $fields );
	update_post_meta( $id, '_hw_video_litter', $litter['key'] );
	$sync = array( 'provider' => 'mux-test' );
	wp_set_current_user( 0 );
	$call( 'POST', 'settings/sync', $sync, 401 );
	wp_set_current_user( $admin );
	$call( 'POST', 'settings/sync', array( 'provider' => 'mux' ), 409 );
	$check( ! $calls, 'Unauthorized sync or wrong library' );
	$first = $call( 'POST', 'settings/sync', $sync );
	$check( 1 === $first['hidden'] && 1 === $first['unchanged'] && 3 === $first['skipped'] && $first['next'], 'Wrong first batch' );
	$last = $call( 'POST', 'settings/sync', $sync + array( 'after' => $first['next'] ) );
	$check( 3 === $last['skipped'] && ! $last['next'] && array_keys( $responses ) === $calls, 'Wrong cursor, skipped state or library' );
	$check( array( $id, $ids['working'] ) === hw_video_ids( $a ) && array( $id ) === hw_video_ids( $b ), 'Lost links or ordering' );
	$check( ! hw_video_playable_clips( $b ) && 'working' === hw_video_playable_clips( $a )[0]['title'], 'Broken playback still visible' );
	$summary = $call( 'GET', "products/$b/videos" )[0];
	$check( 'unavailable' === $summary['state'] && ! $summary['playback'] && ! $summary['canRename'], 'Unexpected editor state' );
	$check( ! in_array( $id, wp_list_pluck( $call( 'GET', "products/$c/videos/library" )['videos'], 'id' ), true ), 'Still selectable' );
	$check( ! $call( 'POST', "products/$c/videos/litter", array( 'fields' => $fields ) )['suggestions'], 'Still suggested' );
	$call( 'PUT', "products/$c/videos/$id", array(), 403 );
	$call( 'DELETE', "products/$b/videos/$id" );
	$call( 'POST', "products/$a/videos/$id/upload", array(), 409 );
	$responses['gone'] = null;
	$call( 'POST', 'settings/sync', $sync );
	$check( 'unavailable' === hw_video_state( $id ), 'Outage restored clip' );
	$responses['gone'] = $responses['working'];
	$check( 1 === $call( 'POST', 'settings/sync', $sync )['restored'], 'Playback did not recover' );
	$check( 'gone' === hw_video_playable_clips( $a )[0]['title'] && ! hw_video_ids( $b ), 'Wrong product restored' );
	WP_CLI::success( 'Manual sync, batch handling, sharing, failures and recovery passed.' );
} finally {
	remove_filter( 'pre_http_request', $mock, PHP_INT_MAX );
	wp_set_current_user( $admin );
	foreach ( array_reverse( $created ) as $id ) {
		wp_delete_post( $id, true );
	}
}
