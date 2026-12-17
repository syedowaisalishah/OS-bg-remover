<?php
/**
 * Run with WordPress CLI eval-file on a disposable WooCommerce site.
 * Set OSBG_TEST_IMAGE to the path of a JPEG fixture.
 */

$fixture = getenv( 'OSBG_TEST_IMAGE' );
if ( ! $fixture || ! is_file( $fixture ) || ! function_exists( 'wc_get_product' ) || 'OSBG Disposable Test' !== get_bloginfo( 'name' ) ) {
	throw new RuntimeException( 'A disposable WooCommerce test site and JPEG fixture are required.' );
}

function osbg_fixture_attachment( string $fixture, string $name ): int {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$temp = wp_tempnam( 'fixture.jpg' );
	copy( $fixture, $temp );
	$id = media_handle_sideload( array( 'name' => $name . '.jpg', 'tmp_name' => $temp ), 0, null, array(
		'post_title' => $name, 'post_excerpt' => 'Original caption', 'post_content' => 'Original description',
	) );
	if ( is_wp_error( $id ) ) {
		throw new RuntimeException( $id->get_error_message() );
	}
	update_post_meta( $id, '_wp_attachment_image_alt', 'Original alt text' );
	return $id;
}

$featured = osbg_fixture_attachment( $fixture, 'Featured fixture' );
$gallery = osbg_fixture_attachment( $fixture, 'Gallery fixture' );
$variation = osbg_fixture_attachment( $fixture, 'Variation fixture' );
$product = new WC_Product_Variable();
$product->set_name( 'OSBG gallery fixture' );
$product->set_status( 'publish' );
$product->set_image_id( $featured );
$product->set_gallery_image_ids( array( $featured, $gallery, $variation ) );
$product_id = $product->save();
$child = new WC_Product_Variation();
$child->set_parent_id( $product_id );
$child->set_status( 'publish' );
$child->set_image_id( $variation );
$child->set_regular_price( '10' );
$child->save();
$shared = new WC_Product_Simple();
$shared->set_name( 'OSBG shared featured fixture' );
$shared->set_status( 'publish' );
$shared->set_image_id( $gallery );
$shared_id = $shared->save();

echo wp_json_encode( array(
	'product' => $product_id, 'shared' => $shared_id, 'featured' => $featured, 'gallery' => $gallery,
	'variation' => $variation, 'sha256' => hash_file( 'sha256', get_attached_file( $gallery ) ),
) );
