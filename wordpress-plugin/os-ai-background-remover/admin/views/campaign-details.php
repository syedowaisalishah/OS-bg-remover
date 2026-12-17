<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;
$config = json_decode( $campaign['config'], true );
$after = absint( Security::value( $_GET, 'after' ) );
$rows = Campaigns::jobs( $id, $after, 26 );
$actions = array(
	'scan' => 'Start Dry Run',
	'start' => 'Confirm and Process ' . ( 'store' === $config['scope'] ? 'Entire Store' : 'Selected ' . ucfirst( $config['scope'] ) ),
	'pause' => 'Pause Processing', 'resume' => 'Resume Processing', 'cancel' => 'Cancel Campaign',
	'retry' => 'Retry Failed Jobs', 'restore' => 'Restore Original Galleries',
);
?>
<section class="osbg-card">
	<div class="osbg-card-title"><h2><?php echo esc_html( $campaign['name'] ); ?></h2><a href="<?php echo esc_url( Admin::url( 'osbg-bulk' ) ); ?>">All campaigns</a></div>
	<p><?php echo esc_html( sprintf( '#%d · %s · %s · %s · %s · %s quality', $id, $config['scope'], $config['mode'],
		$config['options']['model'], $config['options']['background'], $config['options']['format'] . ' ' . $config['options']['quality'] ) ); ?></p>
	<p><strong data-campaign-status><?php echo esc_html( $campaign['status'] ); ?></strong></p>
	<progress data-campaign-progress value="0" max="100" aria-label="Campaign progress"></progress>
	<div class="osbg-metrics osbg-campaign-card" data-campaign-metrics></div>
	<p data-campaign-estimates aria-live="polite"></p>
	<div class="osbg-actions">
		<?php foreach ( $actions as $operation => $label ) : ?>
			<button hidden type="button" class="button <?php echo 'start' === $operation ? 'button-primary' : ''; ?>" data-campaign-operation="<?php echo esc_attr( $operation ); ?>"><?php echo esc_html( $label ); ?></button>
		<?php endforeach; ?>
		<a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'osbg_campaign_csv', 'campaign' => $id ), admin_url( 'admin-post.php' ) ), 'osbg_campaign_csv' ) ); ?>">Export Processing Report</a>
	</div>
</section>
<section class="osbg-card osbg-campaign-card">
	<div class="osbg-card-title"><h2>Gallery references</h2><a href="<?php echo esc_url( Admin::url( 'osbg-bulk', array( 'campaign' => $id, 'after' => $after ) ) ); ?>">Refresh job list</a></div>
	<?php if ( ! $rows ) : ?><p class="osbg-empty">No references recorded on this page yet.</p><?php else : ?>
	<div class="osbg-table-scroll"><table class="widefat striped">
	<thead><tr><th>Product</th><th>Original</th><th>Processed</th><th>Status</th><th>Attempts</th><th>Details</th></tr></thead>
	<tbody>
	<?php foreach ( array_slice( $rows, 0, 25 ) as $row ) : ?>
		<?php if ( ! current_user_can( 'edit_post', (int) $row['product_id'] ) ) { continue; } ?>
		<tr><td><a href="<?php echo esc_url( Admin::url( 'osbg-woocommerce', array( 'osbg_product' => $row['product_id'] ) ) ); ?>"><?php echo esc_html( get_the_title( (int) $row['product_id'] ) . ' #' . $row['product_id'] ); ?></a></td>
		<td><?php echo esc_html( $row['original_id'] ); ?></td><td><?php echo esc_html( $row['processed_id'] ?: '—' ); ?></td>
		<td><?php echo esc_html( 'preview' === $row['status'] ? 'Eligible' : ucfirst( str_replace( '_', ' ', $row['status'] ) ) ); ?></td>
		<td><?php echo esc_html( $row['attempts'] ); ?></td><td><?php echo esc_html( $row['error'] ?: str_replace( '_', ' ', $row['error_code'] ) ); ?>
		<?php if ( in_array( $row['status'], array( 'failed', 'conflict' ), true ) ) : ?><button hidden class="button" type="button" data-campaign-operation="retry" data-job="<?php echo esc_attr( $row['id'] ); ?>">Retry Image</button><?php endif; ?></td></tr>
	<?php endforeach; ?>
	</tbody></table></div>
	<div class="osbg-actions">
		<?php if ( $after ) : ?><a href="<?php echo esc_url( Admin::url( 'osbg-bulk', array( 'campaign' => $id ) ) ); ?>">First page</a><?php endif; ?>
		<?php if ( count( $rows ) > 25 ) : ?><a href="<?php echo esc_url( Admin::url( 'osbg-bulk', array( 'campaign' => $id, 'after' => $rows[24]['id'] ) ) ); ?>">Next page</a><?php endif; ?>
	</div>
	<?php endif; ?>
</section>
