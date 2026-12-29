<?php
defined( 'ABSPATH' ) || exit;

function hw_video_can_edit( $product_id ) {
	return $product_id > 0 && 'product' === get_post_type( $product_id )
		&& current_user_can( 'edit_post', $product_id ) && current_user_can( 'upload_files' );
}

function hw_video_register_routes() {
	$base = '/products/(?P<product_id>[1-9]\d*)/videos';
	$title = array( 'type' => 'string', 'required' => true, 'maxLength' => 200 );
	$routes = array(
		'' => array(
			array( 'GET', 'hw_video_list', array() ),
			array( 'POST', 'hw_video_create', array(
				'title' => $title,
				'token' => array( 'type' => 'string', 'required' => true, 'pattern' => '^[a-f0-9]{32}$' ),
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
				'title' => $title,
				'uses'  => array( 'type' => 'integer', 'required' => true, 'minimum' => 1 ),
			) ),
		),
	);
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
		|| 'simulated' !== get_post_meta( $id, '_hw_video_provider', true ) ) {
		return new WP_Error( 'hw_video_missing', __( 'Video unavailable.', 'hw-video' ), array( 'status' => 404 ) );
	}
	if ( 'DELETE' === $request->get_method() ) {
		return true; // Only the link on this product can be removed.
	}
	if ( 'PATCH' === $request->get_method() ) {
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
	return array(
		'id'        => (int) $id,
		'title'     => get_post_field( 'post_title', $id, 'raw' ),
		'uses'      => count( $uses ),
		'canRename' => hw_video_can_rename( $uses ),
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
		'meta_value'     => 'simulated',
		'post__not_in'   => hw_video_ids( $request->get_url_params()['product_id'] ),
		's'              => sanitize_text_field( $request['search'] ),
		'posts_per_page' => 10,
		'paged'          => $request['page'],
		'orderby'        => 'ID',
		'order'          => 'DESC',
	);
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
	$title = hw_video_title( $request );
	if ( is_wp_error( $title ) ) {
		return $title;
	}

	// A retry after a lost response should reconnect the same simulated upload.
	$product_id = (int) $request->get_url_params()['product_id'];
	$slug = 'sim-' . get_current_user_id() . '-' . $product_id . '-' . $request['token'];
	$existing = get_page_by_path( $slug, OBJECT, array( 'hw_video' ) );
	$id = $existing ? $existing->ID : wp_insert_post(
		wp_slash( array(
			'post_type'   => 'hw_video',
			'post_status' => 'private',
			'post_name'   => $slug,
			'post_title'  => $title,
			'meta_input'  => array( '_hw_video_provider' => 'simulated' ),
		) ),
		true
	);
	if ( is_wp_error( $id ) ) {
		return $id;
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
	if ( $current['uses'] !== $request['uses'] ) {
		return new WP_Error(
			'hw_video_usage_changed',
			__( 'Sharing changed. Review the new usage count before retrying.', 'hw-video' ),
			array( 'status' => 409, 'video' => $current )
		);
	}
	$result = wp_update_post( wp_slash( array( 'ID' => $id, 'post_title' => $title ) ), true );
	return is_wp_error( $result ) ? $result : hw_video_summary( $id );
}

function hw_video_sort( $request ) {
	return hw_video_reorder( $request->get_url_params()['product_id'], $request['ids'] );
}
