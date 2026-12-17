<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

final class Gallery_Jobs {
	const VERSION = '5';
	const SCHEMA = 'osbg_gallery_schema';

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'osbg_gallery_jobs';
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint unsigned NOT NULL AUTO_INCREMENT,
			product_id bigint unsigned NOT NULL,
			user_id bigint unsigned NOT NULL,
			original_id bigint unsigned NOT NULL,
			campaign_id bigint unsigned NOT NULL DEFAULT 0,
			campaign_key varchar(64) DEFAULT NULL,
			auto_key char(64) DEFAULT NULL,
			event_source varchar(20) NOT NULL DEFAULT '',
			source_ref bigint unsigned NOT NULL DEFAULT 0,
			reused tinyint unsigned NOT NULL DEFAULT 0,
			storage_bytes bigint unsigned NOT NULL DEFAULT 0,
			error_code varchar(64) NOT NULL DEFAULT '',
			lease_until datetime DEFAULT NULL,
			processed_id bigint unsigned NOT NULL DEFAULT 0,
			active_key varchar(64) DEFAULT NULL,
			original_checksum char(64) NOT NULL,
			config_hash char(64) NOT NULL,
			options text NOT NULL,
			position int unsigned NOT NULL,
			status varchar(16) NOT NULL,
			priority smallint unsigned NOT NULL DEFAULT 50,
			checkpoint varchar(32) NOT NULL DEFAULT '',
			lock_token varchar(32) DEFAULT NULL,
			attempts int unsigned NOT NULL DEFAULT 0,
			max_retries int unsigned NOT NULL DEFAULT 3,
			error varchar(255) NOT NULL DEFAULT '',
			duration_ms int unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			available_at datetime NOT NULL,
			completed_at datetime DEFAULT NULL,
			restored_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY active_key (active_key),
			UNIQUE KEY campaign_key (campaign_key),
			UNIQUE KEY auto_key (auto_key),
			KEY automatic_ready (event_source,status,available_at,id),
			KEY campaign_status (campaign_id,status,available_at,id),
			KEY campaign_source (campaign_id,original_id),
			KEY ready (status,available_at,id),
			KEY priority_ready (status,priority,available_at,id),
			KEY product (product_id,id),
			KEY product_status (product_id,status,processed_id)
		) " . $wpdb->get_charset_collate() . ';' );
		if ( 'priority' === $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', self::table(), 'priority' ) ) ) {
			update_option( self::SCHEMA, self::VERSION, false );
		}
	}

	public static function now(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}

	public static function enqueue( array $fields ): bool {
		global $wpdb;
		$now = self::now();
		return 1 === $wpdb->query( $wpdb->prepare(
			'INSERT INTO %i (product_id,user_id,original_id,active_key,original_checksum,config_hash,options,position,priority,status,max_retries,created_at,updated_at,available_at)
			VALUES (%d,%d,%d,%s,%s,%s,%s,%d,%d,%s,%d,%s,%s,%s)
			ON DUPLICATE KEY UPDATE id = id',
			self::table(), $fields['product_id'], get_current_user_id(), $fields['original_id'],
			$fields['product_id'] . ':' . $fields['original_id'], $fields['original_checksum'], $fields['config_hash'],
			$fields['options'], $fields['position'], 20, 'pending', $fields['max_retries'], $now, $now, $now
		) );
	}

	public static function next(): ?array {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare(
			'SELECT * FROM %i WHERE campaign_id = 0 AND event_source = %s AND status = %s AND available_at <= %s ORDER BY IF(available_at < %s, 25, priority) ASC, available_at, id LIMIT 1',
			self::table(), '', 'pending', self::now(), gmdate( 'Y-m-d H:i:s', time() - 900 )
		), ARRAY_A );
	}

	public static function rows( int $product, int $limit = 0, int $offset = 0 ): array {
		global $wpdb;
		if ( $limit ) {
			return $wpdb->get_results( $wpdb->prepare(
				'SELECT * FROM %i WHERE product_id = %d AND status NOT IN (%s,%s) ORDER BY id DESC LIMIT %d OFFSET %d', self::table(), $product, 'preview', 'excluded', $limit, $offset
			), ARRAY_A ) ?: array();
		}
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT j.* FROM %i j INNER JOIN (SELECT MAX(id) AS id FROM %i WHERE product_id = %d AND status NOT IN ('preview','excluded') GROUP BY original_id) latest ON latest.id = j.id",
			self::table(), self::table(), $product
		), ARRAY_A ) ?: array();
	}

	public static function transition( array $job, string $status, array $data = array() ): bool {
		global $wpdb;
		$fields = array( 'status' => $status, 'updated_at' => self::now() ) + $data;
		if ( 'processing' !== $status ) {
			$fields['lock_token'] = null;
		}
		if ( ! in_array( $status, array( 'pending', 'processing' ), true ) ) {
			$fields['active_key'] = null;
			if ( in_array( $status, array( 'completed', 'cancelled', 'skipped', 'restored' ), true ) ) {
				$fields['auto_key'] = null;
			}
			$fields['completed_at'] = $job['completed_at'] ?? self::now();
		}
		return 1 === $wpdb->update( self::table(), $fields, array( 'id' => (int) $job['id'], 'status' => $job['status'] ) );
	}

	public static function recover(): array {
		global $wpdb;
		// The caller holds the worker lock, so an old processing lease has no live owner.
		return $wpdb->get_results( $wpdb->prepare(
			'SELECT * FROM %i WHERE campaign_id = 0 AND event_source = %s AND status = %s AND updated_at < %s ORDER BY id LIMIT 20',
			self::table(), '', 'processing', gmdate( 'Y-m-d H:i:s', time() - 600 )
		), ARRAY_A ) ?: array();
	}

	public static function restorable( int $product ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT j.* FROM %i j INNER JOIN (
				SELECT MAX(id) AS id FROM %i WHERE product_id=%d AND processed_id>0 AND status IN ('completed','restored','restore_conflict')
				GROUP BY processed_id
			) latest ON latest.id=j.id WHERE j.status='completed'",
			self::table(), self::table(), $product
		), ARRAY_A ) ?: array();
	}

	public static function count( int $product ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE product_id = %d AND status NOT IN (%s,%s)', self::table(), $product, 'preview', 'excluded' ) );
	}

	public static function summary( int $product ): array {
		$counts = array_fill_keys( array( 'pending', 'processing', 'completed', 'failed', 'cancelled', 'skipped', 'conflict', 'restored' ), 0 );
		$rows = self::rows( $product );
		foreach ( $rows as $row ) {
			++$counts[ 'restore_conflict' === $row['status'] ? 'conflict' : $row['status'] ];
		}
		$current_completed = 0;
		$remaining = false;
		$item = $counts['completed'] && WooCommerce::available() ? wc_get_product( $product ) : false;
		if ( $item ) {
			$gallery = Gallery_Eligibility::gallery( $item );
			$protected = Gallery_Eligibility::protected( $item );
			foreach ( $rows as $row ) {
				if ( 'completed' === $row['status'] && in_array( (int) $row['processed_id'], $gallery, true ) ) {
					++$current_completed;
				}
			}
			foreach ( $gallery as $attachment ) {
				if ( ! is_wp_error( Gallery_Eligibility::source( $attachment, $protected ) ) ) {
					$remaining = true;
					break;
				}
			}
		}
		$status = match ( true ) {
			$counts['processing'] > 0 => 'Processing',
			$counts['pending'] > 0 => 'Pending',
			$current_completed > 0 && ( $remaining || $counts['failed'] + $counts['conflict'] > 0 ) => 'Partially Processed',
			$current_completed > 0 => 'Completed',
			$counts['failed'] + $counts['conflict'] > 0 => 'Failed',
			$counts['restored'] > 0 => 'Restored',
			default => 'Not Processed',
		};
		return array( 'status' => $status, 'counts' => $counts );
	}

	public static function index( int $product ): void {
		update_post_meta( $product, '_osbg_gallery_status', self::summary( $product )['status'] );
	}
}
