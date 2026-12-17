<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

final class Automation_Queue {
	const GROUP = 'osbg-automatic-processing';
	const TICK = 'osbg_inspect_product_gallery';
	const SWEEP = 'osbg_recover_automation_jobs';
	const RECONCILE = 'osbg_reconcile_product_galleries';
	const SCAN = 'osbg_automation_checkpoint';
	const NOTICE = 'osbg_automation_notice';

	public static function schedule(): void {
		$policy = Automation_Rules::settings();
		if ( 'disabled' === $policy['state'] || ! function_exists( 'as_has_scheduled_action' ) ) {
			return;
		}
		if ( ! as_has_scheduled_action( self::SWEEP, array(), self::GROUP ) ) {
			as_schedule_recurring_action( time() + 60, 60, self::SWEEP, array(), self::GROUP, true );
		}
		if ( 'enabled' !== $policy['state'] ) {
			as_unschedule_all_actions( self::RECONCILE, array(), self::GROUP );
			return;
		}
		if ( ! as_has_scheduled_action( self::RECONCILE, array(), self::GROUP ) ) {
			$interval = max( 1, (int) $policy['interval'] ) * HOUR_IN_SECONDS;
			as_schedule_recurring_action( time() + $interval, $interval, self::RECONCILE, array(), self::GROUP, true );
		}
	}

