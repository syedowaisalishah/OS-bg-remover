<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

final class Api_Client {
	const HEALTH_CACHE = 'osbg_connection_status';

	private array $settings;
	private array $target;

	private function __construct( array $settings, array $target ) {
		$this->settings = $settings;
		$this->target = $target;
	}

	public static function create( int $timeout = 0 ) {
		if ( ! extension_loaded( 'curl' ) ) {
			return new \WP_Error( 'missing_curl', 'Enable the PHP cURL extension for backend connections.' );
		}
		$settings = Settings::get();
		if ( $timeout > 0 ) {
			$settings['processing_timeout'] = min( 300, $timeout );
		}
		$target = Security::origin( $settings['url'] );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		if ( ! $target['local'] ) {
			$addresses = gethostbynamel( $target['host'] );
			if ( ! $addresses || array_filter( $addresses, static fn( $ip ) => ! Security::public_ip( $ip ) ) ) {
				return new \WP_Error( 'unsafe_host', 'The backend hostname must resolve to public IPv4 addresses.' );
			}
			$target['address'] = $addresses[0];
		}
		return new self( $settings, $target );
	}

	private function request( string $endpoint, ?array $fields = null, $output = null, bool $authenticate = false ) {
		$key = Settings::key();
		$authenticate = $authenticate || null !== $fields;
		if ( $authenticate && ! Security::valid_key( $key ) ) {
			return new \WP_Error( 'missing_key', 'Configure the backend API key first.' );
		}
		$timeout = (int) $this->settings[ null !== $output ? 'processing_timeout' : 'connect_timeout' ];
		$is_image = is_resource( $output );
		$limit = $is_image ? Security::MAX_OUTPUT : 65536;
		$received = 0;
		$body = '';
		$headers = array();
		$too_large = false;
		$ch = curl_init( $this->target['url'] . $endpoint );
		$options = array(
			CURLOPT_FOLLOWLOCATION => false, CURLOPT_MAXREDIRS => 0,
			CURLOPT_PROTOCOLS => $this->target['local'] ? CURLPROTO_HTTP : CURLPROTO_HTTPS,
			CURLOPT_PROXY => '', CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
			CURLOPT_CONNECTTIMEOUT => min( $timeout, (int) $this->settings['connect_timeout'] ),
			CURLOPT_TIMEOUT => $timeout, CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
			CURLOPT_HEADERFUNCTION => static function ( $handle, $line ) use ( &$headers ) {
				if ( str_starts_with( $line, 'HTTP/' ) ) {
					$headers = array();
				} elseif ( str_contains( $line, ':' ) ) {
					[$name, $value] = explode( ':', $line, 2 );
					$name = strtolower( $name );
					if ( in_array( $name, array( 'content-type', 'x-processing-duration-ms', 'retry-after' ), true ) ) {
						$headers[ $name ] = trim( $value );
					}
				}
				return strlen( $line );
			},
			CURLOPT_WRITEFUNCTION => static function ( $handle, $chunk ) use ( &$body, &$received, &$too_large, $limit, $is_image, $output ) {
				$length = strlen( $chunk );
				$received += $length;
				if ( $received > $limit ) {
					$too_large = true;
					return 0;
				}
				if ( $is_image ) {
					return fwrite( $output, $chunk );
				}
				$body .= $chunk;
				return $length;
			},
		);
		if ( ! $this->target['local'] ) {
			$options[ CURLOPT_RESOLVE ] = array( $this->target['host'] . ':443:' . $this->target['address'] );
		}
		if ( null !== $fields ) {
			$options[ CURLOPT_POST ] = true;
			$options[ CURLOPT_POSTFIELDS ] = $fields;
		}
		if ( $authenticate ) {
			$options[ CURLOPT_HTTPHEADER ] = array( 'X-API-Key: ' . $key, 'Expect:' );
		}
		curl_setopt_array( $ch, $options );
		$ok = curl_exec( $ch );
		$status = (int) curl_getinfo( $ch, CURLINFO_RESPONSE_CODE );
		$errno = curl_errno( $ch );
		curl_close( $ch );
		if ( false === $ok ) {
			if ( $too_large ) {
				return new \WP_Error( 'invalid_response', 'The backend response exceeds the safe size limit.' );
			}
			if ( CURLE_OPERATION_TIMEDOUT === $errno ) {
				return new \WP_Error( 'backend_timeout', 'The backend timed out. Check its availability and timeout settings.' );
			}
			return new \WP_Error( 'backend_unreachable', 'WordPress could not reach the backend. Check its URL and TLS certificate.' );
		}
		return array( 'status' => $status, 'headers' => $headers, 'body' => $body );
	}

