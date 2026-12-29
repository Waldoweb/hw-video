<?php
defined( 'ABSPATH' ) || exit;

function hw_video_settings() {
	return wp_parse_args( get_option( 'hw_video_settings', array() ), array(
		'mother'       => 'mother',
		'birthday'     => 'birthday',
		'litter_title' => '{mother}’s {breed} Litter',
		'test_mode'    => true,
		'site'         => '',
		'policy'       => '',
	) );
}

// A staging copy must never inherit permission to delete production assets.
function hw_video_cleanup_policy() {
	$settings = hw_video_settings();
	return 'mux' === hw_video_provider() && $settings['site'] === home_url() ? $settings['policy'] : '';
}

function hw_video_settings_route() {
	register_rest_route( 'hw-video/v1', '/settings/sync', array(
		'methods'             => 'POST',
		'permission_callback' => static function () {
			return current_user_can( 'manage_options' );
		},
		'callback'            => 'hw_video_sync_library',
		'args'                => array(
			'after'    => array( 'type' => 'integer', 'minimum' => 0, 'default' => 0 ),
			'provider' => array( 'type' => 'string', 'required' => true, 'enum' => array( 'mux', 'mux-test' ) ),
		),
	) );
	register_rest_route( 'hw-video/v1', '/settings', array(
		'methods'             => 'POST',
		'permission_callback' => static function () {
			return current_user_can( 'manage_options' );
		},
		'callback'            => 'hw_video_save_settings',
		'args'                => array(
			'mother'      => array( 'type' => 'string', 'required' => true, 'pattern' => '^[a-zA-Z0-9][a-zA-Z0-9_-]{0,190}$' ),
			'birthday'    => array( 'type' => 'string', 'required' => true, 'pattern' => '^[a-zA-Z0-9][a-zA-Z0-9_-]{0,190}$' ),
			'litterTitle' => array( 'type' => 'string', 'maxLength' => 150 ),
			'testMode'    => array( 'type' => 'boolean' ),
			'cleanup'     => array( 'type' => 'boolean', 'required' => true ),
		),
	) );
}

function hw_video_save_settings( $request ) {
	$format = sanitize_text_field( $request['litterTitle'] ?? hw_video_settings()['litter_title'] );
	if ( '' === $format || preg_match( '/[{}]/', str_replace( array( '{mother}', '{breed}', '{birthday}' ), '', $format ) ) ) {
		return new WP_Error( 'hw_video_title_format', __( 'Enter a title format using only {mother}, {breed} or {birthday} as placeholders.', 'hw-video' ), array( 'status' => 400 ) );
	}
	if ( $request['mother'] === $request['birthday'] ) {
		return new WP_Error( 'hw_video_fields', __( 'Choose two different field names.', 'hw-video' ), array( 'status' => 400 ) );
	}
	$provider = hw_video_provider();
	$test_mode = 'mux' !== $provider;
	if ( isset( $request['testMode'] ) && $request['testMode'] !== $test_mode ) {
		if ( defined( 'HW_VIDEO_MUX_TEST' ) || ! in_array( $provider, array( 'mux', 'mux-test' ), true ) ) {
			return new WP_Error( 'hw_video_mode_locked', __( 'Check the Mux configuration before changing test mode.', 'hw-video' ), array( 'status' => 400 ) );
		}
		$test_mode = $request['testMode'];
	}
	if ( $request['cleanup'] && $test_mode ) {
		return new WP_Error( 'hw_video_mode', __( 'Automatic cleanup requires permanent Mux uploads.', 'hw-video' ), array( 'status' => 400 ) );
	}
	$settings = array(
		'mother'       => $request['mother'],
		'birthday'     => $request['birthday'],
		'litter_title' => $format,
		'test_mode'    => $test_mode,
		'site'         => home_url(),
		'policy'       => $request['cleanup'] ? ( hw_video_cleanup_policy() ?: wp_generate_uuid4() ) : '',
	);
	update_option( 'hw_video_settings', $settings );
	return $settings === hw_video_settings() ? true : hw_video_write_error();
}

function hw_video_settings_menu() {
	add_submenu_page( 'woocommerce', 'HW Video', 'HW Video', 'manage_options', 'hw-video', 'hw_video_settings_page' );
}

