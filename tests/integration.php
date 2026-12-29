<?php
/**
 * Run with wp eval-file tests/integration.php --user=<admin> on a disposable local install.
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() || ! current_user_can( 'manage_options' ) ) {
	throw new RuntimeException( 'Use WP-CLI with a local test administrator.' );
}

if ( 'simulated' !== hw_video_provider() ) {
	throw new RuntimeException( 'Run simulator tests without Mux credentials.' );
}

$admin = get_current_user_id();
$created = array();

$check = static function ( $ok, $message ) {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
};

$call = static function ( $method, $path, $data = array(), $expected = 200 ) use ( $check ) {
	$request = new WP_REST_Request( $method, '/hw-video/v1/products/' . $path );
	$request->set_body_params( $data );
	$response = rest_do_request( $request );
	$check( $response->get_status() === $expected, "$method $path expected $expected, received " . wp_json_encode( $response->get_data() ) );
	return $response->get_data();
};

try {
	$first = $created[] = wp_insert_post( array( 'post_type' => 'product', 'post_title' => 'Test A', 'post_status' => 'auto-draft' ) );
	$second = $created[] = wp_insert_post( array( 'post_type' => 'product', 'post_title' => 'Test B', 'post_status' => 'draft' ) );
	$page = $created[] = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'Test page' ) );
	$a = "$first/videos";
	$b = "$second/videos";

	$call( 'GET', "$page/videos", array(), 403 );
	wp_set_current_user( 0 );
	$call( 'GET', $a, array(), 401 );
	wp_set_current_user( $admin );

	$clip = array( 'title' => 'Video 1', 'autoNumber' => 1, 'token' => bin2hex( random_bytes( 16 ) ) );
	$call( 'POST', $a, array( 'title' => ' ', 'token' => $clip['token'] ), 400 );
	$call( 'POST', $a, array( 'title' => 'One', 'token' => 'invalid' ), 400 );
	$one = $created[] = $call( 'POST', $a, $clip )['id'];
	$check( $one === $call( 'POST', $a, $clip )['id'], 'Retry created a duplicate' );
	$check( 1 === $call( 'GET', $a )[0]['autoNumber'], 'Forgot automatic title on the auto-draft' );
	$call( 'PATCH', "$a/$one", array( 'title' => 'Product name', 'autoNumber' => 1, 'uses' => 1 ) );
	$manual = $call( 'PATCH', "$a/$one", array( 'title' => 'One', 'uses' => 1 ) );
	$check( 0 === $manual['autoNumber'], 'Manual edit did not disable automatic naming' );
	$call( 'PATCH', "$a/$one", array( 'title' => 'Stale name', 'autoNumber' => 1, 'uses' => 1 ), 409 );
	$check( 'One' === get_post_field( 'post_title', $one ), 'Overwrote manual title' );
	$two = $created[] = $call( 'POST', $a, array( 'title' => 'Two', 'autoNumber' => 2, 'token' => bin2hex( random_bytes( 16 ) ) ) )['id'];
	wp_update_post( array( 'ID' => $first, 'post_status' => 'draft' ) );
	$check( array( $one, $two ) === hw_video_ids( $first ), 'Draft lost links' );
	$call( 'PATCH', "$b/$two", array( 'title' => 'Unlinked', 'uses' => 1 ), 403 );
	$call( 'PUT', "$b/$page", array(), 404 );
	$library = $call( 'GET', "$b/library", array( 'search' => 'Two' ) );
	$check( in_array( $two, wp_list_pluck( $library['videos'], 'id' ), true ), 'Missing library clip' );
	$call( 'PUT', "$b/$one" );
	$linked = $call( 'PUT', "$b/$two" );
	$check( 0 === $linked['autoNumber'], 'Reused clip follows another product name' );
	$call( 'PATCH', "$a/$two", array( 'title' => 'Another name', 'autoNumber' => 2, 'uses' => 2 ), 409 );
	$check( '' === do_shortcode( '[hw_video product_id="' . $first . '"]' ), 'Simulator produced a storefront player' );
	$call( 'PUT', "$b/$one" );
	$call( 'PUT', $a, array( 'ids' => array( $two, $one ) ) );
	$call( 'PUT', $a, array( 'ids' => array( $one ) ), 409 );
	$call( 'PUT', $a, array( 'ids' => array( $two, $two ) ), 400 );
	$check( array( $two, $one ) === hw_video_ids( $first ) && array( $one, $two ) === hw_video_ids( $second ), 'Unexpected order' );

	$call( 'PATCH', "$a/$two", array( 'title' => 'Stale edit', 'uses' => 1 ), 409 );
	$check( 'Two' === get_post_field( 'post_title', $two ), 'Stale rename affected a new use' );
	$call( 'PATCH', "$a/$two", array( 'title' => "Litter's clip", 'uses' => 2 ) );
	$shared = $call( 'GET', $b )[1];
	$check( 2 === $shared['uses'] && "Litter's clip" === $shared['title'], 'Shared title or count incorrect' );
	$call( 'DELETE', "$a/$two" );
	$check( array( $second ) === hw_video_uses( $two ), 'Detach removed another link' );
	hw_video_attach( $page, $two );
	wp_trash_post( $second );
	$check( 2 === count( hw_video_uses( $two ) ), 'Trash lost references' );
	wp_delete_post( $second, true );
	$check( array( $page ) === hw_video_uses( $two ), 'Permanent deletion affected another post' );
	wp_delete_post( $page, true );
	$check( ! hw_video_uses( $two ) && 'private' === get_post_status( $two ), 'Last use deleted library record' );
	WP_CLI::success( 'HW Video integration checks passed.' );
} finally {
	wp_set_current_user( $admin );
	foreach ( array_reverse( $created ) as $id ) {
		if ( $id && get_post( $id ) ) {
			wp_delete_post( $id, true );
		}
	}
}
