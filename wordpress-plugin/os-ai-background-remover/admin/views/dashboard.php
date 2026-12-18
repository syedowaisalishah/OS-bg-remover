<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;
$counts = Database::counts();
$rows = Database::history( 1, 5 );
$ready = is_array( $connection ) && ! empty( $connection['connected'] );
?>
<section class="osbg-card osbg-start">
	<h2>Whiten every gallery photo</h2>
	<ol class="osbg-steps">
		<li>The front photo on each product stays exactly as it is.</li>
		<li>The second photo, the third photo, and every later gallery photo gets a white background.</li>
		<li>Leave the next page open until it says finished.</li>
	</ol>
	<?php if ( current_user_can( 'manage_options' ) ) : ?>
		<a class="button button-primary" href="<?php echo esc_url( Admin::url( 'osbg-bulk' ) ); ?>">Whiten the store</a>
	<?php endif; ?>
	<p class="osbg-muted"><a href="<?php echo esc_url( Admin::url( 'osbg-single' ) ); ?>">Try one photo first</a><?php if ( current_user_can( 'manage_woocommerce' ) ) : ?> · <a href="<?php echo esc_url( Admin::url( 'osbg-woocommerce' ) ); ?>">Do one product</a><?php endif; ?></p>
</section>
<div class="osbg-metrics">
	<div class="osbg-card"><div class="osbg-label">Photos finished</div><strong><?php echo esc_html( number_format_i18n( $counts['completed'] ) ); ?></strong></div>
	<div class="osbg-card"><div class="osbg-label">Could not finish</div><strong><?php echo esc_html( number_format_i18n( $counts['failed'] ) ); ?></strong></div>
	<div class="osbg-card"><div class="osbg-label">Connection</div><strong><?php echo $ready ? 'Ready' : 'Not connected'; ?></strong></div>
</div>
<div class="osbg-grid">
	<section class="osbg-card">
		<h2>Connection</h2>
		<?php require DIR . '/admin/views/connection.php'; ?>
	</section>
	<section class="osbg-card">
		<h2>What stays untouched</h2>
		<ul class="osbg-rules">
			<li>The product image on the shop and product page</li>
			<li>Variation images</li>
			<li>The original file of every gallery photo</li>
		</ul>
		<p class="osbg-muted">A whitened gallery photo is a new file. The original photo stays in the Media Library.</p>
	</section>
</div>
<section class="osbg-card">
	<div class="osbg-card-title"><h2>Recent processing</h2><a href="<?php echo esc_url( Admin::url( 'osbg-history' ) ); ?>">View history</a></div>
	<?php require DIR . '/admin/views/history-table.php'; ?>
</section>
