<?php
/**
 * Disposable WooCommerce reliability suite.
 * Required: OSBG_DISPOSABLE=1, blog name "OSBG Disposable Test", and OSBG_DISPOSABLE_SITE in wp-config.php.
 */

if ( '1' !== getenv( 'OSBG_DISPOSABLE' ) || 'OSBG Disposable Test' !== get_bloginfo( 'name' ) || ! defined( 'OSBG_DISPOSABLE_SITE' ) ) {
	fwrite( STDERR, "Refusing reliability tests outside the disposable site.\n" );
	exit( 2 );
}

$GLOBALS['osbg_results'] = array();
$GLOBALS['osbg_failed'] = 0;
$GLOBALS['osbg_skipped'] = 0;

function osbg_check( string $name, bool $ok, string $detail = '' ): void {
	$GLOBALS['osbg_results'][] = array( 'name' => $name, 'status' => $ok ? 'passed' : 'failed', 'detail' => $detail );
	if ( ! $ok ) {
		++$GLOBALS['osbg_failed'];
	}
}

function osbg_skip( string $name, string $detail ): void {
	$GLOBALS['osbg_results'][] = array( 'name' => $name, 'status' => 'skipped', 'detail' => $detail );
	++$GLOBALS['osbg_skipped'];
}

function osbg_attachment( string $label ): int {
	$image = imagecreatetruecolor( 80, 60 );
	$color = imagecolorallocate( $image, random_int( 0, 255 ), random_int( 0, 255 ), random_int( 0, 255 ) );
	imagefilledrectangle( $image, 0, 0, 79, 59, $color );
	$temp = wp_tempnam( $label . '.jpg' );
	imagejpeg( $image, $temp, 90 );
	imagedestroy( $image );
	$id = media_handle_sideload( array( 'name' => $label . '.jpg', 'tmp_name' => $temp ), 0 );
	if ( is_wp_error( $id ) ) {
		throw new RuntimeException( $id->get_error_message() );
	}
	return (int) $id;
}

function osbg_product( string $name, int $featured, array $gallery ): int {
	$product = new WC_Product_Simple();
	$product->set_name( $name );
	$product->set_status( 'publish' );
	$product->set_regular_price( '10' );
	$product->set_image_id( $featured );
	$product->set_gallery_image_ids( $gallery );
	return (int) $product->save();
}

function osbg_checksum( int $attachment ): string {
	$file = get_attached_file( $attachment );
	$hash = $file ? hash_file( 'sha256', $file ) : '';
	if ( ! $hash ) {
		throw new RuntimeException( 'Missing attachment file ' . $attachment );
	}
	return $hash;
}

function osbg_apply_processed( int $product_id, int $original, int $campaign = 0 ): int {
	global $wpdb;
	$processed = osbg_attachment( 'processed-' . $original );
	update_post_meta( $processed, '_osbg_generated', 1 );
	$token = wp_generate_password( 20, false );
	$now = OSBG\Gallery_Jobs::now();
	$wpdb->insert( OSBG\Gallery_Jobs::table(), array(
		'product_id' => $product_id, 'user_id' => get_current_user_id(), 'original_id' => $original,
		'processed_id' => $processed, 'campaign_id' => $campaign, 'original_checksum' => osbg_checksum( $original ),
		'config_hash' => hash( 'sha256', 'reliability-test' ), 'options' => '{}', 'position' => 0,
		'status' => 'processing', 'priority' => 20, 'checkpoint' => 'attachment', 'lock_token' => $token,
		'attempts' => 1, 'max_retries' => 3, 'active_key' => $product_id . ':' . $original . ':' . $processed,
		'created_at' => $now, 'updated_at' => $now, 'available_at' => $now,
	) );
	$job_id = (int) $wpdb->insert_id;
	$job = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', OSBG\Gallery_Jobs::table(), $job_id ), ARRAY_A );
	$result = OSBG\Gallery_Replacer::replace( $job );
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_message() );
	}
	OSBG\Gallery_Jobs::transition( $job, 'completed', array( 'lease_until' => null, 'checkpoint' => 'completed' ) );
	return $job_id;
}

function osbg_restore( string $mode, array $scope, bool $modified = false, string $phrase = '' ): array {
	$preview = OSBG\Restoration_Manager::preview( $mode, $scope );
	if ( ! OSBG\Restoration_Manager::confirm( $preview['id'], $modified, $phrase ) ) {
		throw new RuntimeException( 'Restoration preview could not be confirmed.' );
	}
	OSBG\Restoration_Manager::execute( $preview['id'] );
	$run = OSBG\Restoration_Manager::run( $preview['id'] );
	return $run ?: array();
}

$admin = get_user_by( 'login', 'osbg_admin' );
if ( ! $admin ) {
	fwrite( STDERR, "Missing osbg_admin.\n" );
	exit( 2 );
}
wp_set_current_user( $admin->ID );
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

