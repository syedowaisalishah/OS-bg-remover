<?php
namespace OSBG;

defined( 'ABSPATH' ) || exit;
$counts = Database::counts();
$pages = max( 1, (int) ceil( array_sum( $counts ) / 20 ) );
$number = min( $pages, max( 1, absint( Security::value( $_GET, 'osbg_paged' ) ) ) );
$rows = Database::history( $number, 20 );
?>
<section class="osbg-card">
	<?php require DIR . '/admin/views/history-table.php'; ?>
	<?php if ( $pages > 1 ) : ?>
		<nav class="osbg-actions" aria-label="History pages">
			<?php if ( $number > 1 ) : ?><a class="button" href="<?php echo esc_url( Admin::url( 'osbg-history', array( 'osbg_paged' => $number - 1 ) ) ); ?>">Previous</a><?php endif; ?>
			<span><?php echo esc_html( sprintf( 'Page %d of %d', $number, $pages ) ); ?></span>
			<?php if ( $number < $pages ) : ?><a class="button" href="<?php echo esc_url( Admin::url( 'osbg-history', array( 'osbg_paged' => $number + 1 ) ) ); ?>">Next</a><?php endif; ?>
		</nav>
	<?php endif; ?>
</section>
