<?php
/** Run on the disposable WooCommerce site with the local gallery backend fixture. */
use OSBG\Automation_Events as Events;
use OSBG\Automation_Queue as Queue;
use OSBG\Automation_Rules as Rules;
use OSBG\Gallery_Jobs as Jobs;
use OSBG\Gallery_Eligibility as Eligibility;

if ( 'OSBG Phase 4 Test' !== get_bloginfo( 'name' ) || ! current_user_can( 'manage_options' ) ) {
	throw new RuntimeException( 'Use the disposable WooCommerce site.' );
}

function auto_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

function auto_image(): int {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$tmp = wp_tempnam( 'automation.jpg' );
	$im = imagecreatetruecolor( 360, 240 );
	imagefill( $im, 0, 0, imagecolorallocate( $im, 40, 80, 120 ) );
	imagejpeg( $im, $tmp );
	$id = media_handle_sideload( array( 'name' => 'automation.jpg', 'tmp_name' => $tmp ), 0 );
	auto_assert( ! is_wp_error( $id ), 'Fixture attachment failed.' );
	return $id;
}

function auto_product( int $featured, array $gallery, string $status = 'publish', array $categories = array() ): int {
	$product = new WC_Product_Simple();
	$product->set_name( 'Automation fixture ' . wp_generate_password( 9, false ) );
	$product->set_image_id( $featured );
	$product->set_gallery_image_ids( $gallery );
	$product->set_status( $status );
	$product->set_category_ids( $categories );
	return $product->save();
}

function auto_run( int $id, int $ticks = 1 ): void {
	global $wpdb;
	$wpdb->update( Events::table(), array( 'due_at' => Jobs::now() ), array( 'product_id' => $id ) );
	for ( $i = 0; $i < $ticks; ++$i ) {
		Queue::run();
	}
}

function auto_event( int $id ): ?array {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE product_id=%d', Events::table(), $id ), ARRAY_A );
}

$previous = Rules::settings();
$settings = OSBG\Settings::get();
$settings['key'] = 'osbg-local-test-key';
update_option( OSBG\Settings::OPTION, $settings );
$policy = $previous;
$policy['state'] = 'disabled';
update_option( Rules::OPTION, $policy, false );
delete_transient( OSBG\Bulk_Queue::COOLDOWN );
$featured = auto_image();
$source = auto_image();
$sha = hash_file( 'sha256', get_attached_file( $source ) );
$shared = auto_product( $source, array() );
auto_assert( null === auto_event( $shared ), 'Disabled automation observed a save.' );

$policy = array_replace( $policy, array( 'state' => 'enabled', 'owner' => get_current_user_id(), 'reserve' => 0 ) );
update_option( Rules::OPTION, $policy, false );
$featured_meta = wp_get_attachment_metadata( $featured );
$featured_hash = hash_file( 'sha256', get_attached_file( $featured ) );
$id = auto_product( $featured, array( $featured, $source ) );
auto_assert( 'new' === auto_event( $id )['event_source'], 'New product hook missed.' );
Events::record( $id, 'update' );
Events::record( $id, 'update' );
auto_assert( 'new' === auto_event( $id )['event_source'] && (int) auto_event( $id )['revision'] === 3, 'Debouncing did not preserve the publication source.' );
auto_run( $id );
$product = wc_get_product( $id );
$gallery = Eligibility::gallery( $product );
auto_assert( $gallery[0] === $featured && $gallery[1] !== $source && (int) $product->get_image_id() === $featured, 'Gallery and featured references are incorrect.' );
auto_assert( $featured_meta === wp_get_attachment_metadata( $featured ) && $featured_hash === hash_file( 'sha256', get_attached_file( $featured ) ), 'Featured attachment changed.' );
auto_assert( (int) wc_get_product( $shared )->get_image_id() === $source && $sha === hash_file( 'sha256', get_attached_file( $source ) ), 'Shared featured image changed.' );
auto_assert( null === auto_event( $id ) && 1 === Jobs::count( $id ), 'Replacement recursed.' );
$product->set_gallery_image_ids( array_reverse( $gallery ) );
$product->save();
auto_run( $id );
auto_assert( 1 === Jobs::count( $id ), 'Reordering queued a replacement.' );

$next_source = auto_image();
$product = wc_get_product( $id );
$product->set_gallery_image_ids( array( $gallery[1], $next_source, $featured ) );
$product->save();
$policy['state'] = 'paused';
update_option( Rules::OPTION, $policy, false );
auto_run( $id );
auto_assert( null !== auto_event( $id ) && 1 === Jobs::count( $id ), 'Paused automation consumed work.' );
$policy['state'] = 'enabled';
update_option( Rules::OPTION, $policy, false );
auto_run( $id );
auto_assert( 2 === Jobs::count( $id ) && Eligibility::gallery( wc_get_product( $id ) )[1] !== $next_source, 'Resume did not process the new gallery image.' );

