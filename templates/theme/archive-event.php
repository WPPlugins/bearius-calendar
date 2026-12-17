<?php
/**
 * Classic theme wrapper for the events archive and event taxonomies.
 * Override: your-theme/bearius-calendar/theme/archive-event.php
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

// Rendered before the header: the status of the page can still change.
$bcal_archive = bcal_render_archive();

get_header();

echo '<main id="primary" class="bcal-main">' . $bcal_archive . '</main>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Full archive markup from the plugin templates, which escape every value.

get_footer();
