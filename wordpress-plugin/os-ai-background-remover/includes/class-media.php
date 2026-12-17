<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

final class Media {
	public static function path( int $id ) {
		if ( 'attachment' !== get_post_type( $id ) || 'trash' === get_post_status( $id ) || ! wp_attachment_is_image( $id ) ) {
			return new \WP_Error( 'missing_attachment', 'Select an existing image attachment.' );
		}
		$file = get_attached_file( $id, true );
		$uploads = wp_get_upload_dir();
		$root = empty( $uploads['error'] ) ? realpath( $uploads['basedir'] ) : false;
		$path = $file ? realpath( $file ) : false;
		if ( ! $root || ! $path || ! str_starts_with( $path, rtrim( $root, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR )
			|| ! is_file( $path ) || ! is_readable( $path ) ) {
			return new \WP_Error( 'missing_attachment', 'The attachment file is unavailable in local WordPress uploads.' );
		}
		return $path;
	}

	public static function upload( array $file ) {
		$error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
		if ( in_array( $error, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ) {
			return new \WP_Error( 'too_large', 'The image exceeds the WordPress server upload limit.' );
		}
		$path = Security::value( $file, 'tmp_name' );
		if ( UPLOAD_ERR_OK !== $error || ! is_uploaded_file( $path ) ) {
			return new \WP_Error( 'invalid_image', 'Choose an image and upload it again.' );
		}
		return $path;
	}

	public static function filename( array $row ): string {
		$base = sanitize_file_name( pathinfo( $row['source_name'], PATHINFO_FILENAME ) );
		$background = strtolower( $row['background'] );
		$suffix = '#ffffff' === $background ? 'white' : ltrim( $background, '#' );
		return ( $base ?: 'image' ) . '-osbg-' . $suffix . '.' . Security::EXTENSIONS[ Security::FORMATS[ $row['format'] ] ];
	}

	public static function save( string $path, array $row ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$original = $row['original_id'] ? get_post( (int) $row['original_id'] ) : null;
		$attributes = $original ? array(
			'post_title' => $original->post_title,
			'post_excerpt' => $original->post_excerpt,
			'post_content' => $original->post_content,
		) : array();
		$id = media_handle_sideload( array( 'name' => self::filename( $row ), 'tmp_name' => $path ), 0, null, wp_slash( $attributes ) );
		if ( is_wp_error( $id ) ) {
			return new \WP_Error( 'save_failed', 'WordPress could not save the image. Check uploads permissions, available space and image support.' );
		}
		if ( $original ) {
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( get_post_meta( $original->ID, '_wp_attachment_image_alt', true ) ) );
			update_post_meta( $id, '_osbg_original_id', $original->ID );
			if ( ! empty( $row['original_checksum'] ) ) {
				update_post_meta( $id, '_osbg_original_checksum', $row['original_checksum'] );
			}
		}
		update_post_meta( $id, '_osbg_fingerprint', $row['fingerprint'] );
		update_post_meta( $id, '_osbg_generated', '1' );
		update_post_meta( $id, '_osbg_model', $row['model'] );
		update_post_meta( $id, '_osbg_background', $row['background'] );
		update_post_meta( $id, '_osbg_processed_at', gmdate( 'Y-m-d H:i:s' ) );
		if ( isset( $row['processing_options'] ) ) {
			update_post_meta( $id, '_osbg_config_hash', hash( 'sha256', $row['processing_options'] ) );
		}
		return $id;
	}
}
