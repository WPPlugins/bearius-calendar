<?php
/**
 * Single event part: more events
 * Override: your-theme/bearius-calendar/single/parts/related.php
 *
 * @package BeariusCalendar
 *
 * @var array $args Single event data, see bcal_single_data().
 */

defined( 'ABSPATH' ) || exit;

if ( ! $args['related'] ) {
	return;
}
?>
<section class="bcal-related">
	<h2 class="bcal-related__title"><?php echo esc_html( $args['venue'] ? __( 'More events at this venue', 'bearius-calendar' ) : __( 'You may also like', 'bearius-calendar' ) ); ?></h2>
	<ul class="bcal-related__list" role="list">
		<?php foreach ( $args['related'] as $bcal_item ) : ?>
			<li class="bcal-related__item">
				<?php echo wp_kses( bcal_media_html( $bcal_item, 96, 96, '96px', false, 'bcal-related__media' ), bcal_kses_html() ); ?>
				<span class="bcal-related__txt">
					<span class="bcal-related__when"><?php echo esc_html( $bcal_item['date_label'] . ( $bcal_item['time'] ? ', ' . $bcal_item['time'] : '' ) ); ?></span>
					<a class="bcal-related__link" href="<?php echo esc_url( $bcal_item['url'] ); ?>"><?php echo esc_html( $bcal_item['title'] ); ?></a>
				</span>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
