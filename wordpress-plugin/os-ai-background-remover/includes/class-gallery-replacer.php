<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

final class Gallery_Replacer {
	public static function replace( array $job, bool $restore = false ) {
		$id = (int) $job['product_id'];
		return Database::lock( 'gallery-product-' . $id, static function () use ( $id, $job, $restore ) {
			$product = Gallery_Eligibility::product( $id );
			if ( is_wp_error( $product ) ) {
				return $product;
			}
			if ( ! $restore && ! Reliability::holds( $job ) ) {
				return new \WP_Error( 'gallery_conflict', 'This worker lease expired before the gallery could be saved.' );
			}
			if ( ! $restore && ! empty( $job['event_source'] ) ) {
				$allowed = Automation_Rules::job( $product, $job, true );
				if ( is_wp_error( $allowed ) ) {
					return $allowed;
				}
			}
			$original = (int) $job['original_id'];
			$processed = (int) $job['processed_id'];
			$from = $restore ? $processed : (int) ( $job['source_ref'] ?: $original );
			$to = $restore ? $original : $processed;
			$gallery = Gallery_Eligibility::gallery( $product );
			$protected = Gallery_Eligibility::protected( $product );
			if ( ! $to || in_array( $from, $protected, true ) || in_array( $to, $protected, true )
				|| in_array( $original, $protected, true ) || ! in_array( $from, $gallery, true ) || ( $from !== $to && in_array( $to, $gallery, true ) ) ) {
				return new \WP_Error( 'gallery_conflict', 'The gallery changed or now uses a protected image. Review its current references.' );
			}
			if ( 'attachment' !== get_post_type( $original ) || 'trash' === get_post_status( $original )
				|| ( $restore && is_wp_error( Media::path( $original ) ) ) ) {
				return new \WP_Error( 'missing_attachment', 'The original attachment or its local file no longer exists.' );
			}
			if ( ! current_user_can( 'edit_post', $original ) || ! current_user_can( 'read_post', $processed )
				|| ( ! $restore && $from !== $original && ! current_user_can( 'edit_post', $from ) ) ) {
				return new \WP_Error( 'forbidden', 'You no longer have permission to use both attachments.' );
			}
			if ( ! $restore ) {
				$input = Gallery_Eligibility::image( $original, $protected );
				if ( is_wp_error( $input ) || ! hash_equals( $job['original_checksum'], (string) hash_file( 'sha256', $input['path'] ) )
					|| is_wp_error( Media::path( $processed ) ) ) {
					return new \WP_Error( 'gallery_conflict', 'An attachment changed while the job ran. Review the current gallery.' );
				}
			}
			if ( ! $restore && $from === $to ) {
				return true;
			}
			// WooCommerce performs the write. Guard its metadata update with the expected stored value
			// so other editors are protected even when they do not use our advisory lock.
			$expected = (string) get_post_meta( $id, '_product_image_gallery', true );
			$expected_ids = array_values( array_unique( array_filter( array_map( 'absint', explode( ',', $expected ) ) ) ) );
			if ( '' === $expected || $expected_ids !== $gallery ) {
				return new \WP_Error( 'gallery_conflict', 'The gallery changed before it could be saved.' );
			}
			$next = array_values( array_unique( array_map( static fn( $image ) => $image === $from ? $to : $image, $gallery ) ) );
			$written = false;
			$guard = static function ( $check, $post_id, $key, $value ) use ( $id, $expected, $next, &$written, &$guard ) {
				if ( (int) $post_id !== $id || '_product_image_gallery' !== $key ) {
					return $check;
				}
				if ( implode( ',', $next ) !== $value ) {
					return false;
				}
				remove_filter( 'update_post_metadata', $guard, PHP_INT_MAX );
				$written = update_post_meta( $id, $key, $value, $expected );
				return $written;
			};
			// Write suppression before restoration so a terminated worker cannot leave the restored source eligible.
			$suppression_added = $restore && Automation_Rules::suppress( $id, $original );
			Automation_Events::guard( $id, true );
			add_filter( 'update_post_metadata', $guard, PHP_INT_MAX, 4 );
			try {
				$product->set_gallery_image_ids( $next );
				$product->save();
			} catch ( \Throwable $error ) {
				return new \WP_Error( 'gallery_conflict', 'The gallery save was interrupted. Review the current references before retrying.' );
			} finally {
				remove_filter( 'update_post_metadata', $guard, PHP_INT_MAX );
				Automation_Events::guard( $id, false );
				if ( ! $written && $suppression_added ) {
					Automation_Rules::unsuppress( $id, $original );
				}
			}
			if ( ! $written ) {
				return new \WP_Error( 'gallery_conflict', 'The gallery changed before it could be saved.' );
			}
			wc_delete_product_transients( $id );
			Reliability::version( $id, $gallery, $next, (int) $product->get_image_id( 'edit' ), $restore ? 'restore' : 'process', (int) ( $job['campaign_id'] ?? 0 ), array(
				'job_id' => (int) $job['id'], 'from' => $from, 'to' => $to, 'original' => $original, 'checksum' => (string) $job['original_checksum'],
			) );
			if ( $restore ) {
				global $wpdb;
				$wpdb->query( $wpdb->prepare(
					"UPDATE %i SET status='cancelled',active_key=NULL,auto_key=NULL,lock_token=NULL,completed_at=%s WHERE product_id=%d AND original_id=%d AND event_source<>'' AND status='pending'",
					Gallery_Jobs::table(), Gallery_Jobs::now(), $id, $original
				) );
			}
			return true;
		} );
	}
}
