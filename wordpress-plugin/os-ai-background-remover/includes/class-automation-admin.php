<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;

final class Automation_Admin {
	public static function register(): void {
		add_action( 'admin_post_osbg_automation', array( self::class, 'handle' ) );
		add_action( 'admin_post_osbg_automation_product', array( self::class, 'handle_product' ) );
		add_action( 'admin_post_osbg_automation_product_command', array( self::class, 'product_command' ) );
		add_action( 'add_meta_boxes_product', array( self::class, 'editor' ) );
		add_action( 'woocommerce_process_product_meta', array( self::class, 'save_product' ), 20 );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
		add_action( 'admin_footer', array( self::class, 'product_actions_form' ) );
	}

	public static function allowed(): bool {
		return current_user_can( 'manage_options' ) && current_user_can( 'manage_woocommerce' ) && current_user_can( 'upload_files' );
	}

	public static function notice(): void {
		$policy = Automation_Rules::settings();
		$notice = get_option( Automation_Queue::NOTICE );
		if ( self::allowed() && 'disabled' !== $policy['state'] && $policy['notifications'] && is_array( $notice ) ) {
			printf( '<div class="notice %s"><p>%s</p></div>',
				'recovered' === $notice['code'] ? 'notice-success' : 'notice-warning',
				esc_html( 'OS Background Remover · ' . $notice['message'] ) );
		}
	}

	private static function ids( string $input ): array {
		return array_values( array_unique( array_filter( array_map( 'absint', preg_split( '/[\s,]+/', trim( $input ) ) ?: array() ) ) ) );
	}

	private static function color( string $value ): bool {
		return 1 === preg_match( '/^#[0-9a-f]{6}$/iD', $value );
	}

	private static function settings( array $request, array $old ) {
		$model = Security::value( $request, 'model' );
		$color = Security::value( $request, 'background' );
		if ( ! isset( Settings::models()[ $model ] ) || ! self::color( $color ) ) {
			return new \WP_Error( 'invalid', 'Choose a supported model and six-digit background color.' );
		}
		$rules = array();
		$lines = preg_split( '/\R/', Security::value( $request, 'category_rules' ) ) ?: array();
		foreach ( $lines as $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			$parts = array_map( 'trim', explode( ',', $line ) );
			if ( 3 !== count( $parts ) || ! ctype_digit( $parts[0] ) || ! term_exists( (int) $parts[0], 'product_cat' )
				|| ! isset( Settings::models()[ $parts[1] ] ) || ! self::color( $parts[2] ) ) {
				return new \WP_Error( 'invalid', 'Category overrides require a valid category ID, model and hex background on each line.' );
			}
			$rules[ (int) $parts[0] ] = array( 'model' => $parts[1], 'background' => strtolower( $parts[2] ) );
		}
		$status = array_values( array_intersect( array( 'publish', 'draft', 'private' ), array_filter( (array) ( $request['statuses'] ?? array() ), 'is_string' ) ) );
		if ( ! $status ) {
			return new \WP_Error( 'invalid', 'Select at least one product status.' );
		}
		$format = Security::value( $request, 'format' );
		$quality = Security::integer( Security::value( $request, 'quality', '95' ), 1, 100 );
		if ( ! isset( Security::FORMATS[ $format ] ) || null === $quality ) {
			return new \WP_Error( 'invalid', 'Choose a JPEG, PNG or WebP output and a quality from 1 to 100.' );
		}
		$data = array(
			'owner' => get_current_user_id(), 'model' => $model, 'background' => strtolower( $color ), 'format' => $format, 'quality' => $quality,
			'statuses' => $status, 'include' => self::ids( Security::value( $request, 'include' ) ),
			'exclude' => self::ids( Security::value( $request, 'exclude' ) ), 'products' => self::ids( Security::value( $request, 'products' ) ),
			'category_rules' => $rules, 'debounce' => max( 5, min( 300, absint( Security::value( $request, 'debounce', '30' ) ) ) ),
			'interval' => max( 1, min( 168, absint( Security::value( $request, 'interval', '6' ) ) ) ),
			'retries' => min( 3, absint( Security::value( $request, 'retries', '3' ) ) ),
			'reserve' => min( 102400, absint( Security::value( $request, 'reserve', '256' ) ) ),
		);
		foreach ( array( 'new', 'update', 'csv', 'rest', 'sources', 'children', 'notifications', 'email' ) as $key ) {
			$data[ $key ] = '1' === Security::value( $request, $key );
		}
		return array_replace( $old, $data );
	}

