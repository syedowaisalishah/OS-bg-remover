<?php
/**
 * Run with WP-CLI eval-file --user=osbg_admin on the OSBG Phase 4 Test site.
 * The separate gallery-backend.py fixture is required for this suite.
 */

use OSBG\Gallery_Jobs as Jobs;
use OSBG\Gallery_Queue as Queue;
use OSBG\Gallery_Eligibility as Eligibility;

if ( 'OSBG Phase 4 Test' !== get_bloginfo( 'name' ) || ! current_user_can( 'manage_options' ) ) {
	throw new RuntimeException( 'Use the disposable WordPress test site and its administrator.' );
}

function osbg_verify( bool $condition, string $label ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}
}

function osbg_picture( string $title, bool $fail = false ): int {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$file = wp_tempnam( $title . '.jpg' );
	$picture = imagecreatetruecolor( 360, 240 );
	imagefill( $picture, 0, 0, imagecolorallocate( $picture, $fail ? 245 : 20, 90, 120 ) );
	imagejpeg( $picture, $file, 95 );
	imagedestroy( $picture );
	$id = media_handle_sideload( array( 'name' => $title . '.jpg', 'tmp_name' => $file ), 0, $title );
	osbg_verify( ! is_wp_error( $id ), 'Fixture image could not be saved.' );
	update_post_meta( $id, '_wp_attachment_image_alt', $title . ' alt' );
	return $id;
}

function osbg_product( string $name, int $featured, array $gallery, bool $variable = false ): int {
	$product = $variable ? new WC_Product_Variable() : new WC_Product_Simple();
	$product->set_name( $name );
	$product->set_sku( sanitize_title( $name ) . '-' . wp_generate_password( 6, false ) );
	$product->set_status( 'publish' );
	$product->set_image_id( $featured );
	$product->set_gallery_image_ids( $gallery );
	$product->set_regular_price( '20' );
	return $product->save();
}

function osbg_drain( int $number ): void {
	for ( $i = 0; $i < $number; ++$i ) {
		Queue::run();
	}
}

$settings = OSBG\Settings::get();
$settings['key'] = 'osbg-local-test-key';
$settings['url'] = 'http://127.0.0.1:5000';
$settings['wc_background'] = '#FFFFFF';
$settings['wc_retries'] = 0;
update_option( OSBG\Settings::OPTION, $settings );

$featured = osbg_picture( 'phase4-featured' );
$images = array_map( 'osbg_picture', array( 'phase4-first', 'phase4-second', 'phase4-third', 'phase4-fourth' ) );
$original_path = get_attached_file( $images[0] );
$checksum = hash_file( 'sha256', $original_path );
$featured_checksum = hash_file( 'sha256', get_attached_file( $featured ) );
$product = osbg_product( 'Phase 4 standard gallery', $featured, $images );
$shared = osbg_product( 'Phase 4 shared featured', $images[0], array() );
osbg_verify( 4 === Queue::enqueue( $product ), 'Four jobs were not scheduled.' );
osbg_verify( 0 === Queue::enqueue( $product ), 'Duplicate pending jobs were admitted.' );
osbg_verify( as_has_scheduled_action( Queue::HOOK, array(), Queue::GROUP ), 'Action Scheduler action is missing.' );
osbg_drain( 4 );
$current = wc_get_product( $product );
$processed = Eligibility::gallery( $current );
osbg_verify( count( $processed ) === 4 && ! array_intersect( $images, $processed ), 'The four gallery references were not replaced: ' . wp_json_encode( Jobs::rows( $product ) ) );
foreach ( $processed as $index => $id ) {
	osbg_verify( (int) get_post_meta( $id, '_osbg_original_id', true ) === $images[ $index ], 'Gallery order or mapping changed.' );
	$jpeg = imagecreatefromjpeg( get_attached_file( $id ) );
	osbg_verify( 360 === imagesx( $jpeg ) && 240 === imagesy( $jpeg ) && 0xffffff === imagecolorat( $jpeg, 0, 0 ), 'Expected white JPEG and unchanged dimensions.' );
	osbg_verify( get_post_meta( $id, '_wp_attachment_image_alt', true ) === get_post_meta( $images[ $index ], '_wp_attachment_image_alt', true ), 'Alt text was not copied.' );
	osbg_verify( ! empty( wp_get_attachment_metadata( $id )['sizes'] ), 'Attachment sizes were not generated.' );
}
osbg_verify( $featured === (int) $current->get_image_id( 'edit' ) && $featured_checksum === hash_file( 'sha256', get_attached_file( $featured ) ), 'Featured image changed.' );
osbg_verify( (int) wc_get_product( $shared )->get_image_id( 'edit' ) === $images[0] && $checksum === hash_file( 'sha256', $original_path ), 'Shared featured attachment changed.' );
osbg_verify( 0 === Queue::enqueue( $shared ) && 0 === Queue::enqueue( $product ), 'A product with no eligible gallery was queued.' );
osbg_verify( 'Completed' === Jobs::summary( $product )['status'], 'Incorrect completed status.' );
echo "Standard product, featured preservation, shared image, thumbnails, white output and duplicate queue prevention verified.\n";