$restored = OSBG\Gallery_Queue::restore( $id, $gallery[1] );
auto_assert( 1 === $restored['count'] && Rules::suppressed( $id, $source ), 'Restoration did not create suppression.' );
Events::record( $id, 'reconcile' );
auto_run( $id );
auto_assert( 2 === Jobs::count( $id ) && Eligibility::gallery( wc_get_product( $id ) )[0] === $source, 'Reconciliation ignored restoration suppression.' );
Rules::unsuppress( $id, $source );
Events::record( $id, 'update' );
auto_run( $id );
auto_assert( Eligibility::gallery( wc_get_product( $id ) )[0] === $gallery[1], 'Automatic processing could not reuse the restored result.' );
$im = imagecreatetruecolor( 360, 240 );
imagefill( $im, 0, 0, imagecolorallocate( $im, 90, 30, 30 ) );
imagejpeg( $im, get_attached_file( $source ) );
imagedestroy( $im );
Events::record( $id, 'reconcile' );
auto_run( $id );
auto_assert( Eligibility::gallery( wc_get_product( $id ) )[0] !== $gallery[1], 'Source modification did not produce a new result.' );

$draft = auto_product( $featured, array( $next_source ), 'draft' );
auto_assert( null === auto_event( $draft ), 'Draft was unexpectedly queued.' );
$product = wc_get_product( $draft );
$product->set_status( 'publish' );
$product->save();
auto_assert( 'new' === auto_event( $draft )['event_source'], 'Draft publication was missed.' );
auto_run( $draft );
$category = wp_insert_term( 'Automation exclusion ' . wp_generate_password( 8, false ), 'product_cat' )['term_id'];
$policy['exclude'] = array( $category );
update_option( Rules::OPTION, $policy, false );
$excluded = auto_product( $featured, array( $next_source ), 'publish', array( $category ) );
auto_run( $excluded );
auto_assert( 0 === Jobs::count( $excluded ), 'Excluded category was processed.' );
$excluded = auto_product( $featured, array( $next_source ) );
update_post_meta( $excluded, Rules::PRODUCT, array( 'mode' => 'disable', 'exclude' => array() ) );
auto_run( $excluded );
auto_assert( 0 === Jobs::count( $excluded ), 'Excluded product was processed.' );
$excluded = auto_product( $featured, array( $next_source ) );
update_post_meta( $excluded, Rules::PRODUCT, array( 'mode' => 'global', 'exclude' => array( $next_source ) ) );
auto_run( $excluded );
auto_assert( 0 === Jobs::count( $excluded ), 'Excluded image was processed.' );
echo "Save and publication hooks, debouncing, recursion, reorder, shared featured images, pause/resume, restoration, source change and exclusions passed.\n";

$rest = new WP_REST_Request( 'POST', '/wc/v3/products' );
$rest->set_body_params( array( 'name' => 'Automation REST fixture', 'status' => 'publish', 'type' => 'simple', 'images' => array( array( 'id' => $featured ), array( 'id' => $next_source ) ) ) );
$response = rest_do_request( $rest );
auto_assert( 201 === $response->get_status(), 'REST product could not be created: ' . wp_json_encode( $response->get_data() ) );
$rest_id = (int) $response->get_data()['id'];
auto_assert( 'rest' === auto_event( $rest_id )['event_source'], 'REST event was not captured.' );
auto_run( $rest_id );

require_once WC_ABSPATH . 'includes/import/class-wc-product-csv-importer.php';
$temp = wp_tempnam( 'automation.csv' );
$csv = $temp . '.csv';
rename( $temp, $csv );
$stream = fopen( $csv, 'wb' );
fputcsv( $stream, array( 'Type', 'Name', 'Published', 'Images' ) );
fputcsv( $stream, array( 'simple', 'Automation CSV fixture', 1, wp_get_attachment_url( $featured ) . ', ' . wp_get_attachment_url( $next_source ) ) );
fclose( $stream );
$importer = new WC_Product_CSV_Importer( $csv, array( 'parse' => true, 'mapping' => array( 'Type' => 'type', 'Name' => 'name', 'Published' => 'published', 'Images' => 'images' ) ) );
$results = $importer->import();
unlink( $csv );
$csv_id = (int) ( $results['imported'][0] ?? 0 );
auto_assert( $csv_id && 'csv' === auto_event( $csv_id )['event_source'], 'CSV event was not captured: ' . wp_json_encode( $results ) );
auto_run( $csv_id );
echo "WooCommerce REST creation and CSV import verified.\n";

