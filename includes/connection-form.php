<?php
defined( 'ABSPATH' ) || exit;
$saved = false !== get_option( 'hw_video_connection' );
$can_save = is_ssl() && hw_video_connection_key();
?>
<section id="hw-video-connection" aria-labelledby="hwv-connection-heading" data-configured="<?php echo (int) $connected; ?>" data-mode-locked="<?php echo (int) defined( 'HW_VIDEO_MUX_TEST' ); ?>">
	<header>
		<h2 id="hwv-connection-heading"><?php esc_html_e( 'Mux Connection', 'hw-video' ); ?></h2>
		<span class="hwv-connection-state" role="status"><?php echo $connected ? esc_html__( 'Checking…', 'hw-video' ) : esc_html__( 'Not connected', 'hw-video' ); ?></span>
	</header>
	<dl>
		<dt><?php esc_html_e( 'Environment', 'hw-video' ); ?></dt>
		<dd id="hwv-environment">—</dd>
		<dt><?php esc_html_e( 'Access Token ID', 'hw-video' ); ?></dt>
		<dd><code id="hwv-token-id"><?php echo $connected ? esc_html( hw_video_credentials()[0] ) : '—'; ?></code></dd>
		<dt><?php esc_html_e( 'Token Secret', 'hw-video' ); ?></dt>
		<dd id="hwv-secret-mask"><?php echo $connected ? '••••••••••••' : '—'; ?></dd>
	</dl>
	<p id="hwv-source" class="description"><?php
	if ( $saved && ! $connected ) {
		esc_html_e( 'Saved credentials could not be decrypted. Enter a replacement token to reconnect.', 'hw-video' );
	} elseif ( $saved ) {
		esc_html_e( 'Using encrypted credentials saved in WordPress.', 'hw-video' );
	} elseif ( $connected ) {
		esc_html_e( 'Using credentials from the server configuration.', 'hw-video' );
	}
	?></p>
	<p id="hwv-feedback" role="alert"></p>
	<div class="hwv-actions">
		<button type="button" class="button" id="hwv-check" <?php disabled( ! $connected ); ?>><?php esc_html_e( 'Test Connection', 'hw-video' ); ?></button>
		<button type="button" class="button" id="hwv-sync" aria-describedby="hwv-sync-description" <?php disabled( ! $connected ); ?>><?php esc_html_e( 'Sync with Mux', 'hw-video' ); ?></button>
		<button type="button" class="button" id="hwv-replace" aria-controls="hwv-credentials" aria-expanded="false" <?php disabled( ! $can_save ); ?>>
			<?php echo $connected ? esc_html__( 'Replace Credentials', 'hw-video' ) : esc_html__( 'Connect Mux', 'hw-video' ); ?>
		</button>
	</div>
	<p class="description" id="hwv-sync-description"><?php esc_html_e( 'Sync checks playback in the active library and hides unavailable videos. It never deletes videos from Mux.', 'hw-video' ); ?></p>
	<p id="hwv-sync-result" role="status"></p>
	<?php if ( ! $can_save ) : ?>
		<p><?php esc_html_e( 'Saving credentials requires HTTPS, PHP Sodium and WordPress authentication keys.', 'hw-video' ); ?></p>
	<?php endif; ?>
	<form id="hwv-credentials" method="post" hidden autocomplete="off">
		<p><a href="https://dashboard.mux.com/settings/access-tokens" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Create a Mux access token', 'hw-video' ); ?></a>
			<?php esc_html_e( 'with Video Read and Write permissions. Saved credentials take priority over server credentials.', 'hw-video' ); ?></p>
		<label for="hwv-new-id"><?php esc_html_e( 'New Access Token ID', 'hw-video' ); ?></label>
		<input id="hwv-new-id" class="regular-text" type="text" required maxlength="128" autocapitalize="none" spellcheck="false">
		<label for="hwv-new-secret"><?php esc_html_e( 'New Token Secret', 'hw-video' ); ?></label>
		<input id="hwv-new-secret" class="regular-text" type="password" required maxlength="512" autocomplete="new-password">
		<p id="hwv-review" role="status"></p>
		<div class="notice notice-warning inline" id="hwv-switch" hidden>
			<p id="hwv-warning"></p>
			<p><label><input type="checkbox" id="hwv-confirm"> <?php esc_html_e( 'I understand that existing videos will remain in their original environment.', 'hw-video' ); ?></label></p>
		</div>
		<div class="hwv-actions">
			<button type="submit" class="button button-primary" id="hwv-apply"><?php esc_html_e( 'Test Credentials', 'hw-video' ); ?></button>
			<button type="button" class="button-link" id="hwv-cancel"><?php esc_html_e( 'Cancel', 'hw-video' ); ?></button>
		</div>
	</form>
</section>
