<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

final class Reliability {
	const SCHEMA = 'osbg_reliability_schema';
	const VERSION = '1';
	const CIRCUIT = 'osbg_circuit';
	const PAUSE = 'osbg_ai_paused';
	const HALT = 'osbg_storage_halt';
	const GROUP = 'osbg-maintenance';
	const HOOK = 'osbg_maintenance';
	const HEARTBEAT = 'osbg_heartbeat';
	const RESTORE = 'osbg_restore_batch';

	public static function versions(): string {
		global $wpdb;
		return $wpdb->prefix . 'osbg_gallery_versions';
	}

	public static function audit_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'osbg_audit';
	}

	public static function backups(): string {
		global $wpdb;
		return $wpdb->prefix . 'osbg_backups';
	}

	public static function runs(): string {
		global $wpdb;
		return $wpdb->prefix . 'osbg_restore_runs';
	}

	public static function policy(): array {
		return array_replace( array(
			'physical' => false, 'directory' => '', 'warn' => 80, 'critical' => 90,
			'temp_hours' => 24, 'audit_days' => 90, 'email' => false,
			'healthy_seconds' => 180, 'warn_seconds' => 300, 'critical_seconds' => 900,
		), (array) get_option( 'osbg_backup_policy', array() ) );
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::versions() . " (
			id bigint unsigned NOT NULL AUTO_INCREMENT,
			product_id bigint unsigned NOT NULL,
			operation varchar(24) NOT NULL,
			actor bigint unsigned NOT NULL DEFAULT 0,
			campaign_id bigint unsigned NOT NULL DEFAULT 0,
			featured_id bigint unsigned NOT NULL DEFAULT 0,
			before_gallery text NOT NULL,
			after_gallery text NOT NULL,
			mappings text NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY product_version (product_id,id)
		) $charset;" );
		dbDelta( 'CREATE TABLE ' . self::audit_table() . " (
			id bigint unsigned NOT NULL AUTO_INCREMENT,
			event_type varchar(48) NOT NULL,
			severity varchar(12) NOT NULL,
			actor bigint unsigned NOT NULL DEFAULT 0,
			product_id bigint unsigned NOT NULL DEFAULT 0,
			job_id bigint unsigned NOT NULL DEFAULT 0,
			campaign_id bigint unsigned NOT NULL DEFAULT 0,
			details varchar(500) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY event_time (event_type,id),
			KEY created (created_at)
		) $charset;" );
		dbDelta( 'CREATE TABLE ' . self::backups() . " (
			id bigint unsigned NOT NULL AUTO_INCREMENT,
			original_id bigint unsigned NOT NULL,
			checksum char(64) NOT NULL,
			extension varchar(8) NOT NULL,
			bytes bigint unsigned NOT NULL DEFAULT 0,
			verified_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY checksum (checksum),
			KEY original_id (original_id)
		) $charset;" );
		dbDelta( 'CREATE TABLE ' . self::runs() . " (
			id bigint unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint unsigned NOT NULL,
			mode varchar(24) NOT NULL,
			status varchar(16) NOT NULL,
			scope text NOT NULL,
			report longtext NOT NULL,
			cursor_item int unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status_id (status,id)
		) $charset;" );
		if ( self::versions() === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::versions() ) ) ) ) {
			update_option( self::SCHEMA, self::VERSION, false );
		}
	}

	public static function schedule(): void {
		if ( self::VERSION !== get_option( self::SCHEMA ) || ! function_exists( 'as_has_scheduled_action' ) ) {
			return;
		}
		if ( ! as_has_scheduled_action( self::HOOK, array(), self::GROUP ) ) {
			as_schedule_recurring_action( time() + 900, 900, self::HOOK, array(), self::GROUP, true );
		}
		if ( ! as_has_scheduled_action( self::HEARTBEAT, array(), self::GROUP ) ) {
			as_schedule_recurring_action( time() + 60, 60, self::HEARTBEAT, array(), self::GROUP, true );
		}
	}

	public static function unschedule(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK, array(), self::GROUP );
			as_unschedule_all_actions( self::HEARTBEAT, array(), self::GROUP );
			as_unschedule_all_actions( self::RESTORE, array(), self::GROUP );
		}
	}

	public static function audit( string $type, string $severity, string $details, int $product = 0, int $job = 0, int $campaign = 0 ): void {
		global $wpdb;
		if ( self::VERSION !== get_option( self::SCHEMA ) ) {
			return;
		}
		$wpdb->insert( self::audit_table(), array(
			'event_type' => substr( sanitize_key( $type ), 0, 48 ),
			'severity' => in_array( $severity, array( 'info', 'warning', 'error', 'critical' ), true ) ? $severity : 'info',
			'actor' => get_current_user_id(), 'product_id' => $product, 'job_id' => $job, 'campaign_id' => $campaign,
			'details' => substr( self::redact( wp_strip_all_tags( $details ) ), 0, 500 ), 'created_at' => Gallery_Jobs::now(),
		) );
		if ( in_array( $severity, array( 'error', 'critical' ), true ) ) {
			self::notify( $severity, $details );
		}
	}

	public static function version( int $product, array $before, array $after, int $featured, string $operation, int $campaign, array $mapping ): void {
		global $wpdb;
		if ( self::VERSION !== get_option( self::SCHEMA ) ) {
			return;
		}
		$wpdb->insert( self::versions(), array(
			'product_id' => $product, 'operation' => substr( sanitize_key( $operation ), 0, 24 ),
			'actor' => get_current_user_id(), 'campaign_id' => $campaign, 'featured_id' => $featured,
			'before_gallery' => implode( ',', array_map( 'intval', $before ) ),
			'after_gallery' => implode( ',', array_map( 'intval', $after ) ),
			'mappings' => wp_json_encode( $mapping ), 'created_at' => Gallery_Jobs::now(),
		) );
		self::audit( 'gallery_' . $operation, 'info', 'Gallery references changed.', $product, (int) ( $mapping['job_id'] ?? 0 ), $campaign );
	}

	public static function holds( array $job ): bool {
		global $wpdb;
		if ( empty( $job['lock_token'] ) || Gallery_Jobs::VERSION !== get_option( Gallery_Jobs::SCHEMA ) ) {
			return empty( $job['lock_token'] );
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT status,lock_token FROM %i WHERE id=%d', Gallery_Jobs::table(), (int) $job['id'] ), ARRAY_A );
		return is_array( $row ) && 'processing' === $row['status'] && hash_equals( (string) $job['lock_token'], (string) $row['lock_token'] );
	}

	public static function circuit(): array {
		return array_replace( array(
			'state' => 'closed', 'failures' => 0, 'until' => 0, 'cooldown' => 60, 'reason' => '', 'probe' => 0,
		), (array) get_option( self::CIRCUIT, array() ) );
	}

	public static function circuit_fail( string $code ): void {
		$state = self::circuit();
		if ( in_array( $code, array( 'invalid_key', 'missing_key' ), true ) ) {
			$state = array( 'state' => 'open', 'failures' => (int) $state['failures'], 'until' => 0, 'cooldown' => 60, 'reason' => 'credentials', 'probe' => 0 );
			update_option( self::CIRCUIT, $state, false );
			self::audit( 'circuit_open', 'critical', 'AI requests are paused until the API credentials are corrected.' );
			return;
		}
		if ( 'backend_busy' === $code || ! in_array( $code, Bulk_Queue::TRANSIENT_ERRORS, true ) ) {
			return;
		}
		$state['failures'] = (int) $state['failures'] + 1;
		$state['reason'] = '';
		if ( $state['failures'] >= 5 ) {
			$wait = min( 900, 60 * ( 2 ** min( 4, $state['failures'] - 5 ) ) );
			$opened = 'open' !== $state['state'];
			$state['state'] = 'open';
			$state['until'] = time() + $wait;
			$state['cooldown'] = $wait;
			$state['probe'] = 0;
			set_transient( Bulk_Queue::COOLDOWN, 1, $wait );
			delete_transient( 'osbg_circuit_probe' );
			if ( $opened ) {
				self::audit( 'circuit_open', 'warning', 'AI requests are paused after repeated temporary backend failures.' );
			}
		}
		update_option( self::CIRCUIT, $state, false );
	}

	public static function circuit_ok(): void {
		$state = self::circuit();
		if ( 'closed' === $state['state'] && ! $state['failures'] ) {
			return;
		}
		update_option( self::CIRCUIT, array( 'state' => 'closed', 'failures' => 0, 'until' => 0, 'cooldown' => 60, 'reason' => '', 'probe' => 0 ), false );
		delete_transient( Bulk_Queue::COOLDOWN );
		delete_transient( 'osbg_circuit_probe' );
		self::audit( 'circuit_closed', 'info', 'The AI circuit breaker closed after a successful request.' );
	}

	public static function circuit_allows(): bool {
		$state = self::circuit();
		if ( 'credentials' === $state['reason'] ) {
			return false;
		}
		if ( 'closed' === $state['state'] ) {
			return true;
		}
		if ( 'open' === $state['state'] && time() < (int) $state['until'] ) {
			return false;
		}
		if ( get_transient( 'osbg_circuit_probe' ) ) {
			return false;
		}
		if ( 'open' === $state['state'] ) {
			$state['state'] = 'half';
			$state['probe'] = 0;
			update_option( self::CIRCUIT, $state, false );
			delete_transient( Bulk_Queue::COOLDOWN );
		}
		set_transient( 'osbg_circuit_probe', 1, 120 );
		return true;
	}

	public static function ai_blocked(): bool {
		return (bool) get_option( self::PAUSE ) || (bool) get_option( self::HALT ) || (bool) get_transient( Bulk_Queue::COOLDOWN ) || ! self::circuit_allows();
	}

	public static function waiting_before( int $priority, int $campaign = 0 ): bool {
		global $wpdb;
		if ( Gallery_Jobs::VERSION !== get_option( Gallery_Jobs::SCHEMA ) ) {
			return false;
		}
		$now = Gallery_Jobs::now();
		return (bool) $wpdb->get_var( $wpdb->prepare(
			'SELECT id FROM %i WHERE status=%s AND available_at<=%s AND (%d=0 OR campaign_id<>%d) AND IF(available_at<%s,25,priority)<%d LIMIT 1',
			Gallery_Jobs::table(), 'pending', $now, $campaign, $campaign, gmdate( 'Y-m-d H:i:s', time() - 900 ), $priority
		) );
	}

	public static function queue_stats(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT status,COUNT(*) AS total FROM %i GROUP BY status', Gallery_Jobs::table() ), ARRAY_A ) ?: array();
		$counts = array_map( 'intval', array_column( $rows, 'total', 'status' ) );
		$now = Gallery_Jobs::now();
		$counts['dead'] = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM %i WHERE status='failed' AND attempts>max_retries", Gallery_Jobs::table()
		) );
		$counts['stale'] = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM %i WHERE status='processing' AND lease_until IS NOT NULL AND lease_until<%s", Gallery_Jobs::table(), $now
		) );
		$counts['restore_runs'] = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM %i WHERE status IN ('queued','running')", self::runs()
		) );
		$circuit = self::circuit();
		$counts['paused'] = (int) (bool) get_option( self::PAUSE );
		$counts['circuit'] = $circuit['state'];
		return $counts;
	}

	public static function maintain(): void {
		if ( self::VERSION !== get_option( self::SCHEMA ) ) {
			return;
		}
		$last = (array) get_option( 'osbg_maintenance_stamp', array() );
		$now = time();
		if ( $now - (int) ( $last['cleanup'] ?? 0 ) >= DAY_IN_SECONDS ) {
			Backup_Manager::cleanup_temp();
			self::prune_audit();
			$last['cleanup'] = $now;
		}
		if ( $now - (int) ( $last['storage'] ?? 0 ) >= 6 * HOUR_IN_SECONDS ) {
			self::storage_check();
			$last['storage'] = $now;
		}
		if ( $now - (int) ( $last['backup'] ?? 0 ) >= DAY_IN_SECONDS ) {
			Backup_Manager::sample();
			$last['backup'] = $now;
		}
		update_option( 'osbg_maintenance_stamp', $last, false );
		update_option( 'osbg_last_maintenance', time(), false );
	}

	public static function heartbeat(): void {
		update_option( 'osbg_heartbeat_at', time(), false );
	}

	public static function touch_queue(): void {
		update_option( 'osbg_last_queue_at', time(), false );
	}

	public static function checkpoint( string $name ): void {
		if ( ! defined( 'OSBG_DISPOSABLE_SITE' ) ) {
			return;
		}
		$injected = $GLOBALS['osbg_fail_checkpoint'] ?? ( defined( 'OSBG_FAIL_CHECKPOINT' ) ? (string) OSBG_FAIL_CHECKPOINT : '' );
		if ( '' !== $injected && $injected === $name ) {
			throw new \RuntimeException( 'Injected test failure at ' . $name );
		}
	}

	public static function mask( string $secret ): string {
		$secret = trim( $secret );
		if ( strlen( $secret ) < 4 ) {
			return '' === $secret ? '' : '****';
		}
		return str_repeat( '*', 12 ) . substr( $secret, -4 );
	}

	public static function redact( string $text ): string {
		$secrets = array();
		if ( defined( 'OSBG_API_KEY' ) && is_string( OSBG_API_KEY ) && strlen( OSBG_API_KEY ) >= 8 ) {
			$secrets[] = OSBG_API_KEY;
		}
		$saved = (string) ( Settings::get()['key'] ?? '' );
		if ( strlen( $saved ) >= 8 ) {
			$secrets[] = $saved;
		}
		foreach ( array_unique( $secrets ) as $secret ) {
			$text = str_replace( $secret, self::mask( $secret ), $text );
		}
		return (string) preg_replace( '/((?:X-API-Key|Authorization|DB_PASSWORD|BG_API_KEY|password)\s*[:=]\s*)(\S+)/i', '$1[redacted]', $text );
	}

	public static function scheduler_report(): array {
		global $wpdb;
		$policy = self::policy();
		$available = function_exists( 'as_has_scheduled_action' );
		$heartbeat = (int) get_option( 'osbg_heartbeat_at', 0 );
		$queue = (int) get_option( 'osbg_last_queue_at', 0 );
		$maintenance = (int) get_option( 'osbg_last_maintenance', 0 );
		$age = $heartbeat ? time() - $heartbeat : null;
		if ( ! $available ) {
			$status = 'missing';
		} elseif ( null === $age ) {
			$status = 'unverified';
		} elseif ( $age <= (int) $policy['healthy_seconds'] ) {
			$status = 'healthy';
		} elseif ( $age <= (int) $policy['critical_seconds'] ) {
			$status = 'warning';
		} else {
			$status = 'critical';
		}
		if ( (int) $policy['warn_seconds'] < (int) $policy['healthy_seconds'] ) {
			$policy['warn_seconds'] = (int) $policy['healthy_seconds'];
		}
		$pending = null;
		$failed = null;
		$overdue = null;
		$oldest = null;
		$table = $wpdb->prefix . 'actionscheduler_actions';
		if ( $available && $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			$pending = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status='pending'" );
			$failed = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status='failed'" );
			$overdue = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status='pending' AND scheduled_date_gmt<=%s", gmdate( 'Y-m-d H:i:s' ) ) );
			$oldest = $wpdb->get_var( "SELECT MIN(scheduled_date_gmt) FROM {$table} WHERE status='pending'" );
		}
		return array(
			'available' => $available, 'status' => $status, 'heartbeat' => $heartbeat, 'heartbeat_age' => $age,
			'expected_interval' => 60, 'last_queue' => $queue, 'last_maintenance' => $maintenance,
			'pending' => $pending, 'failed' => $failed, 'overdue' => $overdue, 'oldest_pending' => $oldest,
			'warn_seconds' => (int) $policy['warn_seconds'], 'critical_seconds' => (int) $policy['critical_seconds'],
		);
	}

	public static function storage_check( bool $persist = true ): array {
		$uploads = wp_get_upload_dir();
		$free = @disk_free_space( $uploads['basedir'] );
		$total = @disk_total_space( $uploads['basedir'] );
		$report = array( 'known' => false, 'free' => null, 'total' => null, 'used_percent' => null );
		$mock_disk = defined( 'OSBG_DISPOSABLE_SITE' ) && ( defined( 'OSBG_TEST_DISK_PERCENT' ) || isset( $GLOBALS['osbg_test_disk_percent'] ) );
		if ( $mock_disk ) {
			$free = 1;
			$total = 100;
		}
		if ( false === $free || false === $total || $total < 1 ) {
			if ( $persist ) {
				delete_option( self::HALT );
			}
			return $report;
		}
		$percent = $mock_disk
			? (int) ( $GLOBALS['osbg_test_disk_percent'] ?? OSBG_TEST_DISK_PERCENT )
			: (int) round( 100 * ( 1 - ( $free / $total ) ) );
		$report = array( 'known' => true, 'free' => (int) $free, 'total' => (int) $total, 'used_percent' => $percent );
		if ( ! $persist ) {
			return $report;
		}
		$policy = self::policy();
		$free = (int) $report['free'];
		if ( $mock_disk ) {
			$halt = $report['used_percent'] >= (int) $policy['critical'];
		} else {
			// A shared disk can read as 90% full while this site still has many gigabytes free.
			$halt = $free < 512 * MB_IN_BYTES || ( $report['used_percent'] >= (int) $policy['critical'] && $free < 5 * GB_IN_BYTES );
		}
		if ( $halt ) {
			update_option( self::HALT, 1, false );
			self::audit( 'storage_critical', 'critical', 'New image creation is paused because verified disk use reached the critical threshold.' );
		} else {
			delete_option( self::HALT );
			$notice = get_option( 'osbg_reliability_notice' );
			if ( is_array( $notice ) && str_contains( (string) ( $notice['message'] ?? '' ), 'disk use' ) ) {
				delete_option( 'osbg_reliability_notice' );
			}
			if ( $report['used_percent'] >= (int) $policy['warn'] ) {
				self::audit( 'storage_warning', 'warning', 'Verified disk use reached the warning threshold.' );
			}
		}
		return $report;
	}

	private static function prune_audit(): void {
		global $wpdb;
		$days = max( 7, (int) self::policy()['audit_days'] );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at<%s', self::audit_table(), gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
	}

	private static function notify( string $severity, string $details ): void {
		update_option( 'osbg_reliability_notice', array( 'severity' => $severity, 'message' => $details ), false );
		if ( empty( self::policy()['email'] ) || get_transient( 'osbg_reliability_mail' ) ) {
			return;
		}
		if ( wp_mail( (string) get_option( 'admin_email' ), 'OS Background Remover reliability', $details . "\n\nReview OS Background Remover → System Health. This notice is limited to one email per hour." ) ) {
			set_transient( 'osbg_reliability_mail', 1, HOUR_IN_SECONDS );
		}
	}
}
