<?php
defined( 'ABSPATH' ) || exit;

function hw_video_can_edit( $product_id ) {
	return $product_id > 0 && 'product' === get_post_type( $product_id )
		&& current_user_can( 'edit_post', $product_id ) && current_user_can( 'upload_files' );
}

function hw_video_register_routes() {
	$base = '/products/(?P<product_id>[1-9]\d*)/videos';
	$title = array( 'type' => 'string', 'required' => true, 'maxLength' => 200 );
	$auto_number = array( 'type' => 'integer', 'minimum' => 0, 'default' => 0 );
	$fields = array(
		'type' => 'object',
		'properties' => array(
			'mother'     => array( 'type' => 'string', 'maxLength' => 200 ),
			'birthday'   => array( 'type' => 'string', 'maxLength' => 10 ),
			'categories' => array( 'type' => 'array', 'items' => array( 'type' => 'integer', 'minimum' => 1 ), 'maxItems' => 100 ),
		),
		'additionalProperties' => false,
	);
	$routes = array(
		'/litter' => array(
			array( 'POST', 'hw_video_litter', array( 'fields' => $fields ) ),
		),
		'/(?P<video_id>[1-9]\d*)/share' => array(
			array( 'POST', 'hw_video_share', array(
				'fields'   => $fields,
				'key'      => array( 'type' => 'string', 'required' => true ),
				'action'   => array( 'type' => 'string', 'enum' => array( 'share', 'mark', 'unmark' ), 'default' => 'share' ),
				'puppies'  => array(
					'type' => 'array', 'required' => true, 'uniqueItems' => true,
					'items' => array( 'type' => 'integer', 'minimum' => 1 ),
				),
			) ),
		),
		'' => array(
			array( 'GET', 'hw_video_list', array() ),
			array( 'POST', 'hw_video_create', array(
				'title'      => $title,
				'autoNumber' => $auto_number,
					'provider'   => array( 'type' => 'string', 'enum' => array( 'simulated', 'mux-test', 'mux' ) ),
				'token'      => array( 'type' => 'string', 'required' => true, 'pattern' => '^[a-f0-9]{32}$' ),
			) ),
			array( 'PUT', 'hw_video_sort', array(
				'ids' => array(
					'type' => 'array', 'required' => true, 'uniqueItems' => true,
					'items' => array( 'type' => 'integer', 'minimum' => 1 ),
				),
			) ),
		),
		'/library' => array(
			array( 'GET', 'hw_video_library', array(
				'search' => array( 'type' => 'string', 'default' => '', 'maxLength' => 200 ),
				'page'   => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ),
			) ),
		),
		'/(?P<video_id>[1-9]\d*)' => array(
			array( 'PUT', 'hw_video_link', array() ),
			array( 'DELETE', 'hw_video_unlink', array() ),
			array( 'PATCH', 'hw_video_rename', array(
				'title'      => $title,
				'autoNumber' => $auto_number,
				'uses'       => array( 'type' => 'integer', 'required' => true, 'minimum' => 1 ),
			) ),
		),
	);
	if ( 'simulated' !== hw_video_provider() ) {
		$routes['/(?P<video_id>[1-9]\d*)/upload'] = array( array( 'POST', 'hw_video_upload', array() ) );
		$routes['/(?P<video_id>[1-9]\d*)/sync'] = array( array( 'POST', 'hw_video_sync', array() ) );
	}
	foreach ( $routes as $suffix => $actions ) {
		$endpoints = array();
		foreach ( $actions as list( $method, $callback, $args ) ) {
			$endpoints[] = array(
				'methods'             => $method,
				'callback'            => $callback,
				'args'                => $args,
				'permission_callback' => 'hw_video_authorize',
			);
		}
		register_rest_route( 'hw-video/v1', $base . $suffix, $endpoints );
	}
}

