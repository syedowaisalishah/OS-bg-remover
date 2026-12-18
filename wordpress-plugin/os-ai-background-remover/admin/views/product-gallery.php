<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

$product = Gallery_Eligibility::product( $product_id );
if ( is_wp_error( $product ) ) {
	echo '<p class="osbg-notice">' . esc_html( $product->get_error_message() ) . '</p>';
	return;
}
$gallery = Gallery_Eligibility::gallery( $product );
$protected = Gallery_Eligibility::protected( $product );
$featured = (int) $product->get_image_id( 'edit' );
$jobs = Gallery_Jobs::rows( $product_id );
$by_source = array_column( $jobs, null, 'original_id' );
$maps = array_column( Gallery_Jobs::restorable( $product_id ), null, 'processed_id' );
$eligible = count( array_filter( $gallery, static fn( $image ) => ! is_wp_error( Gallery_Eligibility::image( $image, $protected ) ) ) );
$summary = Gallery_Jobs::summary( $product_id );
$history_page = min( 10000, max( 1, absint( Security::value( $_GET, 'history_page' ) ) ) );
$history = Gallery_Jobs::rows( $product_id, 20, ( $history_page - 1 ) * 20 );
?>
<div data-osbg-gallery="<?php echo esc_attr( $product_id ); ?>" data-refresh>
<section class="osbg-card">
	<div class="osbg-card-title"><h2><?php echo esc_html( $product->get_name() ); ?></h2><a href="<?php echo esc_url( Admin::url( 'osbg-woocommerce' ) ); ?>">All products</a></div>
	<p><?php echo esc_html( '#' . $product_id . ' · ' . $product->get_type() . ' · SKU ' . ( $product->get_sku() ?: '—' ) . ' · ' . wp_strip_all_tags( wc_get_product_category_list( $product_id ) ) ); ?></p>
	<a href="<?php echo esc_url( get_edit_post_link( $product_id, 'raw' ) ); ?>">Edit Product</a>
	<?php Gallery_Admin::summary( $summary ); ?>
	<div class="osbg-actions">
		<button class="button button-primary" type="button" data-operation="queue" <?php disabled( 0, $eligible ); ?>>Whiten these gallery photos</button>
		<?php if ( $summary['counts']['failed'] + $summary['counts']['conflict'] ) : ?><button type="button" class="button" data-operation="retry">Try the failed photos again</button><?php endif; ?>
		<?php if ( $summary['counts']['pending'] ) : ?><button type="button" class="button" data-operation="cancel">Stop photos still waiting</button><?php endif; ?>
		<?php if ( array_intersect( $gallery, array_keys( $maps ) ) ) : ?><button type="button" class="button" data-operation="restore">Put the original photos back</button><?php endif; ?>
	</div>
	<p class="osbg-status" data-gallery-feedback role="status"></p>
</section>
<section class="osbg-card">
	<h2>Front photo — left as it is</h2>
	<div class="osbg-featured">
		<?php echo wp_kses_post( wp_get_attachment_image( $featured, array( 80, 80 ) ) ); ?>
		<span><?php echo esc_html( $featured ? 'This photo stays exactly as it is.' : 'This product has no front photo yet. Add one in Product image before whitening the gallery.' ); ?></span>
	</div>
	<?php $variation_ids = array_diff( $protected, array( $featured ) ); ?>
	<?php if ( $variation_ids ) : ?><p>Variation photos stay as they are too.</p><?php endif; ?>
