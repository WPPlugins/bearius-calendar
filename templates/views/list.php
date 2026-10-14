<?php
/**
 * List view ("Repertoire"): events grouped by day.
 * Override: your-theme/bearius-calendar/views/list.php
 *
 * @package BeariusCalendar
 *
 * @var array $args { cards, state, atts, pages, total }
 */

defined( 'ABSPATH' ) || exit;

$bcal_cards = $args['cards'];

if ( ! $bcal_cards ) {
	bcal_template( 'views/empty', $args );
	return;
}

$bcal_today  = substr( bcal_now(), 0, 10 );
$bcal_groups = array();
foreach ( $bcal_cards as $bcal_card ) {
	$bcal_key = max( substr( $bcal_card['start'], 0, 10 ), $bcal_today );
	if ( $args['state']['day'] ) {
		$bcal_key = $args['state']['day'];
	}
	$bcal_groups[ $bcal_key ][] = $bcal_card;
}
?>
<div class="bcal-list">
	<?php foreach ( $bcal_groups as $bcal_date => $bcal_items ) : ?>
		<?php $bcal_ts = bcal_ts( $bcal_date . ' 12:00:00' ); ?>
		<section class="bcal-day">
			<header class="bcal-day__head">
				<span class="bcal-day__num"><?php echo esc_html( wp_date( 'j', $bcal_ts ) ); ?></span>
				<span class="bcal-day__label">
					<span class="bcal-day__weekday"><?php echo esc_html( bcal_ucfirst( wp_date( 'l', $bcal_ts ) ) ); ?></span>
					<span class="bcal-day__month"><?php echo esc_html( bcal_month_after_day( $bcal_ts ) ); ?></span>
				</span>
			</header>
			<ul class="bcal-rows" role="list">
				<?php foreach ( $bcal_items as $bcal_card ) : ?>
					<li class="bcal-row<?php echo $bcal_card['featured'] ? ' is-featured' : ''; ?>">
						<span class="bcal-row__time"><?php echo esc_html( $bcal_card['time'] ? $bcal_card['time'] : __( 'All day', 'bearius-calendar' ) ); ?></span>
						<?php echo wp_kses( bcal_media_html( $bcal_card, 112, 76, '(max-width: 640px) 72px, 112px', false, 'bcal-row__media' ), bcal_kses_html() ); ?>
						<div class="bcal-row__body">
							<h3 class="bcal-row__title"><a href="<?php echo esc_url( $bcal_card['url'] ); ?>"><?php echo esc_html( $bcal_card['title'] ); ?></a></h3>
							<p class="bcal-row__meta">
								<span class="bcal-row__mtime"><?php echo esc_html( $bcal_card['time'] ? $bcal_card['time'] : __( 'All day', 'bearius-calendar' ) ); ?></span>
								<?php if ( $bcal_card['place'] ) : ?>
									<span class="bcal-meta"><?php echo wp_kses( bcal_icon( 'pin' ), bcal_kses_svg() ); ?><?php echo esc_html( $bcal_card['place'] ); ?></span>
								<?php endif; ?>
								<?php if ( $bcal_card['category'] ) : ?>
									<span class="bcal-tag"<?php echo $bcal_card['cat_color'] ? ' style="' . esc_attr( bcal_cat_style( $bcal_card['cat_color'] ) ) . '"' : ''; ?>><?php echo esc_html( $bcal_card['category'] ); ?></span>
								<?php endif; ?>
								<?php if ( $bcal_card['status_label'] ) : ?>
									<span class="bcal-status bcal-status--<?php echo esc_attr( $bcal_card['status'] ); ?>"><?php echo esc_html( $bcal_card['status_label'] ); ?></span>
								<?php endif; ?>
							</p>
						</div>
						<div class="bcal-row__side">
							<?php if ( $bcal_card['price'] ) : ?>
								<span class="bcal-price"><?php echo esc_html( $bcal_card['price'] ); ?></span>
							<?php endif; ?>
							<?php if ( $bcal_card['ticket_url'] && 'cancelled' !== $bcal_card['status'] ) : ?>
								<a class="bcal-btn bcal-btn--primary" href="<?php echo esc_url( $bcal_card['ticket_url'] ); ?>" target="_blank" rel="noopener sponsored"><?php echo esc_html( $bcal_card['cta'] ); ?></a>
							<?php else : ?>
								<a class="bcal-btn bcal-btn--outline" href="<?php echo esc_url( $bcal_card['url'] ); ?>"><?php esc_html_e( 'Details', 'bearius-calendar' ); ?></a>
							<?php endif; ?>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endforeach; ?>
</div>
