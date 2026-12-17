<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;
?>
<div data-osbg-connection aria-live="polite">
	<p class="osbg-pill" data-state="<?php echo esc_attr( ! is_array( $connection ) ? 'unknown' : ( $connection['connected'] ? 'ready' : 'down' ) ); ?>"><?php echo esc_html( ! is_array( $connection ) ? 'Not checked yet' : ( $connection['connected'] ? 'Backend ready' : 'Not connected' ) ); ?></p>
	<p><?php echo esc_html( $connection['message'] ?? 'Run a connection test to check the backend.' ); ?></p>
	<?php if ( is_array( $connection ) && $connection['connected'] ) : ?>
		<p><?php echo esc_html( ( $connection['model'] ?? '' ) . ' · ' . ( $connection['elapsed'] ?? 0 ) . ' ms · ' . ( $connection['auth'] ?? '' ) ); ?></p>
		<?php if ( ! empty( $connection['version'] ) ) : ?><p>Backend version <?php echo esc_html( $connection['version'] ); ?></p><?php endif; ?>
		<?php if ( ! empty( $connection['models'] ) ) : ?><p>Models listed: <?php echo esc_html( implode( ', ', $connection['models'] ) ); ?></p><?php endif; ?>
	<?php endif; ?>
</div>
<?php if ( current_user_can( 'manage_options' ) ) : ?>
	<button class="button" type="button" data-osbg-test>Test Backend Connection</button>
<?php endif; ?>
