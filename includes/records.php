<?php
defined( 'ABSPATH' ) || exit;

function hw_video_register_records() {
	register_post_type(
		'hw_video',
		array(
			'label'           => __( 'Videos', 'hw-video' ),
			'public'          => false,
			'rewrite'         => false,
			'query_var'       => false,
			'supports'        => array( 'title', 'author' ),
			'capability_type' => 'hw_video',
			'map_meta_cap'    => false,
			'delete_with_user' => false,
		)
	);
}

// One row per use. Both directions are indexed, including uses on non-product posts.
function hw_video_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta(
		"CREATE TABLE {$wpdb->prefix}hw_video_links (
			post_id bigint(20) unsigned NOT NULL,
			video_id bigint(20) unsigned NOT NULL,
			position int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (post_id,video_id),
			KEY video_id (video_id)
		) {$wpdb->get_charset_collate()};"
	);
}

function hw_video_ids( $post_id ) {
	global $wpdb;
	return array_map(
		'intval',
		$wpdb->get_col( $wpdb->prepare(
			"SELECT links.video_id FROM {$wpdb->prefix}hw_video_links AS links
			 INNER JOIN {$wpdb->postmeta} AS provider ON provider.post_id = links.video_id
			 WHERE links.post_id = %d AND provider.meta_key = '_hw_video_provider' AND provider.meta_value = %s
			 ORDER BY links.position, links.video_id",
			$post_id, hw_video_provider()
		) )
	);
}

function hw_video_uses( $video_id ) {
	global $wpdb;
	return array_map(
		'intval',
		$wpdb->get_col( $wpdb->prepare(
			"SELECT post_id FROM {$wpdb->prefix}hw_video_links WHERE video_id = %d",
			$video_id
		) )
	);
}

function hw_video_write_error() {
	return new WP_Error( 'hw_video_write', __( 'Could not save the video changes.', 'hw-video' ), array( 'status' => 500 ) );
}

// Reattaching a video must not change its position.
function hw_video_attach( $post_id, $video_id ) {
	global $wpdb;
	$table = $wpdb->prefix . 'hw_video_links';
	$result = $wpdb->query( $wpdb->prepare(
		"INSERT INTO $table (post_id, video_id, position)
		 SELECT %d, %d, COALESCE(MAX(position), 0) + 1 FROM $table WHERE post_id = %d
		 ON DUPLICATE KEY UPDATE video_id = %d",
		$post_id, $video_id, $post_id, $video_id
	) );
	// A reused clip keeps its own title even when later detached from all but one product.
	if ( $result && count( hw_video_uses( $video_id ) ) > 1 ) {
		delete_post_meta( $video_id, '_hw_video_auto_title' );
	}
	return false === $result ? hw_video_write_error() : true;
}

function hw_video_detach( $post_id, $video_id ) {
	global $wpdb;
	$result = $wpdb->delete( $wpdb->prefix . 'hw_video_links', array( 'post_id' => $post_id, 'video_id' => $video_id ) );
	if ( $result ) {
		delete_post_meta( $video_id, '_hw_video_auto_title' );
	}
	return false === $result ? hw_video_write_error() : true;
}

function hw_video_reorder( $post_id, array $ids ) {
	global $wpdb;
	$current = hw_video_ids( $post_id );
	if ( count( $ids ) !== count( $current ) || array_diff( $current, $ids ) ) {
		return new WP_Error( 'hw_video_conflict', __( 'The video list changed. Refresh the list and try again.', 'hw-video' ), array( 'status' => 409 ) );
	}
	if ( $ids === $current ) {
		return true;
	}

	// Change positions in one statement. Never insert or delete links during a move.
	$order = implode( ',', array_map( 'intval', $ids ) );
	$result = $wpdb->query( $wpdb->prepare(
		"UPDATE {$wpdb->prefix}hw_video_links SET position = FIELD(video_id, $order)
		 WHERE post_id = %d AND video_id IN ($order)",
		$post_id
	) );
	return false === $result ? hw_video_write_error() : true;
}

// deleted_post only runs on permanent deletion. Keep library records, even at zero uses.
function hw_video_forget_links( $post_id, $post ) {
	global $wpdb;
	$table = $wpdb->prefix . 'hw_video_links';
	$wpdb->delete( $table, array( 'post_id' => $post_id ) );
	if ( 'hw_video' === $post->post_type ) {
		wp_clear_scheduled_hook( 'hw_video_mux_check', array( (int) $post_id ) );
		$wpdb->delete( $table, array( 'video_id' => $post_id ) );
	}
}

function hw_video_state( $id ) {
	if ( 'simulated' === hw_video_provider() ) {
		return 'ready';
	}
	$state = get_post_meta( $id, '_hw_video_status', true ) ?: 'pending';
	if ( 'mux-test' === hw_video_provider() && 'ready' === $state
		&& time() >= (int) get_post_meta( $id, '_hw_video_expires', true ) ) {
		return 'expired';
	}
	return $state;
}
