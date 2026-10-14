<?php
/**
 * "Upcoming events" compact list.
 * Override: your-theme/bearius-calendar/views/upcoming.php
 *
 * @package BeariusCalendar
 *
 * @var array $args { cards, title, show_place, show_time, more_url }
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bcal-up">
	<?php if ( '' !== $args['title'] ) : ?>
		<h2 class="bcal-up__title"><?php echo esc_html( $args['title'] ); ?></h2>
	<?php endif; ?>
	<?php if ( ! $args['cards'] ) : ?>
		<p class="bcal-up__empty"><?php esc_html_e( 'No upcoming events.', 'bearius-calendar' ); ?></p>
	<?php else : ?>
		<ul class="bcal-up__list" role="list">
			<?php foreach ( $args['cards'] as $bcal_card ) : ?>
				<li class="bcal-up__item">
					<a class="bcal-up__link" href="<?php echo esc_url( $bcal_card['url'] ); ?>">
						<span class="bcal-up__date" aria-hidden="true">
							<span class="bcal-up__day"><?php echo esc_html( $bcal_card['day'] ); ?></span>
							<span class="bcal-up__mon"><?php echo esc_html( $bcal_card['month_short'] ); ?></span>
						</span>
						<span class="bcal-up__txt">
							<span class="bcal-up__name"><?php echo esc_html( $bcal_card['title'] ); ?></span>
							<span class="bcal-up__meta">
								<span class="screen-reader-text"><?php echo esc_html( $bcal_card['date_label'] ); ?></span>
								<?php if ( $args['show_time'] && $bcal_card['time'] ) : ?>
									<span><?php echo esc_html( $bcal_card['time'] ); ?></span>
								<?php endif; ?>
								<?php if ( $args['show_place'] && $bcal_card['place'] ) : ?>
									<span><?php echo esc_html( $bcal_card['place'] ); ?></span>
								<?php endif; ?>
							</span>
						</span>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<?php if ( $args['more_url'] ) : ?>
		<a class="bcal-up__more" href="<?php echo esc_url( $args['more_url'] ); ?>"><?php esc_html_e( 'All events', 'bearius-calendar' ); ?><?php echo wp_kses( bcal_icon( 'right' ), bcal_kses_svg() ); ?></a>
	<?php endif; ?>
</div>
