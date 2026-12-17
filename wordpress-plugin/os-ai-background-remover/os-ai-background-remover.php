<?php
/**
 * Plugin Name: OS AI Background Remover
 * Description: Self-hosted AI background removal and automated WooCommerce product gallery processing.
 * Version: 1.5.0
 * Author: OS
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * License: GPL-2.0-or-later
 * Text Domain: os-ai-background-remover
 */

namespace OSBG;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.5.0';
const FILE = __FILE__;
const DIR = __DIR__;

foreach ( array( 'settings', 'security', 'database', 'api-client', 'media', 'image-processor', 'woocommerce', 'gallery-jobs', 'gallery-eligibility', 'gallery-replacer', 'gallery-queue', 'product-scanner', 'gallery-admin', 'campaigns', 'bulk-queue', 'bulk-admin', 'automation-rules', 'automation-events', 'automation-queue', 'automation-admin', 'reliability', 'backup-manager', 'restoration-manager', 'reliability-admin', 'ajax' ) as $component ) {
	require_once DIR . '/includes/class-' . $component . '.php';
}
require_once DIR . '/admin/class-admin.php';

register_activation_hook( FILE, static function () {
	add_option( Settings::OPTION, Settings::defaults(), '', false );
	Database::install();
	Gallery_Jobs::install();
	Campaigns::install();
	Automation_Events::install();
	Reliability::install();
} );
register_deactivation_hook( FILE, static function () {
	delete_transient( Api_Client::HEALTH_CACHE );
	Bulk_Queue::unschedule();
	Automation_Queue::unschedule();
	Reliability::unschedule();
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( Gallery_Queue::HOOK, array(), Gallery_Queue::GROUP );
		as_unschedule_all_actions( Gallery_Queue::SWEEP, array(), Gallery_Queue::GROUP );
	}
} );

add_action( 'admin_init', static function () {
	if ( Database::VERSION !== get_option( Database::SCHEMA ) ) {
		Database::install();
	}
	if ( Gallery_Jobs::VERSION !== get_option( Gallery_Jobs::SCHEMA ) ) {
		Gallery_Jobs::install();
	}
	if ( '1' !== get_option( Campaigns::SCHEMA ) ) {
		Campaigns::install();
	}
	if ( '1' !== get_option( Automation_Events::SCHEMA ) ) {
		Automation_Events::install();
	}
	if ( Reliability::VERSION !== get_option( Reliability::SCHEMA ) ) {
		Reliability::install();
	}
	Settings::register();
} );
add_action( 'plugins_loaded', static function () {
	if ( is_admin() ) {
		Admin::register();
		Ajax::register();
		Gallery_Admin::register();
		Bulk_Admin::register();
		Automation_Admin::register();
		Reliability_Admin::register();
	}
} );

add_action( 'action_scheduler_init', array( Gallery_Queue::class, 'schedule' ) );
add_action( 'action_scheduler_ensure_recurring_actions', array( Gallery_Queue::class, 'schedule' ) );
add_action( Gallery_Queue::HOOK, array( Gallery_Queue::class, 'run' ) );
add_action( Gallery_Queue::SWEEP, array( Gallery_Queue::class, 'run' ) );

add_action( 'action_scheduler_init', array( Bulk_Queue::class, 'schedule' ) );
add_action( Bulk_Queue::HOOK, array( Bulk_Queue::class, 'run_scheduled' ) );
add_action( Bulk_Queue::SWEEP, array( Bulk_Queue::class, 'run_scheduled' ) );

add_action( 'plugins_loaded', array( Automation_Events::class, 'register' ) );
add_action( 'action_scheduler_init', array( Automation_Queue::class, 'schedule' ) );
add_action( Automation_Queue::TICK, array( Automation_Queue::class, 'run' ) );
add_action( Automation_Queue::SWEEP, array( Automation_Queue::class, 'run' ) );
add_action( Automation_Queue::RECONCILE, array( Automation_Queue::class, 'start_scan' ) );
add_action( 'action_scheduler_init', array( Reliability::class, 'schedule' ) );
add_action( Reliability::HOOK, array( Reliability::class, 'maintain' ) );
add_action( Reliability::HEARTBEAT, array( Reliability::class, 'heartbeat' ) );
add_action( Reliability::RESTORE, static function ( $run ): void {
	Restoration_Manager::execute( (int) ( is_array( $run ) ? ( $run['run'] ?? 0 ) : $run ) );
} );
