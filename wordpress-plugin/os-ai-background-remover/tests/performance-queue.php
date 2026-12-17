<?php
/**
 * Synthetic queue timings for a disposable site. Deletes only rows it inserts.
 */
if ( '1' !== getenv( 'OSBG_DISPOSABLE' ) || 'OSBG Disposable Test' !== get_bloginfo( 'name' ) ) {
	fwrite( STDERR, "Refusing performance test outside the disposable site.\n" );
	exit( 2 );
}
$admin = get_user_by( 'login', 'osbg_admin' );
if ( ! $admin ) {
	fwrite( STDERR, "Missing osbg_admin.\n" );
	exit( 2 );
}
wp_set_current_user( $admin->ID );
global $wpdb;
$table = OSBG\Gallery_Jobs::table();
$sizes = array( 100, 1000, 5000, 10000 );
$results = array();
foreach ( $sizes as $size ) {
	$started = microtime( true );
	$memory = memory_get_usage( true );
	$inserted = 0;
	$chunk = array();
	for ( $count = 0; $count < $size; $count++ ) {
		$chunk[] = $wpdb->prepare(
			'(%d,%d,%d,%s,%s,%s,%s,%d,%d,%s,%d,%s,%s,%s)',
			1, $admin->ID, 1, 'perf-' . $size . '-' . $count, hash( 'sha256', $size . ':' . $count ), hash( 'sha256', 'perf' ), '{}', $count, 80, 'pending', 3, OSBG\Gallery_Jobs::now(), OSBG\Gallery_Jobs::now(), OSBG\Gallery_Jobs::now()
		);
		if ( count( $chunk ) === 500 ) {
			$inserted += (int) $wpdb->query( 'INSERT INTO ' . $table . ' (product_id,user_id,original_id,active_key,original_checksum,config_hash,options,position,priority,status,max_retries,created_at,updated_at,available_at) VALUES ' . implode( ',', $chunk ) );
			$chunk = array();
		}
	}
	if ( $chunk ) {
		$inserted += (int) $wpdb->query( 'INSERT INTO ' . $table . ' (product_id,user_id,original_id,active_key,original_checksum,config_hash,options,position,priority,status,max_retries,created_at,updated_at,available_at) VALUES ' . implode( ',', $chunk ) );
	}
	$insert_ms = (int) round( ( microtime( true ) - $started ) * 1000 );
	$query_started = microtime( true );
	OSBG\Gallery_Jobs::next();
	$query_ms = (int) round( ( microtime( true ) - $query_started ) * 1000 );
	$peak = round( ( memory_get_peak_usage( true ) - $memory ) / 1048576, 2 );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE active_key LIKE %s", 'perf-' . $size . '-%' ) );
	$results[] = array( 'jobs' => $size, 'inserted' => $inserted, 'insert_ms' => $insert_ms, 'next_ms' => $query_ms, 'peak_delta_mb' => $peak );
}
$catalog = array();
foreach ( array( 100, 1000 ) as $size ) {
	$started = microtime( true );
	$made = 0;
	for ( $count = 0; $count < $size; $count++ ) {
		$product = new WC_Product_Simple();
		$product->set_name( 'OSBG perf ' . $size . ' ' . $count );
		$product->set_status( 'draft' );
		$product->set_regular_price( '1' );
		if ( $product->save() ) {
			++$made;
		}
	}
	$create_ms = (int) round( ( microtime( true ) - $started ) * 1000 );
	$scan_started = microtime( true );
	$ids = wc_get_products( array( 'status' => 'draft', 'limit' => 50, 'return' => 'ids', 'paginate' => false, 's' => 'OSBG perf ' . $size ) );
	$scan_ms = (int) round( ( microtime( true ) - $scan_started ) * 1000 );
	$posts = get_posts( array( 'post_type' => 'product', 'post_status' => 'draft', 's' => 'OSBG perf ' . $size, 'fields' => 'ids', 'posts_per_page' => -1 ) );
	foreach ( $posts as $post_id ) {
		wp_delete_post( (int) $post_id, true );
	}
	$catalog[] = array( 'products' => $size, 'created' => $made, 'create_ms' => $create_ms, 'scan_ms' => $scan_ms, 'found' => count( $ids ) );
}
$synthetic = array();
foreach ( array( 5000, 10000 ) as $size ) {
	$started = microtime( true );
	$values = array();
	$made = 0;
	for ( $count = 0; $count < $size; $count++ ) {
		$values[] = $wpdb->prepare( '(%s,%s,%s,%s,%s,%s,%s)', 'OSBG synthetic ' . $size . ' ' . $count, 'draft', 'product', current_time( 'mysql' ), current_time( 'mysql', true ), current_time( 'mysql' ), current_time( 'mysql', true ) );
		if ( count( $values ) === 500 ) {
			$made += (int) $wpdb->query( 'INSERT INTO ' . $wpdb->posts . ' (post_title,post_status,post_type,post_date,post_date_gmt,post_modified,post_modified_gmt) VALUES ' . implode( ',', $values ) );
			$values = array();
		}
	}
	if ( $values ) {
		$made += (int) $wpdb->query( 'INSERT INTO ' . $wpdb->posts . ' (post_title,post_status,post_type,post_date,post_date_gmt,post_modified,post_modified_gmt) VALUES ' . implode( ',', $values ) );
	}
	$insert_ms = (int) round( ( microtime( true ) - $started ) * 1000 );
	$scan_started = microtime( true );
	$found = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='product' AND post_status='draft' AND post_title LIKE %s", 'OSBG synthetic ' . $size . ' %' ) );
	$scan_ms = (int) round( ( microtime( true ) - $scan_started ) * 1000 );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->posts} WHERE post_type='product' AND post_title LIKE %s", 'OSBG synthetic ' . $size . ' %' ) );
	$synthetic[] = array( 'rows' => $size, 'inserted' => $made, 'insert_ms' => $insert_ms, 'count_ms' => $scan_ms, 'found' => $found, 'note' => 'Synthetic product rows, not full WooCommerce objects.' );
}
echo wp_json_encode( array( 'queues' => $results, 'catalogs' => $catalog, 'synthetic_products' => $synthetic ), JSON_PRETTY_PRINT ) . "\n";
