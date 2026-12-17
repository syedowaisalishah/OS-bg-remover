<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;
$counts = Database::counts();
$rows = Database::history( 1, 5 );
$ready = is_array( $connection ) && ! empty( $connection['connected'] );
?>
<ol class="osbg-flow">
	<li>
		<span>1</span>
		<div>
			<h2>Connect the backend</h2>
			<p>WordPress sends photos to your own server. It does not call a paid background service.</p>
			<a class="button <?php echo $ready ? '' : 'button-primary'; ?>" href="<?php echo esc_url( Admin::url( 'osbg-settings' ) ); ?>"><?php echo $ready ? 'Connection saved' : 'Add the backend'; ?></a>
		</div>
	</li>
	<li>
		<span>2</span>
		<div>
			<h2>Try one photo</h2>
			<p>Check the white background on a sample before you touch the catalog. Use Fast — U²-Net.</p>
			<a class="button" href="<?php echo esc_url( Admin::url( 'osbg-single' ) ); ?>">Remove backgrounds from photos</a>
		</div>
	</li>
	<li>
		<span>3</span>
		<div>
			<h2>Whiten the galleries</h2>
			<p>Put the shop photo in Product image. Put the other photos in the product gallery. Only the gallery is processed.</p>
			<?php if ( current_user_can( 'manage_woocommerce' ) ) : ?>
				<a class="button" href="<?php echo esc_url( Admin::url( 'osbg-woocommerce' ) ); ?>">One product</a>
			<?php endif; ?>
			<?php if ( current_user_can( 'manage_options' ) ) : ?>
				<a class="button button-primary" href="<?php echo esc_url( Admin::url( 'osbg-bulk' ) ); ?>">Whole store</a>
			<?php endif; ?>
		</div>
	</li>
</ol>
<div class="osbg-metrics">
	<div class="osbg-card"><div class="osbg-label">Processing requests</div><strong><?php echo esc_html( number_format_i18n( array_sum( $counts ) ) ); ?></strong></div>
	<div class="osbg-card"><div class="osbg-label">Completed</div><strong><?php echo esc_html( number_format_i18n( $counts['completed'] ) ); ?></strong></div>
	<div class="osbg-card"><div class="osbg-label">Failed</div><strong><?php echo esc_html( number_format_i18n( $counts['failed'] ) ); ?></strong></div>
	<div class="osbg-card"><div class="osbg-label">WooCommerce</div><strong><?php echo WooCommerce::available() ? 'Available' : 'Unavailable'; ?></strong></div>
</div>
<div class="osbg-grid">
	<section class="osbg-card">
		<h2>Backend</h2>
		<?php require DIR . '/admin/views/connection.php'; ?>
	</section>
	<section class="osbg-card">
		<h2>What stays untouched</h2>
		<ul class="osbg-rules">
			<li>The product image on the shop and product page</li>
			<li>Variation images</li>
			<li>The original file of every gallery photo</li>
		</ul>
		<p class="osbg-muted">A processed gallery photo is a new Media Library file with a white background.</p>
	</section>
</div>
<section class="osbg-card">
	<div class="osbg-card-title"><h2>Recent processing</h2><a href="<?php echo esc_url( Admin::url( 'osbg-history' ) ); ?>">View history</a></div>
	<?php require DIR . '/admin/views/history-table.php'; ?>
</section>
