<?php
/**
 * Tiles view ("Minimal"): text cards with an accent top bar.
 * Override: your-theme/bearius-calendar/views/tiles.php
 *
 * @package BeariusCalendar
 *
 * @var array $args { cards, state, atts, pages, total }
 */

defined( 'ABSPATH' ) || exit;

if ( ! $args['cards'] ) {
	bcal_template( 'views/empty', $args );
	return;
}
?>
<ul class="bcal-tiles" role="list">
	<?php foreach ( $args['cards'] as $bcal_card ) : ?>
		<li class="bcal-tile<?php echo $bcal_card['featured'] ? ' is-featured' : ''; ?>">
			<span class="bcal-tile__when"><?php echo esc_html( $bcal_card['date_label'] . ( $bcal_card['time'] ? ', ' . $bcal_card['time'] : '' ) ); ?></span>
			<h3 class="bcal-tile__title"><a href="<?php echo esc_url( $bcal_card['url'] ); ?>"><?php echo esc_html( $bcal_card['title'] ); ?></a></h3>
			<?php if ( $bcal_card['place'] ) : ?>
				<span class="bcal-tile__place"><?php echo esc_html( $bcal_card['place'] ); ?></span>
			<?php endif; ?>
			<?php if ( $bcal_card['status_label'] ) : ?>
				<span class="bcal-status bcal-status--<?php echo esc_attr( $bcal_card['status'] ); ?>"><?php echo esc_html( $bcal_card['status_label'] ); ?></span>
			<?php endif; ?>
			<?php if ( $bcal_card['excerpt'] ) : ?>
				<p class="bcal-tile__excerpt"><?php echo esc_html( $bcal_card['excerpt'] ); ?></p>
			<?php endif; ?>
			<div class="bcal-tile__foot">
				<a class="bcal-tile__more" href="<?php echo esc_url( $bcal_card['url'] ); ?>"><?php esc_html_e( 'Read more', 'bearius-calendar' ); ?><span class="screen-reader-text">: <?php echo esc_html( $bcal_card['title'] ); ?></span></a>
				<span class="bcal-tile__side">
					<?php if ( $bcal_card['price'] ) : ?>
						<span class="bcal-price"><?php echo esc_html( $bcal_card['price'] ); ?></span>
					<?php endif; ?>
					<?php if ( $bcal_card['ticket_url'] && 'cancelled' !== $bcal_card['status'] ) : ?>
						<a class="bcal-btn bcal-btn--outline" href="<?php echo esc_url( $bcal_card['ticket_url'] ); ?>" target="_blank" rel="noopener sponsored"><?php echo esc_html( $bcal_card['cta'] ); ?></a>
					<?php endif; ?>
				</span>
			</div>
		</li>
	<?php endforeach; ?>
</ul>
