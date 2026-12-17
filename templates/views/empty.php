<?php
/**
 * Empty state.
 * Override: your-theme/bearius-calendar/views/empty.php
 *
 * @package BeariusCalendar
 *
 * @var array $args { state }
 */

defined( 'ABSPATH' ) || exit;

$bcal_state    = $args['state'];
$bcal_filtered = $bcal_state['cat'] || $bcal_state['city'] || $bcal_state['period'] || $bcal_state['day'];
?>
<div class="bcal-empty">
	<p><?php esc_html_e( 'No events found.', 'bearius-calendar' ); ?></p>
	<?php if ( $bcal_filtered ) : ?>
		<a class="bcal-btn bcal-btn--outline" href="<?php echo esc_url( remove_query_arg( array( 'bcal_cat', 'bcal_city', 'bcal_period', 'bcal_day', 'bcal_page' ), bcal_state_url( $bcal_state, array() ) ) ); ?>" rel="nofollow"><?php esc_html_e( 'Clear filters', 'bearius-calendar' ); ?></a>
	<?php endif; ?>
</div>
