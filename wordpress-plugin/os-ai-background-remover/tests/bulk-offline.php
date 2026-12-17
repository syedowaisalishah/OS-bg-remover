<?php
/** Run with WP-CLI on the disposable site while Flask and the fixture server are stopped. */
if ( 'OSBG Phase 4 Test' !== get_bloginfo( 'name' ) || ! current_user_can( 'manage_options' ) ) {
	throw new RuntimeException( 'Use the disposable WooCommerce site.' );
}
$source = (int) getenv( 'OSBG_OFFLINE_ATTACHMENT' );
if ( 'attachment' !== get_post_type( $source ) ) {
	throw new RuntimeException( 'Set OSBG_OFFLINE_ATTACHMENT to a local source attachment ID.' );
}
$product = new WC_Product_Simple();
$product->set_name( 'Offline campaign fixture' );
$product->set_status( 'draft' );
$product->set_gallery_image_ids( array( $source ) );
$id = $product->save();
$config = array(
	'scope' => 'products', 'mode' => 'unprocessed', 'products' => array( $id ), 'categories' => array(),
	'children' => false, 'statuses' => array( 'draft' ), 'types' => array( 'simple' ), 'batch' => 50,
	'retries' => 1, 'retry_delay' => 10, 'timeout' => 10, 'reserve_bytes' => 0, 'start' => OSBG\Gallery_Jobs::now(),
	'options' => OSBG\Image_Processor::options( array( 'background' => '#12cf43', 'model' => 'birefnet-general-lite' ) ),
);
$campaign = OSBG\Campaigns::create( 'Offline integration test', $config );
for ( $i = 0; $i < 10 && 'ready' !== OSBG\Campaigns::get( $campaign )['status']; ++$i ) {
	OSBG\Bulk_Queue::run();
}
if ( true !== OSBG\Bulk_Admin::control( OSBG\Campaigns::get( $campaign ), 'start' ) ) {
	throw new RuntimeException( 'Offline job could not start.' );
}
OSBG\Bulk_Queue::run();
$job = OSBG\Campaigns::jobs( $campaign )[0];
if ( 'pending' !== $job['status'] || 'backend_unreachable' !== $job['error_code'] || 1 !== (int) $job['attempts'] ) {
	throw new RuntimeException( 'Expected a deferred retry from the offline backend.' );
}
global $wpdb;
$wpdb->update( OSBG\Gallery_Jobs::table(), array( 'available_at' => OSBG\Gallery_Jobs::now() ), array( 'id' => $job['id'] ) );
OSBG\Bulk_Queue::run();
$job = OSBG\Campaigns::jobs( $campaign )[0];
if ( 'failed' !== $job['status'] || 2 !== (int) $job['attempts'] || array( $source ) !== OSBG\Gallery_Eligibility::gallery( wc_get_product( $id ) ) ) {
	throw new RuntimeException( 'Retry bound or original gallery preservation failed.' );
}
OSBG\Bulk_Queue::run();
if ( 'completed_errors' !== OSBG\Campaigns::get( $campaign )['status'] ) {
	throw new RuntimeException( 'Failed job outcome was not reported.' );
}
echo "Offline backend retry, terminal failure and unchanged gallery verified.\n";
