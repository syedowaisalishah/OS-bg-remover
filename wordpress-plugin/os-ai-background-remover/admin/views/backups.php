<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;
if ( ! Reliability_Admin::allowed() ) {
	echo '<p class="osbg-notice">Backup and restoration require a store administrator.</p>';
	return;
}
global $wpdb;
$policy = Reliability::policy();
$run = absint( Security::value( $_GET, 'run' ) );
$report = $run ? Restoration_Manager::run( $run ) : null;
$versions = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 20', Reliability::versions() ), ARRAY_A ) ?: array();
$mappings = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE processed_id>0", Gallery_Jobs::table() ) );
$products = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT product_id) FROM %i WHERE status IN ('completed','restored')", Gallery_Jobs::table() ) );
$backup_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Reliability::backups() ) );
$admin_post = admin_url( 'admin-post.php' );
?>
<div class="osbg-metrics">
	<div class="osbg-card"><div class="osbg-label">Mapped results</div><strong><?php echo esc_html( number_format_i18n( $mappings ) ); ?></strong></div>
	<div class="osbg-card"><div class="osbg-label">Products with history</div><strong><?php echo esc_html( number_format_i18n( $products ) ); ?></strong></div>
	<div class="osbg-card"><div class="osbg-label">Physical backup files</div><strong><?php echo esc_html( number_format_i18n( $backup_count ) ); ?></strong></div>
	<div class="osbg-card"><div class="osbg-label">Physical backup bytes</div><strong><?php echo esc_html( size_format( Backup_Manager::usage() ) ); ?></strong></div>
</div>
<section class="osbg-card">
	<h2>Physical backups</h2>
	<p>Keeping the original Media Library attachment is not a disaster-recovery copy. Physical backups are off until you choose a writable directory outside the WordPress web root. Backup files are never published and are not deleted by the plugin.</p>
	<form method="post" action="<?php echo esc_url( $admin_post ); ?>">
		<?php wp_nonce_field( 'osbg_reliability' ); ?>
		<input type="hidden" name="action" value="osbg_reliability"><input type="hidden" name="operation" value="save_backup">
		<div class="osbg-fields">
			<label class="osbg-check osbg-full"><input type="checkbox" name="physical" value="1" <?php checked( $policy['physical'] ); ?>> Enable physical copies of originals</label>
			<label class="osbg-full">Backup directory<input name="directory" value="<?php echo esc_attr( $policy['directory'] ); ?>" placeholder="/var/backups/osbg"></label>
			<label>Warning percent<input type="number" name="warn" min="50" max="95" value="<?php echo esc_attr( $policy['warn'] ); ?>"></label>
			<label>Critical percent<input type="number" name="critical" min="60" max="99" value="<?php echo esc_attr( $policy['critical'] ); ?>"></label>
			<label>Temporary file hours<input type="number" name="temp_hours" min="1" max="168" value="<?php echo esc_attr( $policy['temp_hours'] ); ?>"></label>
			<label>Audit log days<input type="number" name="audit_days" min="7" max="3650" value="<?php echo esc_attr( $policy['audit_days'] ); ?>"></label>
			<label>Healthy heartbeat seconds<input type="number" name="healthy_seconds" min="30" max="600" value="<?php echo esc_attr( $policy['healthy_seconds'] ); ?>"></label>
			<label>Warning heartbeat seconds<input type="number" name="warn_seconds" min="60" max="3600" value="<?php echo esc_attr( $policy['warn_seconds'] ); ?>"></label>
			<label>Critical heartbeat seconds<input type="number" name="critical_seconds" min="120" max="86400" value="<?php echo esc_attr( $policy['critical_seconds'] ); ?>"></label>
			<label class="osbg-check osbg-full"><input type="checkbox" name="email" value="1" <?php checked( $policy['email'] ); ?>> Email critical reliability alerts at most once an hour</label>
		</div>
		<?php submit_button( 'Save Backup Settings' ); ?>
	</form>
	<form method="post" action="<?php echo esc_url( $admin_post ); ?>">
		<?php wp_nonce_field( 'osbg_reliability' ); ?>
		<input type="hidden" name="action" value="osbg_reliability"><input type="hidden" name="operation" value="verify_backups">
		<button class="button">Verify Backup Sample</button>
	</form>