function hw_video_authorize( $request ) {
	$params = $request->get_url_params();
	$product_id = (int) $params['product_id'];
	if ( ! hw_video_can_edit( $product_id ) ) {
		return false;
	}
	if ( ! isset( $params['video_id'] ) ) {
		return true;
	}
	$id = (int) $params['video_id'];
	$video = get_post( $id );
	if ( ! $video || 'hw_video' !== $video->post_type || 'private' !== $video->post_status
		|| hw_video_provider() !== get_post_meta( $id, '_hw_video_provider', true ) ) {
		return new WP_Error( 'hw_video_missing', __( 'Video unavailable.', 'hw-video' ), array( 'status' => 404 ) );
	}
	if ( 'DELETE' === $request->get_method() ) {
		return true; // Only the link on this product can be removed.
	}
	if ( 'POST' === $request->get_method() ) {
		$uses = hw_video_uses( $id );
		if ( ! in_array( $product_id, $uses, true ) ) {
			return false;
		}
		if ( str_ends_with( untrailingslashit( $request->get_route() ), '/share' ) ) {
			return (int) $video->post_author === get_current_user_id() || current_user_can( 'edit_others_products' );
		}
		if ( str_ends_with( untrailingslashit( $request->get_route() ), '/upload' ) ) {
			return count( $uses ) === 1 && (int) $video->post_author === get_current_user_id();
		}
		return true;
	}
	if ( 'PUT' === $request->get_method() && 'ready' !== hw_video_state( $id ) ) {
		return false;
	}
	if ( 'PATCH' === $request->get_method() ) {
		if ( in_array( hw_video_state( $id ), array( 'expired', 'unavailable' ), true ) ) {
			return false;
		}
		$uses = hw_video_uses( $id );
		return in_array( $product_id, $uses, true ) && hw_video_can_rename( $uses );
	}
	return (int) $video->post_author === get_current_user_id() || current_user_can( 'edit_others_products' );
}

function hw_video_can_rename( $uses ) {
	foreach ( $uses as $post_id ) {
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return false;
		}
	}
	return true;
}

function hw_video_summary( $id ) {
	$uses = hw_video_uses( $id );
	$state = hw_video_state( $id );
	$auto = get_post_meta( $id, '_hw_video_auto_title', true );
	$cleanup = get_post_meta( $id, '_hw_video_cleanup', true );
	$automatic = isset( $auto['product'], $auto['number'] ) && array( $auto['product'] ) === $uses;
	return array(
		'cleanup'    => ! empty( $cleanup['policy'] ) && $cleanup['policy'] === hw_video_cleanup_policy()
			? wp_date( 'Y-m-d H:i', $cleanup['due'] ) : '',
		'autoNumber' => $automatic ? $auto['number'] : 0,
		'id'         => (int) $id,
		'title'      => get_post_field( 'post_title', $id, 'raw' ),
		'uses'       => count( $uses ),
		'products'   => count( array_filter( $uses, static function ( $post_id ) {
			return 'product' === get_post_type( $post_id );
		} ) ),
		'canRename'  => ! in_array( $state, array( 'expired', 'unavailable' ), true ) && hw_video_can_rename( $uses ),
		'state'      => $state,
		'playback'   => 'ready' === $state ? get_post_meta( $id, '_hw_video_playback', true ) : '',
	);
}

function hw_video_list( $request ) {
	$ids = hw_video_ids( $request->get_url_params()['product_id'] );
	return array_map( 'hw_video_summary', $ids );
}

function hw_video_library( $request ) {
	$args = array(
		'post_type'      => 'hw_video',
		'post_status'    => 'private',
		'meta_key'       => '_hw_video_provider',
		'meta_value'     => hw_video_provider(),
		'post__not_in'   => hw_video_ids( $request->get_url_params()['product_id'] ),
		's'              => sanitize_text_field( $request['search'] ),
		'posts_per_page' => 10,
		'paged'          => $request['page'],
		'orderby'        => 'ID',
		'order'          => 'DESC',
	);
	if ( 'simulated' !== hw_video_provider() ) {
		$args['meta_query'] = array( array( 'key' => '_hw_video_status', 'value' => 'ready' ) );
	}
	if ( 'mux-test' === hw_video_provider() ) {
		$args['meta_query'][] = array( 'key' => '_hw_video_expires', 'value' => time(), 'type' => 'NUMERIC', 'compare' => '>' );
	}
	if ( ! current_user_can( 'edit_others_products' ) ) {
		$args['author'] = get_current_user_id();
	}
	$query = new WP_Query( $args );
	return array(
		'videos' => array_map( 'hw_video_summary', wp_list_pluck( $query->posts, 'ID' ) ),
		'more'   => $request['page'] < $query->max_num_pages,
	);
}

function hw_video_title( $request ) {
	$title = sanitize_text_field( $request['title'] );
	if ( '' === $title ) {
		return new WP_Error( 'hw_video_title', __( 'Enter a video title.', 'hw-video' ), array( 'status' => 400 ) );
	}
	return $title;
}

