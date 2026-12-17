<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

function osbg_uninstall_site(): void {
	if ( defined( 'OSBG_PURGE_CAMPAIGN_DATA' ) && true === OSBG_PURGE_CAMPAIGN_DATA ) {
		global $wpdb;
		if ( get_option( 'osbg_campaign_schema' ) ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE campaign_id > %d', $wpdb->prefix . 'osbg_gallery_jobs', 0 ) );
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'osbg_campaigns' ) );
			delete_option( 'osbg_campaign_schema' );
		}
	}
	delete_transient( 'osbg_bulk_backend_cooldown' );
	$policy = get_option( 'osbg_automation_policy' );
	if ( is_array( $policy ) ) {
		$policy['state'] = 'disabled';
		$policy['epoch'] = (int) ( $policy['epoch'] ?? 0 ) + 1;
		update_option( 'osbg_automation_policy', $policy, false );
	}
	delete_option( 'osbg_wizard_dismissed' );
	delete_option( 'osbg_automation_notice' );
	delete_option( 'osbg_automation_failures' );
	delete_transient( 'osbg_automation_mail' );
	delete_transient( 'osbg_reliability_mail' );
	delete_option( 'osbg_ai_paused' );
	delete_option( 'osbg_storage_halt' );
	delete_option( 'osbg_reliability_notice' );
	delete_option( 'osbg_settings' );
	delete_transient( 'osbg_connection_status' );
	// Gallery history and attachment attribution survive uninstall for restoration after reinstall.
}

if ( is_multisite() ) {
	$offset = 0;
	do {
		$sites = get_sites( array( 'fields' => 'ids', 'number' => 100, 'offset' => $offset ) );
		foreach ( $sites as $osbg_site ) {
			switch_to_blog( (int) $osbg_site );
			osbg_uninstall_site();
			restore_current_blog();
		}
		$offset += 100;
	} while ( count( $sites ) === 100 );
} else {
	osbg_uninstall_site();
}
