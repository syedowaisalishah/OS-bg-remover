<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

final class Database {
	const VERSION = '1.0.1';
	const SCHEMA = 'osbg_schema';

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'osbg_history';
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			original_id bigint(20) unsigned NOT NULL DEFAULT 0,
			processed_id bigint(20) unsigned NOT NULL DEFAULT 0,
			source_name varchar(255) NOT NULL,
			fingerprint char(64) NOT NULL DEFAULT '',
			mapping_key char(64) DEFAULT NULL,
			original_checksum char(64) NOT NULL DEFAULT '',
			processing_options text NOT NULL,
			result_hash char(64) NOT NULL DEFAULT '',
			model varchar(64) NOT NULL,
			background varchar(16) NOT NULL,
			format varchar(8) NOT NULL,
			status varchar(12) NOT NULL,
			duration_ms int unsigned NOT NULL DEFAULT 0,
			error_code varchar(64) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY mapping_key (mapping_key),
			KEY original_id (original_id,processed_id),
			KEY user_id (user_id,id)
		) " . $wpdb->get_charset_collate() . ';' );
		if ( self::table() === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::table() ) ) ) ) {
			update_option( self::SCHEMA, self::VERSION, false );
		}
	}

	public static function record( array $record ): int {
		global $wpdb;
		$record['created_at'] = current_time( 'mysql', true );
		$record['user_id'] = get_current_user_id();
		return false === $wpdb->insert( self::table(), $record ) ? 0 : (int) $wpdb->insert_id;
	}

	public static function owned( int $id ): ?array {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare(
			'SELECT * FROM %i WHERE id = %d AND user_id = %d',
			self::table(), $id, get_current_user_id()
		), ARRAY_A );
	}

	public static function mapping( string $fingerprint ): ?array {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare(
			'SELECT id, processed_id FROM %i WHERE mapping_key = %s',
			self::table(), $fingerprint
		), ARRAY_A );
	}

	public static function forget_mapping( int $row ): bool {
		global $wpdb;
		return false !== $wpdb->update( self::table(), array( 'mapping_key' => null ), array( 'id' => $row ), null, array( '%d' ) );
	}

	public static function mappings( int $original ): array {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
			'SELECT DISTINCT processed_id FROM %i WHERE original_id = %d AND processed_id > 0 ORDER BY processed_id DESC LIMIT 30',
			self::table(), $original
		) ) );
	}

	public static function link( int $row, int $attachment, ?string $mapping_key = null ): bool {
		global $wpdb;
		$fields = array( 'processed_id' => $attachment );
		if ( null !== $mapping_key ) {
			$fields['mapping_key'] = $mapping_key;
		}
		return false !== $wpdb->update( self::table(), $fields, array( 'id' => $row ), array( '%d', '%s' ), array( '%d' ) );
	}

	public static function lock( string $fingerprint, callable $callback ) {
		global $wpdb;
		$name = hash( 'sha256', DB_NAME . ':' . self::table() . ':' . $fingerprint );
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $name ) ) ) {
			return new \WP_Error( 'backend_busy', 'An identical image operation is in progress. Try again shortly.' );
		}
		try {
			return $callback();
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		}
	}

	public static function history( int $page, int $count ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare(
			'SELECT * FROM %i WHERE (%d = 1 OR user_id = %d) ORDER BY id DESC LIMIT %d OFFSET %d',
			self::table(), (int) current_user_can( 'manage_options' ), get_current_user_id(), $count, ( $page - 1 ) * $count
		), ARRAY_A ) ?: array();
	}

	public static function counts(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare(
			'SELECT status, COUNT(*) AS total FROM %i WHERE (%d = 1 OR user_id = %d) GROUP BY status',
			self::table(), (int) current_user_can( 'manage_options' ), get_current_user_id()
		), OBJECT_K );
		return array(
			'completed' => (int) ( $rows['completed']->total ?? 0 ),
			'failed' => (int) ( $rows['failed']->total ?? 0 ),
		);
	}
}
