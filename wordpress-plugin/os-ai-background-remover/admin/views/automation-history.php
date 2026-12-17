<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;
$rows = Automation_Admin::history( $_GET );
$paged = max( 1, absint( Security::value( $_GET, 'job_page' ) ) );
$search = sanitize_text_field( wp_unslash( Security::value( $_GET, 'product_search' ) ) );
$state = sanitize_key( Security::value( $_GET, 'job_status' ) );
$event = sanitize_key( Security::value( $_GET, 'event' ) );
$category = absint( Security::value( $_GET, 'category' ) );
$from = sanitize_text_field( Security::value( $_GET, 'from' ) );
$to = sanitize_text_field( Security::value( $_GET, 'to' ) );
$query = array( 'product_search' => $search, 'job_status' => $state, 'event' => $event, 'category' => $category, 'from' => $from, 'to' => $to );
?>
<section class="osbg-card osbg-campaign-card" id="osbg-automation-history">
	<h2>Automation history</h2>
	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="osbg-actions">
		<input type="hidden" name="page" value="osbg-automation">
		<label>Product name or ID <input type="search" name="product_search" value="<?php echo esc_attr( $search ); ?>"></label>
		<label>Status <select name="job_status"><option value="">All statuses</option>
			<?php foreach ( array( 'pending', 'processing', 'completed', 'failed', 'conflict', 'cancelled', 'skipped', 'restored' ) as $value ) : ?>
			<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $state, $value ); ?>><?php echo esc_html( ucfirst( $value ) ); ?></option>
			<?php endforeach; ?>
		</select></label>
		<label>Event <select name="event"><option value="">All events</option>
			<?php foreach ( array( 'new' => 'New product', 'update' => 'Gallery edit', 'csv' => 'CSV import', 'rest' => 'REST API', 'reconcile' => 'Reconciliation', 'manual' => 'Manual trigger' ) as $value => $label ) : ?>
			<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $event, $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select></label>
		<label>Category ID <input type="number" name="category" min="1" value="<?php echo esc_attr( $category ?: '' ); ?>"></label>
		<label>From <input type="date" name="from" value="<?php echo esc_attr( $from ); ?>"></label>
		<label>To <input type="date" name="to" value="<?php echo esc_attr( $to ); ?>"></label>
		<button class="button">Filter history</button>
	</form>
	<?php if ( ! $rows ) : ?><p class="osbg-empty">No automatic jobs match these filters.</p><?php else : ?>
	<div class="osbg-table-scroll"><table class="widefat striped">
	<thead><tr><th>Product</th><th>Original</th><th>Processed</th><th>Event and settings</th><th>Status and errors</th><th>Time (UTC)</th><th>Actions</th></tr></thead>
	<tbody>
	<?php foreach ( array_slice( $rows, 0, 20 ) as $row ) : ?>
		<?php $product_id = (int) $row['product_id']; $options = json_decode( $row['options'], true ); ?>
		<?php if ( get_post( $product_id ) && ! current_user_can( 'edit_post', $product_id ) ) { continue; } ?>
		<tr><td><a href="<?php echo esc_url( Admin::url( 'osbg-woocommerce', array( 'osbg_product' => $product_id ) ) ); ?>"><?php echo esc_html( get_the_title( $product_id ) . ' #' . $product_id ); ?></a></td>
			<?php foreach ( array( 'original_id', 'processed_id' ) as $field ) : ?>
			<td><?php if ( $row[ $field ] && current_user_can( 'read_post', (int) $row[ $field ] ) ) :
				echo wp_kses_post( wp_get_attachment_image( (int) $row[ $field ], array( 48, 48 ) ) );
				echo esc_html( '#' . $row[ $field ] );
			endif; ?></td>
			<?php endforeach; ?>
			<td><?php echo esc_html( $row['event_source'] . ' · ' . ( $options['model'] ?? '' ) . ' · ' . ( $options['background'] ?? '' ) ); ?></td>
			<td><?php echo esc_html( ucfirst( $row['status'] ) . ( $row['error'] ? ' · ' . $row['error'] : '' ) ); ?></td>
			<td><?php echo esc_html( $row['updated_at'] . ( $row['duration_ms'] ? ' · ' . number_format_i18n( $row['duration_ms'] / 1000, 2 ) . ' s' : '' ) ); ?></td>
			<td>
			<?php if ( in_array( $row['status'], array( 'failed', 'conflict' ), true ) ) : ?>
				<?php $buttons( array( 'retry' => 'Retry' ), (int) $row['id'] ); ?>
			<?php elseif ( 'pending' === $row['status'] ) : ?>
				<?php $buttons( array( 'cancel' => 'Cancel' ), (int) $row['id'] ); ?>
			<?php elseif ( 'completed' === $row['status'] ) : ?>
				<form method="post" action="<?php echo esc_url( $admin_post ); ?>">
					<input type="hidden" name="action" value="osbg_automation_product">
					<input type="hidden" name="product" value="<?php echo esc_attr( $product_id ); ?>">
					<input type="hidden" name="job" value="<?php echo esc_attr( $row['id'] ); ?>">
					<?php wp_nonce_field( 'osbg_automation' ); ?>
					<button class="button">Restore Original</button>
				</form>
			<?php endif; ?>
			</td>
		</tr>
	<?php endforeach; ?>
	</tbody></table></div>
	<nav class="osbg-actions" aria-label="Automation history pages">
		<?php if ( $paged > 1 ) : ?><a href="<?php echo esc_url( Admin::url( 'osbg-automation', $query + array( 'job_page' => $paged - 1 ) ) . '#osbg-automation-history' ); ?>">Previous</a><?php endif; ?>
		<?php if ( count( $rows ) > 20 ) : ?><a href="<?php echo esc_url( Admin::url( 'osbg-automation', $query + array( 'job_page' => $paged + 1 ) ) . '#osbg-automation-history' ); ?>">Next</a><?php endif; ?>
	</nav>
	<?php endif; ?>
</section>
