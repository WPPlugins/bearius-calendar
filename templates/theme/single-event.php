<?php
/**
 * Classic theme wrapper for a single event.
 * Override: your-theme/bearius-calendar/theme/single-event.php
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

get_header();

echo '<main id="primary" class="bcal-page bcal-page--single">';
while ( have_posts() ) {
	the_post();
	echo bcal_render_single( get_the_ID() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Full event markup from the plugin templates, which escape every value; includes the event content after the_content filters, like the_content().
}
echo '</main>';

get_footer();
