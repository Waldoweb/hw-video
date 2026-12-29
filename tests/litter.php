<?php
// Run on a disposable local WordPress install without Mux credentials.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type()
	|| ! current_user_can( 'manage_options' ) || 'simulated' !== hw_video_provider() ) {
	throw new RuntimeException( 'Use the local simulator setup in the README.' );
}
$check = static function ( $ok, $message ) {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
};
$call = static function ( $path, $data = array(), $expected = 200, $method = 'POST' ) use ( $check ) {
	$request = new WP_REST_Request( $method, '/hw-video/v1/' . $path );
	$request->set_body_params( $data );
	$response = rest_do_request( $request );
	$check( $response->get_status() === $expected, "$method $path expected $expected, got " . $response->get_status() );
	return $response->get_data();
};

$admin = get_current_user_id();
$original = get_option( 'hw_video_settings' );
$created = array();
$category = 0;
$mother = wp_rand( 100000, 999999 );
$make = static function ( $name, $mom, $date ) use ( &$created ) {
	$id = $created[] = wp_insert_post( array(
		'post_type' => 'product', 'post_status' => 'draft', 'post_title' => $name,
		'meta_input' => array( 'test_mother' => $mom, 'test_dob' => $date ),
	) );
	return $id;
};
try {
	$call( 'settings', array( 'mother' => 'test_mother', 'birthday' => 'test_dob', 'litterTitle' => '{mother}’s {breed} Litter', 'cleanup' => false ) );
	$first = $make( 'A', $mother, '20261018' );
	$second = $make( 'B', array( (string) $mother ), '2026-10-18' );
	$third = $make( 'C', $mother, '20261018' );
	$different = $make( 'D', $mother + 1, '20261018' );
	$make( 'E', $mother, '20261017' );
	$make( 'F', array( $mother, $mother + 1 ), '20261018' );
	$trashed = $make( 'G', $mother, '20261018' );
	wp_trash_post( $trashed );
	$base = "products/$first/videos";
	$info = $call( "$base/litter" );
	$check( array( $second, $third ) === wp_list_pluck( $info['puppies'], 'id' ), 'Wrong litter matches' );
	$check( ! $call( "$base/litter", array( 'fields' => array( 'birthday' => '20260230' ) ) ), 'Invalid date matched' );
	$check( ! $call( "$base/litter", array( 'fields' => array( 'mother' => '' ) ) ), 'Missing mother matched' );
	$create = static function ( $path, $title ) use ( $call, &$created ) {
		return $created[] = $call( $path, array( 'token' => bin2hex( random_bytes( 16 ) ), 'title' => $title, 'autoNumber' => 1 ) )['id'];
	};
	$individual = $create( $base, 'A alone' );
	$litter = $create( $base, 'Together' );
	$before = $create( "products/$second/videos", 'B alone' );
	$path = "$base/$litter/share";
	$data = array( 'puppies' => array(), 'key' => $info['key'] );
	$call( $path, $data, 400 );
	$data['puppies'] = array( $second, $different );
	$call( $path, $data, 409 );
	$check( array( $before ) === hw_video_ids( $second ), 'Invalid selection partially shared' );
	$data['puppies'] = array( $second );
	update_post_meta( $second, 'test_dob', '20261019' );
	$call( $path, $data, 409 );
	update_post_meta( $second, 'test_dob', '20261018' );
	$call( "products/$third/videos/$litter/share", $data, 403 );
	wp_set_current_user( 0 );
	$call( $path, $data, 401 );
	$call( 'settings', array( 'mother' => 'mom', 'birthday' => 'dob', 'cleanup' => false ), 401 );
	wp_set_current_user( $admin );
	$deny = static function ( $caps, $cap, $user_id, $args ) use ( $second ) {
		return 'edit_post' === $cap && ( $args[0] ?? null ) === $second ? array( 'do_not_allow' ) : $caps;
	};
	add_filter( 'map_meta_cap', $deny, 10, 4 );
	$call( $path, $data, 409 );
	remove_filter( 'map_meta_cap', $deny, 10 );

	$shared = $call( $path, $data );
	$check( 2 === $shared['products'] && 0 === $shared['autoNumber'], 'Wrong count or automatic name after sharing' );
	$call( $path, $data );
	$check( array( $before, $litter ) === hw_video_ids( $second ) && ! hw_video_ids( $third ), 'Selected uses or order incorrect' );
	$later = $make( 'Later', '', '' );
	$fields = array( 'mother' => (string) $mother, 'birthday' => '20261018' );
	$offers = $call( "products/$later/videos/litter", array( 'fields' => $fields ) );
	$check( array( $litter ) === wp_list_pluck( $offers['suggestions'], 'id' ) && ! hw_video_ids( $later ), 'Suggestions automatically attached or included an individual clip' );
	$call( "products/$later/videos/$litter", array(), 200, 'PUT' );
	$check( array( $litter ) === hw_video_ids( $later ), 'Could not add an offered clip' );
	$call( "$base/$individual/share", array( 'puppies' => array(), 'key' => $info['key'], 'action' => 'mark' ) );
	$check( array( $first ) === hw_video_uses( $individual ), 'Marking a video changed its uses' );
	$check( 2 === count( $call( "products/$third/videos/litter" )['suggestions'] ), 'Missing marked clip' );
	$call( "$base/$individual/share", array( 'puppies' => array(), 'key' => $info['key'], 'action' => 'unmark' ) );
	$check( array( $first ) === hw_video_uses( $individual ) && 1 === count( $call( "products/$third/videos/litter" )['suggestions'] ), 'Stopping suggestions affected an attachment' );

	$breed = "Test Breed $mother";
	$term = wp_insert_term( $breed, 'product_cat' );
	$check( ! is_wp_error( $term ), 'Cannot create test category' );
	$category = $term['term_id'];
	$input = array( 'mother' => 'Bella the Bichon', 'birthday' => '20261101', 'categories' => array( $category ) );
	$identity = $call( "$base/litter", array( 'fields' => $input ) );
	$mark = array( 'fields' => $input, 'key' => $identity['key'], 'action' => 'mark', 'puppies' => array() );
	$unmark = array_merge( $mark, array( 'action' => 'unmark' ) );
	$first_title = "Bella’s $breed Litter";
	$check( $first_title === $call( "$base/$individual/share", $mark )['title'], 'Wrong litter name' );
	$next = $create( $base, 'Another clip' );
	$check( "$first_title (2)" === $call( "$base/$next/share", $mark )['title'], 'Missing litter number' );
	$restored = $call( "$base/$individual/share", $unmark );
	$check( 'A alone' === $restored['title'] && 1 === $restored['autoNumber'], 'Original name was not restored' );
	$call( "$base/$next", array( 'title' => 'My custom name', 'uses' => 1 ), 200, 'PATCH' );
	$check( 'My custom name' === $call( "$base/$next/share", $unmark )['title'], 'Lost custom title on unmark' );
	$check( 'My custom name' === $call( "$base/$next/share", $mark )['title'], 'Lost custom title on mark' );
	WP_CLI::success( 'Litter sharing checks passed.' );
} finally {
	wp_set_current_user( $admin );
	if ( $category ) {
		wp_delete_term( $category, 'product_cat' );
	}
	foreach ( array_reverse( $created ) as $id ) {
		if ( $id && get_post( $id ) ) {
			wp_delete_post( $id, true );
		}
	}
	if ( false === $original ) {
		delete_option( 'hw_video_settings' );
	} else {
		update_option( 'hw_video_settings', $original );
	}
}
