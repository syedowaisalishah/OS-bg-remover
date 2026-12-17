<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

final class Restoration_Manager {
	public static function preview( string $mode, array $scope ): array {
		global $wpdb;
		$items = array();
		$scope['mode'] = $mode;
		if ( 'version' === $mode ) {
			$scope['version'] = (int) ( $scope['version'] ?: $scope['job'] );
			$scope['job'] = 0;
			if ( ! $scope['product'] && $scope['version'] ) {
				$scope['product'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM %i WHERE id=%d', Reliability::versions(), $scope['version'] ) );
			}
		}
		foreach ( self::products( $mode, $scope ) as $product ) {
			foreach ( self::inspect( (int) $product, $scope ) as $item ) {
				$items[] = $item;
				if ( count( $items ) >= 200 ) {
					break 2;
				}
			}
		}
		$wpdb->insert( Reliability::runs(), array(
			'user_id' => get_current_user_id(), 'mode' => $mode, 'status' => 'preview',
			'scope' => wp_json_encode( $scope ), 'report' => wp_json_encode( $items ),
			'created_at' => Gallery_Jobs::now(), 'updated_at' => Gallery_Jobs::now(),
		) );
		$run_id = (int) $wpdb->insert_id;
		Reliability::audit( 'restore_preview', 'info', 'Restoration dry run created ' . count( $items ) . ' rows.', 0, 0, (int) ( $scope['campaign'] ?? 0 ) );
		return array( 'id' => $run_id, 'items' => $items );
	}

	public static function run( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', Reliability::runs(), $id ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}
		$row['items'] = json_decode( $row['report'], true ) ?: array();
		$row['scope'] = json_decode( $row['scope'], true ) ?: array();
		return $row;
	}

	public static function confirm( int $id, bool $include_modified, string $phrase = '' ): bool {
		global $wpdb;
		$run = self::run( $id );
		if ( ! $run || 'preview' !== $run['status'] || (int) $run['user_id'] !== get_current_user_id() ) {
			return false;
		}
		if ( 'store' === ( $run['scope']['mode'] ?? $run['mode'] ) && 'RESTORE STORE' !== $phrase ) {
			return false;
		}
		$items = array();
		foreach ( $run['items'] as $item ) {
			if ( 'modified' === $item['state'] && $include_modified ) {
				$item['state'] = 'ready';
				$item['reason'] = 'Administrator accepted the changed original.';
			}
			$items[] = $item;
		}
		$wpdb->update( Reliability::runs(), array(
			'status' => 'queued', 'report' => wp_json_encode( $items ), 'updated_at' => Gallery_Jobs::now(),
		), array( 'id' => $id, 'status' => 'preview' ) );
		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + 2, Reliability::RESTORE, array( 'run' => $id ), Reliability::GROUP );
		}
		Reliability::audit( 'restore_confirmed', 'warning', 'Restoration run ' . $id . ' was confirmed.', 0, 0, (int) ( $run['scope']['campaign'] ?? 0 ) );
		return true;
	}

	public static function execute( int $id ): void {
		global $wpdb;
		$run = self::run( $id );
		if ( ! $run || ! in_array( $run['status'], array( 'queued', 'running' ), true ) ) {
			return;
		}
		$wpdb->update( Reliability::runs(), array( 'status' => 'running', 'updated_at' => Gallery_Jobs::now() ), array( 'id' => $id ) );
		$items = $run['items'];
		$cursor = (int) $run['cursor_item'];
		$processed = 0;
		for ( $index = $cursor; $index < count( $items ) && $processed < 15; $index++ ) {
			$items[ $index ] = self::apply( $items[ $index ] );
			$cursor = $index + 1;
			++$processed;
		}
		$status = $cursor >= count( $items ) ? 'completed' : 'running';
		$wpdb->update( Reliability::runs(), array(
			'status' => $status, 'cursor_item' => $cursor, 'report' => wp_json_encode( $items ), 'updated_at' => Gallery_Jobs::now(),
		), array( 'id' => $id ) );
		if ( 'running' === $status && function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + 2, Reliability::RESTORE, array( 'run' => $id ), Reliability::GROUP );
		}
	}

	private static function products( string $mode, array $scope ): array {
		global $wpdb;
		return match ( $mode ) {
			'product', 'version' => array( (int) ( $scope['product'] ?? 0 ) ),
			'products' => array_map( 'intval', (array) ( $scope['products'] ?? array() ) ),
			'job' => array( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM %i WHERE id=%d', Gallery_Jobs::table(), (int) ( $scope['job'] ?? 0 ) ) ) ),
			'campaign' => array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
				"SELECT DISTINCT product_id FROM %i WHERE campaign_id=%d AND status='completed' ORDER BY product_id LIMIT 200",
				Gallery_Jobs::table(), (int) ( $scope['campaign'] ?? 0 )
			) ) ),
			'category' => self::category_products( (int) ( $scope['category'] ?? 0 ) ),
			default => array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
				"SELECT DISTINCT product_id FROM %i WHERE status='completed' AND processed_id>0 ORDER BY product_id LIMIT 200", Gallery_Jobs::table()
			) ) ),
		};
	}

	private static function category_products( int $term ): array {
		$category = $term ? get_term( $term, 'product_cat' ) : null;
		if ( ! $category || is_wp_error( $category ) || ! function_exists( 'wc_get_products' ) ) {
			return array();
		}
		return wc_get_products( array(
			'return' => 'ids', 'limit' => 200, 'status' => array( 'publish', 'draft', 'private' ), 'category' => array( $category->slug ),
		) );
	}

	private static function inspect( int $product_id, array $scope ): array {
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : false;
		if ( ! $product ) {
			return array();
		}
		$gallery = array_map( 'intval', $product->get_gallery_image_ids( 'edit' ) );
		$featured = (int) $product->get_image_id( 'edit' );
		$jobs = 'version' === ( $scope['mode'] ?? '' ) ? self::version_jobs( (int) $scope['version'], $product_id ) : Gallery_Jobs::restorable( $product_id );
		if ( ! empty( $scope['job'] ) ) {
			$jobs = array_values( array_filter( $jobs, static fn( $job ) => (int) $job['id'] === (int) $scope['job'] ) );
		}
		if ( ! empty( $scope['campaign'] ) ) {
			$jobs = array_values( array_filter( $jobs, static fn( $job ) => (int) $job['campaign_id'] === (int) $scope['campaign'] ) );
		}
		$items = array();
		foreach ( $jobs as $job ) {
			$processed = (int) $job['processed_id'];
			$original = (int) $job['original_id'];
			$item = array(
				'product_id' => $product_id, 'job_id' => (int) $job['id'], 'original_id' => $original,
				'processed_id' => $processed, 'state' => 'ready', 'reason' => 'Eligible.',
			);
			$path = 'attachment' === get_post_type( $original ) ? Media::path( $original ) : new \WP_Error( 'missing_attachment', 'Missing.' );
			$checksum = is_wp_error( $path ) ? '' : (string) hash_file( 'sha256', $path );
			if ( ! in_array( $processed, $gallery, true ) ) {
				$item['state'] = 'skip';
				$item['reason'] = 'The processed image is no longer in this gallery.';
			} elseif ( $processed === $featured || $original === $featured ) {
				$item['state'] = 'conflict';
				$item['reason'] = 'Featured image protection blocked restoration.';
			} elseif ( is_wp_error( $path ) ) {
				$item['state'] = 'missing';
				$item['reason'] = 'The original attachment or file is missing.';
			} elseif ( ! hash_equals( (string) $job['original_checksum'], $checksum ) ) {
				$item['state'] = 'modified';
				$item['reason'] = 'The original file checksum changed after processing.';
			}
			$items[] = $item;
		}
		return $items;
	}

	private static function version_jobs( int $version, int $product ): array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d AND product_id=%d', Reliability::versions(), $version, $product ), ARRAY_A );
		$mapping = $row ? json_decode( $row['mappings'], true ) : array();
		if ( empty( $mapping['job_id'] ) ) {
			return array();
		}
		$job = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', Gallery_Jobs::table(), (int) $mapping['job_id'] ), ARRAY_A );
		return $job ? array( $job ) : array();
	}

	private static function apply( array $item ): array {
		global $wpdb;
		if ( 'ready' !== $item['state'] ) {
			return $item;
		}
		Reliability::checkpoint( 'during_restore' );
		$job = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', Gallery_Jobs::table(), (int) $item['job_id'] ), ARRAY_A );
		if ( ! $job ) {
			$item['state'] = 'conflict';
			$item['reason'] = 'The job record no longer exists.';
			return $item;
		}
		if ( 'attachment' !== get_post_type( (int) $job['original_id'] ) ) {
			$recovered = self::recover_original( $job );
			if ( is_wp_error( $recovered ) ) {
				$item['state'] = 'conflict';
				$item['reason'] = $recovered->get_error_message();
				return $item;
			}
			$job['original_id'] = $recovered;
		}
		$result = Gallery_Replacer::replace( $job, true );
		if ( is_wp_error( $result ) ) {
			$item['state'] = 'conflict';
			$item['reason'] = $result->get_error_message();
			return $item;
		}
		Gallery_Jobs::transition( $job, 'restored', array( 'restored_at' => Gallery_Jobs::now() ) );
		Gallery_Jobs::index( (int) $job['product_id'] );
		$item['state'] = 'restored';
		$item['reason'] = 'Original reference restored.';
		return $item;
	}

	private static function recover_original( array $job ) {
		$file = Backup_Manager::file( (string) $job['original_checksum'] );
		if ( is_wp_error( $file ) ) {
			return new \WP_Error( 'backup_missing', 'The original is missing and no verified physical backup is available. The current gallery image was kept.' );
		}
		$copy = Backup_Manager::temp_copy( $file );
		if ( is_wp_error( $copy ) ) {
			return $copy;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$id = media_handle_sideload( array( 'name' => 'restored-' . substr( $job['original_checksum'], 0, 12 ) . '.' . pathinfo( $file, PATHINFO_EXTENSION ), 'tmp_name' => $copy ), 0 );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		update_post_meta( $id, '_osbg_restored_backup', $job['original_checksum'] );
		Reliability::audit( 'backup_recovered', 'warning', 'A missing original was recovered from a verified physical backup.', (int) $job['product_id'], (int) $job['id'] );
		return (int) $id;
	}
}
