<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

final class Bulk_Admin {
	public static function allowed(): bool {
		return current_user_can( 'manage_options' ) && current_user_can( 'manage_woocommerce' );
	}

	public static function register(): void {
		add_action( 'wp_ajax_osbg_campaign', array( self::class, 'ajax' ) );
		add_action( 'admin_post_osbg_campaign_csv', array( self::class, 'csv' ) );
		add_action( 'admin_enqueue_scripts', static function () {
			if ( 'osbg-bulk' === Security::value( $_GET, 'page' ) && self::allowed() ) {
				wp_enqueue_script( 'osbg-bulk', plugins_url( 'assets/js/bulk.js', FILE ), array(), VERSION, true );
				wp_localize_script( 'osbg-bulk', 'osbgBulk', array( 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'osbg_campaign' ) ) );
			}
		} );
	}

	private static function ids( $values, int $limit ): array {
		$values = array_filter( array_slice( (array) $values, 0, $limit ), static fn( $value ) => is_scalar( $value ) && ctype_digit( (string) $value ) );
		return array_values( array_unique( array_filter( array_map( 'absint', $values ) ) ) );
	}

	private static function configuration( array $request ) {
		$scope = Security::value( $request, 'scope' );
		$mode = Security::value( $request, 'mode' );
		if ( ! in_array( $scope, array( 'store', 'products', 'categories' ), true ) || ! in_array( $mode, array( 'unprocessed', 'failed', 'reprocess' ), true ) ) {
			return new \WP_Error( 'invalid_config', 'Choose a valid scope and processing mode.' );
		}
		$products = self::ids( $request['products'] ?? array(), 500 );
		$categories = self::ids( $request['categories'] ?? array(), 200 );
		if ( ( 'products' === $scope && ! $products ) || ( 'categories' === $scope && ! $categories ) ) {
			return new \WP_Error( 'invalid_config', 'Select at least one product or category for this scope.' );
		}
		$statuses = array_values( array_intersect( array( 'publish', 'draft', 'private' ), array_filter( (array) ( $request['statuses'] ?? array() ), 'is_string' ) ) );
		$types = array_values( array_intersect( array( 'simple', 'variable', 'grouped', 'external' ), array_filter( (array) ( $request['types'] ?? array() ), 'is_string' ) ) );
		if ( ! $statuses || ! $types ) {
			return new \WP_Error( 'invalid_config', 'Select at least one product status and type.' );
		}
		$options = Image_Processor::options( $request + array(
			'model' => Settings::get()['wc_model'], 'background' => '#FFFFFF', 'format' => 'JPEG', 'quality' => '95',
		) );
		if ( is_wp_error( $options ) ) {
			return $options;
		}
		$date = Security::value( $request, 'schedule' );
		$start = $date ? strtotime( $date . ' UTC' ) : time();
		if ( false === $start ) {
			return new \WP_Error( 'invalid_config', 'Enter a valid start time in UTC.' );
		}
		return array(
			'scope' => $scope, 'mode' => $mode, 'statuses' => $statuses, 'types' => $types,
			'products' => 'products' === $scope ? $products : array(),
			'categories' => 'categories' === $scope ? $categories : array(),
			'children' => '1' === Security::value( $request, 'children' ),
			'batch' => max( 1, min( 100, absint( Security::value( $request, 'batch', '50' ) ) ) ),
			'retries' => min( 3, absint( Security::value( $request, 'retries', '3' ) ) ),
			'retry_delay' => max( 10, min( 600, absint( Security::value( $request, 'retry_delay', '30' ) ) ) ),
			'timeout' => max( 10, min( 300, absint( Security::value( $request, 'timeout', '180' ) ) ) ),
			'reserve_bytes' => min( 102400, absint( Security::value( $request, 'reserve_mb', '256' ) ) ) * 1024 * 1024,
			'start' => gmdate( 'Y-m-d H:i:s', $start ), 'options' => $options,
			'autostart' => '1' === Security::value( $request, 'autostart' ),
		);
	}

	public static function ajax(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! self::allowed() || ! check_ajax_referer( 'osbg_campaign', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => 'You cannot perform this campaign action.' ), 403 );
		}
		if ( ! WooCommerce::available() || ! did_action( 'action_scheduler_init' ) ) {
			wp_send_json_error( array( 'message' => 'WooCommerce and Action Scheduler must be active.' ), 503 );
		}
		Reliability::storage_check();
		$request = wp_unslash( $_POST );
		$operation = Security::value( $request, 'operation' );
		if ( 'search' === $operation ) {
			$list = Product_Scanner::page( array( 'name_search' => Security::value( $request, 'search' ) ) );
			wp_send_json_success( array_values( array_map( static fn( $p ) => array( 'id' => $p->get_id(), 'name' => $p->get_name(), 'sku' => $p->get_sku() ), $list['products'] ) ) );
		}
		if ( in_array( $operation, array( 'create', 'draft' ), true ) ) {
			$config = self::configuration( $request );
			if ( is_wp_error( $config ) ) {
				wp_send_json_error( array( 'message' => $config->get_error_message() ), 422 );
			}
			$name = wp_html_excerpt( sanitize_text_field( Security::value( $request, 'name' ) ), 150 ) ?: 'Gallery campaign';
			$id = Campaigns::create( $name, $config, 'draft' === $operation );
			if ( ! $id ) {
				wp_send_json_error( array( 'message' => 'The campaign could not be saved.' ), 500 );
			}
			Bulk_Queue::kick();
			wp_send_json_success( array( 'url' => Admin::url( 'osbg-bulk', array( 'campaign' => $id ) ) ) );
		}
		$id = absint( Security::value( $request, 'campaign' ) );
		$campaign = Campaigns::get( $id );
		if ( ! $campaign ) {
			wp_send_json_error( array( 'message' => 'Campaign not found.' ), 404 );
		}
		if ( 'work' === $operation ) {
			$note = Bulk_Queue::work( $id );
			$report = Campaigns::report( Campaigns::get( $id ) );
			$report['note'] = $note;
			wp_send_json_success( $report );
		}
		if ( 'status' !== $operation ) {
			$result = Database::lock( 'campaign-control-' . $id, static function () use ( $id, $operation, $request ) {
				return self::control( Campaigns::get( $id ), $operation, absint( Security::value( $request, 'job' ) ) );
			} );
			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ), 409 );
			}
			Bulk_Queue::kick();
		}
		wp_send_json_success( Campaigns::report( Campaigns::get( $id ) ) );
	}

	public static function control( array $campaign, string $operation, int $job = 0 ) {
		global $wpdb;
		if ( ! self::allowed() ) {
			return new \WP_Error( 'forbidden', 'You cannot change this campaign.' );
		}
		$id = (int) $campaign['id'];
		$status = $campaign['status'];
		$now = Gallery_Jobs::now();
		$config = json_decode( $campaign['config'], true );
		$next = match ( $operation ) {
			'scan' => 'draft' === $status ? 'scanning' : '',
			'start' => 'ready' === $status ? 'queued' : '',
			'pause' => in_array( $status, array( 'queued', 'processing' ), true ) ? 'paused' : '',
			'resume' => 'paused' === $status ? 'queued' : '',
			'cancel' => in_array( $status, array( 'draft', 'scanning', 'ready', 'queued', 'processing', 'paused' ), true ) ? 'cancelled' : '',
			'retry' => in_array( $status, array( 'completed_errors', 'completed', 'failed', 'paused' ), true ) ? 'queued' : '',
			'restore' => in_array( $status, array( 'completed', 'completed_errors', 'cancelled', 'restore_errors', 'failed' ), true ) ? 'restoring' : '',
			default => '',
		};
		if ( ! $next ) {
			return new \WP_Error( 'invalid_state', 'That action is unavailable in the current campaign state.' );
		}
		if ( 'restore' === $operation && isset( Campaigns::totals( $id )['processing'] ) ) {
			return new \WP_Error( 'still_running', 'Wait for the active image job to finish before restoring.' );
		}
		if ( 'retry' === $operation ) {
			$changed = $wpdb->query( $wpdb->prepare(
				"UPDATE %i SET status='pending', attempts=0, error='', error_code='', lease_until=NULL, completed_at=NULL, available_at=%s WHERE campaign_id=%d AND status IN ('failed','conflict') AND (%d=0 OR id=%d)",
				Gallery_Jobs::table(), $now, $id, $job, $job
			) );
			if ( ! $changed ) {
				return new \WP_Error( 'no_failed_jobs', 'There are no matching failed jobs to retry.' );
			}
		}
		if ( ! Campaigns::update( $campaign, array(
			'status' => $next, 'started_at' => $campaign['started_at'] ?: ( 'start' === $operation ? $now : null ),
			'next_run' => in_array( $operation, array( 'start', 'resume' ), true ) ? max( $now, $config['start'] ) : $now,
			'completed_at' => 'cancel' === $operation ? $now : null,
		) ) ) {
			return new \WP_Error( 'database', 'Could not update the campaign.' );
		}
		if ( 'cancel' === $operation ) {
			$wpdb->query( $wpdb->prepare(
				"UPDATE %i SET status='cancelled',completed_at=%s,updated_at=%s WHERE campaign_id=%d AND status IN ('preview','pending')",
				Gallery_Jobs::table(), $now, $now, $id
			) );
		}
		if ( 'restore' === $operation && 'restore_errors' === $status ) {
			$wpdb->query( $wpdb->prepare(
				"UPDATE %i SET status='completed',restored_at=NULL WHERE campaign_id=%d AND status='restore_conflict'", Gallery_Jobs::table(), $id
			) );
		}
		return true;
	}

	private static function cell( string $value ): string {
		return preg_match( '/^[\s\x00-\x1f]*[=+@-]|^[\t\r\n]/u', $value ) ? "'" . $value : $value;
	}

	public static function csv(): void {
		if ( ! self::allowed() || ! check_admin_referer( 'osbg_campaign_csv' ) ) {
			wp_die( 'Forbidden', '', array( 'response' => 403 ) );
		}
		$id = absint( Security::value( $_GET, 'campaign' ) );
		if ( ! Campaigns::get( $id ) ) {
			wp_die( 'Campaign not found', '', array( 'response' => 404 ) );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="osbg-campaign-' . $id . '.csv"' );
		$output = fopen( 'php://output', 'wb' );
		fputcsv( $output, array( 'Product ID', 'Product', 'SKU', 'Original attachment', 'Processed attachment', 'Status', 'Error code', 'Completed UTC', 'Duration ms' ) );
		$after = 0;
		do {
			$rows = Campaigns::jobs( $id, $after, 100 );
			_prime_post_caches( array_unique( array_map( 'intval', array_column( $rows, 'product_id' ) ) ) );
			foreach ( $rows as $row ) {
				$after = (int) $row['id'];
				$product = Gallery_Eligibility::product( (int) $row['product_id'] );
				if ( is_wp_error( $product ) ) {
					continue;
				}
				fputcsv( $output, array( $row['product_id'], self::cell( $product->get_name() ), self::cell( $product->get_sku() ), $row['original_id'],
					$row['processed_id'], $row['status'], $row['error_code'], $row['completed_at'], $row['duration_ms'] ) );
			}
		} while ( count( $rows ) === 100 && ! connection_aborted() );
		fclose( $output );
		exit;
	}
}
