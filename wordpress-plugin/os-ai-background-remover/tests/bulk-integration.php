<?php
/** Run through WP-CLI on the disposable Phase 4 test site with the HTTP fixture active. */
use OSBG\Bulk_Admin;
use OSBG\Bulk_Queue;
use OSBG\Campaigns;
use OSBG\Gallery_Eligibility;
use OSBG\Gallery_Jobs;
use OSBG\Settings;

if ( 'OSBG Phase 4 Test' !== get_bloginfo( 'name' ) || ! current_user_can( 'manage_options' ) ) {
	throw new RuntimeException( 'Use the disposable site and its administrator.' );
}

function bulk_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

function bulk_image(): int {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$temp = wp_tempnam( 'bulk-test.jpg' );
	$image = imagecreatetruecolor( 360, 240 );
	imagefill( $image, 0, 0, imagecolorallocate( $image, 40, 80, 120 ) );
	imagejpeg( $image, $temp, 95 );
	imagedestroy( $image );
	return media_handle_sideload( array( 'name' => 'bulk-test.jpg', 'tmp_name' => $temp ), 0 );
}

function bulk_product( int $featured, array $gallery, int $category ): int {
	$product = new WC_Product_Simple();
	$product->set_name( 'Bulk test ' . wp_generate_password( 8, false ) );
	$product->set_status( 'publish' );
	$product->set_image_id( $featured );
	$product->set_gallery_image_ids( $gallery );
	$product->set_category_ids( array( $category ) );
	return $product->save();
}

function bulk_config( array $products = array(), array $categories = array() ): array {
	return array(
		'scope' => $products ? 'products' : ( $categories ? 'categories' : 'store' ),
		'mode' => 'unprocessed', 'products' => $products, 'categories' => $categories, 'children' => true,
		'statuses' => array( 'publish' ), 'types' => array( 'simple' ), 'batch' => 2,
		'retry_delay' => 10, 'retries' => 1, 'timeout' => 20, 'reserve_bytes' => 0,
		'start' => Gallery_Jobs::now(),
		'options' => OSBG\Image_Processor::options( array( 'background' => '#ffffff', 'format' => 'JPEG', 'quality' => '95', 'model' => 'birefnet-general-lite' ) ),
	);
}

function bulk_tick_until( int $id, array $end, int $limit = 25 ): array {
	for ( $i = 0; $i < $limit; ++$i ) {
		$current = Campaigns::get( $id );
		if ( in_array( $current['status'], $end, true ) ) {
			return $current;
		}
		Bulk_Queue::run();
	}
	throw new RuntimeException( 'Unexpected campaign state: ' . wp_json_encode( Campaigns::report( Campaigns::get( $id ) ) ) );
}

