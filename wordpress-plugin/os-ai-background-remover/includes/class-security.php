<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

final class Security {
	const FORMATS = array( 'JPEG' => 'image/jpeg', 'PNG' => 'image/png', 'WEBP' => 'image/webp' );
	const EXTENSIONS = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp' );
	const MAX_PIXELS = 25000000;
	const MAX_OUTPUT = 16 * 1024 * 1024;

	public static function value( array $data, string $key, string $default = '' ): string {
		return isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ? (string) $data[ $key ] : $default;
	}

	public static function integer( string $value, int $minimum, int $maximum ): ?int {
		return preg_match( '/^[0-9]{1,9}$/D', $value ) && (int) $value >= $minimum && (int) $value <= $maximum ? (int) $value : null;
	}

	public static function valid_key( string $key ): bool {
		return 'replace_with_secure_key' !== $key && 1 === preg_match( '/^[\x21-\x7E]{1,512}$/D', $key );
	}

	public static function origin( string $url ) {
		$url = trim( $url );
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || preg_match( '/[\x00-\x20\x7f\\\\]/', $url )
			|| array_intersect( array( 'user', 'pass', 'query', 'fragment' ), array_keys( $parts ) )
			|| ! in_array( $parts['path'] ?? '', array( '', '/' ), true ) ) {
			return new \WP_Error( 'invalid_url', 'Enter a backend origin without credentials, path, query or fragment.' );
		}
		$scheme = strtolower( $parts['scheme'] ?? '' );
		$host = strtolower( $parts['host'] ?? '' );
		$port = $parts['port'] ?? ( 'https' === $scheme ? 443 : 80 );
		$local = 'http' === $scheme && '127.0.0.1' === $host && 5000 === $port
			&& defined( 'OSBG_ALLOW_LOCAL_HTTP' ) && true === OSBG_ALLOW_LOCAL_HTTP;
		$dns_host = preg_match( '/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/D', $host );
		if ( ! $local && ( 'https' !== $scheme || 443 !== $port || ! $dns_host ) ) {
			return new \WP_Error( 'invalid_url', 'Use a public HTTPS hostname on port 443. Local development requires explicitly enabling http://127.0.0.1:5000.' );
		}
		return array(
			'url' => $local ? 'http://127.0.0.1:5000' : 'https://' . $host,
			'host' => $host, 'port' => $port, 'local' => $local,
		);
	}

	public static function public_ip( string $ip ): bool {
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return false;
		}
		$octets = array_map( 'intval', explode( '.', $ip ) );
		[$a, $b, $c] = $octets;
		return $a > 0 && $a < 224
			&& ! ( 100 === $a && $b >= 64 && $b <= 127 )
			&& ! ( 192 === $a && ( ( 0 === $b && in_array( $c, array( 0, 2 ), true ) ) || ( 88 === $b && 99 === $c ) ) )
			&& ! ( 198 === $a && ( in_array( $b, array( 18, 19 ), true ) || ( 51 === $b && 100 === $c ) ) )
			&& ! ( 203 === $a && 0 === $b && 113 === $c );
	}

	public static function image( string $path, int $limit ) {
		$size = is_file( $path ) ? filesize( $path ) : false;
		if ( false === $size || 0 === $size ) {
			return new \WP_Error( 'invalid_image', 'The image file is missing or empty.' );
		}
		if ( $size > $limit ) {
			return new \WP_Error( 'too_large', 'The image exceeds the permitted file size.' );
		}
		$info = @getimagesize( $path );
		$mime = wp_get_image_mime( $path );
		if ( ! $info || ! isset( self::EXTENSIONS[ $mime ] ) || $info['mime'] !== $mime
			|| $info[0] < 1 || $info[1] < 1 ) {
			return new \WP_Error( 'invalid_image', 'Use a valid JPEG, PNG or WebP image within the 25-megapixel limit.' );
		}
		if ( $info[0] * $info[1] > self::MAX_PIXELS ) {
			return new \WP_Error( 'too_large', 'The image exceeds the 25-megapixel limit.' );
		}
		return array( 'mime' => $mime, 'bytes' => $size, 'width' => $info[0], 'height' => $info[1] );
	}

	public static function upload_limit(): int {
		return min( wp_max_upload_size(), (int) Settings::get()['upload_mb'] * 1024 * 1024 );
	}

	public static function temporary_file() {
		$path = @tempnam( sys_get_temp_dir(), 'osbg-' );
		if ( false === $path ) {
			return new \WP_Error( 'temporary_file', 'WordPress could not create a temporary file.' );
		}
		register_shutdown_function( static function () use ( $path ) {
			if ( is_file( $path ) ) {
				wp_delete_file( $path );
			}
		} );
		return $path;
	}
}
