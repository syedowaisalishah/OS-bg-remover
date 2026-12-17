<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;
?>
<?php if ( ! $rows ) : ?>
	<p class="osbg-empty">No manual processing requests yet.</p>
<?php else : ?>
	<div class="osbg-table-scroll"><table class="widefat striped">
		<thead><tr><th>Original</th><th>Processed</th><th>Model and background</th><th>Status</th><th>Duration</th><th>Date</th></tr></thead>
		<tbody>
		<?php foreach ( $rows as $row ) : ?>
			<?php $original = (int) $row['original_id']; $processed = (int) $row['processed_id']; ?>
			<tr>
				<td>
					<?php if ( $original && current_user_can( 'edit_post', $original ) ) : ?>
						<?php echo wp_kses_post( wp_get_attachment_image( $original, array( 48, 48 ) ) ); ?>
					<?php endif; ?>
					<?php echo esc_html( $row['source_name'] . ( $original ? ' · #' . $original : '' ) ); ?>
				</td>
				<td>
					<?php if ( $processed && 'attachment' === get_post_type( $processed ) && 'trash' !== get_post_status( $processed ) && current_user_can( 'edit_post', $processed ) ) : ?>
						<?php echo wp_kses_post( wp_get_attachment_image( $processed, array( 48, 48 ) ) ); ?>
						<a href="<?php echo esc_url( get_edit_post_link( $processed, 'raw' ) ); ?>">#<?php echo esc_html( (string) $processed ); ?></a>
						<a href="<?php echo esc_url( wp_get_attachment_url( $processed ) ); ?>" download>Download</a>
					<?php else : ?>
						<?php echo $processed ? 'Unavailable' : '—'; ?>
					<?php endif; ?>
				</td>
				<td><?php echo esc_html( $row['model'] . ' · ' . $row['background'] ); ?></td>
				<td><?php echo esc_html( ucfirst( $row['status'] ) . ( $row['error_code'] ? ' · ' . str_replace( '_', ' ', $row['error_code'] ) : '' ) ); ?></td>
				<td><?php echo esc_html( $row['duration_ms'] ? number_format_i18n( $row['duration_ms'] / 1000, 2 ) . ' s' : '—' ); ?></td>
				<td><?php echo esc_html( get_date_from_gmt( $row['created_at'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table></div>
<?php endif; ?>
