<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;
if ( ! Automation_Admin::allowed() ) {
	echo '<p class="osbg-notice">Automation settings require store administrator permissions.</p>';
	return;
}
$policy = Automation_Rules::settings();
$stats = Automation_Admin::stats();
$counts = $stats['counts'];
$next = function_exists( 'as_next_scheduled_action' ) ? as_next_scheduled_action( Automation_Queue::RECONCILE, array(), Automation_Queue::GROUP ) : false;
$admin_post = admin_url( 'admin-post.php' );
$buttons = static function ( array $operations, int $job = 0 ) use ( $admin_post ): void {
	?>
	<form method="post" action="<?php echo esc_url( $admin_post ); ?>" class="osbg-actions">
		<input type="hidden" name="action" value="osbg_automation">
		<?php wp_nonce_field( 'osbg_automation' ); ?>
		<?php if ( $job ) : ?><input type="hidden" name="job" value="<?php echo esc_attr( $job ); ?>"><?php endif; ?>
		<?php foreach ( $operations as $op => $label ) : ?>
			<button class="button <?php echo in_array( $op, array( 'enable', 'resume' ), true ) ? 'button-primary' : ''; ?>" name="operation" value="<?php echo esc_attr( $op ); ?>"><?php echo esc_html( $label ); ?></button>
		<?php endforeach; ?>
	</form>
	<?php
};
?>
<?php if ( '1' === Security::value( $_GET, 'updated' ) ) : ?><p class="osbg-status" data-kind="success">Automation updated.</p><?php endif; ?>
<?php if ( 'disabled' === $policy['state'] && ! (int) $policy['epoch'] && '1' !== get_option( 'osbg_wizard_dismissed' ) ) : ?>
<section class="osbg-card">
	<h2>Set up automatic galleries</h2>
	<p>Automation stays off until you enable it. Featured images and original attachments stay unchanged. These steps do not start a store-wide campaign.</p>
	<ol>
		<li>This site needs WordPress 6.5+, PHP 8.0+, WooCommerce, and Action Scheduler. Confirm them on <a href="<?php echo esc_url( Admin::url( 'osbg-health' ) ); ?>">System Health</a>.</li>
		<li><?php echo Security::valid_key( Settings::key() ) ? 'Backend API key is saved.' : 'Save the backend HTTPS URL and API key.'; ?> <a href="<?php echo esc_url( Admin::url( 'osbg-settings' ) ); ?>">Open Settings</a></li>
		<li>Test the connection. A successful test reports that the API key was verified. <?php require DIR . '/admin/views/connection.php'; ?></li>
		<li>Process one sample from <a href="<?php echo esc_url( Admin::url( 'osbg-single' ) ); ?>">Remove Background</a> and compare the original with the result.</li>
		<li>Set the gallery background, model, format, and quality in Settings. The default background is white.</li>
		<li>Choose <strong>Enable Automation</strong> below only when new gallery images should be queued. Public product pages do not run inference.</li>
		<li>For the current catalog, open <a href="<?php echo esc_url( Admin::url( 'osbg-bulk' ) ); ?>">Bulk Processing</a> and run a dry scan before confirming a campaign.</li>
	</ol>
	<form method="post" action="<?php echo esc_url( $admin_post ); ?>">
		<input type="hidden" name="action" value="osbg_automation"><input type="hidden" name="operation" value="dismiss_wizard">
		<?php wp_nonce_field( 'osbg_automation' ); ?>
		<button class="button">Skip setup guide</button>
	</form>
</section>
<?php endif; ?>
<section class="osbg-card">
	<h2><?php echo esc_html( 'Automatic processing · ' . ucfirst( $policy['state'] ) ); ?></h2>
	<p><?php echo esc_html( $connection['message'] ?? 'Backend connection has not been checked recently.' ); ?>
		<a href="<?php echo esc_url( Admin::url( 'osbg-settings' ) ); ?>">Backend settings</a></p>
	<p><?php echo esc_html( $next === true ? 'Reconciliation in progress' : ( is_int( $next ) ? 'Next reconciliation · ' . gmdate( 'Y-m-d H:i', $next ) . ' UTC' : 'Reconciliation schedule inactive' ) ); ?></p>
	<?php if ( $stats['latest'] ) : ?><p><?php echo esc_html( 'Last job activity · ' . $stats['latest'] . ' UTC' ); ?></p><?php endif; ?>
	<?php if ( get_option( Automation_Queue::SCAN ) ) : ?><p>Reconciliation scan queued or in progress.</p><?php endif; ?>
	<?php
	$operations = match ( $policy['state'] ) {
		'enabled' => array( 'pause' => 'Pause Automation', 'disable' => 'Disable Automation', 'reconcile' => 'Run Reconciliation Scan' ),
		'paused' => array( 'resume' => 'Resume Automation', 'disable' => 'Disable Automation' ),
		default => array( 'enable' => 'Enable Automation' ),
	};
	if ( ( $counts['failed'] ?? 0 ) + ( $counts['conflict'] ?? 0 ) ) {
		$operations['retry'] = 'Retry Failed Jobs';
	}
	if ( $counts['pending'] ?? 0 ) {
		$operations['cancel'] = 'Cancel Pending Jobs';
	}
	$buttons( $operations );
	?>
	<p><a href="#osbg-automation-rules">Configure Automation Rules</a> · <a href="#osbg-automation-history">View Processing History</a></p>
