<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

final class Settings {
	const OPTION = 'osbg_settings';
	const FAST_MODEL = 'u2netp';

	public static function models(): array {
		return array(
			'u2net-product' => 'Fast + Clean — Product Photos',
			self::FAST_MODEL => 'Fastest — U²-Net Lite',
			'u2net' => 'Standard — U²-Net',
			'birefnet-general-lite' => 'Balanced — BiRefNet General Lite',
			'birefnet-general' => 'High Quality — BiRefNet General',
		);
	}

	public static function defaults(): array {
		return array(
			'url' => 'http://127.0.0.1:5000', 'key' => '', 'connect_timeout' => 10,
			'processing_timeout' => 180, 'model' => self::FAST_MODEL, 'background' => '#FFFFFF',
			'format' => 'JPEG', 'quality' => 95, 'upload_mb' => 10, 'wc_background' => '#FFFFFF',
			'wc_model' => self::FAST_MODEL, 'wc_batch' => 1, 'wc_retries' => 3,
		);
	}

	public static function get(): array {
		$stored = get_option( self::OPTION, array() );
		return array_replace( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	public static function key(): string {
		return defined( 'OSBG_API_KEY' ) ? (string) OSBG_API_KEY : (string) self::get()['key'];
	}

	public static function register(): void {
		register_setting( 'osbg_settings', self::OPTION, array( 'sanitize_callback' => array( self::class, 'sanitize' ) ) );
	}

	public static function sanitize( $input ): array {
		$values = self::get();
		$input = is_array( $input ) ? $input : array();
		if ( isset( $input['url'] ) ) {
			$url = Security::origin( Security::value( $input, 'url' ) );
			if ( is_wp_error( $url ) ) {
				add_settings_error( self::OPTION, 'osbg_url', $url->get_error_message() );
			} else {
				$values['url'] = $url['url'];
			}
		}
		if ( ! defined( 'OSBG_API_KEY' ) ) {
			$key = Security::value( $input, 'key' );
			if ( '1' === Security::value( $input, 'clear_key' ) ) {
				$values['key'] = '';
			} elseif ( '' !== $key ) {
				if ( Security::valid_key( $key ) ) {
					$values['key'] = $key;
				} else {
					add_settings_error( self::OPTION, 'osbg_key', 'Enter an API key using printable ASCII without spaces.' );
				}
			}
		}
		$choices = array(
			'model' => array_keys( self::models() ), 'wc_model' => array_keys( self::models() ),
			'format' => array_keys( Security::FORMATS ),
		);
		foreach ( $choices as $field => $allowed ) {
			$value = Security::value( $input, $field );
			if ( in_array( $value, $allowed, true ) ) {
				$values[ $field ] = $value;
			}
		}
		foreach ( array( 'background', 'wc_background' ) as $field ) {
			$value = Security::value( $input, $field );
			if ( preg_match( '/^#[0-9a-fA-F]{6}$/D', $value ) ) {
				$values[ $field ] = strtoupper( $value );
			}
		}
		$ranges = array(
			'connect_timeout' => array( 1, 30 ), 'processing_timeout' => array( 10, 300 ),
			'quality' => array( 1, 100 ), 'upload_mb' => array( 1, 10 ),
			'wc_batch' => array( 1, 20 ), 'wc_retries' => array( 0, 3 ),
		);
		foreach ( $ranges as $field => $range ) {
			$value = Security::integer( Security::value( $input, $field ), ...$range );
			if ( null !== $value ) {
				$values[ $field ] = $value;
			}
		}
		delete_transient( Api_Client::HEALTH_CACHE );
		return $values;
	}
}