$additional = osbg_picture( 'phase4-manual-addition' );
$current->set_gallery_image_ids( array( $processed[2], $additional, $processed[0], $processed[1] ) );
$current->save();
$restored = Queue::restore( $product );
osbg_verify( 3 === $restored['count'] && Eligibility::gallery( wc_get_product( $product ) ) === array( $images[2], $additional, $images[0], $images[1] ), 'Restore overwrote newer gallery changes.' );
osbg_verify( 1 === Queue::enqueue( $product, $images[0] ), 'Restored image could not be queued.' );
osbg_drain( 1 );
osbg_verify( in_array( $processed[0], Eligibility::gallery( wc_get_product( $product ) ), true ), 'Saved result was not reused.' );

$failure = osbg_picture( 'phase4-backend-rejection', true );
$partial = osbg_product( 'Phase 4 partial gallery', $featured, array( $featured, $images[1], $failure ) );
osbg_verify( 2 === Queue::enqueue( $partial ), 'Featured image was queued or other images were missed.' );
osbg_drain( 2 );
osbg_verify( Eligibility::gallery( wc_get_product( $partial ) ) === array( $featured, $processed[1], $failure ), 'Failed or featured gallery entries changed.' );
osbg_verify( 'Partially Processed' === Jobs::summary( $partial )['status'], 'Partial status is invalid.' );

$concurrent_label = 'Phase 4 concurrent gallery ' . wp_generate_password( 8, false );
$concurrent = osbg_product( $concurrent_label, $featured, array( $images[1], $images[2] ) );
osbg_verify( 2 === Queue::enqueue( $concurrent ), 'Concurrent fixture queue failed.' );
$edited = wc_get_product( $concurrent );
$edited->set_gallery_image_ids( array( $additional, $images[1] ) );
$edited->save();
osbg_drain( 2 );
osbg_verify( Eligibility::gallery( wc_get_product( $concurrent ) ) === array( $additional, $processed[1] ), 'A queued job replayed stale gallery references.' );
osbg_verify( 1 === Jobs::summary( $concurrent )['counts']['conflict'], 'Removed attachment did not produce a conflict.' );

$race = osbg_product( 'Phase 4 compare-and-swap', $featured, array( $images[0] ) );
$inject_edit = static function ( $value, $post, $field ) use ( $race, $additional, &$inject_edit ) {
	if ( $race === (int) $post && '_product_image_gallery' === $field ) {
		remove_filter( 'update_post_metadata', $inject_edit, 5 );
		global $wpdb;
		// Simulate a separate connection that bypasses this request's metadata hooks.
		$wpdb->update( $wpdb->postmeta, array( 'meta_value' => (string) $additional ), array( 'post_id' => $race, 'meta_key' => '_product_image_gallery' ) );
		wp_cache_delete( $race, 'post_meta' );
	}
	return $value;
};
add_filter( 'update_post_metadata', $inject_edit, 5, 3 );
osbg_verify( 1 === Queue::enqueue( $race ), 'Race fixture was not queued.' );
osbg_drain( 1 );
remove_filter( 'update_post_metadata', $inject_edit, 5 );
osbg_verify( Eligibility::gallery( wc_get_product( $race ) ) === array( $additional ) && 1 === Jobs::summary( $race )['counts']['conflict'], 'A concurrent gallery write was overwritten.' );

$variable = osbg_product( 'Phase 4 variable gallery', $featured, array( $images[2], $images[3] ), true );
$variation = new WC_Product_Variation();
$variation->set_parent_id( $variable );
$variation->set_image_id( $images[3] );
$variation->set_regular_price( '20' );
$variation_id = $variation->save();
osbg_verify( 1 === Queue::enqueue( $variable ), 'Protected variation was queued.' );
osbg_drain( 1 );
osbg_verify( Eligibility::gallery( wc_get_product( $variable ) ) === array( $processed[2], $images[3] ), 'Variation gallery reference changed.' );
osbg_verify( $images[3] === (int) wc_get_product( $variation_id )->get_image_id( 'edit' ), 'Variation image changed.' );
osbg_verify( 1 === OSBG\Product_Scanner::page( array( 'name_search' => $concurrent_label ) )['total'], 'Product name search failed.' );
osbg_verify( 1 === OSBG\Product_Scanner::page( array( 'sku_search' => wc_get_product( $variable )->get_sku() ) )['total'], 'SKU search failed.' );
osbg_verify( OSBG\Product_Scanner::page( array( 'processing' => 'Completed' ) )['total'] >= 1, 'Processing filter failed.' );
echo "Restoration, reuse, partial failure, concurrent gallery edits, variable products and discovery verified.\n";

$cancel = osbg_product( 'Phase 4 cancelled gallery', $featured, array( $additional ) );
osbg_verify( 1 === Queue::enqueue( $cancel ) && 1 === Queue::cancel( $cancel ), 'Pending job cancellation failed.' );
osbg_drain( 1 );
osbg_verify( array( $additional ) === Eligibility::gallery( wc_get_product( $cancel ) ), 'Cancelled job changed the product.' );
$subscriber = wp_insert_user( array( 'user_login' => 'osbg_suite_' . wp_generate_password( 8, false ), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
$admin = get_current_user_id();
wp_set_current_user( $subscriber );
osbg_verify( is_wp_error( Queue::enqueue( $product ) ) && is_wp_error( Queue::restore( $product ) ), 'Unauthorized user changed a product.' );
wp_set_current_user( $admin );
echo "Cancellation and unauthorized service calls verified.\n";
echo wp_json_encode( array( 'product' => $partial, 'featured' => $featured, 'processed' => $processed[1], 'offline_source' => $additional ) ) . "\n";
