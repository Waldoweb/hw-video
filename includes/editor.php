<?php
defined( 'ABSPATH' ) || exit;

function hw_video_add_panel( $post ) {
	if ( hw_video_can_edit( $post->ID ) ) {
		add_filter( 'get_user_option_meta-box-order_product', 'hw_video_panel_position' );
		add_meta_box( 'hw-video', __( 'Videos', 'hw-video' ), 'hw_video_panel', 'product', 'side', 'low' );
	}
}

// WooCommerce stores its own default order. Respect any later drag by the editor.
function hw_video_panel_position( $order ) {
	if ( ! is_array( $order ) ) {
		return $order;
	}
	foreach ( $order as $boxes ) {
		if ( in_array( 'hw-video', explode( ',', $boxes ), true ) ) {
			return $order;
		}
	}
	foreach ( $order as $area => $boxes ) {
		$ids = explode( ',', $boxes );
		$index = array_search( 'woocommerce-product-images', $ids, true );
		if ( false !== $index ) {
			array_splice( $ids, $index + 1, 0, array( 'hw-video' ) );
			$order[ $area ] = implode( ',', $ids );
			break;
		}
	}
	return $order;
}

function hw_video_panel( $post ) {
	$url = plugin_dir_url( HW_VIDEO_FILE ) . 'assets/';
	wp_enqueue_style( 'hw-video', $url . 'editor.css', array( 'dashicons' ), HW_VIDEO_VERSION );
	$provider = hw_video_provider();
	$settings = hw_video_settings();
	wp_enqueue_script( 'hw-video-litter', $url . 'litter.js', array( 'jquery', 'wp-i18n' ), HW_VIDEO_VERSION, true );
	wp_set_script_translations( 'hw-video-litter', 'hw-video' );
	$dependencies = array( 'wp-api-fetch', 'wp-i18n', 'hw-video-litter' );
	if ( 'simulated' !== $provider ) {
		wp_enqueue_script( 'hw-video-upchunk', plugin_dir_url( HW_VIDEO_FILE ) . 'vendor/upchunk/upchunk.js', array(), '3.5.0', true );
		wp_enqueue_script( 'hw-video-mux', $url . 'mux.js', array( 'hw-video-upchunk', 'wp-i18n' ), HW_VIDEO_VERSION, true );
		wp_set_script_translations( 'hw-video-mux', 'hw-video' );
		$dependencies[] = 'hw-video-mux';
	}
	wp_enqueue_script( 'hw-video', $url . 'editor.js', $dependencies, HW_VIDEO_VERSION, true );
	wp_set_script_translations( 'hw-video', 'hw-video' );
	?>
	<div class="hwv" data-mother="<?php echo esc_attr( $settings[ 'mother' ] ); ?>" data-birthday="<?php echo esc_attr( $settings[ 'birthday' ] ); ?>"
		data-provider="<?php echo esc_attr( $provider ); ?>" data-product="<?php echo esc_attr( $post->ID ); ?>">
		<?php if ( 'simulated' === $provider ) : ?>
		<p class="hwv-note"><?php esc_html_e( 'Upload simulation. Titles and links save automatically. Files stay on this device.', 'hw-video' ); ?></p>
		<?php elseif ( 'mux-test' === $provider ) : ?>
		<p class="hwv-note"><?php esc_html_e( 'Mux test mode. Public, watermarked clips last up to 10 seconds and expire after 24 hours.', 'hw-video' ); ?></p>
		<?php else : ?>
		<p class="hwv-note"><?php esc_html_e( 'Uploads go directly to Mux. Anyone with the playback link can watch.', 'hw-video' ); ?></p>
		<?php endif; ?>
		<input type="file" accept="video/*" multiple hidden>
		<button class="hwv-drop" type="button">
			<span class="dashicons dashicons-upload" aria-hidden="true"></span>
			<strong><?php esc_html_e( 'Choose videos', 'hw-video' ); ?></strong>
			<?php esc_html_e( 'or drop files here', 'hw-video' ); ?>
		</button>
		<button type="button" class="button-link hwv-toggle" aria-expanded="false" aria-controls="hwv-library"><?php esc_html_e( 'Use existing video', 'hw-video' ); ?></button>
		<div id="hwv-library" hidden>
			<input type="search" class="widefat" maxlength="200" aria-label="<?php esc_attr_e( 'Search videos', 'hw-video' ); ?>" placeholder="<?php esc_attr_e( 'Search by title', 'hw-video' ); ?>">
			<div class="hwv-results" aria-live="polite"></div>
		</div>
		<div class="hwv-results hwv-suggestions" aria-live="polite"></div>
		<div class="hwv-status" role="status"></div>
		<ol class="hwv-list"></ol>
	</div>
	<?php
}
