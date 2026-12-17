<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;
settings_errors( Settings::OPTION );
$key_managed = defined( 'OSBG_API_KEY' );
?>
<div class="osbg-grid osbg-settings-grid">
	<form class="osbg-card" method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
		<?php settings_fields( 'osbg_settings' ); ?>
		<h2>Backend configuration</h2>
		<div class="osbg-fields">
			<label class="osbg-full">Backend URL<input type="url" name="osbg_settings[url]" value="<?php echo esc_attr( $settings['url'] ); ?>" required></label>
			<?php if ( $key_managed ) : ?>
				<p class="osbg-full">The API key is managed in <code>wp-config.php</code>.</p>
			<?php else : ?>
				<label class="osbg-full">API key<input type="password" name="osbg_settings[key]" autocomplete="new-password" placeholder="<?php echo esc_attr( $key_managed ? 'Configured on the server' : ( $settings['key'] ? Reliability::mask( $settings['key'] ) : 'Enter your backend key' ) ); ?>"></label>
				<?php if ( $settings['key'] ) : ?><label class="osbg-check osbg-full"><input type="checkbox" name="osbg_settings[clear_key]" value="1"> Remove saved key</label><?php endif; ?>
			<?php endif; ?>
			<label>Connection timeout (seconds)<input type="number" name="osbg_settings[connect_timeout]" min="1" max="30" value="<?php echo esc_attr( $settings['connect_timeout'] ); ?>" required></label>
			<label>Processing timeout (seconds)<input type="number" name="osbg_settings[processing_timeout]" min="10" max="300" value="<?php echo esc_attr( $settings['processing_timeout'] ); ?>" required></label>
			<label>Maximum upload (MiB)<input type="number" name="osbg_settings[upload_mb]" min="1" max="10" value="<?php echo esc_attr( $settings['upload_mb'] ); ?>" required></label>
		</div>
		<h2>Manual processing defaults</h2>
		<div class="osbg-fields">
			<label>Model<select name="osbg_settings[model]"><?php foreach ( Settings::models() as $value => $label ) : ?><option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['model'], $value ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
			<label>Background<input type="color" name="osbg_settings[background]" value="<?php echo esc_attr( $settings['background'] ); ?>"></label>
			<label>Format<select name="osbg_settings[format]"><?php foreach ( Security::FORMATS as $value => $mime ) : ?><option <?php selected( $settings['format'], $value ); ?>><?php echo esc_html( $value ); ?></option><?php endforeach; ?></select></label>
			<label>Quality (%)<input type="number" name="osbg_settings[quality]" min="1" max="100" value="<?php echo esc_attr( $settings['quality'] ); ?>"></label>
		</div>
		<section id="osbg-automation">
			<h2>WooCommerce automation</h2>
			<p class="osbg-notice">Use the WooCommerce screen to queue a selected product. Start store-wide campaigns from Bulk Processing. Configure save-triggered processing from the Automation page.</p>
			<fieldset class="osbg-switches">
				<legend>Automation and safeguards</legend>
				<label class="osbg-check"><input type="checkbox" checked disabled> Exclude featured images</label>
				<label class="osbg-check"><input type="checkbox" checked disabled> Exclude variation images</label>
				<label class="osbg-check"><input type="checkbox" checked disabled> Preserve original attachments</label>
			</fieldset>
			<div class="osbg-fields">
				<label>Gallery background<input type="color" name="osbg_settings[wc_background]" value="<?php echo esc_attr( $settings['wc_background'] ); ?>"></label>
				<label>Gallery model<select name="osbg_settings[wc_model]"><?php foreach ( Settings::models() as $value => $label ) : ?><option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['wc_model'], $value ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
				<p>Gallery jobs run one at a time per WordPress site.</p>
				<label>Maximum retries<input type="number" name="osbg_settings[wc_retries]" min="0" max="3" value="<?php echo esc_attr( $settings['wc_retries'] ); ?>"></label>
			</div>
		</section>
		<?php submit_button( 'Save Settings' ); ?>
	</form>
	<section class="osbg-card osbg-aside">
		<h2>Test saved settings</h2>
		<?php require DIR . '/admin/views/connection.php'; ?>
		<p class="osbg-muted">Loopback points to the WordPress server. Use a public HTTPS backend for a remotely hosted site.</p>
	</section>
</div>
