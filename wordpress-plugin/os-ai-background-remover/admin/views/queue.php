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
$cards = array( 'pending' => 'Waiting', 'processing' => 'Working now', 'completed' => 'Done', 'failed' => 'Failed', 'cancelled' => 'Stopped', 'conflict' => 'Needs a look' );
?>
<div class="osbg-metrics" data-osbg-queue>
<?php foreach ( $cards as $card => $label ) : ?>
	<div class="osbg-card"><div class="osbg-label"><?php echo esc_html( $label ); ?></div><strong data-count="<?php echo esc_attr( $card ); ?>"><?php echo esc_html( number_format_i18n( $counts[ $card ] ?? 0 ) ); ?></strong></div>
<?php endforeach; ?>
</div>
<section class="osbg-card">
	<h2>Pause or continue</h2>
	<p><?php echo esc_html( 'closed' === $circuit['state'] ? 'The photo service is ready.' : 'The photo service is resting after errors. It tries again on its own.' ); ?> These numbers refresh every 15 seconds.</p>
	<form method="post" action="<?php echo esc_url( $admin_post ); ?>" class="osbg-actions">
		<?php wp_nonce_field( 'osbg_reliability' ); ?>
		<input type="hidden" name="action" value="osbg_reliability">
		<button class="button" name="operation" value="pause_ai">Pause</button>
		<button class="button" name="operation" value="resume_ai">Continue</button>
		<button class="button" name="operation" value="cancel_pending">Stop photos still waiting</button>
	</form>
</section>
<section class="osbg-card">
	<h2>Recent photos</h2>
	<div class="osbg-table-scroll"><table class="widefat striped"><thead><tr><th>Product</th><th>Status</th><th>Tries</th><th></th></tr></thead><tbody>
	<?php foreach ( $rows as $row ) : ?>
		<tr>
			<td><a href="<?php echo esc_url( Admin::url( 'osbg-woocommerce', array( 'osbg_product' => $row['product_id'] ) ) ); ?>"><?php echo esc_html( get_the_title( (int) $row['product_id'] ) ?: ( 'Product ' . $row['product_id'] ) ); ?></a></td>
			<td><?php echo esc_html( Admin::plain_status( $row['status'] ) . ( $row['error_code'] ? ' · ' . str_replace( '_', ' ', $row['error_code'] ) : '' ) ); ?></td>
			<td><?php echo esc_html( $row['attempts'] . '/' . $row['max_retries'] ); ?></td>
			<td><?php if ( 'failed' === $row['status'] ) : ?>
				<form method="post" action="<?php echo esc_url( $admin_post ); ?>"><?php wp_nonce_field( 'osbg_reliability' ); ?>
					<input type="hidden" name="action" value="osbg_reliability"><input type="hidden" name="operation" value="retry_job"><input type="hidden" name="job" value="<?php echo esc_attr( $row['id'] ); ?>">
					<button class="button">Try again</button>
				</form>
			<?php endif; ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody></table></div>
</section>
