<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

final class WooCommerce {
	public static function available(): bool {
		return function_exists( 'wc_get_product' );
	}

	public static function exclusion( int $attachment, int $featured, array $variations ): string {
		if ( $attachment === $featured ) {
			return 'Protected featured image';
		}
		if ( in_array( $attachment, $variations, true ) ) {
			return 'Protected variation image';
		}
		$path = Media::path( $attachment );
		if ( is_wp_error( $path ) ) {
			return $path->get_error_message();
		}
		$info = Security::image( $path, Security::upload_limit() );
		return is_wp_error( $info ) ? $info->get_error_message() : '';
	}

	public static function inspect( int $id ) {
		if ( ! self::available() ) {
			return new \WP_Error( 'woocommerce_missing', 'WooCommerce is unavailable.' );
		}
		if ( ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'edit_post', $id ) ) {
			return new \WP_Error( 'forbidden', 'You cannot inspect this product.' );
		}
		$product = wc_get_product( $id );
		if ( ! $product || $product->is_type( 'variation' ) || 'trash' === $product->get_status( 'edit' ) ) {
			return new \WP_Error( 'product_missing', 'Choose an existing WooCommerce product.' );
		}
		// Use edit context to read stored references before display filters.
		$featured = (int) $product->get_image_id( 'edit' );
		$variations = array();
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child ) {
				$variation = wc_get_product( $child );
				if ( $variation && $variation->get_image_id( 'edit' ) ) {
					$variations[] = (int) $variation->get_image_id( 'edit' );
				}
			}
		}
		$variations = array_values( array_unique( $variations ) );
		$gallery = array();
		foreach ( $product->get_gallery_image_ids( 'edit' ) as $attachment ) {
			$attachment = (int) $attachment;
			$gallery[] = array(
				'id' => $attachment, 'exclusion' => self::exclusion( $attachment, $featured, $variations ),
				'mappings' => array_filter( Database::mappings( $attachment ), static fn( $id ) => 'attachment' === get_post_type( $id ) && current_user_can( 'edit_post', $id ) ),
			);
		}
		return array(
			'id' => $id, 'name' => $product->get_name( 'edit' ), 'type' => $product->get_type(),
			'featured' => $featured, 'variations' => $variations, 'gallery' => $gallery,
		);
	}
}
