<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

if ( ! WooCommerce::available() ) {
	echo '<section class="osbg-card"><h2>WooCommerce is unavailable</h2><p>Manual image processing is available from Remove Background.</p></section>';
	return;
}

$product_id = absint( Security::value( $_GET, 'osbg_product' ) );
if ( $product_id ) {
	require DIR . '/admin/views/product-gallery.php';
	return;
}
$listing = Product_Scanner::page( $_GET );
$cards = array( 'Products with galleries' => 0, 'Gallery photos ready' => 0, 'Already whitened' => 0, 'Waiting' => 0, 'Needs a look' => 0, 'Products finished' => 0 );
$rows = array();
foreach ( $listing['products'] as $product ) {
	$id = $product->get_id();
	$gallery = Gallery_Eligibility::gallery( $product );
	$protected = Gallery_Eligibility::protected( $product );
	$summary = Gallery_Jobs::summary( $id );
	$processed = count( array_filter( Gallery_Jobs::rows( $id ), static fn( $job ) => 'completed' === $job['status'] && in_array( (int) $job['processed_id'], $gallery, true ) ) );
	$eligible = count( array_filter( $gallery, static fn( $image ) => ! is_wp_error( Gallery_Eligibility::image( $image, $protected ) ) ) );
	$cards['Products with galleries'] += (int) (bool) $gallery;
	$cards['Gallery photos ready'] += $eligible;
	$cards['Already whitened'] += $processed;
	$cards['Waiting'] += $summary['counts']['pending'];
	$cards['Needs a look'] += $summary['counts']['failed'] + $summary['counts']['conflict'];
	$cards['Products finished'] += (int) ( 'Completed' === $summary['status'] );
	$rows[] = array( $product, $gallery, $summary, $processed, $eligible );
}
$categories = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true, 'number' => 200 ) );
?>
<section class="osbg-card">
	<h2>One product at a time</h2>
	<p class="osbg-lead">Open a product, then whiten its gallery. The front photo stays as it is.</p>
	<form class="osbg-fields" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
		<input type="hidden" name="page" value="osbg-woocommerce">
		<label>Product name<input name="name_search" value="<?php echo esc_attr( Security::value( $_GET, 'name_search' ) ); ?>"></label>
		<label>SKU<input name="sku_search" value="<?php echo esc_attr( Security::value( $_GET, 'sku_search' ) ); ?>"></label>
		<label>Category<select name="category"><option value="">All categories</option>
			<?php foreach ( is_array( $categories ) ? $categories : array() as $term ) : ?>
				<option value="<?php echo esc_attr( $term->slug ); ?>" <?php selected( Security::value( $_GET, 'category' ), $term->slug ); ?>><?php echo esc_html( $term->name ); ?></option>
			<?php endforeach; ?>
		</select></label>
		<label>Product status<select name="product_status"><option value="">All product statuses</option>
			<?php foreach ( Product_Scanner::STATUSES as $status ) : ?>
				<option <?php selected( Security::value( $_GET, 'product_status' ), $status ); ?>><?php echo esc_html( $status ); ?></option>
			<?php endforeach; ?>
		</select></label>
		<label>Processing status<select name="processing"><option value="">All processing statuses</option>
			<?php foreach ( Product_Scanner::PROCESSING as $status ) : ?>
				<option <?php selected( Security::value( $_GET, 'processing' ), $status ); ?>><?php echo esc_html( $status ); ?></option>
			<?php endforeach; ?>
		</select></label>
		<div class="osbg-actions"><button class="button button-primary">Find Products</button></div>
	</form>
</section>
<p><?php echo esc_html( sprintf( '%s matching products. Gallery and job totals below cover this page.', number_format_i18n( $listing['total'] ) ) ); ?></p>
<div class="osbg-metrics">
	<?php foreach ( $cards as $label => $count ) : ?>
		<div class="osbg-card"><div class="osbg-label"><?php echo esc_html( $label ); ?></div><strong><?php echo esc_html( number_format_i18n( $count ) ); ?></strong></div>
	<?php endforeach; ?>
</div>
<section class="osbg-card">
	<?php if ( ! $rows ) : ?><p class="osbg-empty">No accessible products match these filters.</p><?php else : ?>
	<div class="osbg-table-scroll"><table class="widefat striped">
		<thead><tr><th>Product</th><th>SKU</th><th>Category</th><th>Front photo</th><th>Gallery</th><th>Whitened</th><th>Status</th><th></th></tr></thead>
		<tbody>
		<?php foreach ( $rows as [$product, $gallery, $summary, $processed, $eligible] ) : ?>
			<?php $id = $product->get_id(); $url = Admin::url( 'osbg-woocommerce', array( 'osbg_product' => $id ) ); ?>
			<tr data-osbg-gallery="<?php echo esc_attr( $id ); ?>">
				<td><?php echo wp_kses_post( wp_get_attachment_image( $product->get_image_id( 'edit' ), array( 44, 44 ) ) ); ?><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $product->get_name() . ' · #' . $id ); ?></a></td>
				<td><?php echo esc_html( $product->get_sku() ?: '—' ); ?></td>
				<td><?php echo esc_html( wp_strip_all_tags( wc_get_product_category_list( $id ) ) ); ?></td>
				<td><?php echo $product->get_image_id( 'edit' ) ? 'Stays as it is' : 'No front photo'; ?></td>
				<td><?php echo esc_html( (string) count( $gallery ) ); ?></td><td><?php echo esc_html( (string) $processed ); ?></td>
				<td><?php Gallery_Admin::summary( $summary ); ?><p data-gallery-feedback role="status"></p></td>
				<td><div class="osbg-actions">
					<a href="<?php echo esc_url( $url ); ?>">Open</a>
					<?php if ( $eligible ) : ?><button class="button" type="button" data-operation="queue">Whiten gallery</button><?php endif; ?>
					<?php if ( $summary['counts']['failed'] + $summary['counts']['conflict'] ) : ?><button class="button" type="button" data-operation="retry">Try again</button><?php endif; ?>
					<?php if ( $processed ) : ?><button class="button" type="button" data-operation="restore">Put originals back</button><?php endif; ?>
				</div></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table></div>
	<?php endif; ?>
	<?php
	$args = array_intersect_key( wp_unslash( $_GET ), array_flip( array( 'name_search', 'sku_search', 'category', 'product_status', 'processing' ) ) );
	$args = array_map( static fn( $value ) => is_string( $value ) ? sanitize_text_field( $value ) : '', $args );
	?>
	<nav class="osbg-actions" aria-label="Product pages">
		<?php if ( $listing['page'] > 1 ) : ?><a class="button" href="<?php echo esc_url( Admin::url( 'osbg-woocommerce', $args + array( 'product_page' => $listing['page'] - 1 ) ) ); ?>">Previous</a><?php endif; ?>
		<?php if ( $listing['page'] < $listing['pages'] ) : ?><a class="button" href="<?php echo esc_url( Admin::url( 'osbg-woocommerce', $args + array( 'product_page' => $listing['page'] + 1 ) ) ); ?>">Next</a><?php endif; ?>
	</nav>
</section>
