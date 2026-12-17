<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

final class Ajax {
	public static function register(): void {
		add_action( 'wp_ajax_osbg_test', array( self::class, 'test' ) );
		add_action( 'wp_ajax_osbg_process', array( self::class, 'process' ) );
		add_action( 'wp_ajax_osbg_save', array( self::class, 'save' ) );
	}

	private static function authorize( string $capability ): void {
		if ( ! current_user_can( $capability ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			self::error( new \WP_Error( 'forbidden', 'You do not have permission for this action.' ) );
		}
		if ( ! check_ajax_referer( 'osbg_admin', 'nonce', false ) ) {
			self::error( new \WP_Error( 'forbidden', 'Your session expired. Reload the page and try again.' ) );
		}
	}

	private static function error( \WP_Error $error ): void {
		$statuses = array(
			'forbidden' => 403, 'too_large' => 413, 'invalid_options' => 422, 'backend_busy' => 429,
			'backend_timeout' => 504, 'backend_unreachable' => 503, 'model_unavailable' => 503,
			'backend_error' => 502, 'invalid_response' => 502, 'save_failed' => 500, 'history_failed' => 500,
		);
		$code = $error->get_error_code();
		if ( 'backend_busy' === $code ) {
			header( 'Retry-After: ' . max( 1, min( 60, (int) $error->get_error_data() ?: 5 ) ) );
		}
		wp_send_json_error( array( 'code' => $code, 'message' => $error->get_error_message() ), $statuses[ $code ] ?? 400 );
	}

	public static function test(): void {
		self::authorize( 'manage_options' );
		$client = Api_Client::create();
		$result = is_wp_error( $client ) ? array( 'connected' => false, 'message' => $client->get_error_message() ) : $client->connection();
		set_transient( Api_Client::HEALTH_CACHE, $result, 5 * MINUTE_IN_SECONDS );
		wp_send_json_success( $result );
	}

	public static function process(): void {
		self::authorize( 'upload_files' );
		$data = wp_unslash( $_POST );
		$file = isset( $_FILES['image'] ) && is_array( $_FILES['image'] ) ? $_FILES['image'] : array();
		$result = Image_Processor::process( $data, $file );
		if ( is_wp_error( $result ) ) {
			self::error( $result );
		}
		try {
			nocache_headers();
			header( 'Content-Type: ' . $result['mime'] );
			header( 'X-Content-Type-Options: nosniff' );
			header( 'Content-Disposition: attachment; filename="' . rawurlencode( $result['name'] ) . '"' );
			header( 'X-OSBG-Filename: ' . rawurlencode( $result['name'] ) );
			header( 'X-OSBG-Record: ' . (int) ( $result['record'] ?? 0 ) );
			header( 'X-OSBG-Saved: ' . (int) ( $result['saved'] ?? 0 ) );
			header( 'X-OSBG-Duration: ' . (int) ( $result['duration'] ?? 0 ) );
			header( 'X-OSBG-Input-Bytes: ' . (int) $result['input']['bytes'] );
			readfile( $result['path'] );
		} finally {
			if ( $result['temporary'] ) {
				wp_delete_file( $result['path'] );
			}
		}
		wp_die();
	}

	public static function save(): void {
		self::authorize( 'upload_files' );
		$id = absint( Security::value( $_POST, 'record' ) );
		$file = isset( $_FILES['image'] ) && is_array( $_FILES['image'] ) ? $_FILES['image'] : array();
		$attachment = Image_Processor::save( $id, $file );
		if ( is_wp_error( $attachment ) ) {
			self::error( $attachment );
		}
		wp_send_json_success( array( 'id' => $attachment, 'edit' => get_edit_post_link( $attachment, 'raw' ) ) );
	}
}
