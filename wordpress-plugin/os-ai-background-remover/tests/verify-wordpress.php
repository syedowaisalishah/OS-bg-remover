<?php
/**
 * Run with WP-CLI eval-file on the disposable site after browser.cjs.
 * Set OSBG_FIXTURES and OSBG_BROWSER_RESULT to the test JSON paths.
 */

if ( 'OSBG Disposable Test' !== get_bloginfo( 'name' ) ) {
	throw new RuntimeException( 'Run this check on the disposable test site.' );
}
$fixture = json_decode( file_get_contents( getenv( 'OSBG_FIXTURES' ) ), true, 512, JSON_THROW_ON_ERROR );
$result = json_decode( file_get_contents( getenv( 'OSBG_BROWSER_RESULT' ) ), true, 512, JSON_THROW_ON_ERROR );
$verify = static function ( bool $condition, string $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
};
$source = get_post( $fixture['gallery'] );
$saved = get_post( $result['saved'] );
$meta = wp_get_attachment_metadata( $saved->ID );
$verify( $source->ID !== $saved->ID, 'The result is not a new attachment.' );
$verify( get_attached_file( $source->ID ) !== get_attached_file( $saved->ID ), 'The result overwrote the source path.' );
$verify( hash_file( 'sha256', get_attached_file( $source->ID ) ) === $fixture['sha256'], 'Source bytes were modified.' );
$verify( (int) get_post_meta( $saved->ID, '_osbg_original_id', true ) === $source->ID, 'Source mapping is missing.' );
$verify( $source->post_title === $saved->post_title && $source->post_excerpt === $saved->post_excerpt && $source->post_content === $saved->post_content, 'Attachment fields were not copied.' );
$verify( get_post_meta( $source->ID, '_wp_attachment_image_alt', true ) === get_post_meta( $saved->ID, '_wp_attachment_image_alt', true ), 'Alt text was not copied.' );
$verify( ! empty( $meta['sizes']['thumbnail'] ) && 640 === $meta['width'] && 640 === $meta['height'], 'Image metadata or thumbnails are missing.' );
$product = wc_get_product( $fixture['product'] );
$shared = wc_get_product( $fixture['shared'] );
$verify( (int) $product->get_image_id( 'edit' ) === $fixture['featured'], 'Featured reference changed.' );
$verify( array_map( 'intval', $product->get_gallery_image_ids( 'edit' ) ) === array( $fixture['featured'], $fixture['gallery'], $fixture['variation'] ), 'Gallery references changed.' );
$verify( (int) $shared->get_image_id( 'edit' ) === $fixture['gallery'], 'Shared featured reference changed.' );
$verify( in_array( $saved->ID, OSBG\Database::mappings( $source->ID ), true ), 'Saved attachment mapping is missing from history.' );
foreach ( array( '127.0.0.1', '192.168.0.3', '169.254.169.254', '100.100.100.100', '198.18.1.1', '224.0.0.1' ) as $unsafe ) {
	$verify( ! OSBG\Security::public_ip( $unsafe ), 'Unsafe address admitted.' );
}
$verify( OSBG\Security::public_ip( '1.1.1.1' ), 'Public address rejected.' );
foreach ( array( 'https://example.com@localhost', 'https://example.com/api', 'http://example.com', 'https://example.com:8080', 'https://127.0.0.1' ) as $unsafe ) {
	$verify( is_wp_error( OSBG\Security::origin( $unsafe ) ), 'Unsafe origin admitted.' );
}
echo "Original bytes, copied metadata, thumbnails, gallery order, shared featured references and URL validation verified.\n";
