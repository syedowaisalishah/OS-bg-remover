<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

final class Gallery_Eligibility {
	public static function product( int $id ) {
		if ( ! WooCommerce::available() ) {
			return new \WP_Error( 'woocommerce_missing', 'WooCommerce is unavailable.' );
		}
		if ( ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'edit_post', $id ) ) {
			return new \WP_Error( 'forbidden', 'You cannot change this product.' );
		}
		// Avoid stale attachment references from earlier in a worker request.
		wp_cache_delete( $id, 'post_meta' );
		$product = wc_get_product( $id );
		return $product && ! $product->is_type( 'variation' ) && 'trash' !== $product->get_status( 'edit' )
			? $product : new \WP_Error( 'product_missing', 'The product is unavailable.' );
	}

	public static function gallery( $product ): array {
		return array_map( 'intval', $product->get_gallery_image_ids( 'edit' ) );
	}

	public static function protected( $product ): array {
		$ids = array( (int) $product->get_image_id( 'edit' ) );
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $id ) {
				$variation = wc_get_product( $id );
				if ( $variation ) {
					$ids[] = (int) $variation->get_image_id( 'edit' );
				}
			}
		}
		return array_unique( array_filter( $ids ) );
	}

	public static function image( int $id, array $protected ) {
		if ( ! current_user_can( 'edit_post', $id ) || ! current_user_can( 'upload_files' ) ) {
			return new \WP_Error( 'forbidden', 'You cannot process this attachment.' );
		}
		return self::source( $id, $protected );
	}

	public static function source( int $id, array $protected ) {
		if ( in_array( $id, $protected, true ) ) {
			return new \WP_Error( 'protected', 'Protected featured or variation image.' );
		}
		if ( get_post_meta( $id, '_osbg_generated', true ) || get_post_meta( $id, '_osbg_original_id', true ) || get_post_meta( $id, '_osbg_fingerprint', true ) ) {
			return new \WP_Error( 'already_processed', 'Already processed. Restore the original to apply different settings.' );
		}
		$path = Media::path( $id );
		if ( is_wp_error( $path ) ) {
			return $path;
		}
		$info = Security::image( $path, Security::upload_limit() );
		return is_wp_error( $info ) ? $info : $info + array( 'path' => $path );
	}
}
