<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

final class Bulk_Queue {
	const GROUP = 'osbg-bulk-processing';
	const HOOK = 'osbg_bulk_tick';
	const SWEEP = 'osbg_bulk_recover';
	const COOLDOWN = 'osbg_bulk_backend_cooldown';
	const TRANSIENT_ERRORS = array( 'backend_unreachable', 'backend_timeout', 'backend_busy', 'model_unavailable', 'backend_error' );

	public static function schedule(): void {
		if ( function_exists( 'as_has_scheduled_action' ) && ! as_has_scheduled_action( self::SWEEP, array(), self::GROUP ) ) {
			as_schedule_recurring_action( time() + 60, 60, self::SWEEP, array(), self::GROUP, true );
		}
	}

	public static function unschedule(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			foreach ( array( self::HOOK, self::SWEEP ) as $hook ) {
				as_unschedule_all_actions( $hook, array(), self::GROUP );
			}
		}
	}

	public static function kick(): void {
		// Bound the scheduled work independently of catalog size. The recurring action repairs missed dispatch.
		if ( function_exists( 'as_next_scheduled_action' ) && ! is_int( as_next_scheduled_action( self::HOOK, array(), self::GROUP ) ) ) {
			as_schedule_single_action( time() + 2, self::HOOK, array(), self::GROUP );
		}
	}

	public static function products( array $campaign, array $config ): array {
		global $wpdb;
		$filter = static function ( array $args, array $vars ) use ( $campaign, $config ): array {
			if ( empty( $vars['osbg_campaign_scan'] ) ) {
				return $args;
			}
			$args['osbg_id_range'] = array( (int) $campaign['scan_cursor'], (int) $campaign['ceiling'] );
			if ( $config['products'] ) {
				$args['post__in'] = $config['products'];
			}
			if ( $config['categories'] ) {
				$args['tax_query'][] = array(
					'taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => $config['categories'],
					'include_children' => $config['children'],
				);
			}
			return $args;
		};
		$where = static function ( string $where, \WP_Query $query ) use ( $wpdb ): string {
			$range = $query->get( 'osbg_id_range' );
			return $range ? $where . $wpdb->prepare( " AND {$wpdb->posts}.ID > %d AND {$wpdb->posts}.ID <= %d", ...$range ) : $where;
		};
		add_filter( 'woocommerce_product_data_store_cpt_get_products_query', $filter, 10, 2 );
		add_filter( 'posts_where', $where, 10, 2 );
		try {
			return wc_get_products( array(
				'return' => 'ids', 'limit' => $config['batch'], 'orderby' => 'ID', 'order' => 'ASC',
				'status' => $config['statuses'], 'type' => $config['types'], 'osbg_campaign_scan' => true,
			) );
		} finally {
			remove_filter( 'woocommerce_product_data_store_cpt_get_products_query', $filter );
			remove_filter( 'posts_where', $where );
		}
	}

	private static function scan( array $campaign, array $config ): void {
		global $wpdb;
		$ids = self::products( $campaign, $config );
		$stats = json_decode( $campaign['scan_totals'], true ) + array_fill_keys(
			array( 'products', 'products_with_galleries', 'eligible_products', 'references', 'featured', 'previously_processed', 'unsupported', 'missing', 'oversized', 'input_bytes' ), 0
		);
		$options = wp_json_encode( $config['options'] + array( 'campaign_timeout' => $config['timeout'] ) );
		$cursor = (int) $campaign['scan_cursor'];
		foreach ( $ids as $id ) {
			$cursor = (int) $id;
			$product = Gallery_Eligibility::product( $cursor );
			if ( is_wp_error( $product ) ) {
				continue;
			}
			++$stats['products'];
			$gallery = Gallery_Eligibility::gallery( $product );
			$stats['products_with_galleries'] += (int) (bool) $gallery;
			$stats['references'] += count( $gallery );
			$stats['featured'] += (int) (bool) $product->get_image_id( 'edit' );
			$protected = Gallery_Eligibility::protected( $product );
			$failed = 'failed' === $config['mode'] ? array_column( array_filter( Gallery_Jobs::rows( $cursor ), static fn( $row ) => in_array( $row['status'], array( 'failed', 'conflict' ), true ) ), 'original_id' ) : array();
			$eligible = false;
			foreach ( $gallery as $position => $ref ) {
				$parent = (int) get_post_meta( $ref, '_osbg_original_id', true );
				$original = 'reprocess' === $config['mode'] && $parent ? $parent : $ref;
				$generated = $parent || get_post_meta( $ref, '_osbg_generated', true ) || get_post_meta( $ref, '_osbg_fingerprint', true );
				$stats['previously_processed'] += (int) (bool) $generated;
				$source = Gallery_Eligibility::image( $original, $protected );
				$reason = match ( true ) {
					in_array( $ref, $protected, true ) => 'protected',
					'failed' === $config['mode'] && ! in_array( (string) $original, array_map( 'strval', $failed ), true ) => 'not_failed',
					'reprocess' === $config['mode'] && ! $parent => 'not_processed',
					$generated && 'reprocess' !== $config['mode'] => 'already_processed',
					$ref !== $original && ! current_user_can( 'edit_post', $ref ) => 'forbidden',
					is_wp_error( $source ) => $source->get_error_code(),
					default => '',
				};
				$checksum = $reason ? '' : hash_file( 'sha256', $source['path'] );
				if ( ! $reason && ! $checksum ) {
					$reason = 'missing_attachment';
				}
				$counter = array( 'invalid_image' => 'unsupported', 'missing_attachment' => 'missing', 'too_large' => 'oversized' )[ $reason ] ?? '';
				if ( $counter ) {
					++$stats[ $counter ];
				}
				if ( ! $reason ) {
					$eligible = true;
					$stats['input_bytes'] += $source['bytes'];
				}
				Campaigns::stage( $campaign, array(
					'product_id' => $cursor, 'original_id' => $original, 'source_ref' => $ref,
					'original_checksum' => $checksum ?: '', 'config_hash' => hash( 'sha256', wp_json_encode( $config['options'] ) ),
					'options' => $options, 'position' => $position, 'max_retries' => $config['retries'],
					'status' => $reason ? 'excluded' : 'preview', 'error_code' => $reason,
				) );
			}
			$stats['eligible_products'] += (int) $eligible;
		}
		if ( ! Campaigns::update( $campaign, array(
			'scan_cursor' => $cursor, 'scan_totals' => wp_json_encode( $stats ),
			'status' => count( $ids ) < $config['batch'] ? 'ready' : 'scanning',
		) ) ) {
			throw new \RuntimeException( 'The campaign changed during scanning.' );
		}
	}

	public static function concurrency(): int {
		return defined( 'OSBG_BULK_CONCURRENCY' ) ? max( 1, min( 4, (int) OSBG_BULK_CONCURRENCY ) ) : 1;
	}

	public static function run_scheduled(): void {
		self::run( 10 );
	}

	public static function run( int $limit = 1 ): void {
		if ( ! WooCommerce::available() || '1' !== get_option( Campaigns::SCHEMA ) || Gallery_Jobs::VERSION !== get_option( Gallery_Jobs::SCHEMA ) ) {
			return;
		}
		// Slot one is also used by the single-product queue.
		for ( $slot = 1; $slot <= self::concurrency(); ++$slot ) {
			$key = 1 === $slot ? 'gallery-worker' : 'gallery-worker-' . $slot;
			$work = Database::lock( $key, static function () use ( $limit ) {
				$deadline = microtime( true ) + 15;
				$worked = false;
				for ( $i = 0; $i < $limit && microtime( true ) < $deadline; ++$i ) {
					if ( ! self::tick() ) {
						return false;
					}
					$worked = true;
				}
				return $worked;
			} );
			if ( ! is_wp_error( $work ) ) {
				if ( $work ) {
					self::kick();
				}
				return;
			}
		}
	}

	public static function work( int $id ): string {
		if ( get_option( Reliability::PAUSE ) ) {
			return 'Processing is paused. Open Queue and click Resume AI Processing.';
		}
		if ( get_option( Reliability::HALT ) ) {
			$free = self::space();
			return null === $free
				? 'Processing is paused because disk space could not be checked.'
				: 'Processing is paused because only ' . size_format( $free ) . ' is free. Free a little space, then reload this page.';
		}
		// An earlier timeout must not freeze a campaign the user is watching.
		delete_transient( self::COOLDOWN );
		$campaign = Campaigns::get( $id );
		if ( $campaign && in_array( $campaign['status'], array( 'scanning', 'queued', 'processing' ), true ) && $campaign['next_run'] > Gallery_Jobs::now() ) {
			Campaigns::update( $campaign, array( 'next_run' => Gallery_Jobs::now() ) );
		}
		self::tick( $id );
		return '';
	}

	public static function tick( int $only = 0 ): bool {
		global $wpdb;
		Database::lock( 'bulk-lease-recovery', static function () {
			self::recover();
			return true;
		} );
		if ( $only ) {
			$campaign = $wpdb->get_row( $wpdb->prepare(
				"SELECT * FROM %i WHERE id=%d AND status IN ('scanning','queued','processing','restoring') LIMIT 1",
				Campaigns::table(), $only
			), ARRAY_A );
		} else {
			$campaign = $wpdb->get_row( $wpdb->prepare(
				"SELECT * FROM %i WHERE (status IN ('scanning','restoring') OR (%d=0 AND status IN ('queued','processing'))) AND next_run<=%s ORDER BY next_run,id LIMIT 1",
				Campaigns::table(), (int) ( (bool) get_transient( self::COOLDOWN ) || (bool) get_option( Reliability::PAUSE ) || (bool) get_option( Reliability::HALT ) ), Gallery_Jobs::now()
			), ARRAY_A );
		}
		if ( ! $campaign ) {
			return false;
		}
		$config = json_decode( $campaign['config'], true );
		$previous = get_current_user_id();
		wp_set_current_user( (int) $campaign['user_id'] );
		try {
			if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'manage_woocommerce' ) ) {
				Campaigns::update( $campaign, array( 'status' => 'failed', 'completed_at' => Gallery_Jobs::now() ) );
			} elseif ( 'scanning' === $campaign['status'] ) {
				Database::lock( 'campaign-control-' . $campaign['id'], static function () use ( $wpdb, $campaign, $config ) {
					$current = Campaigns::get( (int) $campaign['id'] );
					if ( 'scanning' !== $current['status'] ) {
						return false;
					}
					$wpdb->query( 'START TRANSACTION' );
					try {
						self::scan( $current, $config );
						$wpdb->query( 'COMMIT' );
					} catch ( \Throwable $error ) {
						$wpdb->query( 'ROLLBACK' );
						Campaigns::update( $current, array( 'status' => 'failed', 'completed_at' => Gallery_Jobs::now() ) );
					}
					return true;
				} );
			} elseif ( 'restoring' === $campaign['status'] ) {
				Database::lock( 'campaign-control-' . $campaign['id'], static function () use ( $campaign ) {
					$current = Campaigns::get( (int) $campaign['id'] );
					if ( 'restoring' === $current['status'] ) {
						self::restore( $current );
					}
					return true;
				} );
			} else {
				self::process( $campaign, $config );
			}
		} finally {
			wp_set_current_user( $previous );
		}
		return true;
	}

	private static function process( array $campaign, array $config ): void {
		global $wpdb;
		$id = (int) $campaign['id'];
		$job = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM %i WHERE campaign_id=%d AND status IN ('preview','pending') AND available_at<=%s ORDER BY available_at,id LIMIT 1",
			Gallery_Jobs::table(), $id, Gallery_Jobs::now()
		), ARRAY_A );
		if ( $job && 'pending' === $job['status'] && Reliability::waiting_before( 80, $id ) ) {
			Campaigns::update( $campaign, array( 'next_run' => gmdate( 'Y-m-d H:i:s', time() + 20 ) ) );
			return;
		}
		if ( ! $job ) {
			$stats = Campaigns::totals( $id );
			if ( ! array_intersect( array_keys( $stats ), array( 'preview', 'pending', 'processing' ) ) ) {
				$status = isset( $stats['failed'] ) || isset( $stats['conflict'] ) ? 'completed_errors' : 'completed';
				Campaigns::update( $campaign, array( 'status' => $status, 'completed_at' => Gallery_Jobs::now() ) );
			} else {
				Campaigns::update( $campaign, array( 'next_run' => gmdate( 'Y-m-d H:i:s', time() + 20 ) ) );
			}
			return;
		}
		// A single SQL claim also checks campaign state, so cancel and pause block further claims.
		$token = wp_generate_password( 20, false );
		$claimed = $wpdb->query( $wpdb->prepare(
			"UPDATE %i j JOIN %i c ON c.id=j.campaign_id SET j.status='processing',j.attempts=j.attempts+1,j.updated_at=%s,j.lease_until=%s,j.lock_token=%s,j.checkpoint='claimed',c.status='processing'
			WHERE j.id=%d AND j.status=%s AND c.status IN ('queued','processing')",
			Gallery_Jobs::table(), Campaigns::table(), Gallery_Jobs::now(), gmdate( 'Y-m-d H:i:s', time() + 600 ), $token, $job['id'], $job['status']
		) );
		if ( ! $claimed ) {
			return;
		}
		$job['lock_token'] = $token;
		$job['status'] = 'processing';
		++$job['attempts'];
		try {
			$space = self::space();
			$result = null !== $space && $space < $config['reserve_bytes']
				? new \WP_Error( 'storage_low', 'Available upload storage is below the campaign reserve.' )
				: Gallery_Queue::execute( $job );
		} catch ( \Throwable $error ) {
			$result = new \WP_Error( 'job_error', 'Unexpected worker error. Review the gallery before retrying.' );
		}
		$current = Campaigns::get( $id );
		if ( is_wp_error( $result ) ) {
			Database::lock( 'campaign-control-' . $id, static function () use ( $job, $result, $id, $config ) {
				self::fail( $job, $result, Campaigns::get( $id ), $config );
				return true;
			} );
		} else {
			Campaigns::update( $current, array( 'fail_streak' => 0 ) );
		}
		Gallery_Jobs::index( (int) $job['product_id'] );
	}

	public static function space(): ?int {
		$uploads = wp_get_upload_dir();
		$free = @disk_free_space( $uploads['basedir'] );
		return false === $free ? null : (int) $free;
	}

	private static function fail( array $job, \WP_Error $error, array $campaign, array $config ): void {
		$code = $error->get_error_code();
		Reliability::circuit_fail( $code );
		$data = array( 'error_code' => $code, 'error' => $error->get_error_message(), 'lease_until' => null );
		$temporary = in_array( $code, self::TRANSIENT_ERRORS, true );
		if ( $temporary && (int) $job['attempts'] <= (int) $job['max_retries'] && 'cancelled' !== $campaign['status'] ) {
			$delay = max( (int) $error->get_error_data(), $config['retry_delay'] * ( 2 ** max( 0, (int) $job['attempts'] - 1 ) ) + wp_rand( 0, 10 ) );
			$data['available_at'] = gmdate( 'Y-m-d H:i:s', time() + min( DAY_IN_SECONDS, $delay ) );
			Gallery_Jobs::transition( $job, 'pending', $data );
		} else {
			Gallery_Jobs::transition( $job, 'gallery_conflict' === $code ? 'conflict' : ( 'protected' === $code ? 'skipped' : 'failed' ), $data );
		}
		if ( $temporary && 'backend_busy' !== $code ) {
			$streak = (int) $campaign['fail_streak'] + 1;
			$fields = array( 'fail_streak' => $streak );
			if ( $streak >= 3 ) {
				$fields['next_run'] = gmdate( 'Y-m-d H:i:s', time() + 180 );
				set_transient( self::COOLDOWN, 1, 180 );
			}
			Campaigns::update( $campaign, $fields );
		} elseif ( 'storage_low' === $code && 'processing' === $campaign['status'] ) {
			Campaigns::update( $campaign, array( 'status' => 'paused' ) );
		}
	}

	private static function recover(): void {
		global $wpdb;
		$jobs = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM %i WHERE campaign_id>0 AND status='processing' AND lease_until<%s ORDER BY lease_until LIMIT 20",
			Gallery_Jobs::table(), Gallery_Jobs::now()
		), ARRAY_A );
		foreach ( $jobs as $job ) {
			$campaign = Campaigns::get( (int) $job['campaign_id'] );
			if ( ! $campaign ) {
				continue;
			}
			$product = wc_get_product( (int) $job['product_id'] );
			$gallery = $product ? Gallery_Eligibility::gallery( $product ) : array();
			if ( (int) $job['processed_id'] && in_array( (int) $job['processed_id'], $gallery, true )
				&& ( (int) $job['processed_id'] === (int) $job['source_ref'] || ! in_array( (int) $job['source_ref'], $gallery, true ) ) ) {
				Gallery_Jobs::transition( $job, (int) $job['processed_id'] === (int) $job['source_ref'] ? 'skipped' : 'completed', array( 'lease_until' => null ) );
			} else {
				self::fail( $job, new \WP_Error( 'backend_timeout', 'An interrupted job was recovered.' ), $campaign, json_decode( $campaign['config'], true ) );
			}
			Gallery_Jobs::index( (int) $job['product_id'] );
		}
	}

	private static function restore( array $campaign ): void {
		global $wpdb;
		$jobs = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM %i WHERE campaign_id=%d AND status='completed' AND restored_at IS NULL ORDER BY id LIMIT 15",
			Gallery_Jobs::table(), $campaign['id']
		), ARRAY_A );
		if ( ! $jobs ) {
			$counts = Campaigns::totals( (int) $campaign['id'] );
			Campaigns::update( $campaign, array( 'status' => isset( $counts['restore_conflict'] ) ? 'restore_errors' : 'restored' ) );
			return;
		}
		foreach ( $jobs as $job ) {
			$newer = $wpdb->get_var( $wpdb->prepare(
				"SELECT id FROM %i WHERE product_id=%d AND original_id=%d AND id>%d AND status IN ('completed','restored','restore_conflict') LIMIT 1",
				Gallery_Jobs::table(), $job['product_id'], $job['original_id'], $job['id']
			) );
			$result = $newer || (int) $job['processed_id'] === (int) $job['source_ref']
				? new \WP_Error( 'restore_conflict', 'This campaign did not change the reference or a newer job owns it.' )
				: Gallery_Replacer::replace( $job, true );
			Gallery_Jobs::transition( $job, is_wp_error( $result ) ? 'restore_conflict' : 'restored', array(
				'restored_at' => Gallery_Jobs::now(),
				'error' => is_wp_error( $result ) ? $result->get_error_message() : '',
			) );
			Gallery_Jobs::index( (int) $job['product_id'] );
		}
	}
}
