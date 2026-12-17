<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

final class Image_Processor {
	public static function options( array $data ) {
		$settings = Settings::get();
		$model = Security::value( $data, 'model', $settings['model'] );
		$format = Security::value( $data, 'format', $settings['format'] );
		$background = Security::value( $data, 'background', $settings['background'] );
		if ( ! isset( Settings::models()[ $model ], Security::FORMATS[ $format ] )
			|| ! preg_match( '/^(#[0-9a-fA-F]{6}|transparent)$/D', $background )
			|| ( 'transparent' === $background && 'JPEG' === $format ) ) {
			return new \WP_Error( 'invalid_options', 'Choose a supported model, background and output format. Transparency requires PNG or WebP.' );
		}
		$options = array( 'model' => $model, 'format' => $format, 'background' => strtolower( $background ) );
		$numbers = array(
			'quality' => array( 1, 100, (string) $settings['quality'] ), 'padding' => array( 0, 8191, '0' ),
			'width' => array( 1, 16383, '' ), 'height' => array( 1, 16383, '' ),
		);
		foreach ( $numbers as $field => [$min, $max, $default] ) {
			$value = Security::value( $data, $field, $default );
			if ( '' === $value && in_array( $field, array( 'width', 'height' ), true ) ) {
				continue;
			}
			$integer = Security::integer( $value, $min, $max );
			if ( null === $integer ) {
				return new \WP_Error( 'invalid_options', 'Check the image dimensions, quality and padding.' );
			}
			$options[ $field ] = $integer;
		}
		foreach ( array( 'maintain_aspect_ratio' => 'true', 'center_subject' => 'false' ) as $field => $default ) {
			$value = Security::value( $data, $field, $default );
			if ( ! in_array( $value, array( 'true', 'false' ), true ) ) {
				return new \WP_Error( 'invalid_options', 'Check the aspect ratio and subject centering options.' );
			}
			$options[ $field ] = $value;
		}
		if ( isset( $options['width'], $options['height'] ) && $options['width'] * $options['height'] > Security::MAX_PIXELS ) {
			return new \WP_Error( 'invalid_options', 'Output dimensions exceed the 25-megapixel limit.' );
		}
		return $options;
	}

	public static function process( array $data, array $file, string $gallery_checksum = '', int $timeout = 0 ) {
		$id = absint( Security::value( $data, 'attachment_id' ) );
		if ( $id && ! current_user_can( 'edit_post', $id ) ) {
			return new \WP_Error( 'forbidden', 'You cannot process this attachment.' );
		}
		$path = $id ? Media::path( $id ) : Media::upload( $file );
		if ( is_wp_error( $path ) ) {
			return $path;
		}
		$input = Security::image( $path, Security::upload_limit() );
		$options = self::options( $data );
		foreach ( array( $input, $options ) as $validation ) {
			if ( is_wp_error( $validation ) ) {
				return $validation;
			}
		}
		// Snapshot the upload before hashing and inference so the mapping describes the submitted bytes.
		$snapshot = Security::temporary_file();
		if ( is_wp_error( $snapshot ) ) {
			return $snapshot;
		}
		try {
			$source = fopen( $path, 'rb' );
			$copy = fopen( $snapshot, 'wb' );
			$length = $source && $copy ? stream_copy_to_stream( $source, $copy, Security::upload_limit() + 1 ) : false;
			if ( $source ) {
				fclose( $source );
			}
			if ( $copy ) {
				fclose( $copy );
			}
			clearstatcache( true, $snapshot );
			$snapshot_info = Security::image( $snapshot, Security::upload_limit() );
			if ( false === $length || $length !== $input['bytes'] || is_wp_error( $snapshot_info ) ) {
				return new \WP_Error( 'invalid_image', 'The source image changed or could not be copied. Try again.' );
			}
			$input = $snapshot_info;
			$checksum = hash_file( 'sha256', $snapshot );
			if ( false === $checksum ) {
				return new \WP_Error( 'invalid_image', 'The image could not be read.' );
			}
			if ( '' !== $gallery_checksum && ! hash_equals( $gallery_checksum, $checksum ) ) {
				return new \WP_Error( 'gallery_conflict', 'The source file changed after this job was queued.' );
			}
			$identity = $id . ':' . $checksum . ':' . wp_json_encode( $options ) . ':' . Settings::get()['url'];
			if ( defined( 'OSBG_MODEL_REVISION' ) ) {
				$identity .= ':' . (string) OSBG_MODEL_REVISION;
			}
			$row = array(
				'original_id' => $id,
				'source_name' => wp_html_excerpt( sanitize_file_name( $id ? wp_basename( $path ) : Security::value( $file, 'name', 'image' ) ), 240 ),
				'fingerprint' => hash( 'sha256', $identity ),
				'original_checksum' => $checksum,
				'processing_options' => wp_json_encode( $options ),
				'model' => $options['model'], 'background' => $options['background'], 'format' => $options['format'],
			);
			return Database::lock( $row['fingerprint'], static function () use ( $row, $id, $snapshot, $input, $options, $gallery_checksum, $timeout ) {
				$mapping = $id ? Database::mapping( $row['fingerprint'] ) : null;
				$existing = (int) ( $mapping['processed_id'] ?? 0 );
				if ( $existing ) {
					$path = Media::path( $existing );
					$info = is_wp_error( $path ) ? $path : Security::image( $path, Security::MAX_OUTPUT );
					if ( ! is_wp_error( $info ) && Security::FORMATS[ $options['format'] ] === $info['mime'] ) {
						if ( ! current_user_can( 'read_post', $existing ) ) {
							return new \WP_Error( 'forbidden', 'You cannot access the existing result for this attachment.' );
						}
						return $info + array( 'path' => $path, 'temporary' => false, 'saved' => $existing, 'reused' => true, 'name' => Media::filename( $row ), 'input' => $input );
					}
				}
				$result = self::infer( $snapshot, $input, $options, $row, $timeout );
				if ( '' === $gallery_checksum || is_wp_error( $result ) ) {
					return $result;
				}
				Reliability::checkpoint( 'after_file' );
				try {
					if ( $mapping && ! Database::forget_mapping( (int) $mapping['id'] ) ) {
						return new \WP_Error( 'save_failed', 'The old attachment mapping could not be released.' );
					}
					$attachment = Media::save( $result['path'], $row );
					if ( is_wp_error( $attachment ) ) {
						return $attachment;
					}
					Reliability::checkpoint( 'after_attachment' );
					if ( ! Database::link( $result['record'], $attachment, $row['fingerprint'] ) ) {
						wp_delete_attachment( $attachment, true );
						return new \WP_Error( 'save_failed', 'The processed attachment could not be mapped.' );
					}
					Reliability::checkpoint( 'after_mapping' );
					return array( 'saved' => $attachment, 'duration' => $result['duration'] );
				} finally {
					if ( is_file( $result['path'] ) ) {
						wp_delete_file( $result['path'] );
					}
				}
			} );
		} finally {
			wp_delete_file( $snapshot );
		}
	}

