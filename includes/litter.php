<?php
defined( 'ABSPATH' ) || exit;

// ACF stores a post object as its ID and a relationship as a list of IDs.
function hw_video_mother( $value ) {
	if ( is_array( $value ) && 1 === count( $value ) ) {
		$value = reset( $value );
	}
	if ( ! is_string( $value ) && ! is_int( $value ) ) {
		return '';
	}
	$value = trim( sanitize_text_field( (string) $value ) );
	return ctype_digit( $value ) ? (string) (int) $value : $value;
}

function hw_video_birthday( $value ) {
	if ( ! is_scalar( $value ) || ! preg_match( '/^(\d{4})(-?)(\d{2})\2(\d{2})$/D', trim( (string) $value ), $parts )
		|| ! checkdate( $parts[3], $parts[4], $parts[1] ) ) {
		return '';
	}
	return $parts[1] . '-' . $parts[3] . '-' . $parts[4];
}

function hw_video_litter_identity( $product_id, $fields, $input = array() ) {
	$mother = hw_video_mother( $input['mother'] ?? get_post_meta( $product_id, $fields['mother'], true ) );
	$birthday = hw_video_birthday( $input['birthday'] ?? get_post_meta( $product_id, $fields['birthday'], true ) );
	if ( ! $mother || ! $birthday ) {
		return null;
	}
	return array( 'key' => hash( 'sha256', $birthday . '|' . $mother ), 'birthday' => $birthday );
}

function hw_video_litter_context( $request ) {
	$product_id = (int) $request->get_url_params()['product_id'];
	$fields = hw_video_settings();
	// An auto-draft can supply the two current form values. Targets always use saved data.
	$litter = hw_video_litter_identity( $product_id, $fields, $request['fields'] ?? array() );
	if ( ! $litter || 'trash' === get_post_status( $product_id ) ) {
		return null;
	}
	$matches = get_posts( array(
		'post_type'      => 'product',
		'post_status'    => array( 'publish', 'private', 'future', 'draft', 'pending' ),
		'post__not_in'   => array( $product_id ),
		'posts_per_page' => -1,
		'orderby'        => 'title',
		'order'          => 'ASC',
		'meta_key'       => $fields['birthday'],
		'meta_value'     => array( $litter['birthday'], str_replace( '-', '', $litter['birthday'] ) ),
		'meta_compare'   => 'IN',
	) );
	$identity = $litter;
	$litter['puppies'] = array();
	foreach ( $matches as $post ) {
		if ( hw_video_can_edit( $post->ID ) && hw_video_litter_identity( $post->ID, $fields ) === $identity ) {
			$litter['puppies'][] = array(
				'id'     => $post->ID,
				'title'  => $post->post_title,
				'videos' => hw_video_ids( $post->ID ),
			);
		}
	}
	return $litter;
}

function hw_video_litter( $request ) {
	$litter = hw_video_litter_context( $request );
	if ( ! $litter ) {
		return array();
	}
	$product_id = (int) $request->get_url_params()['product_id'];
	$args = array(
		'post_type'      => 'hw_video',
		'post_status'    => 'private',
		'posts_per_page' => -1,
		'meta_query'     => array(
			array( 'key' => '_hw_video_litter', 'value' => $litter['key'] ),
			array( 'key' => '_hw_video_provider', 'value' => hw_video_provider() ),
		),
	);
	if ( ! current_user_can( 'edit_others_products' ) ) {
		$args['author'] = get_current_user_id();
	}
	$litter['suggestions'] = array();
	$litter['attached'] = array();
	$ids = hw_video_ids( $product_id );
	foreach ( get_posts( $args ) as $video ) {
		if ( in_array( $video->ID, $ids, true ) ) {
			$litter['attached'][] = $video->ID;
		} elseif ( 'ready' === hw_video_state( $video->ID ) ) {
			$litter['suggestions'][] = hw_video_summary( $video->ID );
		}
	}
	return $litter;
}

function hw_video_share( $request ) {
	$id = (int) $request->get_url_params()['video_id'];
	$litter = hw_video_litter_context( $request );
	$targets = $request['puppies'];
	if ( ! $litter || $request['key'] !== $litter['key'] || 'ready' !== hw_video_state( $id )
		|| array_diff( $targets, wp_list_pluck( $litter['puppies'], 'id' ) ) ) {
		return new WP_Error( 'hw_video_litter_changed', __( 'Check the litter details and select the puppies again.', 'hw-video' ), array( 'status' => 409 ) );
	}
	if ( 'share' !== $request['action'] && $targets ) {
		return new WP_Error( 'hw_video_selection', __( 'Choose Share to add puppies.', 'hw-video' ), array( 'status' => 400 ) );
	}
	if ( 'unmark' === $request['action'] ) {
		delete_post_meta( $id, '_hw_video_litter', $litter['key'] );
		return hw_video_summary( $id );
	}
	if ( ! $targets && 'share' === $request['action'] ) {
		return new WP_Error( 'hw_video_no_selection', __( 'Select at least one puppy.', 'hw-video' ), array( 'status' => 400 ) );
	}
	foreach ( $targets as $target ) {
		$result = hw_video_attach( $target, $id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
	}
	// Only explicit litter videos are suggested, never every individual puppy clip.
	if ( ! in_array( $litter['key'], get_post_meta( $id, '_hw_video_litter' ), true ) ) {
		add_post_meta( $id, '_hw_video_litter', $litter['key'] );
	}
	delete_post_meta( $id, '_hw_video_auto_title' );
	return hw_video_summary( $id );
}