	public function connection(): array {
		$start = microtime( true );
		$health = $this->request( '/api/v1/health' );
		if ( is_wp_error( $health ) ) {
			return array( 'connected' => false, 'message' => $health->get_error_message() );
		}
		$data = json_decode( $health['body'], true );
		$ready = 200 === $health['status'] && 'healthy' === ( $data['status'] ?? '' );
		$available = 200 === $health['status'] && $ready || 503 === $health['status'] && in_array( $data['status'] ?? '', array( 'unhealthy', 'busy' ), true );
		$result = array(
			'connected' => $available, 'model' => is_string( $data['model'] ?? null ) ? $data['model'] : '',
			'ready' => $ready, 'elapsed' => (int) round( ( microtime( true ) - $start ) * 1000 ),
			'message' => $ready ? 'Backend ready.' : ( $available ? 'Backend reached, but the model is unavailable or busy.' : 'The backend returned an unexpected health response.' ),
			'auth' => 'Authentication unverified.',
		);
		if ( ! $available ) {
			return $result;
		}
		$info = $this->request( '/' );
		$root = is_wp_error( $info ) || 200 !== $info['status'] ? array() : json_decode( $info['body'], true );
		$result['version'] = is_string( $root['version'] ?? null ) ? $root['version'] : '';
		$models = $this->request( '/api/v1/models' );
		$catalog = is_wp_error( $models ) || 200 !== $models['status'] ? array() : json_decode( $models['body'], true );
		$listed = is_array( $catalog['models'] ?? null ) ? $catalog['models'] : array();
		$result['models'] = array_values( array_intersect( array_keys( Settings::models() ), array_column( $listed, 'name' ) ) );
		$probe = $this->request( '/api/v1/auth', null, null, true );
		if ( ! is_wp_error( $probe ) && 404 === $probe['status'] ) {
			// Older backends verify the key before handling the missing image.
			$probe = $this->request( '/api/v1/remove-background', array( 'format' => 'PNG' ) );
		}
		if ( is_wp_error( $probe ) ) {
			$result['auth'] = $probe->get_error_message();
		} else {
			$error = json_decode( $probe['body'], true );
			if ( 204 === $probe['status'] || ( 400 === $probe['status'] && 'MISSING_IMAGE' === ( $error['error']['code'] ?? '' ) ) ) {
				$result['auth'] = 'API key verified.';
			} elseif ( 401 === $probe['status'] ) {
				$result['auth'] = 'The backend rejected the API key.';
			}
		}
		return $result;
	}

	public function remove( string $input, array $info, array $fields, string $destination ) {
		$output = fopen( $destination, 'wb' );
		if ( false === $output ) {
			return new \WP_Error( 'temporary_file', 'WordPress could not open a temporary file.' );
		}
		try {
			$fields['image'] = new \CURLFile( $input, $info['mime'], 'image.' . Security::EXTENSIONS[ $info['mime'] ] );
			$result = $this->request( '/api/v1/remove-background', $fields, $output );
		} finally {
			fclose( $output );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$errors = array(
			400 => array( 'invalid_image', 'The backend could not decode this image.' ),
			401 => array( 'invalid_key', 'The backend rejected the API key.' ),
			413 => array( 'too_large', 'The image exceeds the backend size or pixel limit.' ),
			415 => array( 'invalid_image', 'The backend rejected the image format. Use a single-frame JPEG, PNG or WebP.' ),
			422 => array( 'invalid_options', 'The backend rejected these processing options.' ),
			429 => array( 'backend_busy', 'The backend is busy. Try again shortly.' ),
			503 => array( 'model_unavailable', 'The requested model is unavailable. Check the backend logs.' ),
		);
		if ( 200 !== $result['status'] ) {
			[$code, $message] = $errors[ $result['status'] ] ?? array( 'backend_error', 'The backend returned an unexpected response.' );
			$retry = $result['headers']['retry-after'] ?? '';
			return new \WP_Error( $code, $message, ctype_digit( $retry ) ? (int) $retry : max( 0, ( strtotime( $retry ) ?: 0 ) - time() ) );
		}
		$expected = Security::FORMATS[ $fields['format'] ];
		$image = Security::image( $destination, Security::MAX_OUTPUT );
		if ( is_wp_error( $image ) || $expected !== $image['mime'] || $expected !== ( $result['headers']['content-type'] ?? '' ) ) {
			return new \WP_Error( 'invalid_response', 'The backend did not return a valid image in the requested format.' );
		}
		$duration = $result['headers']['x-processing-duration-ms'] ?? '';
		$image['duration'] = is_numeric( $duration ) ? (int) min( 2147483647, max( 0, (float) $duration ) ) : 0;
		return $image;
	}
}
