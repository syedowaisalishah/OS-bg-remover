<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

final class Automation_Events {
	const SCHEMA = 'osbg_automation_schema';
	private static array $guards = array();
	private static ?\WeakMap $saving = null;
	private static ?\WeakMap $channel = null;

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'osbg_automation_events';
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			product_id bigint unsigned NOT NULL,
			event_source varchar(20) NOT NULL,
			revision bigint unsigned NOT NULL DEFAULT 1,
			due_at datetime NOT NULL,
			PRIMARY KEY  (product_id),
			KEY ready (due_at,product_id)
		) " . $wpdb->get_charset_collate() . ';' );
		if ( self::table() === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::table() ) ) ) ) {
			update_option( self::SCHEMA, '1', false );
		}
		add_option( Automation_Rules::OPTION, Automation_Rules::settings(), '', false );
	}

	public static function guard( int $product, bool $active ): void {
		if ( $active ) {
			self::$guards[ $product ] = true;
		} else {
			unset( self::$guards[ $product ] );
		}
	}

	public static function register(): void {
		self::$saving = new \WeakMap();
		self::$channel = new \WeakMap();
		add_action( 'woocommerce_before_product_object_save', array( self::class, 'before_save' ) );
		add_action( 'woocommerce_after_product_object_save', array( self::class, 'after_save' ) );
		add_filter( 'woocommerce_product_import_pre_insert_product_object', static function ( $product ) {
			self::$channel[ $product ] = 'csv';
			return $product;
		} );
		add_filter( 'woocommerce_rest_pre_insert_product_object', static function ( $product ) {
			if ( $product instanceof \WC_Product ) {
				self::$channel[ $product ] = 'rest';
			}
			return $product;
		} );
		add_action( 'woocommerce_product_import_inserted_product_object', static function ( $product ) {
			self::capture( $product, 'csv' );
		} );
		add_action( 'woocommerce_rest_insert_product_object', static function ( $product ) {
			self::capture( $product, 'rest' );
		} );
	}

	public static function before_save( $product ): void {
		if ( ! $product instanceof \WC_Product || isset( self::$guards[ $product->get_id() ] ) || 'disabled' === Automation_Rules::settings()['state'] ) {
			return;
		}
		$id = $product->get_id();
		$changes = $product->get_changes();
		$transition = $id && isset( $changes['status'] ) && 'publish' === $changes['status'] && 'publish' !== get_post_status( $id );
		if ( ! $id || $transition || array_intersect( array_keys( $changes ), array( 'gallery_image_ids', 'image_id', 'category_ids', 'status' ) ) ) {
			self::$saving[ $product ] = ! $id || $transition ? 'new' : 'update';
		}
	}

	public static function after_save( $product ): void {
		$source = self::$saving[ $product ] ?? '';
		unset( self::$saving[ $product ] );
		if ( $source && ! isset( self::$channel[ $product ] ) && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			self::capture( $product, $source );
		}
	}

	private static function capture( $product, string $source ): void {
		if ( ! $product instanceof \WC_Product || $product->is_type( 'variation' ) || isset( self::$guards[ $product->get_id() ] ) ) {
			return;
		}
		$policy = Automation_Rules::settings();
		if ( 'disabled' === $policy['state'] || empty( $policy[ $source ] ) || ! in_array( $product->get_status( 'edit' ), $policy['statuses'], true ) ) {
			return;
		}
		self::record( $product->get_id(), $source, (int) $policy['debounce'] );
	}

	public static function record( int $product, string $source, int $delay = 0 ): void {
		global $wpdb;
		if ( $product < 1 || '1' !== get_option( self::SCHEMA ) ) {
			return;
		}
		$wpdb->query( $wpdb->prepare(
			"INSERT INTO %i (product_id,event_source,due_at) VALUES (%d,%s,%s)
			ON DUPLICATE KEY UPDATE
			event_source=CASE WHEN VALUES(event_source)='reconcile' THEN event_source WHEN event_source='new' AND VALUES(event_source)='update' THEN event_source ELSE VALUES(event_source) END,
			due_at=CASE WHEN VALUES(event_source)='reconcile' THEN due_at ELSE VALUES(due_at) END,
			revision=revision+1",
			self::table(), $product, $source, gmdate( 'Y-m-d H:i:s', time() + $delay )
		) );
		if ( 'reconcile' !== $source ) {
			Automation_Queue::kick( $delay );
		}
	}

	public static function due(): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare(
			'SELECT * FROM %i WHERE due_at<=%s ORDER BY due_at,product_id LIMIT 5', self::table(), Gallery_Jobs::now()
		), ARRAY_A ) ?: array();
	}

	public static function finish( array $event ): void {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'product_id' => $event['product_id'], 'revision' => $event['revision'] ), array( '%d', '%d' ) );
	}
}
