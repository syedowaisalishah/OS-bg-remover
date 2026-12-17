<?php
/** Run on the disposable site with localhost port 5000 offline. */
use OSBG\Automation_Events as Events;
use OSBG\Automation_Queue as Queue;
use OSBG\Automation_Rules as Rules;
use OSBG\Gallery_Jobs as Jobs;

if ( 'OSBG Phase 4 Test' !== get_bloginfo( 'name' ) || ! current_user_can( 'manage_options' ) ) {
	throw new RuntimeException( 'Use the disposable WooCommerce site.' );
}
$source = (int) getenv( 'OSBG_OFFLINE_ATTACHMENT' );
if ( is_wp_error( OSBG\Media::path( $source ) ) ) {
	throw new RuntimeException( 'Provide a readable original attachment ID.' );
}
$previous = Rules::settings();
$policy = array_replace( $previous, array(
	'state' => 'enabled', 'owner' => get_current_user_id(), 'background' => '#13bf49', 'reserve' => 0, 'retries' => 1,
	'statuses' => array( 'publish' ), 'include' => array(), 'exclude' => array(), 'category_rules' => array(),
) );
update_option( Rules::OPTION, $policy, false );
try {
	$product = new WC_Product_Simple();
	$product->set_name( 'Phase 6 offline test' );
	$product->set_status( 'publish' );
	$product->set_gallery_image_ids( array( $source ) );
	$id = $product->save();
	Events::record( $id, 'reconcile', 0 );
	global $wpdb;
	$wpdb->update( Events::table(), array( 'due_at' => Jobs::now() ), array( 'product_id' => $id ) );
	Queue::run();
	$row = Jobs::rows( $id )[0];
	if ( 'pending' !== $row['status'] || 'backend_unreachable' !== $row['error_code'] || 1 !== (int) $row['attempts'] ) {
		throw new RuntimeException( 'Expected an automatic retry.' );
	}
	$wpdb->update( Jobs::table(), array( 'available_at' => Jobs::now() ), array( 'id' => $row['id'] ) );
	Queue::run();
	$row = Jobs::rows( $id )[0];
	if ( 'failed' !== $row['status'] || 2 !== (int) $row['attempts'] || array( $source ) !== OSBG\Gallery_Eligibility::gallery( wc_get_product( $id ) ) ) {
		throw new RuntimeException( 'Offline retry bound or preservation failed.' );
	}
	echo "Automatic backend retry, terminal error and preservation verified.\n";
} finally {
	update_option( Rules::OPTION, $previous, false );
	delete_option( 'osbg_automation_failures' );
	delete_transient( OSBG\Bulk_Queue::COOLDOWN );
}
