<?php
defined( 'ABSPATH' ) || exit;

function hw_video_settings() {
	return wp_parse_args( get_option( 'hw_video_settings', array() ), array(
		'mother'   => 'mother',
		'birthday' => 'birthday',
		'site'     => '',
		'policy'   => '',
	) );
}

// A staging copy must never inherit permission to delete production assets.
function hw_video_cleanup_policy() {
	$settings = hw_video_settings();
	return 'mux' === hw_video_provider() && $settings['site'] === home_url() ? $settings['policy'] : '';
}

function hw_video_settings_route() {
	register_rest_route( 'hw-video/v1', '/settings', array(
		'methods'             => 'POST',
		'permission_callback' => static function () {
			return current_user_can( 'manage_options' );
		},
		'callback'            => 'hw_video_save_settings',
		'args'                => array(
			'mother'   => array( 'type' => 'string', 'required' => true, 'pattern' => '^[a-zA-Z0-9][a-zA-Z0-9_-]{0,190}$' ),
			'birthday' => array( 'type' => 'string', 'required' => true, 'pattern' => '^[a-zA-Z0-9][a-zA-Z0-9_-]{0,190}$' ),
			'cleanup'  => array( 'type' => 'boolean', 'required' => true ),
		),
	) );
}

function hw_video_save_settings( $request ) {
	if ( $request['mother'] === $request['birthday'] ) {
		return new WP_Error( 'hw_video_fields', __( 'Choose two different field names.', 'hw-video' ), array( 'status' => 400 ) );
	}
	if ( $request['cleanup'] && 'mux' !== hw_video_provider() ) {
		return new WP_Error( 'hw_video_mode', __( 'Automatic cleanup requires permanent Mux uploads.', 'hw-video' ), array( 'status' => 400 ) );
	}
	$settings = array(
		'mother'   => $request['mother'],
		'birthday' => $request['birthday'],
		'site'     => home_url(),
		'policy'   => $request['cleanup'] ? ( hw_video_cleanup_policy() ?: wp_generate_uuid4() ) : '',
	);
	update_option( 'hw_video_settings', $settings );
	return $settings === hw_video_settings() ? true : hw_video_write_error();
}

function hw_video_settings_menu() {
	add_submenu_page( 'woocommerce', 'HW Video', 'HW Video', 'manage_options', 'hw-video', 'hw_video_settings_page' );
}

function hw_video_settings_page() {
	$settings = hw_video_settings();
	wp_enqueue_script( 'hw-video-settings', plugin_dir_url( HW_VIDEO_FILE ) . 'assets/settings.js', array( 'wp-api-fetch', 'wp-i18n' ), HW_VIDEO_VERSION, true );
	wp_set_script_translations( 'hw-video-settings', 'hw-video' );
	?>
	<div class="wrap">
		<h1>HW Video</h1>
		<form id="hw-video-settings">
			<h2><?php esc_html_e( 'Litter matching', 'hw-video' ); ?></h2>
			<p><?php esc_html_e( 'Enter the ACF field names or product meta keys. Both values must match before you can share a litter video.', 'hw-video' ); ?></p>
			<table class="form-table" role="presentation">
				<?php foreach ( array( 'mother' => __( 'Mother', 'hw-video' ), 'birthday' => __( 'Birthday', 'hw-video' ) ) as $key => $label ) : ?>
					<tr>
						<th><label for="hw-video-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
						<td><input class="regular-text" required id="hw-video-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $settings[ $key ] ); ?>"></td>
					</tr>
				<?php endforeach; ?>
			</table>
			<h2><?php esc_html_e( 'Automatic cleanup', 'hw-video' ); ?></h2>
			<label><input type="checkbox" name="cleanup" <?php checked( (bool) hw_video_cleanup_policy() ); ?> <?php disabled( 'mux' !== hw_video_provider() ); ?>>
				<?php esc_html_e( 'Delete unused Mux videos 24 hours after permanently deleting the last linked post.', 'hw-video' ); ?>
			</label>
			<p class="description"><?php esc_html_e( 'This permanently deletes the remote asset and its library record. Enable only for videos used exclusively through HW Video on this site. Trash and manual removal never trigger cleanup.', 'hw-video' ); ?></p>
			<?php if ( 'mux' !== hw_video_provider() ) : ?>
				<p><?php esc_html_e( 'Cleanup is available only in permanent Mux mode. Test videos expire automatically.', 'hw-video' ); ?></p>
			<?php endif; ?>
			<?php submit_button(); ?>
			<p role="status"></p>
		</form>
	</div>
	<?php
}
