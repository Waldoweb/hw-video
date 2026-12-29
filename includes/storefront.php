<?php
defined( 'ABSPATH' ) || exit;

// The public view reads local playback data only. No management API calls on page views.
function hw_video_playable_clips( $product_id ) {
	if ( ! in_array( hw_video_provider(), array( 'mux', 'mux-test' ), true ) ) {
		return array();
	}
	$product = $product_id ? get_post( $product_id ) : null;
	if ( ! $product || 'product' !== $product->post_type || post_password_required( $product )
		|| ( ! is_post_publicly_viewable( $product ) && ! current_user_can( 'read_post', $product_id ) ) ) {
		return array();
	}

	$ids = hw_video_ids( $product_id );
	if ( $ids ) {
		_prime_post_caches( $ids, false, true );
	}
	$clips = array();
	foreach ( $ids as $id ) {
		$video = get_post( $id );
		if ( ! $video || 'hw_video' !== $video->post_type || 'private' !== $video->post_status || 'ready' !== hw_video_state( $id ) ) {
			continue;
		}
		$playback = get_post_meta( $id, '_hw_video_playback', true );
		if ( ! $playback ) {
			continue;
		}
		$clips[] = array(
			'title' => $video->post_title,
			'url'   => 'https://player.mux.com/' . rawurlencode( $playback ),
			'image' => 'https://image.mux.com/' . rawurlencode( $playback ) . '/thumbnail.jpg?width=400',
		);
	}
	return $clips;
}

function hw_video_shortcode( $atts ) {
	$atts = shortcode_atts( array( 'product_id' => '' ), $atts, 'hw_video' );
	$id = 'product' === get_post_type() ? get_the_ID() : 0;
	if ( is_singular( 'product' ) ) {
		// WooCommerce also formats related product descriptions for its client-side store.
		if ( $id && $id !== get_queried_object_id() ) {
			return '';
		}
		$id = get_queried_object_id();
	}
	if ( '' !== $atts['product_id'] ) {
		$id = absint( $atts['product_id'] );
	}
	return hw_video_render_player( $id );
}

function hw_video_product_player() {
	if ( ! is_singular( 'product' ) ) {
		return;
	}
	$id = get_queried_object_id();
	if ( has_shortcode( get_post_field( 'post_content', $id ), 'hw_video' )
		|| has_shortcode( get_post_field( 'post_excerpt', $id ), 'hw_video' )
		|| ! apply_filters( 'hw_video_auto_display', true, $id ) ) {
		return;
	}
	echo hw_video_render_player( $id, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in template.
}

function hw_video_render_player( $product_id, $automatic = false ) {
	// A builder can also invoke the WooCommerce hook. Respect the first placement.
	static $placements = array();
	if ( isset( $placements[ $product_id ] ) && ( $automatic || $placements[ $product_id ] ) ) {
		return '';
	}
	$clips = hw_video_playable_clips( $product_id );
	if ( ! $clips ) {
		return '';
	}
	$placements[ $product_id ] = $automatic;
	$assets = plugin_dir_url( HW_VIDEO_FILE ) . 'assets/';
	wp_enqueue_style( 'hw-video-player', $assets . 'player.css', array(), HW_VIDEO_VERSION );
	if ( count( $clips ) > 1 ) {
		wp_enqueue_script( 'hw-video-player', $assets . 'player.js', array(), HW_VIDEO_VERSION, true );
	}

	$frame = wp_unique_id( 'hw-video-player-' );
	ob_start();
	?>
	<figure class="hw-video-gallery" aria-label="<?php esc_attr_e( 'Product videos', 'hw-video' ); ?>">
		<iframe class="hw-video-screen" id="<?php echo esc_attr( $frame ); ?>" name="<?php echo esc_attr( $frame ); ?>"
			src="<?php echo esc_url( $clips[0]['url'] ); ?>" title="<?php echo esc_attr( $clips[0]['title'] ); ?>"
			loading="lazy" allow="fullscreen; picture-in-picture" allowfullscreen></iframe>
		<?php if ( count( $clips ) > 1 ) : ?>
			<div class="hw-video-choices" role="group" aria-label="<?php esc_attr_e( 'Choose a video', 'hw-video' ); ?>">
				<?php foreach ( $clips as $index => $clip ) : ?>
					<a class="hw-video-choice" href="<?php echo esc_url( $clip['url'] ); ?>"
						target="<?php echo esc_attr( $frame ); ?>" aria-controls="<?php echo esc_attr( $frame ); ?>"
						aria-current="<?php echo 0 === $index ? 'true' : 'false'; ?>">
						<span class="hw-video-still"><img src="<?php echo esc_url( $clip['image'] ); ?>" alt="" loading="lazy"></span>
						<span class="hw-video-label"><?php echo esc_html( $clip['title'] ); ?></span>
					</a>
				<?php endforeach; ?>
			</div>
		<?php else : ?>
			<figcaption><?php echo esc_html( $clips[0]['title'] ); ?></figcaption>
		<?php endif; ?>
	</figure>
	<?php
	return ob_get_clean();
}
