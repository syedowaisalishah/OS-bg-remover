<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;
$config = json_decode( $campaign['config'], true );
$after = absint( Security::value( $_GET, 'after' ) );
$rows = Campaigns::jobs( $id, $after, 26 );
$report = Campaigns::report( $campaign );
$counts = $report['counts'];
$waiting = ( $counts['pending'] ?? 0 ) + ( $counts['preview'] ?? 0 );
$trouble = ( $counts['failed'] ?? 0 ) + ( $counts['conflict'] ?? 0 );
$actions = array(
	'scan' => 'Find the photos',
	'start' => 'Whiten these gallery photos',
	'pause' => 'Pause',
	'resume' => 'Continue',
	'cancel' => 'Stop',
	'retry' => 'Try the failed photos again',
	'restore' => 'Put the original photos back',
);
$story = match ( $campaign['status'] ) {
	'scanning' => 'Finding gallery photos. Front photos are skipped.',
	'ready' => 'Found the gallery photos. Front photos are not in this list.',
	'queued', 'processing' => 'Whitening gallery photos. Leave this page open.',
	'completed' => 'Finished. Front photos were left as they were.',
	'completed_errors' => 'Finished. A few gallery photos need a look.',
	'paused' => 'Paused. Photos already whitened stay whitened.',
	'cancelled' => 'Stopped. Photos already whitened stay whitened.',
	default => Admin::plain_status( $campaign['status'] ),
};
?>
<section class="osbg-card">
	<div class="osbg-card-title"><h2><?php echo esc_html( $campaign['name'] ); ?></h2><a href="<?php echo esc_url( Admin::url( 'osbg-bulk' ) ); ?>">Back</a></div>
	<p class="osbg-status-line" data-campaign-status><?php echo esc_html( $story ); ?></p>
	<progress data-campaign-progress value="<?php echo esc_attr( $report['percent'] ); ?>" max="100" aria-label="Gallery photos finished"></progress>
	<div class="osbg-metrics" data-campaign-metrics>
		<div class="osbg-card"><div class="osbg-label">Front photos kept</div><strong><?php echo esc_html( number_format_i18n( (int) ( $report['scan']['featured'] ?? 0 ) ) ); ?></strong></div>
		<div class="osbg-card"><div class="osbg-label">Gallery photos done</div><strong><?php echo esc_html( number_format_i18n( (int) ( $counts['completed'] ?? 0 ) ) ); ?></strong></div>
		<div class="osbg-card"><div class="osbg-label">Still waiting</div><strong><?php echo esc_html( number_format_i18n( $waiting ) ); ?></strong></div>
		<div class="osbg-card"><div class="osbg-label">Needs a look</div><strong><?php echo esc_html( number_format_i18n( $trouble ) ); ?></strong></div>
	</div>
	<p data-campaign-estimates><?php echo esc_html( sprintf( '%s of %s gallery photos have a white background.', number_format_i18n( (int) ( $counts['completed'] ?? 0 ) ), number_format_i18n( (int) $report['eligible'] ) ) ); ?></p>
	<div class="osbg-actions">
		<?php foreach ( $actions as $operation => $label ) : ?>
			<button <?php echo 'start' === $operation && 'ready' === $campaign['status'] ? '' : 'hidden'; ?> type="button" class="button <?php echo 'start' === $operation ? 'button-primary' : ''; ?>" data-campaign-operation="<?php echo esc_attr( $operation ); ?>"><?php echo esc_html( $label ); ?></button>
		<?php endforeach; ?>
		<a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'osbg_campaign_csv', 'campaign' => $id ), admin_url( 'admin-post.php' ) ), 'osbg_campaign_csv' ) ); ?>">Download a report</a>
	</div>
</section>
<section class="osbg-card osbg-campaign-card">
	<div class="osbg-card-title"><h2>Gallery photos</h2><a href="<?php echo esc_url( Admin::url( 'osbg-bulk', array( 'campaign' => $id, 'after' => $after ) ) ); ?>">Refresh</a></div>
	<?php if ( ! $rows ) : ?><p class="osbg-empty">No gallery photos on this page yet.</p><?php else : ?>
	<div class="osbg-table-scroll"><table class="widefat striped">
	<thead><tr><th>Product</th><th>Photo</th><th>White background</th><th>Status</th><th></th></tr></thead>
	<tbody>
	<?php foreach ( array_slice( $rows, 0, 25 ) as $row ) : ?>
		<?php if ( ! current_user_can( 'edit_post', (int) $row['product_id'] ) ) { continue; } ?>
		<tr><td><a href="<?php echo esc_url( Admin::url( 'osbg-woocommerce', array( 'osbg_product' => $row['product_id'] ) ) ); ?>"><?php echo esc_html( get_the_title( (int) $row['product_id'] ) ); ?></a></td>
		<td><?php echo esc_html( 'Photo ' . $row['original_id'] ); ?></td>
		<td><?php echo esc_html( $row['processed_id'] ? 'Photo ' . $row['processed_id'] : '—' ); ?></td>
		<td><?php echo esc_html( Admin::plain_status( $row['status'] ) ); ?></td>
		<td><?php echo esc_html( $row['error'] ); ?>
		<?php if ( in_array( $row['status'], array( 'failed', 'conflict' ), true ) ) : ?><button hidden class="button" type="button" data-campaign-operation="retry" data-job="<?php echo esc_attr( $row['id'] ); ?>">Try again</button><?php endif; ?></td></tr>
	<?php endforeach; ?>
	</tbody></table></div>
	<div class="osbg-actions">
		<?php if ( $after ) : ?><a href="<?php echo esc_url( Admin::url( 'osbg-bulk', array( 'campaign' => $id ) ) ); ?>">First page</a><?php endif; ?>
		<?php if ( count( $rows ) > 25 ) : ?><a href="<?php echo esc_url( Admin::url( 'osbg-bulk', array( 'campaign' => $id, 'after' => $rows[24]['id'] ) ) ); ?>">Next page</a><?php endif; ?>
	</div>
	<?php endif; ?>
</section>
