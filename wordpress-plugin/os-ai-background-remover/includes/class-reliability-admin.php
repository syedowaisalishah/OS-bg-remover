<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

final class Reliability_Admin {
	public static function register(): void {
		add_action( 'admin_post_osbg_reliability', array( self::class, 'handle' ) );
		add_action( 'wp_ajax_osbg_queue_stats', array( self::class, 'stats' ) );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
	}

	public static function allowed(): bool {
		return current_user_can( 'manage_options' ) && current_user_can( 'manage_woocommerce' ) && current_user_can( 'upload_files' );
	}

	public static function notice(): void {
		$schedule = Reliability::scheduler_report();
		if ( self::allowed() && in_array( $schedule['status'], array( 'missing', 'warning', 'critical' ), true ) ) {
			printf( '<div class="notice %s"><p>%s</p></div>', 'critical' === $schedule['status'] || 'missing' === $schedule['status'] ? 'notice-error' : 'notice-warning', esc_html( 'OS Background Remover · Action Scheduler is ' . $schedule['status'] . '. Queue health is not treated as healthy until a heartbeat arrives inside the configured window.' ) );
		}
		$notice = get_option( 'osbg_reliability_notice' );
		if ( self::allowed() && is_array( $notice ) ) {
			printf( '<div class="notice %s"><p>%s</p></div>', 'critical' === $notice['severity'] || 'error' === $notice['severity'] ? 'notice-error' : 'notice-warning', esc_html( 'OS Background Remover · ' . $notice['message'] ) );
		}
	}