	private static function infer( string $source, array $input, array $options, array $row, int $timeout ) {
		$client = Api_Client::create( $timeout );
		$destination = Security::temporary_file();
		if ( is_wp_error( $destination ) ) {
			return $destination;
		}
		$keep = false;
		try {
			Reliability::checkpoint( 'before_ai' );
			Reliability::checkpoint( 'during_ai' );
			$result = is_wp_error( $client ) ? $client : $client->remove( $source, $input, $options, $destination );
			if ( ! is_wp_error( $result ) ) {
				Reliability::checkpoint( 'after_ai' );
			}
			if ( is_wp_error( $result ) ) {
				Database::record( $row + array( 'status' => 'failed', 'error_code' => $result->get_error_code() ) );
				return $result;
			}
			$hash = hash_file( 'sha256', $destination );
			$id = $hash ? Database::record( $row + array( 'status' => 'completed', 'result_hash' => $hash, 'duration_ms' => $result['duration'] ) ) : 0;
			if ( ! $id ) {
				return new \WP_Error( 'history_failed', 'The result could not be recorded. Check the plugin database setup.' );
			}
			$keep = true;
			return $result + array( 'path' => $destination, 'temporary' => true, 'record' => $id, 'name' => Media::filename( $row ), 'input' => $input );
		} finally {
			if ( ! $keep ) {
				wp_delete_file( $destination );
			}
		}
	}

	public static function save( int $record, array $file ) {
		$row = Database::owned( $record );
		if ( ! $row || 'completed' !== $row['status'] || ( $row['original_id'] && ! current_user_can( 'edit_post', (int) $row['original_id'] ) ) ) {
			return new \WP_Error( 'forbidden', 'You cannot save this result.' );
		}
		$path = Media::upload( $file );
		$image = is_wp_error( $path ) ? $path : Security::image( $path, min( wp_max_upload_size(), Security::MAX_OUTPUT ) );
		if ( is_wp_error( $image ) ) {
			return $image;
		}
		if ( $image['mime'] !== Security::FORMATS[ $row['format'] ] || ! hash_equals( $row['result_hash'], (string) hash_file( 'sha256', $path ) ) ) {
			return new \WP_Error( 'invalid_image', 'The uploaded result does not match the processed image.' );
		}
		return Database::lock( $row['fingerprint'], static function () use ( $row, $path, $record ) {
			$current = Database::owned( $record );
			$mapping_key = $row['original_id'] ? $row['fingerprint'] : null;
			$mapping = $mapping_key ? Database::mapping( $mapping_key ) : null;
			$existing = (int) ( $mapping['processed_id'] ?? $current['processed_id'] ?? 0 );
			if ( $existing && ! is_wp_error( Media::path( $existing ) ) ) {
				if ( ! current_user_can( 'read_post', $existing ) ) {
					return new \WP_Error( 'forbidden', 'You cannot access the existing result for this attachment.' );
				}
				return Database::link( $record, $existing ) ? $existing : new \WP_Error( 'save_failed', 'The existing result could not be linked.' );
			}
			if ( $mapping && ! Database::forget_mapping( (int) $mapping['id'] ) ) {
				return new \WP_Error( 'save_failed', 'The previous mapping could not be updated.' );
			}
			$attachment = Media::save( $path, $row );
			if ( ! is_wp_error( $attachment ) && ! Database::link( $record, $attachment, $mapping_key ) ) {
				wp_delete_attachment( $attachment, true );
				return new \WP_Error( 'save_failed', 'The attachment could not be linked to its processing record.' );
			}
			return $attachment;
		} );
	}
}
