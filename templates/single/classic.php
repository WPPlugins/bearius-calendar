<?php
/**
 * Single event, "Classic" layout: image, content, side panel.
 * Override: your-theme/bearius-calendar/single/classic.php
 *
 * @package BeariusCalendar
 *
 * @var array $args Single event data, see bcal_single_data().
 */

defined( 'ABSPATH' ) || exit;

$bcal_card  = $args['card'];
$bcal_event = $args['event'];
?>
<div class="bcal-s">
	<?php if ( $bcal_card['has_image'] && bcal_opt( 'show_images' ) ) : ?>
		<figure class="bcal-s__hero">
			<?php echo wp_kses( bcal_image( $args['post_id'], 1200, 675, '(max-width: 1240px) 100vw, 1200px', true ), bcal_kses_html() ); ?>
			<?php if ( $bcal_card['category'] ) : ?>
				<span class="bcal-s__cat"><?php echo esc_html( $bcal_card['category'] ); ?></span>
			<?php endif; ?>
		</figure>
	<?php endif; ?>

	<div class="bcal-s__grid">
		<div class="bcal-s__main">
			<?php if ( ! $bcal_card['has_image'] && $bcal_card['category'] ) : ?>
				<span class="bcal-tag"><?php echo esc_html( $bcal_card['category'] ); ?></span>
			<?php endif; ?>
			<h1 class="bcal-s__title"><?php echo esc_html( get_the_title( $args['post_id'] ) ); ?></h1>

			<?php if ( $bcal_card['status_label'] ) : ?>
				<p class="bcal-status bcal-status--<?php echo esc_attr( $bcal_card['status'] ); ?>"><?php echo esc_html( $bcal_card['status_label'] ); ?></p>
			<?php endif; ?>
			<?php if ( $args['is_past'] ) : ?>
				<p class="bcal-status bcal-status--past"><?php esc_html_e( 'This event has already taken place.', 'bearius-calendar' ); ?></p>
			<?php endif; ?>

			<p class="bcal-s__meta">
				<?php if ( $bcal_card['date_label'] ) : ?>
					<span class="bcal-meta"><?php echo wp_kses( bcal_icon( 'calendar' ), bcal_kses_svg() ); ?><?php echo esc_html( $bcal_card['date_label'] . ' ' . $args['year'] . ( $bcal_card['time'] ? ', ' . $bcal_card['time'] : '' ) ); ?></span>
				<?php endif; ?>
				<?php if ( $bcal_card['place'] ) : ?>
					<span class="bcal-meta"><?php echo wp_kses( bcal_icon( 'pin' ), bcal_kses_svg() ); ?><?php echo esc_html( $bcal_card['place'] ); ?></span>
				<?php endif; ?>
			</p>

			<div class="bcal-s__content">
				<?php echo $args['content']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Event content after the_content filters, printed like the_content(). ?>
			</div>

			<?php echo wp_kses( bcal_dates_html( $args ), bcal_kses_html() ); ?>

			<?php echo wp_kses( function_exists( 'bcal_source_link_html' ) ? bcal_source_link_html( $args['post_id'] ) : '', bcal_kses_html() ); ?>

			<?php echo wp_kses( bcal_notice_html( $bcal_event, 'content' ), bcal_kses_html() ); ?>
		</div>

		<aside class="bcal-s__panel" aria-label="<?php esc_attr_e( 'Event information', 'bearius-calendar' ); ?>">
			<?php if ( $bcal_card['day'] ) : ?>
				<div class="bcal-datebox">
					<span class="bcal-datebox__num"><?php echo esc_html( $bcal_card['day'] ); ?></span>
					<span class="bcal-datebox__txt">
						<span class="bcal-datebox__wd"><?php echo esc_html( $bcal_card['weekday'] ); ?></span>
						<span class="bcal-datebox__my"><?php echo esc_html( $bcal_card['month'] . ' ' . $args['year'] ); ?></span>
					</span>
				</div>
				<?php if ( $args['time'] ) : ?>
					<p class="bcal-panel__line"><?php echo wp_kses( bcal_icon( 'clock' ), bcal_kses_svg() ); ?><?php echo esc_html( $args['time'] ); ?></p>
				<?php endif; ?>
			<?php endif; ?>

			<?php if ( $args['venue'] || $args['address'] ) : ?>
				<div class="bcal-panel__place">
					<?php echo wp_kses( bcal_icon( 'pin' ), bcal_kses_svg() ); ?>
					<div>
						<?php if ( $args['venue'] ) : ?>
							<a class="bcal-panel__venue" href="<?php echo esc_url( get_term_link( $args['venue'] ) ); ?>"><?php echo esc_html( $args['venue']->name ); ?></a>
						<?php endif; ?>
						<?php if ( $args['address'] ) : ?>
							<span class="bcal-panel__address"><?php echo esc_html( $args['address'] ); ?></span>
						<?php endif; ?>
						<?php echo wp_kses( bcal_map_link_html( $args['map'] ), bcal_kses_html() ); ?>
						<?php do_action( 'bcal_after_place', $args ); ?>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( $args['organizer'] ) : ?>
				<p class="bcal-panel__line bcal-panel__org">
					<?php esc_html_e( 'Organizer:', 'bearius-calendar' ); ?>
					<a href="<?php echo esc_url( get_term_link( $args['organizer'] ) ); ?>"><?php echo esc_html( $args['organizer']->name ); ?></a>
				</p>
			<?php endif; ?>

			<?php if ( ! $args['is_past'] ) : ?>
				<?php if ( $bcal_card['price'] ) : ?>
					<p class="bcal-panel__price"><span><?php esc_html_e( 'Tickets', 'bearius-calendar' ); ?></span><strong><?php echo esc_html( $bcal_card['price'] ); ?></strong></p>
				<?php endif; ?>
				<div class="bcal-panel__buttons">
					<?php echo wp_kses( bcal_ticket_buttons_html( $bcal_event, 'lg' ), bcal_kses_html() ); ?>
				</div>
				<?php echo wp_kses( bcal_notice_html( $bcal_event, 'ticket' ), bcal_kses_html() ); ?>
			<?php endif; ?>

			<?php echo wp_kses( bcal_utility_buttons_html( $args ), bcal_kses_html() ); ?>
		</aside>
	</div>

	<?php bcal_template( 'single/parts/related', $args ); ?>
	<?php bcal_template( 'single/parts/sticky', $args ); ?>
</div>
