<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;
if ( ! Reliability_Admin::allowed() ) {
	echo '<p class="osbg-notice">System health requires a store administrator.</p>';
	return;
}
$storage = Reliability::storage_check( false );
$circuit = Reliability::circuit();
$counts = Reliability::queue_stats();
$schedule = Reliability::scheduler_report();
$candidates = Reliability_Admin::candidates();
$admin_post = admin_url( 'admin-post.php' );
$checks = array(
	'Plugin' => VERSION,
	'WordPress' => get_bloginfo( 'version' ),
	'WooCommerce' => defined( 'WC_VERSION' ) ? WC_VERSION : 'Not active',
	'PHP' => PHP_VERSION,
	'Job schema' => (string) get_option( Gallery_Jobs::SCHEMA ),
	'Reliability schema' => (string) get_option( Reliability::SCHEMA ),
	'Memory limit' => (string) ini_get( 'memory_limit' ),
	'Execution time' => (string) ini_get( 'max_execution_time' ),
	'Action Scheduler' => $schedule['available'] ? 'Available' : 'Missing',
	'Queue runner' => $schedule['status'],
	'Last heartbeat' => $schedule['heartbeat'] ? gmdate( 'Y-m-d H:i:s', $schedule['heartbeat'] ) . ' UTC' : 'Not received',
	'Expected runner interval' => $schedule['expected_interval'] . ' seconds',
	'Pending scheduled actions' => null === $schedule['pending'] ? 'Not verified' : (string) $schedule['pending'],
	'Oldest pending action' => $schedule['oldest_pending'] ?: 'None verified',
	'Failed scheduled actions' => null === $schedule['failed'] ? 'Not verified' : (string) $schedule['failed'],
	'Overdue scheduled actions' => null === $schedule['overdue'] ? 'Not verified' : (string) $schedule['overdue'],
	'Last successful processing' => $schedule['last_queue'] ? gmdate( 'Y-m-d H:i:s', $schedule['last_queue'] ) . ' UTC' : 'Not recorded',
	'Last maintenance' => $schedule['last_maintenance'] ? gmdate( 'Y-m-d H:i:s', $schedule['last_maintenance'] ) . ' UTC' : 'Not recorded',
	'WP-Cron disabled constant' => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'Disabled in wp-config.php' : 'Not disabled by constant',
	'Circuit breaker' => $circuit['state'] . ( $circuit['reason'] ? ' (' . $circuit['reason'] . ')' : '' ),
	'AI pause' => get_option( Reliability::PAUSE ) ? 'Paused' : 'Running',
	'Storage halt' => get_option( Reliability::HALT ) ? 'Halted' : 'Clear',
	'Disk' => $storage['known'] ? $storage['used_percent'] . '% used, ' . size_format( (int) $storage['free'] ) . ' free' : 'Capacity could not be verified from this host',
	'Queue pending' => (string) ( $counts['pending'] ?? 0 ),
	'Stale processing jobs' => (string) ( $counts['stale'] ?? 0 ),
);
?>
<section class="osbg-card">
	<h2>Environment</h2>
	<div class="osbg-table-scroll"><table class="widefat striped"><tbody>
	<?php foreach ( $checks as $label => $value ) : ?>
		<tr><th><?php echo esc_html( $label ); ?></th><td><?php echo esc_html( $value ); ?></td></tr>
	<?php endforeach; ?>
	</tbody></table></div>
	<form method="post" action="<?php echo esc_url( $admin_post ); ?>" class="osbg-actions">
		<?php wp_nonce_field( 'osbg_reliability' ); ?>
		<input type="hidden" name="action" value="osbg_reliability">
		<button class="button" name="operation" value="reset_circuit">Reset Circuit Breaker</button>
		<button class="button" name="operation" value="diagnostics">Download Text Report</button>
		<button class="button" name="operation" value="diagnostics_json">Download JSON Report</button>
	</form>
	<p>The report omits API keys, passwords and filesystem paths.</p>
</section>
<section class="osbg-card">
	<h2>Processed attachment review</h2>
	<p>These are restored derivative attachments that were not found in featured images, galleries, variation thumbnails or post content. Another plugin may still reference them. Nothing is deleted until you confirm the selected files.</p>
	<?php if ( ! $candidates ) : ?><p class="osbg-empty">No reviewed cleanup candidates.</p><?php else : ?>
	<form method="post" action="<?php echo esc_url( $admin_post ); ?>">
		<?php wp_nonce_field( 'osbg_reliability' ); ?>
		<input type="hidden" name="action" value="osbg_reliability"><input type="hidden" name="operation" value="delete_candidates">
		<?php foreach ( $candidates as $id ) : ?>
			<label class="osbg-check"><input type="checkbox" name="attachments[]" value="<?php echo esc_attr( $id ); ?>"> <?php echo esc_html( '#' . $id . ' ' . get_the_title( $id ) ); ?></label>
		<?php endforeach; ?>
		<?php submit_button( 'Delete Selected Processed Attachments', 'delete' ); ?>
	</form>
	<?php endif; ?>
</section>
