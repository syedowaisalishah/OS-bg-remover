<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

final class Admin {
	const ROOT = 'osbg';
	const PAGES = array(
		'osbg' => array( 'Home', 'upload_files' ),
		'osbg-single' => array( 'One photo', 'upload_files' ),
		'osbg-woocommerce' => array( 'One product', 'manage_woocommerce' ),
		'osbg-bulk' => array( 'Whiten the store', 'manage_options' ),
		'osbg-automation' => array( 'Automation', 'manage_options' ),
		'osbg-queue' => array( 'Photo queue', 'manage_options' ),
		'osbg-history' => array( 'History', 'upload_files' ),
		'osbg-media' => array( 'Media Library', 'upload_files' ),
		'osbg-backups' => array( 'Backups', 'manage_options' ),
		'osbg-health' => array( 'System health', 'manage_options' ),
		'osbg-settings' => array( 'Settings', 'manage_options' ),
	);

	const NAV = array(
		'Start here' => array( 'osbg-bulk', 'osbg-woocommerce', 'osbg-single' ),
		'More' => array( 'osbg', 'osbg-settings', 'osbg-queue', 'osbg-history', 'osbg-automation', 'osbg-media', 'osbg-backups', 'osbg-health' ),
	);

	private static array $hooks = array();

	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
	}

	public static function menu(): void {
		$root = add_menu_page( 'OS Background Remover', 'OS Background Remover', 'upload_files', self::ROOT, array( self::class, 'render' ), 'dashicons-format-image' );
		self::$hooks[ $root ] = self::ROOT;
		foreach ( self::PAGES as $slug => [$label, $capability] ) {
			$hook = add_submenu_page( self::ROOT, $label, $label, $capability, $slug, array( self::class, 'render' ) );
			if ( $hook ) {
				self::$hooks[ $hook ] = $slug;
			}
		}
	}

	public static function plain_status( string $status ): string {
		return match ( $status ) {
			'preview', 'pending' => 'Waiting',
			'processing', 'queued', 'scanning' => 'Working',
			'ready' => 'Ready',
			'completed' => 'White background saved',
			'completed_errors' => 'Finished, a few need a look',
			'failed', 'conflict', 'dead' => 'Needs a look',
			'cancelled' => 'Stopped',
			'skipped', 'excluded' => 'Left as it is',
			'paused' => 'Paused',
			'restored' => 'Original put back',
			'restore_conflict' => 'Could not put the original back',
			'draft' => 'Not started',
			default => ucfirst( str_replace( '_', ' ', $status ) ),
		};
	}

	public static function url( string $page, array $args = array() ): string {
		return add_query_arg( array( 'page' => $page ) + $args, admin_url( 'admin.php' ) );
	}

	public static function assets( string $hook ): void {
		$page = self::$hooks[ $hook ] ?? '';
		if ( ! $page ) {
			return;
		}
		wp_enqueue_style( 'osbg-admin', plugins_url( 'assets/css/admin.css', FILE ), array(), (string) filemtime( DIR . '/assets/css/admin.css' ) );
		if ( in_array( $page, array( 'osbg-single', 'osbg-media' ), true ) ) {
			wp_enqueue_media();
			wp_enqueue_script( 'osbg-uploader', plugins_url( 'assets/js/uploader.js', FILE ), array(), (string) filemtime( DIR . '/assets/js/uploader.js' ), true );
			wp_localize_script( 'osbg-uploader', 'osbgUpload', array(
				'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'osbg_admin' ),
				'limit' => Security::upload_limit(), 'saveLimit' => min( wp_max_upload_size(), Security::MAX_OUTPUT ),
			) );
		}
		if ( 'osbg-queue' === $page && current_user_can( 'manage_options' ) ) {
			wp_enqueue_script( 'osbg-queue', plugins_url( 'assets/js/queue.js', FILE ), array(), VERSION, true );
			wp_localize_script( 'osbg-queue', 'osbgQueue', array( 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'osbg_queue' ) ) );
		}
		if ( in_array( $page, array( 'osbg', 'osbg-settings', 'osbg-automation' ), true ) && current_user_can( 'manage_options' ) ) {
			wp_enqueue_script( 'osbg-admin', plugins_url( 'assets/js/admin.js', FILE ), array(), VERSION, true );
			wp_localize_script( 'osbg-admin', 'osbgAdmin', array( 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'osbg_admin' ) ) );
		}
	}

	public static function render(): void {
		$page = sanitize_key( Security::value( $_GET, 'page', self::ROOT ) );
		if ( ! isset( self::PAGES[ $page ] ) || ! current_user_can( self::PAGES[ $page ][1] ) ) {
			wp_die( 'You cannot access this page.', '', array( 'response' => 403 ) );
		}
		$views = array(
			'osbg' => 'dashboard', 'osbg-single' => 'single-image', 'osbg-media' => 'single-image',
			'osbg-woocommerce' => 'woocommerce', 'osbg-bulk' => 'bulk-processing', 'osbg-history' => 'history',
			'osbg-settings' => 'settings', 'osbg-automation' => 'automation',
			'osbg-backups' => 'backups', 'osbg-queue' => 'queue', 'osbg-health' => 'health',
		);
		$settings = Settings::get();
		$connection = get_transient( Api_Client::HEALTH_CACHE );
		?>
		<div class="wrap osbg">
			<header class="osbg-header">
				<div>
					<div class="osbg-brand"><span class="dashicons dashicons-format-image" aria-hidden="true"></span> OS Background Remover</div>
					<h1><?php echo esc_html( self::PAGES[ $page ][0] ); ?></h1>
				</div>
				<p class="osbg-promise">Gallery photos get a white background. The product image stays exactly as it is.</p>
			</header>
			<nav class="osbg-nav" aria-label="Background remover">
				<?php foreach ( self::NAV as $group => $slugs ) : ?>
					<div class="osbg-nav-group">
						<span><?php echo esc_html( $group ); ?></span>
						<?php foreach ( $slugs as $slug ) : ?>
							<?php if ( current_user_can( self::PAGES[ $slug ][1] ) ) : ?>
								<a href="<?php echo esc_url( self::url( $slug ) ); ?>" <?php if ( $page === $slug ) { echo 'aria-current="page"'; } ?>><?php echo esc_html( self::PAGES[ $slug ][0] ); ?></a>
							<?php endif; ?>
						<?php endforeach; ?>
					</div>
				<?php endforeach; ?>
			</nav>
			<?php
			if ( ! extension_loaded( 'curl' ) ) {
				echo '<p class="osbg-notice">The PHP cURL extension is required to connect to the backend.</p>';
			}
			require DIR . '/admin/views/' . $views[ $page ] . '.php';
			?>
		</div>
		<?php
	}
}