$settings = Settings::get();
$settings['key'] = 'osbg-local-test-key';
update_option( Settings::OPTION, $settings );
$category = wp_insert_term( 'Bulk test ' . wp_generate_password( 9, false ), 'product_cat' )['term_id'];
$outside = wp_insert_term( 'Bulk outside ' . wp_generate_password( 9, false ), 'product_cat' )['term_id'];
$source = bulk_image();
$featured = bulk_image();
$hash = hash_file( 'sha256', get_attached_file( $source ) );
$first = bulk_product( $featured, array( $featured, $source ), $category );
$second = bulk_product( $featured, array( $source ), $category );
$third = bulk_product( $source, array(), $outside );
$id = Campaigns::create( 'Integration category', bulk_config( array(), array( $category ) ) );
$ready = bulk_tick_until( $id, array( 'ready' ) );
$report = Campaigns::report( $ready );
bulk_assert( 2 === $report['eligible'] && 2 === $report['scan']['products'] && 1 === $report['scan']['unique_sources'], 'Category keyset scan or dedup stats failed.' );
bulk_assert( array( $featured, $source ) === Gallery_Eligibility::gallery( wc_get_product( $first ) ), 'Dry run changed gallery.' );
bulk_assert( true === Bulk_Admin::control( $ready, 'start' ), 'Could not start campaign.' );
Bulk_Queue::run();
$running = Campaigns::get( $id );
bulk_assert( true === Bulk_Admin::control( $running, 'pause' ), 'Pause failed.' );
Bulk_Queue::run();
bulk_assert( 1 === (int) ( Campaigns::totals( $id )['completed']['count'] ?? 0 ), 'The paused campaign claimed more jobs.' );
bulk_assert( true === Bulk_Admin::control( Campaigns::get( $id ), 'resume' ), 'Resume failed.' );
$done = bulk_tick_until( $id, array( 'completed' ) );
$gallery = Gallery_Eligibility::gallery( wc_get_product( $first ) );
$mapped = Gallery_Eligibility::gallery( wc_get_product( $second ) )[0];
bulk_assert( array( $featured, $mapped ) === $gallery && $mapped !== $source, 'Gallery order or result reuse failed.' );
bulk_assert( 1 === Campaigns::report( $done )['reused'], 'Reuse did not register.' );
bulk_assert( (int) wc_get_product( $third )->get_image_id() === $source && hash_file( 'sha256', get_attached_file( $source ) ) === $hash, 'Shared featured image changed.' );
bulk_assert( true === Bulk_Admin::control( $done, 'restore' ), 'Restore start failed.' );
bulk_tick_until( $id, array( 'restored' ) );
bulk_assert( array( $featured, $source ) === Gallery_Eligibility::gallery( wc_get_product( $first ) ), 'Campaign did not restore the original.' );

$id = Campaigns::create( 'Integration selected', bulk_config( array( $second ) ) );
$ready = bulk_tick_until( $id, array( 'ready' ) );
bulk_assert( 1 === Campaigns::report( $ready )['eligible'], 'Selected product filter failed.' );
bulk_assert( true === Bulk_Admin::control( $ready, 'cancel' ), 'Cancel failed.' );
Bulk_Queue::run();
bulk_assert( 'cancelled' === Campaigns::get( $id )['status'] && 1 === (int) Campaigns::totals( $id )['cancelled']['count'], 'Cancelled campaign dispatched jobs.' );
bulk_assert( is_wp_error( Bulk_Admin::control( Campaigns::get( $id ), 'start' ) ), 'Cancelled campaign restarted.' );
echo "Category checkpoint scanning, dry run, selected products, pause/resume, cancel, shared featured preservation, reuse and restoration verified.\n";

$catalog_count = (int) ( getenv( 'OSBG_BULK_CATALOG' ) ?: 0 );
if ( $catalog_count > 0 ) {
	$synthetic = wp_insert_term( 'Synthetic ' . wp_generate_password( 9, false ), 'product_cat' )['term_id'];
	for ( $i = 0; $i < $catalog_count; ++$i ) {
		bulk_product( $featured, array( $source ), $synthetic );
	}
	$config = bulk_config( array(), array( $synthetic ) );
	$config['batch'] = 50;
	$large = Campaigns::create( 'Synthetic scan', $config );
	$large_ready = bulk_tick_until( $large, array( 'ready' ), (int) ceil( $catalog_count / 50 ) + 3 );
	$large_report = Campaigns::report( $large_ready );
	bulk_assert( $catalog_count === $large_report['eligible'] && 1 === $large_report['scan']['unique_sources'], 'Synthetic scan counted incorrect references.' );
	Bulk_Admin::control( $large_ready, 'cancel' );
	echo "Synthetic scan staged $catalog_count references with 50-product pages.\n";
}

$conflict_product = bulk_product( $featured, array( $source ), $category );
$conflict_id = Campaigns::create( 'Integration concurrent edit', bulk_config( array( $conflict_product ) ) );
$ready = bulk_tick_until( $conflict_id, array( 'ready' ) );
Bulk_Admin::control( $ready, 'start' );
$product = wc_get_product( $conflict_product );
$product->set_gallery_image_ids( array() );
$product->save();
$done = bulk_tick_until( $conflict_id, array( 'completed_errors' ) );
bulk_assert( array() === Gallery_Eligibility::gallery( wc_get_product( $conflict_product ) ), 'Removed image was reinserted.' );
bulk_assert( 1 === (int) Campaigns::totals( $conflict_id )['conflict']['count'], 'Concurrent edit did not become a conflict.' );