function hw_video_settings_page() {
	$settings = hw_video_settings();
	$provider = hw_video_provider();
	$connected = in_array( $provider, array( 'mux', 'mux-test' ), true );
	wp_enqueue_style( 'hw-video-settings', plugin_dir_url( HW_VIDEO_FILE ) . 'assets/settings.css', array(), HW_VIDEO_VERSION );
	wp_enqueue_script( 'hw-video-settings', plugin_dir_url( HW_VIDEO_FILE ) . 'assets/settings.js', array( 'wp-api-fetch', 'wp-i18n' ), HW_VIDEO_VERSION, true );
	wp_set_script_translations( 'hw-video-settings', 'hw-video' );
	?>
	<div class="wrap">
		<h1>HW Video</h1>
		<?php require __DIR__ . '/connection-form.php'; ?>
		<form id="hw-video-settings">
			<h2><?php esc_html_e( 'Mux uploads', 'hw-video' ); ?></h2>
			<label><input type="checkbox" name="testMode" aria-describedby="hw-video-mode-description" <?php checked( 'mux' !== $provider ); ?> <?php disabled( ! $connected || defined( 'HW_VIDEO_MUX_TEST' ) ); ?>>
				<?php esc_html_e( 'Test mode', 'hw-video' ); ?>
			</label>
			<p id="hw-video-mode-description" class="description">
				<?php esc_html_e( 'Test videos are watermarked, limited to 10 seconds and expire after 24 hours. Turn off test mode for permanent uploads that may incur Mux charges.', 'hw-video' ); ?>
				<?php esc_html_e( 'Both modes use public playback links. Switching modes changes which videos appear in the editor and on product pages. It does not convert existing videos.', 'hw-video' ); ?>
			</p>
			<p id="hw-video-connect-note" <?php echo $connected ? 'hidden' : ''; ?>><?php esc_html_e( 'Connect Mux above to enable this setting.', 'hw-video' ); ?></p>
			<?php if ( defined( 'HW_VIDEO_MUX_TEST' ) ) : ?>
				<p><?php esc_html_e( 'The server setting HW_VIDEO_MUX_TEST controls test mode on this site.', 'hw-video' ); ?></p>
			<?php endif; ?>
			<h2><?php esc_html_e( 'Litter matching', 'hw-video' ); ?></h2>
			<p><?php esc_html_e( 'Enter the ACF field names or product meta keys. Both values must match before you can share a litter video.', 'hw-video' ); ?></p>
			<table class="form-table" role="presentation">
				<?php foreach ( array( 'mother' => __( 'Mother', 'hw-video' ), 'birthday' => __( 'Birthday', 'hw-video' ) ) as $key => $label ) : ?>
					<tr>
						<th><label for="hw-video-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
						<td><input class="regular-text" required id="hw-video-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $settings[ $key ] ); ?>"></td>
					</tr>
				<?php endforeach; ?>
				<tr>
					<th><label for="hw-video-litter-title"><?php esc_html_e( 'Litter video title', 'hw-video' ); ?></label></th>
					<td>
						<input type="text" class="regular-text" required maxlength="150" id="hw-video-litter-title" name="litterTitle" value="<?php echo esc_attr( $settings['litter_title'] ); ?>">
						<p class="description"><?php esc_html_e( 'Use {mother}, {breed} and {birthday}. The breed comes from the puppy’s product category. Mux always includes the birthday on automatic litter titles.', 'hw-video' ); ?></p>
					</td>
				</tr>
			</table>
			<h2><?php esc_html_e( 'Automatic cleanup', 'hw-video' ); ?></h2>
			<label><input type="checkbox" name="cleanup" <?php checked( (bool) hw_video_cleanup_policy() ); ?> <?php disabled( 'mux' !== $provider ); ?>>
				<?php esc_html_e( 'Delete unused Mux videos 24 hours after permanently deleting the last linked post.', 'hw-video' ); ?>
			</label>
			<p class="description"><?php esc_html_e( 'This permanently deletes the remote asset and its library record. Enable only for videos used exclusively through HW Video on this site. Trash and manual removal never trigger cleanup.', 'hw-video' ); ?></p>
			<p class="description" id="hw-video-cleanup-note" <?php echo 'mux' === $provider ? 'hidden' : ''; ?>><?php esc_html_e( 'Cleanup is available only in permanent Mux mode. Test videos expire automatically.', 'hw-video' ); ?></p>
			<?php submit_button(); ?>
			<p role="status"></p>
		</form>
	</div>
	<?php
}