try {
	osbg_check( 'schema jobs', '5' === get_option( OSBG\Gallery_Jobs::SCHEMA ) );
	osbg_check( 'schema reliability', OSBG\Reliability::VERSION === get_option( OSBG\Reliability::SCHEMA ) );
	osbg_check( 'action scheduler loaded', function_exists( 'as_has_scheduled_action' ) && function_exists( 'as_schedule_single_action' ) );

	$featured_audit = array();
	$products = array();
	for ( $index = 1; $index <= 20; $index++ ) {
		$featured = osbg_attachment( 'featured-' . $index );
		$gallery = array( osbg_attachment( 'gallery-a-' . $index ), osbg_attachment( 'gallery-b-' . $index ) );
		$product_id = osbg_product( 'OSBG reliability ' . $index, $featured, $gallery );
		$products[] = array( 'id' => $product_id, 'featured' => $featured, 'gallery' => $gallery );
		$featured_audit[ $product_id ] = array( 'id' => $featured, 'checksum' => osbg_checksum( $featured ) );
	}
	$first = $products[0];
	$shared = osbg_product( 'OSBG shared featured', $first['gallery'][0], array( osbg_attachment( 'shared-gallery' ) ) );
	$featured_audit[ $shared ] = array( 'id' => $first['gallery'][0], 'checksum' => osbg_checksum( $first['gallery'][0] ) );

	$variable_featured = osbg_attachment( 'variable-featured' );
	$variation_image = osbg_attachment( 'variation-image' );
	$variable = new WC_Product_Variable();
	$variable->set_name( 'OSBG variable' );
	$variable->set_status( 'publish' );
	$variable->set_image_id( $variable_featured );
	$variable->set_gallery_image_ids( array( $variation_image ) );
	$variable_id = (int) $variable->save();
	$child = new WC_Product_Variation();
	$child->set_parent_id( $variable_id );
	$child->set_status( 'publish' );
	$child->set_image_id( $variation_image );
	$child->set_regular_price( '12' );
	$child->save();
	$featured_audit[ $variable_id ] = array( 'id' => $variable_featured, 'checksum' => osbg_checksum( $variable_featured ) );
	$protected_job = null;
	try {
		$protected_job = osbg_apply_processed( $variable_id, $variation_image );
		osbg_check( 'variation image protection', false, 'Protected variation image was replaced.' );
	} catch ( RuntimeException $error ) {
		osbg_check( 'variation image protection', str_contains( $error->getMessage(), 'protected' ) || str_contains( $error->getMessage(), 'gallery' ), $error->getMessage() );
	}
	$reloaded_variable = wc_get_product( $variable_id );
	osbg_check( 'variation gallery unchanged', array( $variation_image ) === array_map( 'intval', $reloaded_variable->get_gallery_image_ids( 'edit' ) ) );

	$job_id = osbg_apply_processed( $first['id'], $first['gallery'][0] );
	$processed_product = wc_get_product( $first['id'] );
	osbg_check( 'processed reference installed', in_array( (int) $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT processed_id FROM %i WHERE id=%d', OSBG\Gallery_Jobs::table(), $job_id ) ), array_map( 'intval', $processed_product->get_gallery_image_ids( 'edit' ) ), true ) );
	osbg_check( 'original checksum unchanged after processing', $featured_audit[ $first['id'] ]['checksum'] === osbg_checksum( $first['featured'] ) && osbg_checksum( $first['gallery'][0] ) === hash_file( 'sha256', get_attached_file( $first['gallery'][0] ) ) );
	$run = osbg_restore( 'job', array( 'job' => $job_id, 'product' => $first['id'] ) );
	$restored = wc_get_product( $first['id'] );
	osbg_check( 'individual restoration', in_array( $first['gallery'][0], array_map( 'intval', $restored->get_gallery_image_ids( 'edit' ) ), true ) && 'restored' === ( $run['items'][0]['state'] ?? '' ), (string) ( $run['items'][0]['reason'] ?? '' ) );
	osbg_check( 'featured unchanged after individual restore', (int) $restored->get_image_id( 'edit' ) === $first['featured'] );
	osbg_check( 'restoration suppression', (bool) get_post_meta( $first['id'], OSBG\Automation_Rules::SUPPRESSION . $first['gallery'][0], true ) );
	osbg_check( 'shared featured unchanged', (int) wc_get_product( $shared )->get_image_id( 'edit' ) === $first['gallery'][0] );

	$second = $products[1];
	osbg_apply_processed( $second['id'], $second['gallery'][0] );
	osbg_apply_processed( $second['id'], $second['gallery'][1] );
	$extra = osbg_attachment( 'manual-extra' );
	$second_product = wc_get_product( $second['id'] );
	$second_product->set_gallery_image_ids( array_merge( $second_product->get_gallery_image_ids( 'edit' ), array( $extra ) ) );
	$second_product->save();
	osbg_restore( 'product', array( 'product' => $second['id'] ) );
	$second_after = array_map( 'intval', wc_get_product( $second['id'] )->get_gallery_image_ids( 'edit' ) );
	osbg_check( 'product restoration keeps manual image', in_array( $extra, $second_after, true ) && in_array( $second['gallery'][0], $second_after, true ) && in_array( $second['gallery'][1], $second_after, true ) );

	$campaign_a = 91001;
	$campaign_b = 91002;
	$third = $products[2];
	$fourth = $products[3];
	osbg_apply_processed( $third['id'], $third['gallery'][0], $campaign_a );
	osbg_apply_processed( $fourth['id'], $fourth['gallery'][0], $campaign_b );
	osbg_restore( 'campaign', array( 'campaign' => $campaign_a ) );
	osbg_check( 'campaign restoration', in_array( $third['gallery'][0], array_map( 'intval', wc_get_product( $third['id'] )->get_gallery_image_ids( 'edit' ) ), true ) );
	osbg_check( 'other campaign unchanged', ! in_array( $fourth['gallery'][0], array_map( 'intval', wc_get_product( $fourth['id'] )->get_gallery_image_ids( 'edit' ) ), true ) );

	$term = wp_insert_term( 'OSBG reliability category ' . wp_generate_password( 6, false ), 'product_cat' );
	$term_id = (int) ( is_wp_error( $term ) ? 0 : $term['term_id'] );
	$inside = $products[4];
	$outside = $products[5];
	wp_set_object_terms( $inside['id'], array( $term_id ), 'product_cat' );
	osbg_apply_processed( $inside['id'], $inside['gallery'][0] );
	osbg_apply_processed( $outside['id'], $outside['gallery'][0] );
	osbg_restore( 'category', array( 'category' => $term_id ) );
	osbg_check( 'category restoration', in_array( $inside['gallery'][0], array_map( 'intval', wc_get_product( $inside['id'] )->get_gallery_image_ids( 'edit' ) ), true ) );
	osbg_check( 'category leaves other products', ! in_array( $outside['gallery'][0], array_map( 'intval', wc_get_product( $outside['id'] )->get_gallery_image_ids( 'edit' ) ), true ) );

	for ( $index = 6; $index <= 8; $index++ ) {
		osbg_apply_processed( $products[ $index ]['id'], $products[ $index ]['gallery'][0] );
	}
	$store_preview = OSBG\Restoration_Manager::preview( 'store', array() );
	osbg_check( 'store confirmation phrase', ! OSBG\Restoration_Manager::confirm( $store_preview['id'], false, 'no' ) );
	osbg_check( 'store confirmation', OSBG\Restoration_Manager::confirm( $store_preview['id'], false, 'RESTORE STORE' ) );
	OSBG\Restoration_Manager::execute( $store_preview['id'] );
	$store_ok = true;
	foreach ( array( 6, 7, 8 ) as $index ) {
		$gallery = array_map( 'intval', wc_get_product( $products[ $index ]['id'] )->get_gallery_image_ids( 'edit' ) );
		$store_ok = $store_ok && in_array( $products[ $index ]['gallery'][0], $gallery, true );
	}
	osbg_check( 'store restoration sample', $store_ok );

	$conflict_product = $products[9];
	$conflict_job = osbg_apply_processed( $conflict_product['id'], $conflict_product['gallery'][0] );
	file_put_contents( get_attached_file( $conflict_product['gallery'][0] ), 'changed', FILE_APPEND );
	$modified = OSBG\Restoration_Manager::preview( 'job', array( 'job' => $conflict_job, 'product' => $conflict_product['id'] ) );
	osbg_check( 'modified original conflict', 'modified' === ( $modified['items'][0]['state'] ?? '' ), (string) ( $modified['items'][0]['reason'] ?? '' ) );
	$current_gallery = array_map( 'intval', wc_get_product( $conflict_product['id'] )->get_gallery_image_ids( 'edit' ) );
	OSBG\Restoration_Manager::confirm( $modified['id'], false, '' );
	OSBG\Restoration_Manager::execute( $modified['id'] );
	osbg_check( 'modified original kept', array_map( 'intval', wc_get_product( $conflict_product['id'] )->get_gallery_image_ids( 'edit' ) ) === $current_gallery );

	$missing_product = $products[10];
	$missing_job = osbg_apply_processed( $missing_product['id'], $missing_product['gallery'][0] );
	wp_delete_attachment( $missing_product['gallery'][0], true );
	$missing = OSBG\Restoration_Manager::preview( 'job', array( 'job' => $missing_job, 'product' => $missing_product['id'] ) );
	osbg_check( 'missing original reported', in_array( $missing['items'][0]['state'] ?? '', array( 'missing', 'conflict' ), true ), (string) ( $missing['items'][0]['reason'] ?? '' ) );

	$reorder = $products[11];
	osbg_apply_processed( $reorder['id'], $reorder['gallery'][0] );
	$reordered = wc_get_product( $reorder['id'] );
	$ids = array_map( 'intval', $reordered->get_gallery_image_ids( 'edit' ) );
	$reordered->set_gallery_image_ids( array_reverse( $ids ) );
	$reordered->save();
	$reorder_run = osbg_restore( 'product', array( 'product' => $reorder['id'] ) );
	osbg_check( 'reordered gallery can restore matching reference', in_array( $reorder['gallery'][0], array_map( 'intval', wc_get_product( $reorder['id'] )->get_gallery_image_ids( 'edit' ) ), true ), (string) ( $reorder_run['items'][0]['reason'] ?? '' ) );

	$promoted = $products[12];
	osbg_apply_processed( $promoted['id'], $promoted['gallery'][0] );
	$promoted_product = wc_get_product( $promoted['id'] );
	$promoted_gallery = array_map( 'intval', $promoted_product->get_gallery_image_ids( 'edit' ) );
	$promoted_product->set_image_id( $promoted_gallery[0] );
	$promoted_product->save();
	$promoted_preview = OSBG\Restoration_Manager::preview( 'product', array( 'product' => $promoted['id'] ) );
	osbg_check( 'featured promotion conflict', 'conflict' === ( $promoted_preview['items'][0]['state'] ?? '' ) );
	$promoted_product = wc_get_product( $promoted['id'] );
	$promoted_product->set_image_id( $promoted['featured'] );
	$promoted_product->save();

	global $wpdb;
	$token = wp_generate_password( 20, false );
	$lock_product = $products[13];
	$now = OSBG\Gallery_Jobs::now();
	$wpdb->insert( OSBG\Gallery_Jobs::table(), array(
		'product_id' => $lock_product['id'], 'user_id' => get_current_user_id(), 'original_id' => $lock_product['gallery'][0],
		'original_checksum' => osbg_checksum( $lock_product['gallery'][0] ), 'config_hash' => hash( 'sha256', 'lock' ),
		'options' => '{}', 'position' => 0, 'status' => 'pending', 'priority' => 20, 'active_key' => 'lock-' . $lock_product['id'],
		'created_at' => $now, 'updated_at' => $now, 'available_at' => $now, 'max_retries' => 3,
	) );
	$lock_id = (int) $wpdb->insert_id;
	$pending = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', OSBG\Gallery_Jobs::table(), $lock_id ), ARRAY_A );
	$first_claim = OSBG\Gallery_Jobs::transition( $pending, 'processing', array( 'lock_token' => $token, 'checkpoint' => 'claimed' ) );
	$pending['status'] = 'pending';
	$second_claim = OSBG\Gallery_Jobs::transition( $pending, 'processing', array( 'lock_token' => 'other-token' ) );
	$claimed = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', OSBG\Gallery_Jobs::table(), $lock_id ), ARRAY_A );
	osbg_check( 'atomic job claim', $first_claim && ! $second_claim && $token === $claimed['lock_token'] );
	osbg_check( 'lock holder accepted', OSBG\Reliability::holds( $claimed ) );
	$claimed['lock_token'] = 'expired-token';
	osbg_check( 'expired lock rejected', ! OSBG\Reliability::holds( $claimed ) );
	$claimed['processed_id'] = osbg_attachment( 'stale-processed' );
	$stale = OSBG\Gallery_Replacer::replace( $claimed );
	osbg_check( 'expired worker cannot save', is_wp_error( $stale ) );
	osbg_check( 'gallery unchanged by expired worker', in_array( $lock_product['gallery'][0], array_map( 'intval', wc_get_product( $lock_product['id'] )->get_gallery_image_ids( 'edit' ) ), true ) );

	$dead_now = OSBG\Gallery_Jobs::now();
	$wpdb->insert( OSBG\Gallery_Jobs::table(), array(
		'product_id' => $lock_product['id'], 'user_id' => get_current_user_id(), 'original_id' => $lock_product['gallery'][1],
		'original_checksum' => osbg_checksum( $lock_product['gallery'][1] ), 'config_hash' => hash( 'sha256', 'dead' ),
		'options' => '{}', 'position' => 1, 'status' => 'failed', 'attempts' => 4, 'max_retries' => 3,
		'error_code' => 'backend_timeout', 'error' => 'temporary failure', 'created_at' => $dead_now, 'updated_at' => $dead_now, 'available_at' => $dead_now,
	) );
	$dead_id = (int) $wpdb->insert_id;
	osbg_check( 'dead letter counted', ( OSBG\Reliability::queue_stats()['dead'] ?? 0 ) >= 1 );
	$retry = new ReflectionMethod( OSBG\Reliability_Admin::class, 'retry' );
	$retry->setAccessible( true );
	$retry->invoke( null, $dead_id );
	$retried = $wpdb->get_row( $wpdb->prepare( 'SELECT status,attempts FROM %i WHERE id=%d', OSBG\Gallery_Jobs::table(), $dead_id ), ARRAY_A );
	osbg_check( 'dead letter retry', 'pending' === $retried['status'] && 0 === (int) $retried['attempts'] );
	OSBG\Gallery_Jobs::transition( $retried + array( 'id' => $dead_id, 'status' => 'pending' ), 'cancelled' );
	$cancelled = $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM %i WHERE id=%d', OSBG\Gallery_Jobs::table(), $dead_id ) );
	osbg_check( 'cancelled job stays cancelled', 'cancelled' === $cancelled );

	delete_option( OSBG\Reliability::CIRCUIT );
	delete_transient( OSBG\Bulk_Queue::COOLDOWN );
	for ( $count = 0; $count < 5; $count++ ) {
		OSBG\Reliability::circuit_fail( 'backend_timeout' );
	}
	osbg_check( 'circuit opens', 'open' === OSBG\Reliability::circuit()['state'] && ! OSBG\Reliability::circuit_allows() );
	$state = OSBG\Reliability::circuit();
	$state['until'] = time() - 1;
	update_option( OSBG\Reliability::CIRCUIT, $state, false );
	delete_transient( 'osbg_circuit_probe' );
	delete_transient( OSBG\Bulk_Queue::COOLDOWN );
	$probe = OSBG\Reliability::circuit_allows();
	$second_probe = OSBG\Reliability::circuit_allows();
	osbg_check( 'circuit half-open probe', $probe && ! $second_probe && 'half' === OSBG\Reliability::circuit()['state'] );
	OSBG\Reliability::circuit_ok();
	osbg_check( 'circuit closes after success', 'closed' === OSBG\Reliability::circuit()['state'] && OSBG\Reliability::circuit_allows() );
	OSBG\Reliability::circuit_fail( 'invalid_key' );
	osbg_check( 'invalid credentials stay open', 'credentials' === OSBG\Reliability::circuit()['reason'] && ! OSBG\Reliability::circuit_allows() );
	delete_option( OSBG\Reliability::CIRCUIT );

	$page_id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Reference', 'post_content' => 'wp-image-' . $first['featured'] ) );
	$orphan = osbg_attachment( 'orphan-processed' );
	update_post_meta( $orphan, '_osbg_generated', 1 );
	$wpdb->insert( OSBG\Gallery_Jobs::table(), array(
		'product_id' => $first['id'], 'user_id' => get_current_user_id(), 'original_id' => $first['gallery'][1],
		'processed_id' => $orphan, 'original_checksum' => osbg_checksum( $first['gallery'][1] ), 'config_hash' => hash( 'sha256', 'cleanup' ),
		'options' => '{}', 'position' => 1, 'status' => 'restored', 'created_at' => OSBG\Gallery_Jobs::now(), 'updated_at' => OSBG\Gallery_Jobs::now(), 'available_at' => OSBG\Gallery_Jobs::now(),
	) );
	$candidates = OSBG\Reliability_Admin::candidates();
	osbg_check( 'cleanup lists unreferenced derivative', in_array( $orphan, $candidates, true ) );
	osbg_check( 'cleanup hides featured image', ! in_array( $first['featured'], $candidates, true ) );
	osbg_check( 'cleanup hides page reference', ! in_array( $first['featured'], $candidates, true ) && 'publish' === get_post_status( $page_id ) );
	$_POST['attachments'] = array( $first['featured'], $orphan );
	$delete = new ReflectionMethod( OSBG\Reliability_Admin::class, 'delete_candidates' );
	$delete->setAccessible( true );
	$delete->invoke( null );
	osbg_check( 'cleanup deletes only candidate', ! get_post( $orphan ) && get_post( $first['featured'] ) );

	$backup_dir = sys_get_temp_dir() . '/osbg-physical-' . wp_generate_password( 6, false );
	wp_mkdir_p( $backup_dir );
	update_option( 'osbg_backup_policy', array( 'physical' => true, 'directory' => ABSPATH ) + OSBG\Reliability::policy(), false );
	osbg_check( 'web root backup rejected', is_wp_error( OSBG\Backup_Manager::directory() ) );
	update_option( 'osbg_backup_policy', array( 'physical' => true, 'directory' => $backup_dir, 'temp_hours' => 1 ) + OSBG\Reliability::policy(), false );
	osbg_check( 'outside backup directory accepted', ! is_wp_error( OSBG\Backup_Manager::directory() ) );
	osbg_check( 'checksum traversal rejected', is_wp_error( OSBG\Backup_Manager::file( '../etc/passwd' ) ) );
	$uploads = wp_upload_dir();
	$temp_dir = $uploads['basedir'] . '/osbg-private-tmp';
	wp_mkdir_p( $temp_dir );
	$old = $temp_dir . '/osbg-old-test';
	file_put_contents( $old, 'old' );
	touch( $old, time() - 3 * HOUR_IN_SECONDS );
	$outside = $uploads['basedir'] . '/osbg-outside';
	file_put_contents( $outside, 'keep' );
	OSBG\Backup_Manager::cleanup_temp();
	osbg_check( 'temp cleanup stays in directory', ! is_file( $old ) && is_file( $outside ) );
	wp_delete_file( $outside );
	update_option( 'osbg_backup_policy', array( 'physical' => false, 'directory' => '' ) + OSBG\Reliability::policy(), false );

	$before_halt = array_map( 'intval', wc_get_product( $first['id'] )->get_gallery_image_ids( 'edit' ) );
	$GLOBALS['osbg_test_disk_percent'] = 95;
	OSBG\Reliability::storage_check( true );
	osbg_check( 'critical storage halts creation', (bool) get_option( OSBG\Reliability::HALT ) && OSBG\Reliability::ai_blocked() );
	$GLOBALS['osbg_test_disk_percent'] = 10;
	OSBG\Reliability::storage_check( true );
	unset( $GLOBALS['osbg_test_disk_percent'] );
	osbg_check( 'storage recovery clears halt', ! get_option( OSBG\Reliability::HALT ) );
	osbg_check( 'storage halt leaves gallery', $before_halt === array_map( 'intval', wc_get_product( $first['id'] )->get_gallery_image_ids( 'edit' ) ) );

	OSBG\Reliability::heartbeat();
	$health = OSBG\Reliability::scheduler_report();
	osbg_check( 'heartbeat healthy', 'healthy' === $health['status'] && $health['available'] );
	update_option( 'osbg_heartbeat_at', time() - 400, false );
	osbg_check( 'stale heartbeat warning', 'warning' === OSBG\Reliability::scheduler_report()['status'] );
	update_option( 'osbg_heartbeat_at', time() - 2000, false );
	osbg_check( 'stale heartbeat critical', 'critical' === OSBG\Reliability::scheduler_report()['status'] );
	delete_option( 'osbg_heartbeat_at' );
	osbg_check( 'missing heartbeat is not healthy', 'unverified' === OSBG\Reliability::scheduler_report()['status'] );
	OSBG\Reliability::schedule();
	OSBG\Reliability::schedule();
	$heartbeat_rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}actionscheduler_actions WHERE hook='osbg_heartbeat' AND status='pending'" );
	osbg_check( 'heartbeat schedule is unique', 1 === $heartbeat_rows, (string) $heartbeat_rows );
	if ( class_exists( 'ActionScheduler_QueueRunner' ) ) {
		as_schedule_single_action( time() - 1, OSBG\Reliability::HEARTBEAT, array(), OSBG\Reliability::GROUP );
		$runner = new ActionScheduler_QueueRunner();
		$runner->run( OSBG\Reliability::GROUP );
		osbg_check( 'queue runner records heartbeat', 'healthy' === OSBG\Reliability::scheduler_report()['status'] );
	} else {
		osbg_skip( 'queue runner records heartbeat', 'ActionScheduler_QueueRunner was not loaded.' );
	}

	$settings = OSBG\Settings::get();
	$settings['key'] = 'osbg-local-test-key';
	update_option( OSBG\Settings::OPTION, $settings, false );
	$diagnostic = wp_json_encode( OSBG\Reliability_Admin::diagnostics() );
	osbg_check( 'diagnostics omit api key', ! str_contains( (string) $diagnostic, 'osbg-local-test-key' ) );
	osbg_check( 'api key mask', str_ends_with( OSBG\Reliability::mask( 'osbg-local-test-key' ), '-key' ) && ! str_contains( OSBG\Reliability::mask( 'osbg-local-test-key' ), 'osbg-local' ) );
	$settings['key'] = '';
	update_option( OSBG\Settings::OPTION, $settings, false );

	$subscriber = wp_insert_user( array( 'user_login' => 'osbg_rel_' . wp_generate_password( 6, false ), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
	if ( is_wp_error( $subscriber ) ) {
		throw new RuntimeException( $subscriber->get_error_message() );
	}
	wp_set_current_user( (int) $subscriber );
	osbg_check( 'subscriber cannot administer reliability', ! OSBG\Reliability_Admin::allowed() );
	wp_set_current_user( $admin->ID );

	$sample_path = get_attached_file( $first['featured'] );
	$sample_hash = hash_file( 'sha256', $sample_path );
	$dump = wp_tempnam( 'osbg-dump.sql' );
	$client = getenv( 'OSBG_MYSQL_BIN' ) ?: '';
	$socket = getenv( 'OSBG_MYSQL_SOCKET' ) ?: '';
	if ( ! $client || ! $socket || ! is_executable( $client ) ) {
		osbg_skip( 'database backup restore', 'MariaDB client path was not provided.' );
	} else {
		$command = array( $client, '--no-defaults', '--socket=' . $socket, '-u' . DB_USER, DB_NAME );
		$descriptor = array( 1 => array( 'file', $dump, 'w' ), 2 => array( 'file', $dump . '.err', 'w' ) );
		$process = proc_open( array_merge( array( $client . '-dump' ), array_slice( $command, 1 ) ), $descriptor, $pipes );
		$dump_code = is_resource( $process ) ? proc_close( $process ) : 1;
		wp_update_post( array( 'ID' => $first['id'], 'post_title' => 'OSBG changed before restore' ) );
		$import = proc_open( $command, array( 0 => array( 'file', $dump, 'r' ), 2 => array( 'file', $dump . '.import-err', 'w' ) ), $import_pipes );
		$import_code = is_resource( $import ) ? proc_close( $import ) : 1;
		clean_post_cache( $first['id'] );
		osbg_check( 'database backup restore', 0 === $dump_code && 0 === $import_code && 'OSBG changed before restore' !== get_the_title( $first['id'] ) );
		osbg_check( 'restored upload checksum', hash_file( 'sha256', get_attached_file( $first['featured'] ) ) === $sample_hash );
	}

	$started = microtime( true );
	$memory = memory_get_usage( true );
	$synthetic = array();
	for ( $count = 0; $count < 5000; $count++ ) {
		$synthetic[] = $wpdb->prepare(
			'(%d,%d,%d,%s,%s,%s,%s,%d,%d,%s,%d,%s,%s,%s)',
			1, get_current_user_id(), 1, 'synthetic-' . $count, hash( 'sha256', (string) $count ), hash( 'sha256', 'synthetic' ), '{}', $count, 80, 'pending', 3, OSBG\Gallery_Jobs::now(), OSBG\Gallery_Jobs::now(), OSBG\Gallery_Jobs::now()
		);
	}
	$inserted = 0;
	foreach ( array_chunk( $synthetic, 500 ) as $chunk ) {
		$inserted += (int) $wpdb->query( 'INSERT INTO ' . OSBG\Gallery_Jobs::table() . ' (product_id,user_id,original_id,active_key,original_checksum,config_hash,options,position,priority,status,max_retries,created_at,updated_at,available_at) VALUES ' . implode( ',', $chunk ) );
	}
	$query_started = microtime( true );
	OSBG\Gallery_Jobs::next();
	$query_ms = (int) round( ( microtime( true ) - $query_started ) * 1000 );
	$elapsed_ms = (int) round( ( microtime( true ) - $started ) * 1000 );
	$memory_mb = round( ( memory_get_peak_usage( true ) - $memory ) / 1048576, 2 );
	$wpdb->query( "DELETE FROM " . OSBG\Gallery_Jobs::table() . " WHERE active_key LIKE 'synthetic-%'" );
	osbg_check( 'synthetic queue insert', 5000 === $inserted, $elapsed_ms . ' ms, next query ' . $query_ms . ' ms, peak delta ' . $memory_mb . ' MB' );
	$GLOBALS['osbg_results'][] = array( 'name' => 'synthetic queue measurement', 'status' => 'measured', 'detail' => $elapsed_ms . ' ms for 5000 inserts, ' . $query_ms . ' ms for next(), peak delta ' . $memory_mb . ' MB' );

	$crash = $products[14];
	$before_attachments = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='attachment'" );
	$crash_processed = osbg_attachment( 'crash-processed' );
	$crash_token = wp_generate_password( 20, false );
	$crash_now = OSBG\Gallery_Jobs::now();
	$wpdb->insert( OSBG\Gallery_Jobs::table(), array(
		'product_id' => $crash['id'], 'user_id' => get_current_user_id(), 'original_id' => $crash['gallery'][0],
		'processed_id' => $crash_processed, 'original_checksum' => osbg_checksum( $crash['gallery'][0] ),
		'config_hash' => hash( 'sha256', 'crash' ), 'options' => '{}', 'position' => 0, 'status' => 'processing',
		'priority' => 20, 'checkpoint' => 'attachment', 'lock_token' => $crash_token, 'attempts' => 1, 'max_retries' => 3,
		'active_key' => 'crash-' . $crash['id'], 'created_at' => $crash_now, 'updated_at' => $crash_now, 'available_at' => $crash_now,
	) );
	$crash_id = (int) $wpdb->insert_id;
	$crash_job = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', OSBG\Gallery_Jobs::table(), $crash_id ), ARRAY_A );
	$GLOBALS['osbg_fail_checkpoint'] = 'before_gallery';
	$before_throw = null;
	try {
		OSBG\Gallery_Queue::execute( $crash_job );
	} catch ( RuntimeException $error ) {
		$before_throw = $error->getMessage();
	}
	unset( $GLOBALS['osbg_fail_checkpoint'] );
	osbg_check( 'crash before gallery replacement', str_contains( (string) $before_throw, 'before_gallery' ) && in_array( $crash['gallery'][0], array_map( 'intval', wc_get_product( $crash['id'] )->get_gallery_image_ids( 'edit' ) ), true ) );
	$GLOBALS['osbg_fail_checkpoint'] = 'after_gallery';
	$after_throw = null;
	try {
		OSBG\Gallery_Queue::execute( $crash_job );
	} catch ( RuntimeException $error ) {
		$after_throw = $error->getMessage();
	}
	unset( $GLOBALS['osbg_fail_checkpoint'] );
	$mid_gallery = array_map( 'intval', wc_get_product( $crash['id'] )->get_gallery_image_ids( 'edit' ) );
	osbg_check( 'crash after gallery replacement', str_contains( (string) $after_throw, 'after_gallery' ) && in_array( $crash_processed, $mid_gallery, true ) );
	$wpdb->update( OSBG\Gallery_Jobs::table(), array( 'updated_at' => gmdate( 'Y-m-d H:i:s', time() - 700 ) ), array( 'id' => $crash_id ) );
	$recover = new ReflectionMethod( OSBG\Gallery_Queue::class, 'recover' );
	$recover->setAccessible( true );
	$recover->invoke( null, $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', OSBG\Gallery_Jobs::table(), $crash_id ), ARRAY_A ) );
	$recovered_status = $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM %i WHERE id=%d', OSBG\Gallery_Jobs::table(), $crash_id ) );
	$after_attachments = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='attachment'" );
	osbg_check( 'stale recovery finalizes existing gallery update', 'completed' === $recovered_status && $after_attachments === $before_attachments + 1, (string) $recovered_status );

	osbg_apply_processed( $products[15]['id'], $products[15]['gallery'][0] );
	$ai_gallery = array_map( 'intval', wc_get_product( $products[15]['id'] )->get_gallery_image_ids( 'edit' ) );
	$GLOBALS['osbg_fail_checkpoint'] = 'before_ai';
	$ai_throw = null;
	try {
		OSBG\Image_Processor::process( array(
			'attachment_id' => $products[15]['gallery'][0], 'model' => 'birefnet-general-lite', 'format' => 'JPEG', 'background' => '#FFFFFF', 'quality' => 90,
		), array(), osbg_checksum( $products[15]['gallery'][0] ) );
	} catch ( RuntimeException $error ) {
		$ai_throw = $error->getMessage();
	}
	unset( $GLOBALS['osbg_fail_checkpoint'] );
	osbg_check( 'crash before AI request', str_contains( (string) $ai_throw, 'before_ai' ) && $ai_gallery === array_map( 'intval', wc_get_product( $products[15]['id'] )->get_gallery_image_ids( 'edit' ) ) );
	$restore_crash = osbg_apply_processed( $products[16]['id'], $products[16]['gallery'][0] );
	$restore_preview = OSBG\Restoration_Manager::preview( 'job', array( 'job' => $restore_crash, 'product' => $products[16]['id'] ) );
	OSBG\Restoration_Manager::confirm( $restore_preview['id'], false, '' );
	$GLOBALS['osbg_fail_checkpoint'] = 'during_restore';
	$restore_throw = null;
	try {
		OSBG\Restoration_Manager::execute( $restore_preview['id'] );
	} catch ( RuntimeException $error ) {
		$restore_throw = $error->getMessage();
	}
	unset( $GLOBALS['osbg_fail_checkpoint'] );
	$restore_gallery = array_map( 'intval', wc_get_product( $products[16]['id'] )->get_gallery_image_ids( 'edit' ) );
	osbg_check( 'crash during restoration keeps gallery', str_contains( (string) $restore_throw, 'during_restore' ) && ! in_array( $products[16]['gallery'][0], $restore_gallery, true ) );
	OSBG\Restoration_Manager::execute( $restore_preview['id'] );
	osbg_check( 'restoration resumes after interruption', in_array( $products[16]['gallery'][0], array_map( 'intval', wc_get_product( $products[16]['id'] )->get_gallery_image_ids( 'edit' ) ), true ) );

	$preserved = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id=%d', OSBG\Gallery_Jobs::table(), $job_id ) );
	update_option( OSBG\Gallery_Jobs::SCHEMA, '4', false );
	$wpdb->query( 'ALTER TABLE ' . OSBG\Gallery_Jobs::table() . ' DROP COLUMN priority, DROP COLUMN checkpoint, DROP COLUMN lock_token' );
	OSBG\Gallery_Jobs::install();
	$after_migration = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id=%d', OSBG\Gallery_Jobs::table(), $job_id ) );
	$priority_column = $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', OSBG\Gallery_Jobs::table(), 'priority' ) );
	osbg_check( 'migration preserves jobs', 1 === $preserved && 1 === $after_migration && 'priority' === $priority_column && '5' === get_option( OSBG\Gallery_Jobs::SCHEMA ) );

	$featured_ok = true;
	foreach ( $featured_audit as $product_id => $record ) {
		$product = wc_get_product( $product_id );
		$current = $product ? (int) $product->get_image_id( 'edit' ) : 0;
		$file = get_attached_file( $record['id'] );
		$featured_ok = $featured_ok && $current === (int) $record['id'] && $file && hash_equals( $record['checksum'], (string) hash_file( 'sha256', $file ) );
	}
	osbg_check( 'featured image audit', $featured_ok, count( $featured_audit ) . ' products compared' );
} catch ( Throwable $error ) {
	osbg_check( 'suite execution', false, $error->getMessage() );
}

echo wp_json_encode( array( 'failed' => $GLOBALS['osbg_failed'], 'skipped' => $GLOBALS['osbg_skipped'], 'results' => $GLOBALS['osbg_results'] ), JSON_PRETTY_PRINT ) . "\n";
exit( $GLOBALS['osbg_failed'] ? 1 : 0 );
