<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;
if ( ! Bulk_Admin::allowed() || ! WooCommerce::available() ) {
	printf(
		'<p class="osbg-notice">Store campaigns require WooCommerce and store administrator permissions. <a href="%s">Process a batch of photos</a>.</p>',
		esc_url( Admin::url( 'osbg-single' ) )
	);
	return;
}
$id = absint( Security::value( $_GET, 'campaign' ) );
$campaign = $id ? Campaigns::get( $id ) : null;
if ( $id && ! $campaign ) {
	echo '<p class="osbg-notice">Campaign not found.</p>';
	return;
}
$space = Bulk_Queue::space();
$product_counts = ! $campaign ? wp_count_posts( 'product' ) : null;
?>
<div data-osbg-bulk data-campaign="<?php echo esc_attr( $id ); ?>">
<p class="osbg-status" data-bulk-feedback role="status" aria-live="polite"></p>
<?php if ( $campaign ) : ?>
	<?php require DIR . '/admin/views/campaign-details.php'; ?>
<?php else : ?>
	<section class="osbg-card">
		<h2>Whiten every gallery</h2>
		<ol class="osbg-steps">
			<li>Finds every product in the store.</li>
			<li>Leaves each front photo exactly as it is.</li>
			<li>Gives every other gallery photo a white background.</li>
		</ol>
		<p><?php echo esc_html( sprintf( '%s products are in the store. Leave the next page open until it says finished.', number_format_i18n( (int) $product_counts->publish + (int) $product_counts->draft + (int) $product_counts->private ) ) ); ?></p>
		<button type="button" class="button button-primary" data-whiten-store>Whiten every gallery photo</button>
		<details>
		<summary>Choose a few products instead</summary>
		<p>Use this when you do not want the whole store. Front photos and variation photos still stay as they are.</p>
		<p><?php echo esc_html( null === $space ? 'Available upload storage could not be verified.' : 'Available upload storage · ' . size_format( $space ) ); ?></p>
		<form data-campaign-create>
			<div class="osbg-fields">
				<label>Campaign name<input name="name" maxlength="150" placeholder="Store gallery backgrounds"></label>
				<label>Scope<select name="scope"><option value="store">Entire store</option><option value="products">Selected products</option><option value="categories">Selected categories</option></select></label>
				<div data-scope="products" class="osbg-full" hidden>
					<div class="osbg-actions"><label>Find products<input type="search" data-product-search></label><button type="button" class="button" data-search-products>Search</button></div>
					<div data-product-results></div><div data-selected-products></div>
				</div>
				<div data-scope="categories" class="osbg-full" hidden>
					<label>Categories
					<select name="categories[]" multiple size="5">
					<?php $categories = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) ); ?>
					<?php foreach ( is_array( $categories ) ? $categories : array() as $category ) : ?>
						<option value="<?php echo esc_attr( $category->term_id ); ?>"><?php echo esc_html( $category->name ); ?></option>
					<?php endforeach; ?>
					</select></label>
					<label class="osbg-check"><input type="checkbox" name="children" value="1" checked> Include child categories</label>
				</div>
				<label>Image selection<select name="mode"><option value="unprocessed">Unprocessed gallery references</option><option value="failed">Previously failed images</option><option value="reprocess">Reprocess existing results from originals</option></select></label>
				<label>Product statuses<select name="statuses[]" multiple size="3"><option value="publish" selected>Published</option><option value="draft" selected>Draft</option><option value="private" selected>Private</option></select></label>
				<label>Product types<select name="types[]" multiple size="4"><option selected value="simple">Simple</option><option selected value="variable">Variable</option><option selected value="grouped">Grouped</option><option selected value="external">External</option></select></label>
				<label>Background<input type="color" name="background" value="#ffffff"></label>
				<label>AI model<select name="model"><?php foreach ( Settings::models() as $model => $label ) : ?><option value="<?php echo esc_attr( $model ); ?>" <?php selected( $model, 'u2net-product' ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
				<label>Output format<select name="format"><option>JPEG</option><option>PNG</option><option>WEBP</option></select></label>
				<label>Quality<input type="number" name="quality" value="95" min="1" max="100" required></label>
				<label>Width in pixels<input type="number" name="width" min="1" max="16383" placeholder="Original"></label>
				<label>Height in pixels<input type="number" name="height" min="1" max="16383" placeholder="Original"></label>
				<label>Scan batch size<input type="number" name="batch" min="1" max="100" value="50" required></label>
				<label>Maximum retries<input type="number" name="retries" min="0" max="3" value="3" required></label>
				<label>Initial retry delay (seconds)<input type="number" name="retry_delay" min="10" max="600" value="30" required></label>
				<label>Backend timeout (seconds)<input type="number" name="timeout" min="10" max="300" value="180" required></label>
				<label>Minimum free upload storage (MiB)<input type="number" name="reserve_mb" min="0" max="102400" value="256" required></label>
				<label>Earliest processing time (UTC)<input type="datetime-local" name="schedule"></label>
			</div>
			<p><?php echo esc_html( sprintf( 'AI concurrency limit for this site: %d.', Bulk_Queue::concurrency() ) ); ?></p>
			<button type="submit" class="button button-primary" data-create-mode="create">Scan Entire Store</button>
			<button type="submit" class="button" data-create-mode="draft">Save Draft</button>
		</form>
		</details>
	</section>
	<?php $page_number = max( 1, absint( Security::value( $_GET, 'campaign_page' ) ) ); $campaigns = Campaigns::listing( $page_number ); ?>
	<section class="osbg-card osbg-campaign-card">
		<h2>Earlier runs</h2>
		<?php if ( ! $campaigns ) : ?><p class="osbg-empty">No store runs yet.</p><?php endif; ?>
		<ul>
		<?php foreach ( array_slice( $campaigns, 0, 20 ) as $row ) : ?>
			<li><a href="<?php echo esc_url( Admin::url( 'osbg-bulk', array( 'campaign' => $row['id'] ) ) ); ?>"><?php echo esc_html( $row['name'] ); ?></a> · <?php echo esc_html( Admin::plain_status( $row['status'] ) ); ?></li>
		<?php endforeach; ?>
		</ul>
		<?php if ( $page_number > 1 ) : ?><a class="button" href="<?php echo esc_url( Admin::url( 'osbg-bulk', array( 'campaign_page' => $page_number - 1 ) ) ); ?>">Previous</a><?php endif; ?>
		<?php if ( count( $campaigns ) > 20 ) : ?><a class="button" href="<?php echo esc_url( Admin::url( 'osbg-bulk', array( 'campaign_page' => $page_number + 1 ) ) ); ?>">Next</a><?php endif; ?>
	</section>
<?php endif; ?>
</div>
