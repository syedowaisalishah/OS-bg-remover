<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

final class Backup_Manager {
	public static function directory() {
		$policy = Reliability::policy();
		if ( empty( $policy['physical'] ) ) {
			return new \WP_Error( 'backup_disabled', 'Physical backups are disabled.' );
		}
		$real = $policy['directory'] ? realpath( $policy['directory'] ) : false;
		$root = realpath( ABSPATH );
		if ( ! $real || ! is_dir( $real ) || ! is_writable( $real ) || ( $root && str_starts_with( $real, rtrim( $root, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR ) ) ) {
			return new \WP_Error( 'backup_directory', 'Choose a writable backup directory outside the WordPress web root. An .htaccess file is not accepted as protection.' );
		}
		return $root && $real === rtrim( $root, DIRECTORY_SEPARATOR ) ? new \WP_Error( 'backup_directory', 'The backup directory must be outside the WordPress web root.' ) : $real;
	}

	public static function store( int $original ): bool {
		global $wpdb;
		if ( empty( Reliability::policy()['physical'] ) ) {
			return false;
		}
		$dir = self::directory();
		$path = Media::path( $original );
		if ( is_wp_error( $dir ) || is_wp_error( $path ) ) {
			return false;
		}
		$info = Security::image( $path, Security::upload_limit() );
		$checksum = hash_file( 'sha256', $path );
		if ( is_wp_error( $info ) || ! $checksum ) {
			return false;
		}
		$existing = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE checksum=%s', Reliability::backups(), $checksum ), ARRAY_A );
		$extension = Security::EXTENSIONS[ $info['mime'] ];
		$destination = $dir . '/originals/' . substr( $checksum, 0, 2 ) . '/' . $checksum . '.' . $extension;
		if ( $existing && is_file( $destination ) && hash_equals( $checksum, (string) hash_file( 'sha256', $destination ) ) ) {
			return true;
		}
		wp_mkdir_p( dirname( $destination ) );
		if ( ! copy( $path, $destination ) || ! hash_equals( $checksum, (string) hash_file( 'sha256', $destination ) ) ) {
			wp_delete_file( $destination );
			Reliability::audit( 'backup_failed', 'error', 'A physical backup could not be verified.', 0, 0, 0 );
			return false;
		}
		chmod( $destination, 0640 );
		if ( $existing ) {
			$wpdb->update( Reliability::backups(), array( 'verified_at' => Gallery_Jobs::now(), 'bytes' => (int) $info['bytes'] ), array( 'id' => $existing['id'] ) );
		} else {
			$wpdb->insert( Reliability::backups(), array(
				'original_id' => $original, 'checksum' => $checksum, 'extension' => $extension,
				'bytes' => (int) $info['bytes'], 'verified_at' => Gallery_Jobs::now(), 'created_at' => Gallery_Jobs::now(),
			) );
		}
		return true;
	}

	public static function file( string $checksum ) {
		global $wpdb;
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $checksum ) ) {
			return new \WP_Error( 'backup_missing', 'The backup checksum is invalid.' );
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE checksum=%s', Reliability::backups(), $checksum ), ARRAY_A );
		$dir = self::directory();
		if ( ! $row || is_wp_error( $dir ) ) {
			return new \WP_Error( 'backup_missing', 'No verified physical backup is available.' );
		}
		$path = $dir . '/originals/' . substr( $checksum, 0, 2 ) . '/' . $checksum . '.' . $row['extension'];
		$real = realpath( $path );
		if ( ! $real || ! str_starts_with( $real, $dir . DIRECTORY_SEPARATOR ) || ! hash_equals( $checksum, (string) hash_file( 'sha256', $real ) ) ) {
			return new \WP_Error( 'backup_corrupt', 'The physical backup failed its checksum check.' );
		}
		return $real;
	}

	public static function sample(): array {
		global $wpdb;
		if ( is_wp_error( self::directory() ) ) {
			return array( 'checked' => 0, 'failed' => 0 );
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT checksum FROM %i ORDER BY id DESC LIMIT 20', Reliability::backups() ), ARRAY_A ) ?: array();
		$failed = 0;
		foreach ( $rows as $row ) {
			if ( is_wp_error( self::file( $row['checksum'] ) ) ) {
				++$failed;
			} else {
				$wpdb->update( Reliability::backups(), array( 'verified_at' => Gallery_Jobs::now() ), array( 'checksum' => $row['checksum'] ) );
			}
		}
		if ( $failed ) {
			Reliability::audit( 'backup_integrity', 'error', $failed . ' sampled backup files failed checksum verification.' );
		}
		return array( 'checked' => count( $rows ), 'failed' => $failed );
	}

	public static function usage(): int {
		global $wpdb;
		if ( is_wp_error( self::directory() ) ) {
			return 0;
		}
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(bytes),0) FROM %i', Reliability::backups() ) );
	}

	public static function cleanup_temp(): int {
		$uploads = wp_get_upload_dir();
		$dir = $uploads['basedir'] . '/osbg-private-tmp';
		if ( ! is_dir( $dir ) ) {
			return 0;
		}
		$cutoff = time() - max( 1, (int) Reliability::policy()['temp_hours'] ) * HOUR_IN_SECONDS;
		$count = 0;
		foreach ( glob( $dir . '/osbg-*' ) ?: array() as $file ) {
			$real = realpath( $file );
			if ( $real && str_starts_with( $real, realpath( $dir ) . DIRECTORY_SEPARATOR ) && is_file( $real ) && filemtime( $real ) < $cutoff ) {
				wp_delete_file( $real );
				++$count;
			}
		}
		return $count;
	}

	public static function temp_copy( string $source ) {
		$uploads = wp_get_upload_dir();
		$dir = $uploads['basedir'] . '/osbg-private-tmp';
		wp_mkdir_p( $dir );
		if ( ! is_file( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
		}
		$path = $dir . '/osbg-' . wp_generate_password( 12, false );
		return copy( $source, $path ) ? $path : new \WP_Error( 'temporary_file', 'The recovery copy could not be created.' );
	}
}
