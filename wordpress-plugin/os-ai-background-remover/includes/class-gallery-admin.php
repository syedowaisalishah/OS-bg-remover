<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

final class Gallery_Admin {
	public static function register(): void {
		add_action( 'add_meta_boxes_product', array( self::class, 'editor' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'wp_ajax_osbg_gallery', array( self::class, 'ajax' ) );
	}

	public static function assets( string $hook ): void {
		$screen = get_current_screen();
		$product_editor = 'post.php' === $hook && $screen && 'product' === $screen->post_type;
		if ( ! $product_editor && 'osbg-woocommerce' !== Security::value( $_GET, 'page' ) ) {
			return;
		}
		wp_enqueue_style( 'osbg-admin', plugins_url( 'assets/css/admin.css', FILE ), array(), VERSION );
		wp_enqueue_script( 'osbg-gallery', plugins_url( 'assets/js/gallery.js', FILE ), array(), VERSION, true );
		wp_localize_script( 'osbg-gallery', 'osbgGallery', array(
			'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'osbg_gallery' ),
		) );
	}

	public static function editor(): void {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			add_meta_box( 'osbg-gallery', 'OS AI Background Remover', array( self::class, 'editor_panel' ), 'product', 'side' );
		}
	}

	public static function editor_panel( \WP_Post $post ): void {
		$product = Gallery_Eligibility::product( $post->ID );
		if ( is_wp_error( $product ) ) {
			return;
		}
		$gallery = Gallery_Eligibility::gallery( $product );
		$protected = Gallery_Eligibility::protected( $product );
		$eligible = count( array_filter( $gallery, static fn( $id ) => ! is_wp_error( Gallery_Eligibility::image( $id, $protected ) ) ) );
		$summary = Gallery_Jobs::summary( $post->ID );
		?>
		<div data-osbg-gallery="<?php echo esc_attr( $post->ID ); ?>" data-editor>
			<p>Featured image protected. Save any gallery changes before processing.</p>
			<p><?php echo esc_html( sprintf( '%d gallery images · %d eligible', count( $gallery ), $eligible ) ); ?></p>
			<?php self::summary( $summary ); ?>
			<p><button type="button" class="button" data-operation="queue" <?php disabled( 0, $eligible ); ?>>Process Product Gallery</button></p>
			<a href="<?php echo esc_url( Admin::url( 'osbg-woocommerce', array( 'osbg_product' => $post->ID ) ) ); ?>">View Gallery Results</a>
			<?php if ( $summary['counts']['failed'] + $summary['counts']['conflict'] ) : ?>
				<p><button type="button" class="button" data-operation="retry">Retry Failed Images</button></p>
			<?php endif; ?>
			<?php if ( $summary['counts']['completed'] ) : ?>
				<p><button type="button" class="button" data-operation="restore">Restore Original Gallery</button></p>
			<?php endif; ?>
			<p data-gallery-feedback role="status"></p>
		</div>
		<?php
	}

	public static function summary( array $summary ): void {
		$counts = $summary['counts'];
		?>
		<p data-gallery-summary data-active="<?php echo esc_attr( $counts['pending'] + $counts['processing'] ); ?>">
			<?php echo esc_html( sprintf( '%s · %d completed · %d pending · %d processing · %d failed · %d conflicts',
				$summary['status'], $counts['completed'], $counts['pending'], $counts['processing'], $counts['failed'], $counts['conflict'] ) ); ?>
		</p>
		<?php
	}

	public static function ajax(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! check_ajax_referer( 'osbg_gallery', 'nonce', false ) || ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => 'You cannot perform this gallery action. Reload the page and check permissions.' ), 403 );
		}
		$id = absint( Security::value( $_POST, 'product' ) );
		$access = Gallery_Eligibility::product( $id );
		if ( is_wp_error( $access ) ) {
			wp_send_json_error( array( 'message' => $access->get_error_message() ), 403 );
		}
		$operation = Security::value( $_POST, 'operation' );
		$image = absint( Security::value( $_POST, 'image' ) );
		$result = match ( $operation ) {
			'status' => null,
			'queue' => Gallery_Queue::enqueue( $id, $image ),
			'retry' => Gallery_Queue::enqueue( $id, $image, true ),
			'cancel' => Gallery_Queue::cancel( $id ),
			'restore' => Gallery_Queue::restore( $id, $image ),
			default => new \WP_Error( 'invalid_operation', 'Unknown gallery action.' ),
		};
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 422 );
		}
		$rows = array();
		foreach ( Gallery_Jobs::rows( $id ) as $job ) {
			$rows[ $job['original_id'] ] = array( 'status' => $job['status'], 'error' => $job['error'] );
		}
		wp_send_json_success( Gallery_Jobs::summary( $id ) + array( 'result' => $result, 'images' => $rows ) );
	}
}