$storage = auto_product( $featured, array( auto_image() ) );
$policy['reserve'] = 102400000;
update_option( Rules::OPTION, $policy, false );
auto_run( $storage );
auto_assert( 'storage_low' === Jobs::rows( $storage )[0]['error_code'], 'Storage failure was not recorded.' );
$policy['reserve'] = 0;
update_option( Rules::OPTION, $policy, false );

$conflict = auto_product( $featured, array( auto_image() ) );
OSBG\Database::lock( 'gallery-worker', static function () use ( $conflict ) {
	global $wpdb;
	$wpdb->update( Events::table(), array( 'due_at' => Jobs::now() ), array( 'product_id' => $conflict ) );
	// Another connection would block on this lock. Stage the observation directly for a deterministic deletion test.
	$event = auto_event( $conflict );
	$method = new ReflectionMethod( Queue::class, 'inspect' );
	$method->setAccessible( true );
	$method->invoke( null, $event, Rules::settings() );
	Events::finish( $event );
});
$product = wc_get_product( $conflict );
$product->set_gallery_image_ids( array() );
$product->save();
auto_run( $conflict );
auto_assert( array() === Eligibility::gallery( wc_get_product( $conflict ) ) && 'conflict' === Jobs::rows( $conflict )[0]['status'], 'A deleted gallery reference was reinserted.' );

$source = auto_image();
$inflight = auto_product( $featured, array( $source ) );
$disable = static function ( $meta_id, $attachment, $key, $value ) use ( $source ) {
	if ( '_osbg_original_id' === $key && $source === (int) $value ) {
		$settings = Rules::settings();
		$settings['state'] = 'disabled';
		++$settings['epoch'];
		update_option( Rules::OPTION, $settings, false );
	}
};
add_action( 'added_post_meta', $disable, 10, 4 );
auto_run( $inflight );
remove_action( 'added_post_meta', $disable, 10 );
auto_assert( array( $source ) === Eligibility::gallery( wc_get_product( $inflight ) ) && 'automation_disabled' === Jobs::rows( $inflight )[0]['error_code'], 'A result committed after disable.' );
echo "Storage protection, removed references and disable during an active request verified.\n";

// A separate database connection represents a single-product or bulk worker holding slot one.
$policy['state'] = 'enabled';
update_option( Rules::OPTION, $policy, false );
$shared_slot = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
$lock_name = hash( 'sha256', DB_NAME . ':' . OSBG\Database::table() . ':gallery-worker' );
auto_assert( 1 === (int) $shared_slot->get_var( $shared_slot->prepare( 'SELECT GET_LOCK(%s, 0)', $lock_name ) ), 'Shared slot fixture lock failed.' );
$waiting = auto_product( $featured, array( auto_image() ) );
try {
	auto_run( $waiting );
	$job = Jobs::rows( $waiting )[0];
	auto_assert( 'pending' === $job['status'] && 0 === (int) $job['attempts'], 'Automation ignored the shared slot lock.' );
} finally {
	$shared_slot->get_var( $shared_slot->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
}
Jobs::transition( $job, 'processing', array( 'attempts' => 1, 'lease_until' => '2000-01-01 00:00:00' ) );
Queue::run();
$job = Jobs::rows( $waiting )[0];
auto_assert( 'pending' === $job['status'] && 'backend_timeout' === $job['error_code'], 'Interrupted lease was not recovered.' );
Jobs::transition( $job, 'cancelled' );

// Emulate a product missed by a webhook, then start reconciliation at the final catalog page.
$missed_source = auto_image();
$missed = auto_product( $featured, array( $missed_source ) );
Events::finish( auto_event( $missed ) );
update_option( Queue::SCAN, array( 'scan_cursor' => $missed - 1, 'ceiling' => $missed ), false );
for ( $i = 0; $i < 3; ++$i ) {
	Queue::run();
}
auto_assert( 'reconcile' === Jobs::rows( $missed )[0]['event_source'] && Eligibility::gallery( wc_get_product( $missed ) ) !== array( $missed_source ), 'Reconciliation did not recover a missed event.' );
echo "Shared inference slot, expired lease and checkpoint reconciliation verified.\\n";

$policy['state'] = 'disabled';
update_option( Rules::OPTION, $policy, false );
delete_option( Queue::SCAN );
