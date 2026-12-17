<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

final class Gallery_Queue {
	const GROUP = 'osbg-gallery-processing';
	const HOOK = 'osbg_process_gallery_image';
	const SWEEP = 'osbg_sweep_gallery_jobs';

	public static function schedule(): void {
		if ( function_exists( 'as_has_scheduled_action' ) && ! as_has_scheduled_action( self::SWEEP, array(), self::GROUP ) ) {
			as_schedule_recurring_action( time() + 60, 60, self::SWEEP, array(), self::GROUP, true );
		}
	}

	private static function kick(): void {
		as_enqueue_async_action( self::HOOK, array(), self::GROUP );
	}

	public static function enqueue( int $product_id, int $only = 0, bool $retry = false ) {
		if ( ! function_exists( 'as_enqueue_async_action' ) || ! did_action( 'action_scheduler_init' ) ) {
			return new \WP_Error( 'scheduler_missing', 'WooCommerce Action Scheduler is unavailable.' );
		}
		$product = Gallery_Eligibility::product( $product_id );
		if ( is_wp_error( $product ) ) {
			return $product;
		}
		$gallery = Gallery_Eligibility::gallery( $product );
		$protected = Gallery_Eligibility::protected( $product );
		$settings = Settings::get();
		$options = Image_Processor::options( array(
			'background' => $settings['wc_background'], 'model' => $settings['wc_model'],
			'format' => 'JPEG', 'quality' => '95',
		) );
		if ( is_wp_error( $options ) ) {
			return $options;
		}
		$options_json = wp_json_encode( $options );
		$eligible_retry = $retry ? array_map( 'intval', array_column( array_filter( Gallery_Jobs::rows( $product_id ), static fn( $row ) => in_array( $row['status'], array( 'failed', 'conflict' ), true ) ), 'original_id' ) ) : array();
		$count = 0;
		foreach ( $gallery as $position => $original ) {
			if ( ( $only && $only !== $original ) || ( $retry && ! in_array( $original, $eligible_retry, true ) ) ) {
				continue;
			}
			$source = Gallery_Eligibility::image( $original, $protected );
			if ( is_wp_error( $source ) ) {
				if ( $only ) {
					return $source;
				}
				continue;
			}
			$checksum = hash_file( 'sha256', $source['path'] );
			if ( ! $checksum ) {
				continue;
			}
			$count += (int) Gallery_Jobs::enqueue( array(
				'product_id' => $product_id, 'original_id' => $original, 'original_checksum' => $checksum,
				'position' => $position, 'options' => $options_json, 'config_hash' => hash( 'sha256', $options_json ),
				'max_retries' => min( 3, (int) $settings['wc_retries'] ),
			) );
		}
		if ( $count ) {
			Gallery_Jobs::index( $product_id );
			self::kick();
		}
		return $count;
	}

	public static function run(): void {
		if ( ! WooCommerce::available() || Gallery_Jobs::VERSION !== get_option( Gallery_Jobs::SCHEMA ) ) {
			return;
		}
		$more = Database::lock( 'gallery-worker', static function () {
			foreach ( Gallery_Jobs::recover() as $job ) {
				self::recover( $job );
			}
			if ( Reliability::ai_blocked() ) {
				return false;
			}
			$job = Gallery_Jobs::next();
			$token = wp_generate_password( 20, false );
			if ( ! $job || ! Gallery_Jobs::transition( $job, 'processing', array( 'attempts' => (int) $job['attempts'] + 1, 'lock_token' => $token, 'checkpoint' => 'claimed' ) ) ) {
				return false;
			}
			$job['lock_token'] = $token;
			$job['status'] = 'processing';
			++$job['attempts'];
			Gallery_Jobs::index( (int) $job['product_id'] );
			$previous = get_current_user_id();
			wp_set_current_user( (int) $job['user_id'] );
			try {
				$result = self::execute( $job );
			} catch ( \Throwable $error ) {
				$result = new \WP_Error( 'job_error', 'The worker encountered an unexpected error. Review the gallery before retrying.' );
			} finally {
				wp_set_current_user( $previous );
			}
			if ( is_wp_error( $result ) ) {
				self::fail( $job, $result );
			}
			Gallery_Jobs::index( (int) $job['product_id'] );
			return null !== Gallery_Jobs::next();
		} );
		if ( true === $more ) {
			self::kick();
		}
	}

