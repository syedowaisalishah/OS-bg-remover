<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

final class Campaigns {
	const SCHEMA = 'osbg_campaign_schema';

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'osbg_campaigns';
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint unsigned NOT NULL,
			name varchar(160) NOT NULL,
			status varchar(24) NOT NULL,
			config longtext NOT NULL,
			scan_cursor bigint unsigned NOT NULL DEFAULT 0,
			ceiling bigint unsigned NOT NULL,
			scan_totals text NOT NULL,
			created_at datetime NOT NULL,
			started_at datetime DEFAULT NULL,
			completed_at datetime DEFAULT NULL,
			next_run datetime NOT NULL,
			fail_streak int unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY work (status,next_run,id)
		) " . $wpdb->get_charset_collate() . ';' );
		if ( self::table() === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::table() ) ) ) ) {
			update_option( self::SCHEMA, '1', false );
		}
	}

	public static function get( int $id ): ?array {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', self::table(), $id ), ARRAY_A );
	}

	public static function listing( int $page ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 21 OFFSET %d', self::table(), ( $page - 1 ) * 20 ), ARRAY_A ) ?: array();
	}

	public static function update( array $campaign, array $data ): bool {
		global $wpdb;
		return 1 === $wpdb->update( self::table(), $data, array( 'id' => $campaign['id'], 'status' => $campaign['status'] ) );
	}

	public static function create( string $name, array $config, bool $draft = false ): int {
		global $wpdb;
		$now = Gallery_Jobs::now();
		$last = wc_get_products( array( 'return' => 'ids', 'limit' => 1, 'orderby' => 'ID', 'order' => 'DESC',
			'type' => $config['types'], 'status' => $config['statuses'] ) );
		$ok = $wpdb->insert( self::table(), array(
			'user_id' => get_current_user_id(), 'name' => $name, 'status' => $draft ? 'draft' : 'scanning',
			'config' => wp_json_encode( $config ), 'ceiling' => (int) ( $last[0] ?? 0 ),
			'scan_totals' => '{}', 'created_at' => $now, 'next_run' => $now,
		) );
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	public static function stage( array $campaign, array $row ): void {
		global $wpdb;
		$fields = $row + array(
			'campaign_id' => (int) $campaign['id'], 'user_id' => (int) $campaign['user_id'], 'priority' => 80,
			'campaign_key' => $campaign['id'] . ':' . $row['product_id'] . ':' . $row['source_ref'],
			'created_at' => Gallery_Jobs::now(), 'updated_at' => Gallery_Jobs::now(), 'available_at' => Gallery_Jobs::now(),
		);
		$columns = array_keys( $fields );
		$result = $wpdb->query( $wpdb->prepare(
			'INSERT INTO %i (' . implode( ',', $columns ) . ') VALUES (' . implode( ',', array_fill( 0, count( $columns ), '%s' ) ) . ') ON DUPLICATE KEY UPDATE id=id',
			self::job_args( $fields )
		) );
		if ( false === $result ) {
			throw new \RuntimeException( 'Could not persist the scan item.' );
		}
	}

	private static function job_args( array $fields ): array {
		return array_merge( array( Gallery_Jobs::table() ), array_values( $fields ) );
	}

	public static function totals( int $id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare(
			'SELECT status,COUNT(*) AS count,SUM(reused) AS reused,SUM(duration_ms) AS duration,SUM(storage_bytes) AS storage_bytes FROM %i WHERE campaign_id=%d GROUP BY status',
			Gallery_Jobs::table(), $id
		), ARRAY_A );
		return array_column( $rows ?: array(), null, 'status' );
	}

	public static function jobs( int $id, int $after = 0, int $limit = 25 ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare(
			'SELECT * FROM %i WHERE campaign_id=%d AND id>%d ORDER BY id LIMIT %d',
			Gallery_Jobs::table(), $id, $after, $limit
		), ARRAY_A ) ?: array();
	}

	public static function report( array $campaign ): array {
		global $wpdb;
		$id = (int) $campaign['id'];
		$totals = self::totals( $id );
		$counts = array_map( 'intval', array_column( $totals, 'count', 'status' ) );
		$eligible = array_sum( $counts ) - ( $counts['excluded'] ?? 0 );
		$pending = ( $counts['preview'] ?? 0 ) + ( $counts['pending'] ?? 0 ) + ( $counts['processing'] ?? 0 );
		$completed = $counts['completed'] ?? 0;
		$recent = $wpdb->get_col( $wpdb->prepare(
			'SELECT product_id FROM %i WHERE campaign_id=%d AND status=%s ORDER BY completed_at DESC LIMIT 8',
			Gallery_Jobs::table(), $id, 'completed'
		) );
		$avg = $completed ? (int) round( (int) $totals['completed']['duration'] / $completed ) : 0;
		$config = json_decode( $campaign['config'], true );
		$stats = json_decode( $campaign['scan_totals'], true ) ?: array();
		$stats['unique_sources'] = (int) $wpdb->get_var( $wpdb->prepare(
			'SELECT COUNT(DISTINCT original_id) FROM %i WHERE campaign_id=%d AND status<>%s', Gallery_Jobs::table(), $id, 'excluded'
		) );
		return array(
			'status' => $campaign['status'], 'counts' => $counts, 'eligible' => $eligible,
			'percent' => $eligible ? (int) round( 100 * ( $eligible - $pending ) / $eligible ) : 0,
			'reused' => (int) ( $totals['completed']['reused'] ?? 0 ), 'average_ms' => $avg,
			'eta_seconds' => $completed >= 3 && $avg ? (int) ceil( $pending * $avg / 1000 ) : null,
			'storage_bytes' => array_sum( array_column( $totals, 'storage_bytes' ) ),
			'elapsed_seconds' => $campaign['started_at'] ? max( 0, strtotime( ( $campaign['completed_at'] ?: Gallery_Jobs::now() ) . ' UTC' ) - strtotime( $campaign['started_at'] . ' UTC' ) ) : 0,
			'recent_products' => array_values( array_unique( array_map( 'intval', $recent ) ) ), 'scan' => $stats,
			'autostart' => ! empty( $config['autostart'] ),
		);
	}
}
