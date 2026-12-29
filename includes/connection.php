<?php
defined( 'ABSPATH' ) || exit;

// A WordPress replacement takes precedence over the original server configuration.
// Bind it to this site and to key material outside the database.
function hw_video_connection_key() {
	if ( ! function_exists( 'sodium_crypto_secretbox' ) || ! function_exists( 'sodium_crypto_secretbox_open' )
		|| ! defined( 'AUTH_KEY' ) || ! defined( 'AUTH_SALT' ) || strlen( AUTH_KEY ) < 32 || strlen( AUTH_SALT ) < 32 ) {
		return false;
	}
	return hash_hkdf( 'sha256', AUTH_KEY, 32, 'hw-video/mux/' . get_current_blog_id() . '/' . get_option( 'home' ), AUTH_SALT );
}

function hw_video_read_connection( $value ) {
	$key = hw_video_connection_key();
	$raw = is_string( $value ) ? base64_decode( $value, true ) : false;
	if ( ! $key || ! $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
		return false;
	}
	$nonce = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
	$plain = sodium_crypto_secretbox_open( substr( $raw, strlen( $nonce ) ), $nonce, $key );
	return $plain ? json_decode( $plain, true ) : false;
}

function hw_video_store_connection( $pair ) {
	$key = hw_video_connection_key();
	if ( ! $key ) {
		return false;
	}
	$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
	$value = base64_encode( $nonce . sodium_crypto_secretbox( wp_json_encode( $pair ), $nonce, $key ) );
	update_option( 'hw_video_connection', $value, false );
	return hw_video_read_connection( get_option( 'hw_video_connection' ) ) === $pair;
}

function hw_video_connection_route() {
	register_rest_route( 'hw-video/v1', '/connection', array(
		'methods'             => 'POST',
		'permission_callback' => static function () {
			return current_user_can( 'manage_options' );
		},
		'callback'            => 'hw_video_connection_request',
	) );
}

// Only return the fields used by the administrator. Never relay Mux response bodies.
function hw_video_mux_identity( $pair ) {
	if ( ! $pair[0] || ! $pair[1] ) {
		return new WP_Error( 'hw_video_no_token', __( 'Enter a Mux Access Token ID and Token Secret.', 'hw-video' ), array( 'status' => 400 ) );
	}
	$response = wp_remote_get( 'https://api.mux.com/system/v1/whoami', array(
		'redirection' => 0,
		'timeout'     => 10,
		'headers'     => array( 'Authorization' => 'Basic ' . base64_encode( implode( ':', $pair ) ) ),
	) );
	$code = wp_remote_retrieve_response_code( $response );
	$data = json_decode( wp_remote_retrieve_body( $response ), true )['data'] ?? array();
	if ( 200 !== $code || empty( $data['environment_id'] ) || empty( $data['environment_name'] ) || empty( $data['organization_id'] ) ) {
		return hw_video_mux_error( $code );
	}
	return array(
		'environment' => $data['environment_name'],
		'identity'    => array( $data['organization_id'], $data['environment_id'] ),
		'allowed'     => ! array_diff( array( 'video:read', 'video:write' ), (array) ( $data['permissions'] ?? array() ) ),
	);
}

function hw_video_connection_request( $request ) {
	// Read submitted secrets only from the JSON body, never from query parameters.
	$body = $request->get_json_params();
	$operation = $body['operation'] ?? '';
	$current = hw_video_credentials();
	if ( 'status' === $operation ) {
		$info = hw_video_mux_identity( $current );
		if ( is_wp_error( $info ) ) {
			return $info;
		}
		return hw_video_connection_response( $info );
	}
	if ( ! in_array( $operation, array( 'test', 'save' ), true ) || ! is_ssl() || ! hw_video_connection_key() ) {
		return new WP_Error( 'hw_video_storage', __( 'Saving credentials requires HTTPS, PHP Sodium and WordPress authentication keys.', 'hw-video' ), array( 'status' => 400 ) );
	}
	$id = $body['tokenId'] ?? '';
	$secret = $body['secret'] ?? '';
	if ( ! is_string( $id ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,128}$/D', $id )
		|| ! is_string( $secret ) || ! preg_match( '/^[!-~]{1,512}$/D', $secret ) ) {
		return new WP_Error( 'hw_video_token', __( 'Enter a valid Token ID and Token Secret.', 'hw-video' ), array( 'status' => 400 ) );
	}
	$pair = array( $id, $secret );
	$next = hw_video_mux_identity( $pair );
	if ( is_wp_error( $next ) ) {
		return $next;
	}
	if ( ! $next['allowed'] ) {
		return new WP_Error( 'hw_video_permissions', __( 'The new token needs both Mux Video Read and Write permissions.', 'hw-video' ), array( 'status' => 400 ) );
	}

	$previous = hw_video_mux_identity( $current );
	$unknown = is_wp_error( $previous );
	$changed = $unknown || $previous['identity'] !== $next['identity'];
	$warning = '';
	if ( $changed ) {
		global $wpdb;
		$has_videos = $wpdb->get_var(
			"SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = '_hw_video_provider' AND meta_value IN ('mux', 'mux-test') LIMIT 1"
		);
		if ( $has_videos || $wpdb->last_error ) {
			$warning = $unknown
				? __( 'The previous environment could not be verified. This site has existing videos.', 'hw-video' )
				: __( 'This switches Mux environments. This site has existing videos.', 'hw-video' );
			$warning .= ' ' . __( 'Videos will not move. The new token cannot rename, sync or delete videos in another environment.', 'hw-video' );
		}
	}

	// Bind approval to the exact credentials, environment and warning just reviewed.
	$action = 'hw_video_connect_' . hash( 'sha256', wp_json_encode( array( $current, $pair, $unknown ? null : $previous['identity'], $next['identity'], $warning ) ) );
	if ( 'test' === $operation ) {
		return hw_video_connection_response( $next, array(
			'approval' => wp_create_nonce( $action ),
			'warning'  => $warning,
		) );
	}
	$approval = $body['approval'] ?? '';
	if ( ! is_string( $approval ) || ! wp_verify_nonce( $approval, $action ) || ( $warning && true !== ( $body['confirm'] ?? false ) ) ) {
		return new WP_Error( 'hw_video_review', __( 'Test the credentials again and confirm the environment before saving.', 'hw-video' ), array( 'status' => 409 ) );
	}
	if ( ! hw_video_store_connection( $pair ) ) {
		return hw_video_write_error();
	}
	return hw_video_connection_response( $next, array(
		'tokenId'  => $id,
		'testMode' => 'mux' !== hw_video_provider(),
		'cleanup'  => (bool) hw_video_cleanup_policy(),
	) );
}

function hw_video_connection_response( $info, $extra = array() ) {
	$response = rest_ensure_response( array(
		'environment' => $info['environment'],
		'allowed'     => $info['allowed'],
	) + $extra );
	$response->header( 'Cache-Control', 'private, no-store' );
	return $response;
}