	public static function handle(): void {
		if ( ! self::allowed() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( 'Forbidden', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'osbg_automation' );
		$input = wp_unslash( $_POST );
		$action = Security::value( $input, 'operation' );
		$result = Database::lock( 'automation-policy', static function () use ( $action, $input ) {
			global $wpdb;
			$policy = Automation_Rules::settings();
			$previous_interval = $policy['interval'];
			switch ( $action ) {
				case 'save':
					$policy = self::settings( $input, $policy );
					if ( is_wp_error( $policy ) ) {
						return $policy;
					}
					break;
				case 'dismiss_wizard':
					update_option( 'osbg_wizard_dismissed', '1', false );
					return true;
				case 'enable':
					if ( ! WooCommerce::available() || ! did_action( 'action_scheduler_init' ) || ! Security::valid_key( Settings::key() ) ) {
						return new \WP_Error( 'setup', 'Configure the backend API key and activate WooCommerce and Action Scheduler first.' );
					}
					$policy['owner'] = get_current_user_id();
					$policy['state'] = 'enabled';
					break;
				case 'resume':
					if ( 'paused' !== $policy['state'] ) {
						return new \WP_Error( 'state', 'Only paused automation can be resumed.' );
					}
					$policy['state'] = 'enabled';
					break;
				case 'pause':
					if ( 'enabled' !== $policy['state'] ) {
						return new \WP_Error( 'state', 'Only enabled automation can be paused.' );
					}
					$policy['state'] = 'paused';
					break;
				case 'disable':
					$policy['state'] = 'disabled';
					++$policy['epoch'];
					break;
				case 'reconcile':
					if ( 'enabled' !== $policy['state'] ) {
						return new \WP_Error( 'state', 'Enable or resume automation to run reconciliation.' );
					}
					return true;
				case 'retry':
					$job = absint( Security::value( $input, 'job' ) );
					$wpdb->query( $wpdb->prepare(
						"UPDATE IGNORE %i SET active_key=CONCAT(product_id,':',original_id),status='pending',user_id=%d,attempts=0,available_at=%s,completed_at=NULL,lease_until=NULL,error='',error_code=''
						WHERE event_source<>'' AND status IN ('failed','conflict') AND (%d=0 OR id=%d)",
						Gallery_Jobs::table(), $policy['owner'], Gallery_Jobs::now(), $job, $job
					) );
					return true;
				case 'cancel':
					$job = absint( Security::value( $input, 'job' ) );
					$wpdb->query( $wpdb->prepare(
						"UPDATE %i SET status='cancelled',active_key=NULL,auto_key=NULL,completed_at=%s WHERE event_source<>'' AND status='pending' AND (%d=0 OR id=%d)",
						Gallery_Jobs::table(), Gallery_Jobs::now(), $job, $job
					) );
					return true;
				default:
					return new \WP_Error( 'invalid', 'Unknown automation action.' );
			}
			update_option( Automation_Rules::OPTION, $policy, false );
			if ( 'disabled' === $policy['state'] || $previous_interval !== $policy['interval'] ) {
				Automation_Queue::unschedule();
			}
			Automation_Queue::schedule();
			return true;
		} );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), 'Automation', array( 'response' => 422, 'back_link' => true ) );
		}
		if ( 'reconcile' === $action ) {
			Automation_Queue::start_scan();
		} elseif ( 'dismiss_wizard' !== $action ) {
			Automation_Queue::kick();
		}
		wp_safe_redirect( Admin::url( 'osbg-automation', array( 'updated' => 1 ) ) );
		exit;
	}

	public static function editor(): void {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			add_meta_box( 'osbg-automation', 'Gallery Automation', array( self::class, 'editor_box' ), 'product', 'side' );
		}
	}

	public static function editor_box( \WP_Post $post ): void {
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}
		$settings = Automation_Rules::product_settings( $post->ID );
		$product = wc_get_product( $post->ID );
		if ( ! $product ) {
			return;
		}
		wp_nonce_field( 'osbg_automation_product_' . $post->ID, 'osbg_automation_product_nonce' );
		?>
		<p><label for="osbg-product-mode">Automatic processing</label><br>
		<select name="osbg_product_mode" id="osbg-product-mode">
			<?php foreach ( array( 'global' => 'Use Global Settings', 'enable' => 'Enable for This Product', 'disable' => 'Disable for This Product' ) as $value => $label ) : ?>
			<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['mode'], $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select></p>
		<p>Global disable, excluded product IDs, category exclusions and featured-image protection always apply. Save the product to store these choices. Automatic processing is queued and is not instant.</p>
		<fieldset><legend>Exclude gallery images</legend>
		<?php foreach ( Gallery_Eligibility::gallery( $product ) as $id ) : ?>
			<?php $original = (int) get_post_meta( $id, '_osbg_original_id', true ) ?: $id; ?>
			<label><input type="checkbox" name="osbg_product_exclude[]" value="<?php echo esc_attr( $original ); ?>" <?php checked( in_array( $original, $settings['exclude'], true ) ); ?>>
			<?php echo esc_html( get_the_title( $id ) . ' #' . $id ); ?></label><br>
			<?php if ( Automation_Rules::suppressed( $post->ID, $original ) ) : ?>
				<label><input type="checkbox" name="osbg_product_unsuppress[]" value="<?php echo esc_attr( $original ); ?>"> Enable Automatic Processing Again for this image</label><br>
			<?php endif; ?>
		<?php endforeach; ?>
		</fieldset>
		<?php if ( current_user_can( 'upload_files' ) ) : ?>
		<p>
			<button type="submit" class="button" form="osbg-automation-commands" name="operation" value="inspect">Process Gallery Now</button>
			<button type="submit" class="button" form="osbg-automation-commands" name="operation" value="restore">Restore Original Gallery</button>
		</p>
		<?php endif; ?>
		<p><a href="<?php echo esc_url( Admin::url( 'osbg-automation', array( 'product_search' => $post->ID ) ) . '#osbg-automation-history' ); ?>">View Automation History</a></p>
		<p><a href="<?php echo esc_url( Admin::url( 'osbg-woocommerce', array( 'osbg_product' => $post->ID ) ) ); ?>">Open the manual gallery screen</a></p>
		<?php
	}

	public static function save_product( int $id ): void {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'edit_post', $id )
			|| ! wp_verify_nonce( Security::value( $_POST, 'osbg_automation_product_nonce' ), 'osbg_automation_product_' . $id ) ) {
			return;
		}
		$product = wc_get_product( $id );
		if ( ! $product ) {
			return;
		}
		$allowed = array();
		foreach ( Gallery_Eligibility::gallery( $product ) as $reference ) {
			$allowed[] = (int) get_post_meta( $reference, '_osbg_original_id', true ) ?: $reference;
		}
		$mode = Security::value( $_POST, 'osbg_product_mode' );
		$changes = static fn( $field ) => array_values( array_intersect( self::ids( implode( ',', array_filter( (array) ( $_POST[ $field ] ?? array() ), 'is_scalar' ) ) ), $allowed ) );
		$previous = Automation_Rules::product_settings( $id );
		update_post_meta( $id, Automation_Rules::PRODUCT, array(
			'mode' => in_array( $mode, array( 'global', 'enable', 'disable' ), true ) ? $mode : 'global',
			'exclude' => array_values( array_unique( array_merge( array_diff( $previous['exclude'], $allowed ), $changes( 'osbg_product_exclude' ) ) ) ),
		) );
		foreach ( $changes( 'osbg_product_unsuppress' ) as $original ) {
			Automation_Rules::unsuppress( $id, $original );
		}
		if ( 'disabled' !== Automation_Rules::settings()['state'] && Automation_Rules::settings()['update'] ) {
			Automation_Events::record( $id, 'update', (int) Automation_Rules::settings()['debounce'] );
		}
	}

	public static function product_actions_form(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$id = $screen && 'product' === $screen->id ? absint( Security::value( $_GET, 'post' ) ) : 0;
		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}
		echo '<form id="osbg-automation-commands" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="osbg_automation_product_command"><input type="hidden" name="product" value="' . esc_attr( (string) $id ) . '">';
		wp_nonce_field( 'osbg_automation_product_command_' . $id );
		echo '</form>';
	}

	public static function product_command(): void {
		$id = absint( Security::value( $_POST, 'product' ) );
		if ( ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_post', $id ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( 'Forbidden', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'osbg_automation_product_command_' . $id );
		$operation = Security::value( $_POST, 'operation' );
		if ( 'inspect' === $operation ) {
			if ( 'disabled' === Automation_Rules::settings()['state'] ) {
				wp_die( 'Enable automation before queueing automatic processing. The WooCommerce gallery screen can still process this product manually.', '', array( 'response' => 409, 'back_link' => true ) );
			}
			Automation_Events::record( $id, 'manual', 0 );
			Automation_Queue::kick( 0 );
		} elseif ( 'restore' === $operation ) {
			$result = Gallery_Queue::restore( $id );
			if ( is_wp_error( $result ) ) {
				wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 409, 'back_link' => true ) );
			}
		} else {
			wp_die( 'Unknown product action.', '', array( 'response' => 422, 'back_link' => true ) );
		}
		wp_safe_redirect( get_edit_post_link( $id, 'raw' ) ?: Admin::url( 'osbg-automation' ) );
		exit;
	}

	public static function handle_product(): void {
		$id = absint( Security::value( $_POST, 'product' ) );
		$job_id = absint( Security::value( $_POST, 'job' ) );
		if ( ! self::allowed() || ! current_user_can( 'edit_post', $id ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( 'Forbidden', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'osbg_automation' );
		global $wpdb;
		$job = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM %i WHERE id=%d AND product_id=%d AND event_source<>'' AND status='completed'", Gallery_Jobs::table(), $job_id, $id
		), ARRAY_A );
		if ( ! $job || ! in_array( (int) $job['id'], array_map( 'intval', array_column( Gallery_Jobs::restorable( $id ), 'id' ) ), true ) ) {
			wp_die( 'This result is no longer restorable.', '', array( 'response' => 409, 'back_link' => true ) );
		}
		$result = Gallery_Replacer::replace( $job, true );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 409, 'back_link' => true ) );
		}
		Gallery_Jobs::transition( $job, 'restored', array( 'restored_at' => Gallery_Jobs::now() ) );
		Gallery_Jobs::index( $id );
		wp_safe_redirect( Admin::url( 'osbg-automation', array( 'updated' => 1 ) ) );
		exit;
	}

	public static function stats(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT status,COUNT(*) AS total,MAX(updated_at) AS latest FROM %i WHERE event_source<>'' GROUP BY status", Gallery_Jobs::table()
		), ARRAY_A ) ?: array();
		return array(
			'counts' => array_map( 'intval', array_column( $rows, 'total', 'status' ) ),
			'latest' => $rows ? max( array_column( $rows, 'latest' ) ) : '',
			'featured' => (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(DISTINCT m.post_id) FROM %i m JOIN %i p ON p.ID=m.post_id WHERE m.meta_key=%s AND p.post_status NOT IN ('trash','auto-draft')",
				$wpdb->postmeta, $wpdb->posts, '_osbg_auto_featured'
			) ),
			'events' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Automation_Events::table() ) ),
			'products' => (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(DISTINCT product_id) FROM %i WHERE event_source<>'' AND status='completed'", Gallery_Jobs::table()
			) ),
		);
	}

	private static function day( string $value ): string {
		$date = \DateTime::createFromFormat( '!Y-m-d', $value, new \DateTimeZone( 'UTC' ) );
		return $date && $date->format( 'Y-m-d' ) === $value ? $value : '';
	}

	public static function history( array $request ): array {
		global $wpdb;
		$status = sanitize_key( Security::value( $request, 'job_status' ) );
		$source = sanitize_key( Security::value( $request, 'event' ) );
		$category = absint( Security::value( $request, 'category' ) );
		$from = self::day( Security::value( $request, 'from' ) );
		$to = self::day( Security::value( $request, 'to' ) );
		if ( $from && $to && $from > $to ) {
			$swap = $from;
			$from = $to;
			$to = $swap;
		}
		$until = $to ? gmdate( 'Y-m-d H:i:s', strtotime( $to . ' UTC +1 day' ) ) : '';
		$search = '%' . $wpdb->esc_like( sanitize_text_field( wp_unslash( Security::value( $request, 'product_search' ) ) ) ) . '%';
		$page = min( 10000, max( 1, absint( Security::value( $request, 'job_page' ) ) ) );
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT j.* FROM %i j LEFT JOIN %i p ON p.ID=j.product_id WHERE j.event_source<>'' AND (%s='' OR j.status=%s)
			AND (%s='' OR j.event_source=%s) AND (COALESCE(p.post_title,'') LIKE %s OR CAST(j.product_id AS CHAR) LIKE %s)
			AND (%d=0 OR EXISTS (SELECT 1 FROM %i tr INNER JOIN %i tt ON tt.term_taxonomy_id=tr.term_taxonomy_id
			WHERE tr.object_id=j.product_id AND tt.taxonomy='product_cat' AND tt.term_id=%d))
			AND (%s='' OR j.updated_at>=%s) AND (%s='' OR j.updated_at<%s)
			ORDER BY j.id DESC LIMIT 21 OFFSET %d",
			Gallery_Jobs::table(), $wpdb->posts, $status, $status, $source, $source, $search, $search,
			$category, $wpdb->term_relationships, $wpdb->term_taxonomy, $category, $from, $from, $until, $until, ( $page - 1 ) * 20
		), ARRAY_A ) ?: array();
	}
}
