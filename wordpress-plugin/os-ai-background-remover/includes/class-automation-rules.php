<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

final class Automation_Rules {
	const OPTION = 'osbg_automation_policy';
	const PRODUCT = '_osbg_automation_product';
	const SUPPRESSION = '_osbg_restore_suppressed_';

	public static function settings(): array {
		return array_replace( array(
			'state' => 'disabled', 'owner' => 0, 'epoch' => 0,
			'new' => true, 'update' => true, 'csv' => true, 'rest' => true, 'sources' => true,
			'statuses' => array( 'publish' ), 'include' => array(), 'exclude' => array(), 'products' => array(),
			'children' => true, 'category_rules' => array(),
			'background' => '#ffffff', 'model' => 'birefnet-general-lite', 'format' => 'JPEG', 'quality' => 95,
			'debounce' => 30, 'interval' => 6, 'retries' => 3, 'reserve' => 256, 'notifications' => true, 'email' => false,
		), (array) get_option( self::OPTION, array() ) );
	}

	public static function product_settings( int $id ): array {
		return array_replace( array( 'mode' => 'global', 'exclude' => array() ), (array) get_post_meta( $id, self::PRODUCT, true ) );
	}

	public static function suppress( int $product, int $original ): bool {
		$path = Media::path( $original );
		return (bool) add_post_meta( $product, self::SUPPRESSION . $original, array(
			'checksum' => is_wp_error( $path ) ? '' : (string) hash_file( 'sha256', $path ),
			'restored_at' => Gallery_Jobs::now(),
			'excluded' => true,
		), true );
	}

	public static function unsuppress( int $product, int $original ): void {
		delete_post_meta( $product, self::SUPPRESSION . $original );
	}

	public static function suppressed( int $product, int $original ): bool {
		return (bool) get_post_meta( $product, self::SUPPRESSION . $original, true );
	}

	public static function as_owner( array $policy, callable $callback ) {
		$previous = get_current_user_id();
		wp_set_current_user( (int) $policy['owner'] );
		try {
			if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'upload_files' ) ) {
				return new \WP_Error( 'automation_owner', 'The automation owner no longer has permission. Save the automation rules as an administrator.' );
			}
			return $callback();
		} finally {
			wp_set_current_user( $previous );
		}
	}

	public static function options( $product, array $policy ) {
		$id = $product->get_id();
		$local = self::product_settings( $id );
		if ( 'disabled' === $policy['state'] || 'disable' === $local['mode'] || in_array( $id, array_map( 'intval', (array) $policy['products'] ), true )
			|| ! in_array( $product->get_status( 'edit' ), $policy['statuses'], true )
			|| ! in_array( $product->get_type(), array( 'simple', 'variable', 'grouped', 'external' ), true ) ) {
			return new \WP_Error( 'automation_excluded', 'This product is excluded from automatic processing.' );
		}
		$categories = array_map( 'intval', $product->get_category_ids( 'edit' ) );
		sort( $categories );
		$scope = $categories;
		if ( $policy['children'] ) {
			$ancestors = array();
			foreach ( $categories as $category ) {
				$ancestors = array_merge( $ancestors, get_ancestors( $category, 'product_cat', 'taxonomy' ) );
			}
			sort( $ancestors );
			$scope = array_merge( $scope, $ancestors );
		}
		if ( array_intersect( $scope, $policy['exclude'] )
			|| ( 'enable' !== $local['mode'] && $policy['include'] && ! array_intersect( $scope, $policy['include'] ) ) ) {
			return new \WP_Error( 'automation_excluded', 'A category rule excludes this product.' );
		}
		$model = $policy['model'];
		$background = $policy['background'];
		// Direct category matches take precedence; ties use the lowest term ID.
		foreach ( array_unique( $scope ) as $category ) {
			if ( isset( $policy['category_rules'][ $category ] ) ) {
				$model = $policy['category_rules'][ $category ]['model'];
				$background = $policy['category_rules'][ $category ]['background'];
				break;
			}
		}
		$format = isset( Security::FORMATS[ $policy['format'] ] ) ? $policy['format'] : 'JPEG';
		$quality = (int) $policy['quality'];
		return Image_Processor::options( array(
			'model' => $model, 'background' => $background, 'format' => $format,
			'quality' => (string) ( $quality >= 1 && $quality <= 100 ? $quality : 95 ),
		) );
	}

	public static function eligible_reference( int $product, int $original, int $reference ): bool {
		$excluded = self::product_settings( $product )['exclude'];
		return ! self::suppressed( $product, $original ) && ! in_array( $original, $excluded, true ) && ! in_array( $reference, $excluded, true );
	}

	public static function fingerprint( array $options ): string {
		$revision = defined( 'OSBG_MODEL_REVISION' ) ? (string) OSBG_MODEL_REVISION : '';
		return hash( 'sha256', wp_json_encode( $options ) . ':' . $revision . ':' . Settings::get()['url'] );
	}

	public static function job( $product, array $job, bool $commit = false ) {
		// The final policy check runs under the same advisory lock as dashboard policy changes.
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		$policy = self::settings();
		if ( 'disabled' === $policy['state'] || (int) $job['user_id'] !== (int) $policy['owner']
			|| ( $commit && (int) ( $job['policy_epoch'] ?? -1 ) !== (int) $policy['epoch'] )
			|| ! current_user_can( 'manage_options' ) || ! current_user_can( 'upload_files' ) ) {
			return new \WP_Error( 'automation_disabled', 'Automation was disabled or its owner changed.' );
		}
		$event = $job['event_source'];
		if ( isset( $policy[ $event ] ) && ! $policy[ $event ] ) {
			return new \WP_Error( 'automation_excluded', 'This event source is disabled.' );
		}
		$options = self::options( $product, $policy );
		if ( is_wp_error( $options ) || ! self::eligible_reference( $product->get_id(), (int) $job['original_id'], (int) $job['source_ref'] )
			|| ! hash_equals( $job['config_hash'], self::fingerprint( $options ) ) ) {
			return new \WP_Error( 'automation_excluded', 'The product, source or saved processing rules changed.' );
		}
		return true;
	}
}