</section>
<section class="osbg-card">
	<h2>Gallery photos — these get a white background</h2>
	<?php if ( ! $gallery ) : ?><p class="osbg-empty">This product has no gallery images.</p><?php endif; ?>
	<div class="osbg-gallery">
	<?php foreach ( $gallery as $id ) : ?>
		<?php
		$mapping = $maps[ $id ] ?? null;
		$original = $mapping ? (int) $mapping['original_id'] : $id;
		$info = Gallery_Eligibility::image( $original, $protected );
		$job = $by_source[ $original ] ?? null;
		$locked = in_array( $id, $protected, true );
		$active = in_array( $job['status'] ?? '', array( 'pending', 'processing' ), true );
		?>
		<article class="osbg-gallery-item">
			<?php echo wp_kses_post( wp_get_attachment_image( $id, 'medium' ) ); ?>
			<strong><?php echo esc_html( 'Photo ' . $id ); ?></strong>
			<?php
			$path = Media::path( $id );
			$actual = is_wp_error( $path ) ? $path : Security::image( $path, Security::MAX_OUTPUT );
			if ( ! is_wp_error( $actual ) ) {
				echo '<span>' . esc_html( $actual['width'] . ' × ' . $actual['height'] . ' px · ' . size_format( $actual['bytes'] ) ) . '</span>';
			}
			?>
			<span class="osbg-badge" data-gallery-image="<?php echo esc_attr( $original ); ?>"><?php echo esc_html( $locked ? 'Stays as it is' : ( $job ? Admin::plain_status( $job['status'] ) : ( is_wp_error( $info ) ? $info->get_error_message() : 'Ready' ) ) ); ?></span>
			<?php if ( $job && $job['error'] ) : ?><span><?php echo esc_html( $job['error'] ); ?></span><?php endif; ?>
			<?php if ( $mapping ) : ?>
				<details><summary>Compare</summary>
					<p>Original #<?php echo esc_html( (string) $original ); ?></p>
					<?php echo wp_kses_post( wp_get_attachment_image( $original, 'medium' ) ); ?>
					<p>Processed #<?php echo esc_html( (string) $id ); ?></p>
					<?php echo wp_kses_post( wp_get_attachment_image( $id, 'medium' ) ); ?>
				</details>
				<?php if ( ! $locked ) : ?><button class="button" type="button" data-operation="restore" data-image="<?php echo esc_attr( $id ); ?>">Put the original back</button><?php endif; ?>
			<?php elseif ( ! $locked && ! $active && ! is_wp_error( $info ) ) : ?>
				<?php foreach ( Database::mappings( $original ) as $mapped ) : ?>
					<?php if ( 'attachment' === get_post_type( $mapped ) && current_user_can( 'edit_post', $mapped ) ) : ?>
						<a href="<?php echo esc_url( get_edit_post_link( $mapped, 'raw' ) ); ?>"><?php echo esc_html( 'Processed attachment #' . $mapped ); ?></a>
					<?php endif; ?>
				<?php endforeach; ?>
				<button class="button" type="button" data-operation="queue" data-image="<?php echo esc_attr( $id ); ?>">Whiten this photo</button>
			<?php endif; ?>
		</article>
	<?php endforeach; ?>
	</div>
</section>
<section class="osbg-card">
	<h2>What happened to these photos</h2>
	<?php if ( ! $history ) : ?><p>No gallery jobs yet.</p><?php else : ?>
	<div class="osbg-table-scroll"><table class="widefat striped">
		<thead><tr><th>Photo</th><th>White background</th><th>Status</th><th>Tries</th><th>Time</th><th>Updated</th></tr></thead>
		<tbody>
		<?php foreach ( $history as $job ) : ?>
			<tr><td><?php echo esc_html( '#' . $job['original_id'] . ' · position ' . ( (int) $job['position'] + 1 ) ); ?></td>
			<td><?php echo esc_html( $job['processed_id'] ? '#' . $job['processed_id'] : '—' ); ?></td>
			<td><?php echo esc_html( Admin::plain_status( $job['status'] ) . ( $job['error'] ? ' · ' . $job['error'] : '' ) ); ?></td>
			<td><?php echo esc_html( $job['attempts'] ); ?></td>
			<td><?php echo esc_html( $job['duration_ms'] ? number_format_i18n( $job['duration_ms'] / 1000, 2 ) . ' s' : '—' ); ?></td>
			<td><?php echo esc_html( $job['updated_at'] ); ?></td></tr>
		<?php endforeach; ?>
		</tbody>
	</table></div>
	<nav class="osbg-actions" aria-label="Gallery history pages">
		<?php if ( $history_page > 1 ) : ?><a href="<?php echo esc_url( Admin::url( 'osbg-woocommerce', array( 'osbg_product' => $product_id, 'history_page' => $history_page - 1 ) ) ); ?>">Previous</a><?php endif; ?>
		<?php if ( Gallery_Jobs::count( $product_id ) > $history_page * 20 ) : ?><a href="<?php echo esc_url( Admin::url( 'osbg-woocommerce', array( 'osbg_product' => $product_id, 'history_page' => $history_page + 1 ) ) ); ?>">Next</a><?php endif; ?>
	</nav>
	<?php endif; ?>
</section>
</div>