	public static function unschedule(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			foreach ( array( self::TICK, self::SWEEP, self::RECONCILE ) as $hook ) {
				as_unschedule_all_actions( $hook, array(), self::GROUP );
			}
		}
	}

	public static function kick( int $delay = 0 ): void {
		if ( ! function_exists( 'as_next_scheduled_action' ) || ! did_action( 'action_scheduler_init' ) ) {
			return;
		}
		$next = as_next_scheduled_action( self::TICK, array(), self::GROUP );
		if ( ! is_int( $next ) ) {
			as_schedule_single_action( time() + max( 2, $delay ), self::TICK, array(), self::GROUP );
		}
	}

	public static function start_scan(): void {
		$policy = Automation_Rules::settings();
		if ( 'enabled' !== $policy['state'] || ! WooCommerce::available() ) {
			return;
		}
		Database::lock( 'automation-inspect', static function () use ( $policy ) {
			if ( ! get_option( self::SCAN ) ) {
				$last = wc_get_products( array(
					'return' => 'ids', 'limit' => 1, 'orderby' => 'ID', 'order' => 'DESC',
					'type' => array( 'simple', 'variable', 'grouped', 'external' ), 'status' => $policy['statuses'],
				) );
				update_option( self::SCAN, array( 'scan_cursor' => 0, 'ceiling' => (int) ( $last[0] ?? 0 ) ), false );
			}
			return true;
		} );
		self::kick();
	}

	private static function scan( array $policy ): bool {
		$checkpoint = get_option( self::SCAN );
		if ( ! $checkpoint ) {
			return false;
		}
		$ids = Bulk_Queue::products( $checkpoint, array(
			'products' => array(), 'categories' => array(), 'statuses' => $policy['statuses'],
			'types' => array( 'simple', 'variable', 'grouped', 'external' ), 'batch' => 30,
		) );
		foreach ( $ids as $id ) {
			// Stage one durable event per product. The event reader also handles save/import events.
			Automation_Events::record( (int) $id, 'reconcile' );
			$checkpoint['scan_cursor'] = (int) $id;
		}
		if ( count( $ids ) < 30 ) {
			delete_option( self::SCAN );
			update_option( 'osbg_last_reconciliation', Gallery_Jobs::now(), false );
		} else {
			update_option( self::SCAN, $checkpoint, false );
		}
		return (bool) $ids;
	}

	private static function original_checksum( int $reference ): string {
		global $wpdb;
		$checksum = (string) get_post_meta( $reference, '_osbg_original_checksum', true );
		if ( $checksum ) {
			return $checksum;
		}
		return (string) $wpdb->get_var( $wpdb->prepare(
			'SELECT original_checksum FROM %i WHERE processed_id=%d ORDER BY id DESC LIMIT 1', Database::table(), $reference
		) );
	}

	private static function inspect( array $event, array $policy ): void {
		global $wpdb;
		$product = Gallery_Eligibility::product( (int) $event['product_id'] );
		if ( is_wp_error( $product ) || ( isset( $policy[ $event['event_source'] ] ) && ! $policy[ $event['event_source'] ] ) ) {
			return;
		}
		$options = Automation_Rules::options( $product, $policy );
		if ( is_wp_error( $options ) ) {
			return;
		}
		$id = $product->get_id();
		$protected = Gallery_Eligibility::protected( $product );
		$featured = (int) $product->get_image_id( 'edit' );
		if ( $featured ) {
			update_post_meta( $id, '_osbg_auto_featured', $featured );
		} else {
			delete_post_meta( $id, '_osbg_auto_featured' );
		}
		$hash = Automation_Rules::fingerprint( $options );
		$now = Gallery_Jobs::now();
		foreach ( Gallery_Eligibility::gallery( $product ) as $position => $reference ) {
			$original = (int) get_post_meta( $reference, '_osbg_original_id', true ) ?: $reference;
			if ( in_array( $reference, $protected, true ) || ! Automation_Rules::eligible_reference( $id, $original, $reference ) ) {
				continue;
			}
			$source = Gallery_Eligibility::image( $original, $protected );
			if ( is_wp_error( $source ) || ( $reference !== $original && ! current_user_can( 'edit_post', $reference ) ) ) {
				continue;
			}
			clearstatcache( true, $source['path'] );
			$checksum = @hash_file( 'sha256', $source['path'] );
			if ( ! $checksum ) {
				continue;
			}
			if ( $reference !== $original ) {
				$derivative = Media::path( $reference );
				$readable = ! is_wp_error( $derivative ) && ! is_wp_error( Security::image( $derivative, Security::MAX_OUTPUT ) );
				if ( $readable && ( empty( $policy['sources'] ) || hash_equals( self::original_checksum( $reference ), $checksum ) ) ) {
					continue;
				}
			}
			$key = hash( 'sha256', "$id:$original:$reference:$checksum:$hash" );
			$wpdb->query( $wpdb->prepare(
				"INSERT INTO %i (product_id,user_id,original_id,source_ref,auto_key,active_key,event_source,original_checksum,config_hash,options,position,priority,status,max_retries,created_at,updated_at,available_at)
				VALUES (%d,%d,%d,%d,%s,%s,%s,%s,%s,%s,%d,%d,'pending',%d,%s,%s,%s) ON DUPLICATE KEY UPDATE id=id",
				Gallery_Jobs::table(), $id, $policy['owner'], $original, $reference, $key, "$id:$original", $event['event_source'],
				$checksum, $hash, wp_json_encode( $options ), $position, 'reconcile' === $event['event_source'] ? 80 : ( 'new' === $event['event_source'] || 'manual' === $event['event_source'] ? 30 : 40 ), $policy['retries'], $now, $now, $now
			) );
		}
		self::remember( $product, $featured, $hash, $now );
	}

	private static function remember( $product, int $featured, string $config, string $now ): void {
		$parts = array( (string) $featured );
		$gallery = array();
		foreach ( Gallery_Eligibility::gallery( $product ) as $reference ) {
			$gallery[] = $reference;
			$original = (int) get_post_meta( $reference, '_osbg_original_id', true ) ?: $reference;
			$path = Media::path( $original );
			$parts[] = $reference . ':' . $original . ':' . ( is_wp_error( $path ) ? '' : (string) hash_file( 'sha256', $path ) );
		}
		update_post_meta( $product->get_id(), '_osbg_gallery_state', array(
			'featured' => $featured,
			'gallery' => $gallery,
			'hash' => hash( 'sha256', implode( '|', $parts ) ),
			'inspected_at' => $now,
			'config' => $config,
		) );
	}

	public static function run(): void {
		$policy = Automation_Rules::settings();
		if ( 'enabled' !== $policy['state'] || ! WooCommerce::available()
			|| '1' !== get_option( Automation_Events::SCHEMA ) || Gallery_Jobs::VERSION !== get_option( Gallery_Jobs::SCHEMA ) ) {
			return;
		}
		$inspected = Database::lock( 'automation-inspect', static function () use ( $policy ) {
			return Automation_Rules::as_owner( $policy, static function () use ( $policy ) {
				$events = Automation_Events::due();
				foreach ( $events as $event ) {
					self::inspect( $event, $policy );
					Automation_Events::finish( $event );
				}
				// Cap staged reconciliation events by draining a batch before enumerating more products.
				return $events ? true : self::scan( $policy );
			} );
		} );
		if ( is_wp_error( $inspected ) && 'automation_owner' === $inspected->get_error_code() ) {
			self::notice( $inspected );
			return;
		}
		// Coordinate with the single-product and bulk workers using the same first AI slot.
		$processed = Database::lock( 'gallery-worker', static function () use ( $policy ) {
			self::recover( $policy );
			if ( Reliability::ai_blocked() || Reliability::waiting_before( 30 ) ) {
				return false;
			}
			return self::process( $policy );
		} );
		if ( true === $processed || true === $inspected ) {
			self::kick();
		}
	}

	private static function process( array $policy ): bool {
		global $wpdb;
		$job = Database::lock( 'automation-policy', static function () use ( $wpdb, $policy ) {
			$current = Automation_Rules::settings();
			if ( 'enabled' !== $current['state'] || (int) $current['epoch'] !== (int) $policy['epoch'] ) {
				return null;
			}
			$token = wp_generate_password( 20, false );
			$row = $wpdb->get_row( $wpdb->prepare(
				"SELECT * FROM %i WHERE event_source<>'' AND status='pending' AND available_at<=%s ORDER BY IF(available_at < %s, 25, priority) ASC, available_at, id LIMIT 1",
				Gallery_Jobs::table(), Gallery_Jobs::now(), gmdate( 'Y-m-d H:i:s', time() - 900 )
			), ARRAY_A );
			if ( ! $row || ! Gallery_Jobs::transition( $row, 'processing', array(
				'attempts' => (int) $row['attempts'] + 1, 'lease_until' => gmdate( 'Y-m-d H:i:s', time() + 600 ),
				'lock_token' => $token, 'checkpoint' => 'claimed',
			) ) ) {
				return null;
			}
			$row['lock_token'] = $token;
			$row['status'] = 'processing';
			$row['policy_epoch'] = $current['epoch'];
			++$row['attempts'];
			return $row;
		} );
		if ( ! is_array( $job ) ) {
			return false;
		}
		try {
			$result = Automation_Rules::as_owner( $policy, static function () use ( $job, $policy ) {
				$product = Gallery_Eligibility::product( (int) $job['product_id'] );
				$access = is_wp_error( $product ) ? $product : Automation_Rules::job( $product, $job );
				if ( is_wp_error( $access ) ) {
					return $access;
				}
				$space = Bulk_Queue::space();
				if ( null !== $space && $space < $policy['reserve'] * 1024 * 1024 ) {
					return new \WP_Error( 'storage_low', 'Upload storage is below the automation reserve.' );
				}
				return Gallery_Queue::execute( $job );
			} );
		} catch ( \Throwable $error ) {
			$result = new \WP_Error( 'job_error', 'An unexpected worker error occurred.' );
		}
		if ( is_wp_error( $result ) ) {
			self::fail( $job, $result, $policy );
		} elseif ( get_option( 'osbg_automation_failures' ) && $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM %i WHERE id=%d AND status='completed' AND reused=0", Gallery_Jobs::table(), $job['id']
		) ) ) {
			delete_option( 'osbg_automation_failures' );
			update_option( self::NOTICE, array( 'code' => 'recovered', 'message' => 'The automatic worker recovered and completed a gallery request.' ), false );
		}
		Gallery_Jobs::index( (int) $job['product_id'] );
		return true;
	}

	private static function recover( array $policy ): void {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM %i WHERE event_source<>'' AND status='processing' AND lease_until<=%s ORDER BY lease_until LIMIT 10",
			Gallery_Jobs::table(), Gallery_Jobs::now()
		), ARRAY_A ) ?: array();
		foreach ( $rows as $job ) {
			$product = wc_get_product( (int) $job['product_id'] );
			$gallery = $product ? Gallery_Eligibility::gallery( $product ) : array();
			if ( (int) $job['processed_id'] && in_array( (int) $job['processed_id'], $gallery, true ) && ! in_array( (int) $job['source_ref'], $gallery, true ) ) {
				Gallery_Jobs::transition( $job, 'completed', array( 'lease_until' => null ) );
			} else {
				self::fail( $job, new \WP_Error( 'backend_timeout', 'An interrupted automation lease was recovered.' ), $policy );
			}
			Gallery_Jobs::index( (int) $job['product_id'] );
		}
	}

	private static function notice( \WP_Error $error ): void {
		update_option( self::NOTICE, array( 'code' => $error->get_error_code(), 'message' => $error->get_error_message() ), false );
		$policy = Automation_Rules::settings();
		if ( empty( $policy['notifications'] ) || empty( $policy['email'] ) || get_transient( 'osbg_automation_mail' ) ) {
			return;
		}
		$sent = wp_mail(
			(string) get_option( 'admin_email' ),
			'OS Background Remover automation',
			"Automatic gallery processing reported:\n\n" . $error->get_error_message() . "\n\nReview OS Background Remover → Automation. This email is limited to one message per hour."
		);
		if ( $sent ) {
			set_transient( 'osbg_automation_mail', 1, HOUR_IN_SECONDS );
		}
	}

	private static function fail( array $job, \WP_Error $error, array $policy ): void {
		$code = $error->get_error_code();
		Reliability::circuit_fail( $code );
		$data = array( 'error_code' => $code, 'error' => $error->get_error_message(), 'lease_until' => null );
		if ( in_array( $code, Bulk_Queue::TRANSIENT_ERRORS, true ) ) {
			$failures = (int) get_option( 'osbg_automation_failures', 0 ) + 1;
			update_option( 'osbg_automation_failures', $failures, false );
			self::notice( $error );
			if ( $failures >= 3 ) {
				set_transient( Bulk_Queue::COOLDOWN, 1, 180 );
				self::notice( new \WP_Error( 'cooldown', 'Automatic inference is temporarily suspended after repeated backend failures.' ) );
			}
			if ( (int) $job['attempts'] <= min( (int) $job['max_retries'], (int) $policy['retries'] ) ) {
				$delay = max( (int) $error->get_error_data(), 30 * ( 2 ** ( (int) $job['attempts'] - 1 ) ) + wp_rand( 0, 10 ) );
				Gallery_Jobs::transition( $job, 'pending', $data + array( 'available_at' => gmdate( 'Y-m-d H:i:s', time() + min( DAY_IN_SECONDS, $delay ) ) ) );
				return;
			}
		}
		if ( in_array( $code, array( 'invalid_key', 'missing_key', 'storage_low', 'automation_owner', 'invalid_url', 'missing_curl' ), true ) ) {
			self::notice( $error );
		}
		$status = match ( $code ) {
			'gallery_conflict' => 'conflict',
			'automation_disabled', 'automation_excluded', 'protected' => 'skipped',
			default => 'failed',
		};
		Gallery_Jobs::transition( $job, $status, $data );
	}
}
