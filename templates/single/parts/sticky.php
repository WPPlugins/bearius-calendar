<?php
/**
 * Single event part: sticky ticket bar on phones.
 * Override: your-theme/bearius-calendar/single/parts/sticky.php
 *
 * @package BeariusCalendar
 *
 * @var array $args Single event data, see bcal_single_data().
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $args['sticky'] ) ) {
	return;
}

$bcal_card = $args['card'];
?>
<div class="bcal-sticky" role="region" aria-label="<?php esc_attr_e( 'Tickets', 'bearius-calendar' ); ?>">
	<span class="bcal-sticky__info">
		<?php if ( $bcal_card['price'] ) : ?>
			<strong><?php echo esc_html( $bcal_card['price'] ); ?></strong>
		<?php endif; ?>
		<span><?php echo esc_html( wp_date( 'D, j M', $bcal_card['ts'] ) . ( $bcal_card['time'] ? ', ' . $bcal_card['time'] : '' ) ); ?></span>
	</span>
	<a class="bcal-btn bcal-btn--primary" href="<?php echo esc_url( $args['event']['ticket_url'] ); ?>" target="_blank" rel="noopener sponsored"><?php esc_html_e( 'Buy tickets', 'bearius-calendar' ); ?></a>
</div>