function hw_video_create( $request ) {
	// Older editor tabs do not send a provider. Never let them opt into billable uploads.
	$provider = hw_video_provider();
	if ( ( isset( $request['provider'] ) || 'mux' === $provider ) && $request['provider'] !== $provider ) {
		return new WP_Error( 'hw_video_mode_changed', __( 'The upload mode changed. Save your product and reopen the editor before uploading.', 'hw-video' ), array( 'status' => 409 ) );
	}
	$title = hw_video_title( $request );
	if ( is_wp_error( $title ) ) {
		return $title;
	}

	// A retry after a lost response should reconnect the same upload.
	$product_id = (int) $request->get_url_params()['product_id'];
	$slug = $provider . '-' . get_current_user_id() . '-' . $product_id . '-' . $request['token'];
	$existing = get_page_by_path( $slug, OBJECT, array( 'hw_video' ) );
	$id = $existing ? $existing->ID : wp_insert_post(
		wp_slash( array(
			'post_type'   => 'hw_video',
			'post_status' => 'private',
			'post_name'   => $slug,
			'post_title'  => $title,
			'meta_input'  => array( '_hw_video_provider' => $provider ),
		) ),
		true
	);
	if ( is_wp_error( $id ) ) {
		return $id;
	}
	if ( ! $existing && $request['autoNumber'] ) {
		update_post_meta( $id, '_hw_video_auto_title', array(
			'product' => $product_id,
			'number'  => $request['autoNumber'],
		) );
	}
	$result = hw_video_attach( $product_id, $id );
	return is_wp_error( $result ) ? $result : hw_video_summary( $id );
}

function hw_video_link( $request ) {
	$params = $request->get_url_params();
	$result = hw_video_attach( $params['product_id'], $params['video_id'] );
	return is_wp_error( $result ) ? $result : hw_video_summary( $params['video_id'] );
}

function hw_video_unlink( $request ) {
	$params = $request->get_url_params();
	return hw_video_detach( $params['product_id'], $params['video_id'] );
}

function hw_video_rename( $request ) {
	$title = hw_video_title( $request );
	if ( is_wp_error( $title ) ) {
		return $title;
	}
	$id = (int) $request->get_url_params()['video_id'];
	$current = hw_video_summary( $id );
	// Another editor may have shared or manually named the clip since this tab loaded.
	if ( $request['autoNumber'] && $request['autoNumber'] !== $current['autoNumber'] ) {
		return new WP_Error(
			'hw_video_auto_disabled',
			__( 'The existing video title was kept.', 'hw-video' ),
			array( 'status' => 409, 'video' => $current )
		);
	}
	if ( $current['uses'] !== $request['uses'] ) {
		return new WP_Error(
			'hw_video_usage_changed',
			__( 'Sharing changed. Review the new usage count before retrying.', 'hw-video' ),
			array( 'status' => 409, 'video' => $current )
		);
	}
	$result = hw_video_update_title( $id, $title, $title );
	if ( ! is_wp_error( $result ) && ! $request['autoNumber'] ) {
		delete_post_meta( $id, '_hw_video_auto_title' );
		delete_post_meta( $id, '_hw_video_litter_title' );
	}
	return is_wp_error( $result ) ? $result : hw_video_summary( $id );
}

function hw_video_update_title( $id, $title, $mux_title ) {
	if ( 'simulated' !== hw_video_provider() && 'ready' === hw_video_state( $id ) ) {
		$synced = hw_video_mux_title( $id, $mux_title );
		if ( is_wp_error( $synced ) ) {
			return $synced;
		}
	}
	return wp_update_post( wp_slash( array( 'ID' => $id, 'post_title' => $title ) ), true );
}

function hw_video_sort( $request ) {
	return hw_video_reorder( $request->get_url_params()['product_id'], $request['ids'] );
}

function hw_video_sync( $request ) {
	$id = (int) $request->get_url_params()['video_id'];
	$result = hw_video_mux_check( $id );
	return is_wp_error( $result ) ? $result : hw_video_summary( $id );
}

function hw_video_upload( $request ) {
	$id = (int) $request->get_url_params()['video_id'];
	if ( 'expired' === hw_video_state( $id ) ) {
		return new WP_Error( 'hw_video_expired', __( 'This test video has expired.', 'hw-video' ), array( 'status' => 410 ) );
	}
	// A lost response could mean the previous transfer actually finished.
	$state = hw_video_mux_check( $id );
	if ( is_wp_error( $state ) ) {
		return $state;
	}
	if ( 'unavailable' === $state ) {
		return new WP_Error( 'hw_video_unavailable', __( 'This video is unavailable on Mux. Add a new video instead.', 'hw-video' ), array( 'status' => 409 ) );
	}
	if ( in_array( $state, array( 'ready', 'processing' ), true ) ) {
		return array( 'video' => hw_video_summary( $id ) );
	}
	return hw_video_mux_start( $id );
}
