<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

final class Product_Scanner {
	const STATUSES = array( 'publish', 'draft', 'private', 'pending', 'future' );
	const PROCESSING = array( 'Not Processed', 'Pending', 'Processing', 'Partially Processed', 'Completed', 'Failed', 'Restored' );

	public static function page( array $input ): array {
		$status = Security::value( $input, 'product_status' );
		$processing = Security::value( $input, 'processing' );
		$query = array(
			'status' => in_array( $status, self::STATUSES, true ) ? array( $status ) : self::STATUSES,
			'type' => array( 'simple', 'variable', 'grouped', 'external' ),
			'limit' => 12, 'page' => max( 1, absint( Security::value( $input, 'product_page' ) ) ),
			'paginate' => true, 'orderby' => 'title', 'order' => 'ASC',
			'osbg_name' => sanitize_text_field( wp_unslash( Security::value( $input, 'name_search' ) ) ),
			'osbg_status' => in_array( $processing, self::PROCESSING, true ) ? $processing : '',
		);
		$sku = sanitize_text_field( wp_unslash( Security::value( $input, 'sku_search' ) ) );
		if ( '' !== $sku ) {
			$query['sku'] = $sku;
		}
		$category = sanitize_title( Security::value( $input, 'category' ) );
		if ( $category ) {
			$query['category'] = array( $category );
		}
		$filter = static function ( array $args, array $vars ): array {
			if ( ! isset( $vars['osbg_name'], $vars['osbg_status'] ) ) {
				return $args;
			}
			$args['s'] = $vars['osbg_name'];
			$args['search_columns'] = array( 'post_title' );
			$args['perm'] = 'editable';
			if ( ! current_user_can( 'edit_others_products' ) ) {
				$args['author'] = get_current_user_id();
			}
			if ( $vars['osbg_status'] ) {
				$test = array( 'key' => '_osbg_gallery_status', 'value' => $vars['osbg_status'] );
				$args['meta_query'][] = 'Not Processed' === $vars['osbg_status']
					? array( 'relation' => 'OR', $test, array( 'key' => '_osbg_gallery_status', 'compare' => 'NOT EXISTS' ) ) : $test;
			}
			return $args;
		};
		add_filter( 'woocommerce_product_data_store_cpt_get_products_query', $filter, 10, 2 );
		try {
			$result = wc_get_products( $query );
		} finally {
			remove_filter( 'woocommerce_product_data_store_cpt_get_products_query', $filter, 10 );
		}
		return array(
			'products' => array_filter( $result->products, static fn( $product ) => current_user_can( 'edit_post', $product->get_id() ) ),
			'total' => (int) $result->total, 'pages' => (int) $result->max_num_pages, 'page' => $query['page'],
		);
	}
}
