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

// A parent title can include her own breed, which may differ from the puppies' breed.
function hw_video_litter_mother_name( $value ) {
	$name = hw_video_mother( $value );
	if ( ctype_digit( $name ) ) {
		$parent = get_post( (int) $name );
		// Never expose arbitrary post titles through a submitted relationship ID.
		if ( ! $parent || ! in_array( $parent->post_type, array( 'mother', 'mothers' ), true )
			|| 'publish' !== $parent->post_status || $parent->post_password ) {
			return '';
		}
		$name = $parent->post_title;
	}
	return trim( preg_replace( '/\s+the\s+.+$/iu', '', $name ) );
}

function hw_video_litter_breed( $product_id, $fields ) {
	// Prefer the current editor selection, including an unsaved change.
	$ids = $fields['categories'] ?? wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'ids' ) );
	if ( is_wp_error( $ids ) ) {
		return '';
	}
	if ( ! $ids ) {
		$ids = array( (int) get_option( 'default_product_cat' ) );
	}
	// Use the most specific category, and don't guess between unrelated choices.
	$leaves = $ids;
	foreach ( $ids as $id ) {
		$leaves = array_diff( $leaves, get_ancestors( $id, 'product_cat', 'taxonomy' ) );
	}
	$term = 1 === count( $leaves ) ? get_term( reset( $leaves ), 'product_cat' ) : null;
	return $term && ! is_wp_error( $term ) && 'uncategorized' !== $term->slug ? $term->name : '';
}

function hw_video_name_litter_clip( $id, $product_id, $litter, $fields ) {
	$auto = get_post_meta( $id, '_hw_video_auto_title', true );
	if ( empty( $auto['number'] ) || ! hw_video_can_rename( hw_video_uses( $id ) ) ) {
		return true; // Custom and reused titles stay exactly as entered.
	}
	$settings = hw_video_settings();
	$mother = hw_video_litter_mother_name( $fields['mother'] ?? get_post_meta( $product_id, $settings['mother'], true ) );
	$breed = hw_video_litter_breed( $product_id, $fields );
	$format = $settings['litter_title'];
	if ( '' === $mother ) {
		$format = str_replace( array( '{mother}’s', "{mother}'s" ), '', $format );
	}
	$base = strtr( $format, array( '{mother}' => $mother, '{breed}' => $breed, '{birthday}' => $litter['birthday'] ) );
	$base = sanitize_text_field( html_entity_decode( $base, ENT_QUOTES, 'UTF-8' ) );
	$base = wp_html_excerpt( $base ?: __( 'Litter', 'hw-video' ), 175 );

	// Number litter clips separately from the individual clips on each product.
	$others = get_posts( array(
		'post_type' => 'hw_video', 'post_status' => 'private', 'posts_per_page' => -1,
		'meta_query' => array(
			array( 'key' => '_hw_video_litter', 'value' => $litter['key'] ),
			array( 'key' => '_hw_video_provider', 'value' => hw_video_provider() ),
		),
	) );
	$number = 1;
	foreach ( $others as $other ) {
		$previous = get_post_meta( $other->ID, '_hw_video_litter_title', true );
		if ( $litter['key'] === ( $previous['key'] ?? '' ) ) {
			$number = max( $number, $previous['number'] + 1 );
		}
	}
	$title = $base . ( $number > 1 ? " ($number)" : '' );
	$mux_title = false === strpos( $title, $litter['birthday'] ) ? $title . ' – ' . $litter['birthday'] : $title;
	$original = get_post_field( 'post_title', $id, 'raw' );
	$result = hw_video_update_title( $id, $title, $mux_title );
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	update_post_meta( $id, '_hw_video_litter_title', wp_slash( array(
		'key' => $litter['key'], 'number' => $number, 'original' => $original, 'auto' => $auto,
	) ) );
	delete_post_meta( $id, '_hw_video_auto_title' );
	return true;
}

function hw_video_restore_clip_title( $id, $key ) {
	$saved = get_post_meta( $id, '_hw_video_litter_title', true );
	if ( ( $saved['key'] ?? '' ) !== $key || count( get_post_meta( $id, '_hw_video_litter' ) ) > 1 ) {
		return true;
	}
	$uses = hw_video_uses( $id );
	if ( ! hw_video_can_rename( $uses ) ) {
		return new WP_Error( 'hw_video_litter_title', __( 'You need permission to edit every linked product to restore the original title.', 'hw-video' ), array( 'status' => 403 ) );
	}
	$result = hw_video_update_title( $id, $saved['original'], $saved['original'] );
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	// Only the original product can resume automatic naming when it is the sole use.
	// Keep the source for another checkbox toggle even if the clip is still shared.
	update_post_meta( $id, '_hw_video_auto_title', $saved['auto'] );
	delete_post_meta( $id, '_hw_video_litter_title' );
	return true;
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
		$result = hw_video_restore_clip_title( $id, $litter['key'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		delete_post_meta( $id, '_hw_video_litter', $litter['key'] );
		return hw_video_summary( $id );
	}
	if ( ! $targets && 'share' === $request['action'] ) {
		return new WP_Error( 'hw_video_no_selection', __( 'Select at least one puppy.', 'hw-video' ), array( 'status' => 400 ) );
	}
	// Name the clip before adding links, while the original automatic title is known.
	if ( ! in_array( $litter['key'], get_post_meta( $id, '_hw_video_litter' ), true ) ) {
		$result = hw_video_name_litter_clip( $id, (int) $request->get_url_params()['product_id'], $litter, $request['fields'] ?? array() );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		add_post_meta( $id, '_hw_video_litter', $litter['key'] );
	}
	foreach ( $targets as $target ) {
		$result = hw_video_attach( $target, $id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
	}
	delete_post_meta( $id, '_hw_video_auto_title' );
	return hw_video_summary( $id );
}
