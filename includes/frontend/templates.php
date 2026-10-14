<?php
/**
 * Theme integration for classic and block themes.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Our archives do not use the main query (the index does the work),
 * so keep it as cheap as possible.
 *
 * @param WP_Query $query Query.
 */
function bcal_trim_main_query( $query ) {
	if ( is_admin() || ! $query->is_main_query() || $query->is_feed() ) {
		return;
	}
	if ( $query->is_post_type_archive( BCAL_PT ) || $query->is_tax( array( 'bcal_category', 'bcal_city', 'bcal_venue', 'bcal_organizer' ) ) ) {
		$query->set( 'posts_per_page', 1 );
		$query->set( 'no_found_rows', true );
		$query->set( 'update_post_meta_cache', false );
		$query->set( 'update_post_term_cache', false );
		$query->set( 'paged', 1 );
	}
}
add_action( 'pre_get_posts', 'bcal_trim_main_query' );

/**
 * Archive heading.
 *
 * @return string
 */
function bcal_archive_title() {
	if ( is_tax() ) {
		$term = get_queried_object();
		return $term instanceof WP_Term ? $term->name : '';
	}
	$title = trim( (string) bcal_opt( 'archive_title' ) );
	return '' !== $title ? $title : __( 'Events calendar', 'bearius-calendar' );
}

/**
 * Archive markup: heading, optional term description, calendar.
 *
 * @return string
 */
function bcal_render_archive() {
	$html = '<header class="bcal-archive-header"><h1 class="bcal-archive-title">' . esc_html( bcal_archive_title() ) . '</h1>';
	if ( is_tax() ) {
		$description = term_description();
		if ( $description ) {
			$html .= '<div class="bcal-archive-description">' . wp_kses_post( $description ) . '</div>';
		}
	}
	$html .= '</header>';

	return '<div class="bcal-page">' . $html . bcal_render_calendar( array( 'context' => 'archive' ) ) . '</div>';
}

/**
 * Classic themes: route event templates to wrappers that call the theme
 * header and footer. Theme files (single-bcal_event.php etc.) win.
 *
 * @param string $template Template path.
 * @return string
 */
function bcal_template_include( $template ) {
	if ( wp_is_block_theme() ) {
		return $template;
	}

	$own = array( 'single-' . BCAL_PT . '.php', 'archive-' . BCAL_PT . '.php', 'taxonomy-bcal_category.php', 'taxonomy-bcal_city.php', 'taxonomy-bcal_venue.php', 'taxonomy-bcal_organizer.php' );
	if ( in_array( basename( (string) $template ), $own, true ) ) {
		return $template;
	}

	if ( is_singular( BCAL_PT ) ) {
		$file = bcal_locate_template( 'theme/single-event' );
		return $file ? $file : $template;
	}

	if ( is_post_type_archive( BCAL_PT ) || is_tax( array( 'bcal_category', 'bcal_city', 'bcal_venue', 'bcal_organizer' ) ) ) {
		$file = bcal_locate_template( 'theme/archive-event' );
		return $file ? $file : $template;
	}

	return $template;
}
add_filter( 'template_include', 'bcal_template_include', 50 );

/**
 * Block themes: plugin-provided templates (WordPress 6.7+). The theme's own
 * templates with the same slug take precedence, and users can edit ours
 * in the Site Editor.
 */
function bcal_register_block_templates() {
	if ( ! function_exists( 'register_block_template' ) || ! wp_is_block_theme() ) {
		return;
	}

	$header = '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->';
	$footer = '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->';

	register_block_template(
		'bearius-calendar//single-' . BCAL_PT,
		array(
			'title'       => __( 'Single event', 'bearius-calendar' ),
			'description' => __( 'Displays a single event.', 'bearius-calendar' ),
			'content'     => $header . '<!-- wp:bearius-calendar/event /-->' . $footer,
		)
	);

	$archive = $header . '<!-- wp:bearius-calendar/archive /-->' . $footer;

	register_block_template(
		'bearius-calendar//archive-' . BCAL_PT,
		array(
			'title'       => __( 'Events archive', 'bearius-calendar' ),
			'description' => __( 'Displays the events calendar.', 'bearius-calendar' ),
			'content'     => $archive,
		)
	);

	$tax_titles = array(
		'bcal_category'  => __( 'Event category', 'bearius-calendar' ),
		'bcal_city'      => __( 'Event city', 'bearius-calendar' ),
		'bcal_venue'     => __( 'Venue', 'bearius-calendar' ),
		'bcal_organizer' => __( 'Organizer', 'bearius-calendar' ),
	);
	foreach ( $tax_titles as $taxonomy => $title ) {
		register_block_template(
			'bearius-calendar//taxonomy-' . $taxonomy,
			array(
				'title'       => $title,
				'description' => __( 'Displays events filtered by this term.', 'bearius-calendar' ),
				'content'     => $archive,
			)
		);
	}
}
add_action( 'init', 'bcal_register_block_templates', 20 );
