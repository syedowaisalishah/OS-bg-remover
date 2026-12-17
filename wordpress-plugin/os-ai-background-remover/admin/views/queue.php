<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;
if ( ! Reliability_Admin::allowed() ) {
	echo '<p class="osbg-notice">Queue management requires a store administrator.</p>';
	return;
}
global $wpdb;
$counts = Reliability::queue_stats();
$circuit = Reliability::circuit();
$rows = $wpdb->get_results( $wpdb->prepare(
	"SELECT id,product_id,original_id,processed_id,status,priority,attempts,max_retries,error_code,checkpoint,event_source,campaign_id,updated_at FROM %i ORDER BY id DESC LIMIT 30",
	Gallery_Jobs::table()
), ARRAY_A ) ?: array();
$admin_post = admin_url( 'admin-post.php' );
$cards = array( 'pending', 'processing', 'completed', 'failed', 'dead', 'stale', 'cancelled', 'conflict' );
?>
<div class="osbg-metrics" data-osbg-queue>
<?php foreach ( $cards as $card ) : ?>
	<div class="osbg-card"><div class="osbg-label"><?php echo esc_html( ucfirst( $card ) ); ?></div><strong data-count="<?php echo esc_attr( $card ); ?>"><?php echo esc_html( number_format_i18n( $counts[ $card ] ?? 0 ) ); ?></strong></div>
<?php endforeach; ?>
</div>
<section class="osbg-card">
	<h2>Queue controls</h2>
	<p><?php echo esc_html( 'Circuit breaker · ' . $circuit['state'] . ( $circuit['reason'] ? ' · ' . $circuit['reason'] : '' ) ); ?> Counts refresh every 15 seconds. Dead-letter rows are failed jobs that have used their retries. Restoration does not use an AI slot.</p>
	<form method="post" action="<?php echo esc_url( $admin_post ); ?>" class="osbg-actions">
		<?php wp_nonce_field( 'osbg_reliability' ); ?>
		<input type="hidden" name="action" value="osbg_reliability">
		<button class="button" name="operation" value="pause_ai">Pause AI Processing</button>
		<button class="button" name="operation" value="resume_ai">Resume AI Processing</button>
		<button class="button" name="operation" value="cancel_pending">Cancel Pending Jobs</button>
	</form>
</section>
<section class="osbg-card">
	<h2>Recent jobs</h2>
	<div class="osbg-table-scroll"><table class="widefat striped"><thead><tr><th>Job</th><th>Product</th><th>Status</th><th>Priority</th><th>Checkpoint</th><th>Attempts</th><th>Source</th><th></th></tr></thead><tbody>
	<?php foreach ( $rows as $row ) : ?>
		<tr>
			<td><?php echo esc_html( '#' . $row['id'] ); ?></td>
			<td><?php echo esc_html( '#' . $row['product_id'] ); ?></td>
			<td><?php echo esc_html( $row['status'] . ( $row['error_code'] ? ' · ' . $row['error_code'] : '' ) ); ?></td>
			<td><?php echo esc_html( (string) $row['priority'] ); ?></td>
			<td><?php echo esc_html( $row['checkpoint'] ); ?></td>
			<td><?php echo esc_html( $row['attempts'] . '/' . $row['max_retries'] ); ?></td>
			<td><?php echo esc_html( $row['event_source'] ?: ( $row['campaign_id'] ? 'campaign ' . $row['campaign_id'] : 'manual' ) ); ?></td>
			<td><?php if ( 'failed' === $row['status'] ) : ?>
				<form method="post" action="<?php echo esc_url( $admin_post ); ?>"><?php wp_nonce_field( 'osbg_reliability' ); ?>
					<input type="hidden" name="action" value="osbg_reliability"><input type="hidden" name="operation" value="retry_job"><input type="hidden" name="job" value="<?php echo esc_attr( $row['id'] ); ?>">
					<button class="button">Retry</button>
				</form>
			<?php endif; ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody></table></div>
</section>