	public static function handle(): void {
		if ( ! self::allowed() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( 'Forbidden', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'osbg_reliability' );
		$operation = Security::value( $_POST, 'operation' );
		$redirect = Admin::url( 'osbg-backups' );
		switch ( $operation ) {
			case 'save_backup':
				self::save_policy();
				break;
			case 'verify_backups':
				Backup_Manager::sample();
				break;
			case 'preview':
				$preview = Restoration_Manager::preview( self::mode(), self::scope() );
				$redirect = Admin::url( 'osbg-backups', array( 'run' => $preview['id'] ) );
				break;
			case 'confirm':
				$id = absint( Security::value( $_POST, 'run' ) );
				$run = Restoration_Manager::run( $id );
				if ( $run && 'store' === $run['mode'] && 'RESTORE STORE' !== Security::value( $_POST, 'phrase' ) ) {
					wp_die( 'Type RESTORE STORE to confirm entire-store restoration.', '', array( 'response' => 422, 'back_link' => true ) );
				}
				if ( ! Restoration_Manager::confirm( $id, '1' === Security::value( $_POST, 'include_modified' ), Security::value( $_POST, 'phrase' ) ) ) {
					wp_die( 'This restoration preview is no longer confirmable.', '', array( 'response' => 409, 'back_link' => true ) );
				}
				$redirect = Admin::url( 'osbg-backups', array( 'run' => $id ) );
				break;
			case 'pause_ai':
				update_option( Reliability::PAUSE, 1, false );
				Reliability::audit( 'queue_paused', 'warning', 'AI processing was paused.' );
				$redirect = Admin::url( 'osbg-queue' );
				break;
			case 'resume_ai':
				delete_option( Reliability::PAUSE );
				Reliability::audit( 'queue_resumed', 'info', 'AI processing was resumed.' );
				$redirect = Admin::url( 'osbg-queue' );
				break;
			case 'reset_circuit':
				delete_option( Reliability::CIRCUIT );
				delete_transient( Bulk_Queue::COOLDOWN );
				delete_transient( 'osbg_circuit_probe' );
				Reliability::audit( 'circuit_reset', 'warning', 'An administrator reset the AI circuit breaker.' );
				$redirect = Admin::url( 'osbg-health' );
				break;
			case 'retry_job':
				self::retry( absint( Security::value( $_POST, 'job' ) ) );
				$redirect = Admin::url( 'osbg-queue' );
				break;
			case 'cancel_pending':
				self::cancel_pending();
				$redirect = Admin::url( 'osbg-queue' );
				break;
			case 'delete_candidates':
				self::delete_candidates();
				$redirect = Admin::url( 'osbg-health' );
				break;
			case 'diagnostics':
			case 'diagnostics_json':
				self::download( 'diagnostics_json' === $operation );
				return;
			default:
				wp_die( 'Unknown reliability action.', '', array( 'response' => 422 ) );
		}
		wp_safe_redirect( $redirect );
		exit;
	}

	public static function stats(): void {
		if ( ! self::allowed() || ! check_ajax_referer( 'osbg_queue', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
		}
		$counts = Reliability::queue_stats();
		wp_send_json_success( array(
			'pending' => $counts['pending'] ?? 0, 'processing' => $counts['processing'] ?? 0,
			'completed' => $counts['completed'] ?? 0, 'failed' => $counts['failed'] ?? 0,
			'dead' => $counts['dead'] ?? 0, 'stale' => $counts['stale'] ?? 0, 'circuit' => $counts['circuit'],
		) );
	}

	private static function mode(): string {
		$mode = sanitize_key( Security::value( $_POST, 'mode' ) );
		return in_array( $mode, array( 'job', 'product', 'products', 'category', 'campaign', 'store', 'version' ), true ) ? $mode : 'product';
	}

	private static function scope(): array {
		$ids = array_values( array_filter( array_map( 'absint', preg_split( '/[\s,]+/', Security::value( $_POST, 'ids' ) ) ?: array() ) ) );
		return array(
			'product' => absint( Security::value( $_POST, 'product' ) ), 'products' => $ids,
			'job' => absint( Security::value( $_POST, 'job' ) ), 'category' => absint( Security::value( $_POST, 'category' ) ),
			'campaign' => absint( Security::value( $_POST, 'campaign' ) ), 'version' => absint( Security::value( $_POST, 'version' ) ),
		);
	}

	private static function save_policy(): void {
		$current = Reliability::policy();
		$dir = trim( Security::value( $_POST, 'directory' ) );
		$current['physical'] = '1' === Security::value( $_POST, 'physical' );
		$current['directory'] = $dir;
		$current['email'] = '1' === Security::value( $_POST, 'email' );
		foreach ( array( 'warn' => array( 50, 95 ), 'critical' => array( 60, 99 ), 'temp_hours' => array( 1, 168 ), 'audit_days' => array( 7, 3650 ), 'healthy_seconds' => array( 30, 600 ), 'warn_seconds' => array( 60, 3600 ), 'critical_seconds' => array( 120, 86400 ) ) as $field => [$min, $max] ) {
			$value = Security::integer( Security::value( $_POST, $field ), $min, $max );
			if ( null !== $value ) {
				$current[ $field ] = $value;
			}
		}
		if ( $current['critical'] <= $current['warn'] ) {
			$current['critical'] = min( 99, $current['warn'] + 5 );
		}
		if ( $current['warn_seconds'] < $current['healthy_seconds'] ) {
			$current['warn_seconds'] = $current['healthy_seconds'];
		}
		if ( $current['critical_seconds'] <= $current['warn_seconds'] ) {
			$current['critical_seconds'] = $current['warn_seconds'] + 60;
		}
		update_option( 'osbg_backup_policy', $current, false );
		if ( $current['physical'] && is_wp_error( Backup_Manager::directory() ) ) {
			$current['physical'] = false;
			update_option( 'osbg_backup_policy', $current, false );
			wp_die( 'Physical backups stay off until the directory is writable and outside the WordPress web root.', '', array( 'response' => 422, 'back_link' => true ) );
		}
		Reliability::audit( 'backup_settings', 'info', 'Backup and retention settings were saved.' );
	}

	private static function retry( int $id ): void {
		global $wpdb;
		$job = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id=%d AND status='failed'", Gallery_Jobs::table(), $id ), ARRAY_A );
		if ( ! $job ) {
			return;
		}
		$token = $job['product_id'] . ':' . $job['original_id'];
		$wpdb->query( $wpdb->prepare(
			"UPDATE %i SET status='pending',attempts=0,available_at=%s,error='',error_code='',active_key=%s,completed_at=NULL,lease_until=NULL,lock_token=NULL WHERE id=%d AND status='failed'",
			Gallery_Jobs::table(), Gallery_Jobs::now(), $token, $id
		) );
		Reliability::audit( 'job_retried', 'warning', 'A failed job was returned to the queue by an administrator.', (int) $job['product_id'], $id, (int) $job['campaign_id'] );
	}

	private static function cancel_pending(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare(
			"UPDATE %i SET status='cancelled',active_key=NULL,auto_key=NULL,lock_token=NULL,completed_at=%s WHERE status='pending'",
			Gallery_Jobs::table(), Gallery_Jobs::now()
		) );
		Reliability::audit( 'jobs_cancelled', 'warning', 'Pending jobs were cancelled.' );
	}

	public static function candidates(): array {
		global $wpdb;
		$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT processed_id FROM %i WHERE status='restored' AND processed_id>0 ORDER BY processed_id DESC LIMIT 30", Gallery_Jobs::table()
		) ) );
		$candidates = array();
		foreach ( $ids as $id ) {
			if ( get_post_meta( $id, '_osbg_generated', true ) && ! self::referenced( $id ) ) {
				$candidates[] = $id;
			}
		}
		return $candidates;
	}

	private static function referenced( int $id ): bool {
		global $wpdb;
		$like_start = $wpdb->esc_like( (string) $id ) . ',%';
		$like_middle = '%,' . $wpdb->esc_like( (string) $id ) . ',%';
		$like_end = '%,' . $wpdb->esc_like( (string) $id );
		$meta = $wpdb->get_var( $wpdb->prepare(
			"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_value=%s OR (meta_key='_product_image_gallery' AND (meta_value LIKE %s OR meta_value LIKE %s OR meta_value LIKE %s)) LIMIT 1",
			(string) $id, $like_start, $like_middle, $like_end
		) );
		$content = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_content LIKE %s LIMIT 1", '%wp-image-' . $id . '%' ) );
		return (bool) $meta || (bool) $content;
	}

	private static function delete_candidates(): void {
		foreach ( array_map( 'absint', (array) ( $_POST['attachments'] ?? array() ) ) as $id ) {
			if ( in_array( $id, self::candidates(), true ) ) {
				wp_delete_attachment( $id, true );
				Reliability::audit( 'attachment_deleted', 'warning', 'A reviewed processed attachment was deleted.', 0, 0, 0 );
			}
		}
	}

	public static function diagnostics(): array {
		global $wpdb;
		$circuit = Reliability::circuit();
		$storage = Reliability::storage_check( false );
		$settings = Settings::get();
		unset( $settings['key'] );
		$report = array(
			'plugin' => VERSION, 'wordpress' => get_bloginfo( 'version' ),
			'woocommerce' => defined( 'WC_VERSION' ) ? WC_VERSION : '', 'php' => PHP_VERSION,
			'schema' => array(
				'history' => get_option( Database::SCHEMA ), 'jobs' => get_option( Gallery_Jobs::SCHEMA ),
				'campaigns' => get_option( Campaigns::SCHEMA ), 'automation' => get_option( Automation_Events::SCHEMA ),
				'reliability' => get_option( Reliability::SCHEMA ),
			),
			'memory_limit' => ini_get( 'memory_limit' ), 'max_execution_time' => ini_get( 'max_execution_time' ),
			'action_scheduler' => Reliability::scheduler_report(),
			'alternate_cron' => defined( 'ALTERNATE_WP_CRON' ) && ALTERNATE_WP_CRON,
			'disable_wp_cron' => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			'backend_cached' => get_transient( Api_Client::HEALTH_CACHE ) ?: array( 'connected' => false, 'message' => 'Not checked in this request.' ),
			'circuit' => $circuit, 'queue' => Reliability::queue_stats(), 'storage' => $storage,
			'backup_bytes' => Backup_Manager::usage(), 'settings' => $settings,
			'recent_errors' => $wpdb->get_results( $wpdb->prepare(
				"SELECT event_type,severity,details,created_at FROM %i WHERE severity IN ('warning','error','critical') ORDER BY id DESC LIMIT 20",
				Reliability::audit_table()
			), ARRAY_A ),
		);
		array_walk_recursive( $report, static function ( &$value ): void {
			if ( is_string( $value ) ) {
				$value = Reliability::redact( $value );
			}
		} );
		return $report;
	}

	private static function download( bool $json ): void {
		$report = self::diagnostics();
		nocache_headers();
		if ( $json ) {
			header( 'Content-Type: application/json; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="osbg-diagnostics.json"' );
			echo wp_json_encode( $report, JSON_PRETTY_PRINT );
		} else {
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="osbg-diagnostics.txt"' );
			echo "OS Background Remover diagnostics\nPlugin {$report['plugin']}\nWordPress {$report['wordpress']}\nWooCommerce {$report['woocommerce']}\nPHP {$report['php']}\n";
			echo 'Circuit ' . $report['circuit']['state'] . "\n";
			echo 'Storage known ' . ( $report['storage']['known'] ? 'yes' : 'no' ) . "\n";
			foreach ( $report['recent_errors'] as $row ) {
				echo $row['created_at'] . ' ' . $row['severity'] . ' ' . $row['event_type'] . ' ' . $row['details'] . "\n";
			}
		}
		exit;
	}
}