$config = bulk_config( array( $second ) );
$config['reserve_bytes'] = PHP_INT_MAX;
$storage_id = Campaigns::create( 'Integration storage reserve', $config );
$ready = bulk_tick_until( $storage_id, array( 'ready' ) );
Bulk_Admin::control( $ready, 'start' );
bulk_tick_until( $storage_id, array( 'paused' ) );
bulk_assert( 'storage_low' === Campaigns::jobs( $storage_id )[0]['error_code'], 'Storage failure was not persisted.' );
bulk_assert( array( $source ) === Gallery_Eligibility::gallery( wc_get_product( $second ) ), 'Storage failure changed the gallery.' );
Bulk_Admin::control( Campaigns::get( $storage_id ), 'cancel' );

$recovery_id = Campaigns::create( 'Integration interrupted worker', bulk_config( array( $second ) ) );
$ready = bulk_tick_until( $recovery_id, array( 'ready' ) );
Bulk_Admin::control( $ready, 'start' );
$job = Campaigns::jobs( $recovery_id )[0];
Gallery_Jobs::transition( $job, 'processing', array( 'attempts' => 1, 'lease_until' => '2000-01-01 00:00:00' ) );
Bulk_Queue::run();
$recovered = Campaigns::jobs( $recovery_id )[0];
bulk_assert( 'pending' === $recovered['status'] && 'backend_timeout' === $recovered['error_code'], 'Expired worker lease was not recovered.' );
Bulk_Admin::control( Campaigns::get( $recovery_id ), 'cancel' );
echo "Concurrent edits, storage reserve and interrupted lease recovery verified.\n";

$store_source = bulk_image();
$store_product = bulk_product( $featured, array( $store_source ), $outside );
$item = wc_get_product( $store_product );
$item->set_status( 'private' );
$item->save();
$config = bulk_config();
$config['statuses'] = array( 'private' );
$store_id = Campaigns::create( 'Integration store scope', $config );
$ready = bulk_tick_until( $store_id, array( 'ready' ) );
bulk_assert( in_array( $store_product, array_map( 'intval', array_column( Campaigns::jobs( $store_id ), 'product_id' ) ), true ), 'Store scope omitted an eligible private product.' );
Bulk_Admin::control( $ready, 'start' );
bulk_tick_until( $store_id, array( 'completed', 'completed_errors' ) );
$first_result = Gallery_Eligibility::gallery( wc_get_product( $store_product ) )[0];
bulk_assert( $first_result !== $store_source, 'Store campaign did not process the private product.' );
$config = bulk_config( array( $store_product ) );
$config['statuses'] = array( 'private' );
$config['mode'] = 'reprocess';
$config['options']['model'] = 'u2net';
$regenerate = Campaigns::create( 'Integration reprocess', $config );
$ready = bulk_tick_until( $regenerate, array( 'ready' ) );
bulk_assert( 1 === Campaigns::report( $ready )['eligible'], 'Derivative was not traced back to its source.' );
Bulk_Admin::control( $ready, 'start' );
bulk_tick_until( $regenerate, array( 'completed' ) );
$new = Gallery_Eligibility::gallery( wc_get_product( $store_product ) )[0];
bulk_assert( $new !== $first_result && $store_source === (int) get_post_meta( $new, '_osbg_original_id', true ), 'Reprocessing used a derivative or did not replace its reference.' );
Bulk_Admin::control( Campaigns::get( $store_id ), 'restore' );
bulk_tick_until( $store_id, array( 'restore_errors' ) );
bulk_assert( array( $new ) === Gallery_Eligibility::gallery( wc_get_product( $store_product ) ), 'Older restoration overwrote a newer mapping.' );
echo "Entire-store scope, private products, reprocessing from originals and newer mapping protection verified.\n";