	public static function execute( array $job ) {
		$product = Gallery_Eligibility::product( (int) $job['product_id'] );
		if ( is_wp_error( $product ) ) {
			return $product;
		}
		$original = (int) $job['original_id'];
		$reference = (int) ( $job['source_ref'] ?: $original );
		if ( ! in_array( $reference, Gallery_Eligibility::gallery( $product ), true ) ) {
			return new \WP_Error( 'gallery_conflict', 'The image was removed while waiting for processing.' );
		}
		if ( $reference !== $original && ! current_user_can( 'edit_post', $reference ) ) {
			return new \WP_Error( 'forbidden', 'You cannot replace this derivative attachment reference.' );
		}
		if ( in_array( $reference, Gallery_Eligibility::protected( $product ), true )
			|| ( $reference !== $original && (int) get_post_meta( $reference, '_osbg_original_id', true ) !== $original ) ) {
			return new \WP_Error( 'protected', 'The current reference is protected or its source changed.' );
		}
		$input = Gallery_Eligibility::image( $original, Gallery_Eligibility::protected( $product ) );
		if ( is_wp_error( $input ) ) {
			return $input;
		}
		Backup_Manager::store( $original );
		$options = json_decode( $job['options'], true );
		$existing = (int) $job['processed_id'];
		$result = $existing && ! is_wp_error( Media::path( $existing ) )
			? array( 'saved' => $existing, 'reused' => 1, 'duration' => 0 )
			: Image_Processor::process( array( 'attachment_id' => $original ) + $options, array(), $job['original_checksum'], (int) ( $options['campaign_timeout'] ?? 0 ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$job['processed_id'] = (int) $result['saved'];
		$metrics = array(
			'processed_id' => $job['processed_id'],
			'duration_ms' => (int) ( $result['duration'] ?? 0 ),
			'reused' => (int) ! empty( $result['reused'] ),
			'checkpoint' => 'attachment',
		);
		if ( ! $metrics['reused'] ) {
			$metadata = wp_get_attachment_metadata( $job['processed_id'] ) ?: array();
			$path = Media::path( $job['processed_id'] );
			$metrics['storage_bytes'] = (int) ( $metadata['filesize'] ?? ( is_wp_error( $path ) ? 0 : filesize( $path ) ) )
				+ array_sum( array_column( $metadata['sizes'] ?? array(), 'filesize' ) );
		}
		if ( ! Gallery_Jobs::transition( $job, 'processing', $metrics ) ) {
			// An unchanged same-second UPDATE can return zero. Refuse to mutate without a persisted mapping.
			$stored = Gallery_Jobs::rows( (int) $job['product_id'] );
			$stored = array_column( $stored, 'processed_id', 'id' );
			if ( (int) ( $stored[ $job['id'] ] ?? 0 ) !== $job['processed_id'] ) {
				return new \WP_Error( 'job_error', 'The processed attachment mapping could not be stored.' );
			}
		}
		if ( $reference === $job['processed_id'] ) {
			Gallery_Jobs::transition( $job, 'skipped', array( 'error_code' => 'unchanged', 'error' => 'The matching result is already in the gallery.', 'lease_until' => null ) );
			return true;
		}
		Reliability::checkpoint( 'before_gallery' );
		$replaced = empty( $job['event_source'] ) ? Gallery_Replacer::replace( $job ) :
			Database::lock( 'automation-policy', static function () use ( $job ) {
				return Gallery_Replacer::replace( $job );
			} );
		if ( is_wp_error( $replaced ) ) {
			return $replaced;
		}
		Reliability::checkpoint( 'after_gallery' );
		Reliability::checkpoint( 'before_complete' );
		Gallery_Jobs::transition( $job, 'completed', array( 'error' => '', 'error_code' => '', 'lease_until' => null, 'checkpoint' => 'completed' ) );
		Reliability::touch_queue();
		Reliability::circuit_ok();
		return true;
	}

	private static function recover( array $job ): void {
		$product = wc_get_product( (int) $job['product_id'] );
		$gallery = $product ? Gallery_Eligibility::gallery( $product ) : array();
		if ( in_array( (int) $job['processed_id'], $gallery, true ) && ! in_array( (int) ( $job['source_ref'] ?: $job['original_id'] ), $gallery, true ) ) {
			Gallery_Jobs::transition( $job, 'completed', array( 'error' => '', 'error_code' => '', 'lease_until' => null ) );
		} else {
			self::fail( $job, new \WP_Error( 'backend_timeout', 'The worker stopped before it completed.' ) );
		}
		Gallery_Jobs::index( (int) $job['product_id'] );
	}

	private static function fail( array $job, \WP_Error $error ): void {
		$code = $error->get_error_code();
		$fields = array( 'error' => $error->get_error_message() );
		Reliability::circuit_fail( $code );
		if ( in_array( $code, array( 'backend_unreachable', 'backend_timeout', 'backend_busy', 'model_unavailable', 'backend_error' ), true )
			&& (int) $job['attempts'] <= (int) $job['max_retries'] ) {
			$retry_time = time() + 30 * ( 2 ** ( (int) $job['attempts'] - 1 ) );
			$fields['available_at'] = gmdate( 'Y-m-d H:i:s', $retry_time );
			if ( Gallery_Jobs::transition( $job, 'pending', $fields ) ) {
				as_schedule_single_action( $retry_time, self::HOOK, array(), self::GROUP );
			}
			return;
		}
		$status = 'gallery_conflict' === $code ? 'conflict' : ( in_array( $code, array( 'protected', 'already_processed' ), true ) ? 'skipped' : 'failed' );
		Gallery_Jobs::transition( $job, $status, $fields );
	}

	public static function cancel( int $product ) {
		$access = Gallery_Eligibility::product( $product );
		if ( is_wp_error( $access ) ) {
			return $access;
		}
		$count = 0;
		foreach ( Gallery_Jobs::rows( $product ) as $job ) {
			if ( 'pending' === $job['status'] && ! (int) $job['campaign_id'] && empty( $job['event_source'] ) ) {
				$count += (int) Gallery_Jobs::transition( $job, 'cancelled' );
			}
		}
		Gallery_Jobs::index( $product );
		return $count;
	}

	public static function restore( int $product, int $only = 0 ) {
		$access = Gallery_Eligibility::product( $product );
		if ( is_wp_error( $access ) ) {
			return $access;
		}
		$gallery = Gallery_Eligibility::gallery( $access );
		$count = 0;
		$errors = array();
		foreach ( Gallery_Jobs::restorable( $product ) as $job ) {
			$processed = (int) $job['processed_id'];
			if ( 'completed' !== $job['status'] || ( $only && $only !== $processed ) || ! in_array( $processed, $gallery, true ) ) {
				continue;
			}
			$result = Gallery_Replacer::replace( $job, true );
			if ( is_wp_error( $result ) ) {
				$errors[] = $result->get_error_message();
				continue;
			}
			Gallery_Jobs::transition( $job, 'restored', array( 'restored_at' => Gallery_Jobs::now() ) );
			++$count;
		}
		Gallery_Jobs::index( $product );
		return array( 'count' => $count, 'errors' => array_values( array_unique( $errors ) ) );
	}
}