</section>
<section class="osbg-card">
	<h2>Restoration dry run</h2>
	<p>The preview does not change products. Confirming queues restoration. Featured images stay in place, and restored images are excluded from automatic processing.</p>
	<form method="post" action="<?php echo esc_url( $admin_post ); ?>" class="osbg-fields">
		<?php wp_nonce_field( 'osbg_reliability' ); ?>
		<input type="hidden" name="action" value="osbg_reliability"><input type="hidden" name="operation" value="preview">
		<label>Mode<select name="mode">
			<?php foreach ( array( 'job' => 'One image job', 'product' => 'One product', 'products' => 'Selected products', 'category' => 'Category', 'campaign' => 'Campaign', 'store' => 'Entire store', 'version' => 'One gallery version' ) as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select></label>
		<label>Product ID<input type="number" name="product" min="1"></label>
		<label>Job or version ID<input type="number" name="job" min="1"></label>
		<label>Category ID<input type="number" name="category" min="1"></label>
		<label>Campaign ID<input type="number" name="campaign" min="1"></label>
		<label class="osbg-full">Product IDs<input name="ids" placeholder="12, 18, 24"></label>
		<div class="osbg-full"><?php submit_button( 'Create Dry Run', 'secondary', 'submit', false ); ?></div>
	</form>
	<?php if ( $report ) : ?>
		<h3><?php echo esc_html( 'Run ' . $report['id'] . ' · ' . $report['status'] ); ?></h3>
		<div class="osbg-table-scroll"><table class="widefat striped"><thead><tr><th>Product</th><th>Original</th><th>Processed</th><th>Result</th></tr></thead><tbody>
		<?php foreach ( array_slice( $report['items'], 0, 100 ) as $item ) : ?>
			<tr><td><?php echo esc_html( '#' . $item['product_id'] ); ?></td><td><?php echo esc_html( '#' . $item['original_id'] ); ?></td><td><?php echo esc_html( '#' . $item['processed_id'] ); ?></td><td><?php echo esc_html( $item['state'] . ' · ' . $item['reason'] ); ?></td></tr>
		<?php endforeach; ?>
		</tbody></table></div>
		<?php if ( 'preview' === $report['status'] ) : ?>
		<form method="post" action="<?php echo esc_url( $admin_post ); ?>">
			<?php wp_nonce_field( 'osbg_reliability' ); ?>
			<input type="hidden" name="action" value="osbg_reliability"><input type="hidden" name="operation" value="confirm"><input type="hidden" name="run" value="<?php echo esc_attr( $report['id'] ); ?>">
			<label class="osbg-check"><input type="checkbox" name="include_modified" value="1"> Restore originals whose files changed</label>
			<?php if ( 'store' === $report['mode'] ) : ?><label>Type RESTORE STORE<input name="phrase"></label><?php endif; ?>
			<?php submit_button( 'Confirm Restoration', 'primary', 'submit', false ); ?>
		</form>
		<?php endif; ?>
	<?php endif; ?>
</section>
<section class="osbg-card">
	<h2>Recent gallery versions</h2>
	<?php if ( ! $versions ) : ?><p class="osbg-empty">Gallery versions appear after the plugin changes a gallery.</p><?php else : ?>
	<div class="osbg-table-scroll"><table class="widefat striped"><thead><tr><th>Version</th><th>Product</th><th>Operation</th><th>Featured</th><th>Before</th><th>After</th><th>When (UTC)</th></tr></thead><tbody>
	<?php foreach ( $versions as $version ) : ?>
		<tr><td><?php echo esc_html( '#' . $version['id'] ); ?></td><td><?php echo esc_html( '#' . $version['product_id'] ); ?></td><td><?php echo esc_html( $version['operation'] ); ?></td><td><?php echo esc_html( '#' . $version['featured_id'] ); ?></td><td><?php echo esc_html( $version['before_gallery'] ); ?></td><td><?php echo esc_html( $version['after_gallery'] ); ?></td><td><?php echo esc_html( $version['created_at'] ); ?></td></tr>
	<?php endforeach; ?>
	</tbody></table></div>
	<?php endif; ?>
</section>
