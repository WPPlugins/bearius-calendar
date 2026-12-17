<?php
/**
 * Month view. On narrow screens titles collapse to dots and each day links
 * to its list, so the grid stays usable on phones.
 * Override: your-theme/bearius-calendar/views/month.php
 *
 * @package BeariusCalendar
 *
 * @var array $args { month_label, prev_url, next_url, weekdays, days, state }
 *           prev_url and next_url are empty at the ends of the calendar.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bcal-month">
	<div class="bcal-month__nav">
		<?php if ( $args['prev_url'] ) : ?>
			<a class="bcal-iconbtn" href="<?php echo esc_url( $args['prev_url'] ); ?>" rel="nofollow"><?php echo wp_kses( bcal_icon( 'left' ), bcal_kses_svg() ); ?><span class="screen-reader-text"><?php esc_html_e( 'Previous month', 'bearius-calendar' ); ?></span></a>
		<?php else : ?>
			<span class="bcal-iconbtn bcal-iconbtn--off" aria-hidden="true"></span>
		<?php endif; ?>
		<h3 class="bcal-month__title"><?php echo esc_html( $args['month_label'] ); ?></h3>
		<?php if ( $args['next_url'] ) : ?>
			<a class="bcal-iconbtn" href="<?php echo esc_url( $args['next_url'] ); ?>" rel="nofollow"><?php echo wp_kses( bcal_icon( 'right' ), bcal_kses_svg() ); ?><span class="screen-reader-text"><?php esc_html_e( 'Next month', 'bearius-calendar' ); ?></span></a>
		<?php else : ?>
			<span class="bcal-iconbtn bcal-iconbtn--off" aria-hidden="true"></span>
		<?php endif; ?>
	</div>
	<div class="bcal-month__grid" role="grid" aria-label="<?php echo esc_attr( $args['month_label'] ); ?>">
		<div class="bcal-month__row bcal-month__row--head" role="row">
			<?php foreach ( $args['weekdays'] as $bcal_weekday ) : ?>
				<span class="bcal-month__wd" role="columnheader"><?php echo esc_html( $bcal_weekday ); ?></span>
			<?php endforeach; ?>
		</div>
		<?php foreach ( array_chunk( $args['days'], 7 ) as $bcal_week ) : ?>
			<div class="bcal-month__row" role="row">
				<?php foreach ( $bcal_week as $bcal_day ) : ?>
					<?php
					$bcal_classes = array( 'bcal-cell' );
					if ( $bcal_day['muted'] ) {
						$bcal_classes[] = 'is-muted';
					}
					if ( $bcal_day['today'] ) {
						$bcal_classes[] = 'is-today';
					}
					if ( $bcal_day['weekend'] ) {
						$bcal_classes[] = 'is-weekend';
					}
					if ( $bcal_day['count'] ) {
						$bcal_classes[] = 'has-events';
					}
					?>
					<div class="<?php echo esc_attr( implode( ' ', $bcal_classes ) ); ?>" role="gridcell">
						<?php if ( $bcal_day['count'] ) : ?>
							<a class="bcal-cell__num" href="<?php echo esc_url( $bcal_day['url'] ); ?>" rel="nofollow">
								<?php echo esc_html( $bcal_day['num'] ); ?>
								<span class="screen-reader-text">
									<?php
									/* translators: %d: number of events */
									echo esc_html( sprintf( _n( '%d event', '%d events', $bcal_day['count'], 'bearius-calendar' ), $bcal_day['count'] ) );
									?>
								</span>
								<span class="bcal-cell__dot" aria-hidden="true"><?php echo esc_html( (string) $bcal_day['count'] ); ?></span>
							</a>
							<ul class="bcal-cell__chips" role="list">
								<?php foreach ( $bcal_day['chips'] as $bcal_chip ) : ?>
									<li><a class="bcal-chipev" href="<?php echo esc_url( $bcal_chip['url'] ); ?>">
										<?php if ( $bcal_chip['time'] ) : ?>
											<b><?php echo esc_html( $bcal_chip['time'] ); ?></b>
										<?php endif; ?>
										<span><?php echo esc_html( $bcal_chip['title'] ); ?></span>
									</a></li>
								<?php endforeach; ?>
							</ul>
							<?php if ( $bcal_day['more'] ) : ?>
								<a class="bcal-cell__more" href="<?php echo esc_url( $bcal_day['url'] ); ?>" rel="nofollow">
									<?php
									/* translators: %d: number of further events */
									echo esc_html( sprintf( __( '+%d more', 'bearius-calendar' ), $bcal_day['more'] ) );
									?>
								</a>
							<?php endif; ?>
						<?php else : ?>
							<span class="bcal-cell__num"><?php echo esc_html( $bcal_day['num'] ); ?></span>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endforeach; ?>
	</div>
</div>