</section>
<div class="osbg-metrics osbg-campaign-card">
<?php foreach ( array(
	'Deferred inspections' => $stats['events'], 'Pending jobs' => $counts['pending'] ?? 0, 'Active jobs' => $counts['processing'] ?? 0,
	'Completed images' => $counts['completed'] ?? 0, 'Products completed' => $stats['products'],
	'Failed or conflicted' => ( $counts['failed'] ?? 0 ) + ( $counts['conflict'] ?? 0 ),
	'Featured images observed and protected' => $stats['featured'],
) as $label => $value ) : ?>
	<div class="osbg-card"><div class="osbg-label"><?php echo esc_html( $label ); ?></div><strong><?php echo esc_html( number_format_i18n( $value ) ); ?></strong></div>
<?php endforeach; ?>
</div>
<section class="osbg-card osbg-campaign-card" id="osbg-automation-rules">
	<h2>Automation rules</h2>
	<p>Featured and variation images stay protected. Results are new attachments, and originals remain available. Automatic, bulk and single-product jobs share one AI request at a time. Saving these rules does not reprocess the catalog. Use Bulk Processing for an explicit store-wide run. Processing is queued and can take minutes depending on image size and the queue.</p>
	<form method="post" action="<?php echo esc_url( $admin_post ); ?>">
		<input type="hidden" name="action" value="osbg_automation"><input type="hidden" name="operation" value="save">
		<?php wp_nonce_field( 'osbg_automation' ); ?>
		<div class="osbg-fields">
			<fieldset><legend>Product events</legend>
				<?php foreach ( array( 'new' => 'New products and publication', 'update' => 'Gallery changes', 'sources' => 'Updated source files', 'csv' => 'WooCommerce CSV imports', 'rest' => 'WooCommerce REST changes' ) as $key => $label ) : ?>
				<label class="osbg-check"><input type="checkbox" name="<?php echo esc_attr( $key ); ?>" value="1" <?php checked( $policy[ $key ] ); ?>> <?php echo esc_html( $label ); ?></label>
				<?php endforeach; ?>
			</fieldset>
			<fieldset><legend>Product statuses</legend>
				<?php foreach ( array( 'publish' => 'Published', 'draft' => 'Draft', 'private' => 'Private' ) as $key => $label ) : ?>
				<label class="osbg-check"><input type="checkbox" name="statuses[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $policy['statuses'], true ) ); ?>> <?php echo esc_html( $label ); ?></label>
				<?php endforeach; ?>
			</fieldset>
			<label>Included category IDs<input name="include" value="<?php echo esc_attr( implode( ', ', $policy['include'] ) ); ?>" placeholder="All categories"></label>
			<label>Excluded category IDs<input name="exclude" value="<?php echo esc_attr( implode( ', ', $policy['exclude'] ) ); ?>" placeholder="Example: lifestyle category ID"></label>
			<label class="osbg-full">Excluded product IDs<input name="products" value="<?php echo esc_attr( implode( ', ', $policy['products'] ) ); ?>" placeholder="These products are never processed automatically"></label>
			<label class="osbg-check osbg-full"><input type="checkbox" name="children" value="1" <?php checked( $policy['children'] ); ?>> Apply category rules to child categories</label>
			<label>Background<input type="color" name="background" value="<?php echo esc_attr( $policy['background'] ); ?>"></label>
			<label>Output format<select name="format"><?php foreach ( array_keys( Security::FORMATS ) as $format ) : ?>
				<option value="<?php echo esc_attr( $format ); ?>" <?php selected( $policy['format'], $format ); ?>><?php echo esc_html( $format ); ?></option>
			<?php endforeach; ?></select></label>
			<label>Output quality<input type="number" name="quality" min="1" max="100" value="<?php echo esc_attr( $policy['quality'] ); ?>"></label>
			<label>Default model<select name="model"><?php foreach ( Settings::models() as $model => $label ) : ?>
				<option value="<?php echo esc_attr( $model ); ?>" <?php selected( $policy['model'], $model ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?></select></label>
			<label class="osbg-full">Category overrides<textarea name="category_rules" rows="4" placeholder="12,birefnet-general,#ffffff"><?php
				foreach ( $policy['category_rules'] as $id => $rule ) {
					echo esc_textarea( $id . ',' . $rule['model'] . ',' . $rule['background'] . "\n" );
				}
			?></textarea><small>Enter one category ID, model identifier and hex color per line. Model identifiers are u2net-product, u2netp, u2net, birefnet-general-lite and birefnet-general.</small></label>
			<label>Debounce (seconds)<input type="number" name="debounce" min="5" max="300" value="<?php echo esc_attr( $policy['debounce'] ); ?>"></label>
			<label>Reconciliation interval (hours)<input type="number" name="interval" min="1" max="168" value="<?php echo esc_attr( $policy['interval'] ); ?>"></label>
			<label>Maximum retries<input type="number" name="retries" min="0" max="3" value="<?php echo esc_attr( $policy['retries'] ); ?>"></label>
			<label>Minimum free upload storage (MiB)<input type="number" name="reserve" min="0" max="102400" value="<?php echo esc_attr( $policy['reserve'] ); ?>"></label>
			<label class="osbg-check osbg-full"><input type="checkbox" name="notifications" value="1" <?php checked( $policy['notifications'] ); ?>> Show administrator notices for worker errors and recovery</label>
			<label class="osbg-check osbg-full"><input type="checkbox" name="email" value="1" <?php checked( $policy['email'] ); ?>> Email the site administrator about those alerts, at most once per hour</label>
		</div>
		<?php submit_button( 'Save Automation Rules' ); ?>
	</form>
</section>
<?php require DIR . '/admin/views/automation-history.php'; ?>
