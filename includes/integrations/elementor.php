<?php
/**
 * Native Elementor widgets: Events calendar, Upcoming events, Event part.
 * Loaded only when Elementor is active.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'elementor/widgets/register',
	function ( $manager ) {
		require_once BCAL_DIR . 'includes/integrations/elementor-widgets.php';
		$manager->register( new BCal_Elementor_Calendar() );
		$manager->register( new BCal_Elementor_Upcoming() );
		$manager->register( new BCal_Elementor_Event_Part() );
	}
);

add_action(
	'elementor/elements/categories_registered',
	function ( $elements ) {
		if ( is_object( $elements ) && method_exists( $elements, 'add_category' ) ) {
			$elements->add_category(
				'bearius-calendar',
				array(
					'title' => __( 'Bearius Calendar', 'bearius-calendar' ),
					'icon'  => 'eicon-calendar',
				)
			);
		}
	}
);

// Styles in the Elementor preview, even before a widget is added.
add_action( 'elementor/preview/enqueue_styles', 'bcal_enqueue_assets' );

/*
 * Pages built with Elementor keep widgets outside post_content, so look
 * at Elementor data to load the stylesheet in the head.
 */
add_filter(
	'bcal_is_calendar_request',
	function ( $found ) {
		if ( $found || ! is_singular() ) {
			return $found;
		}
		$data = get_post_meta( get_queried_object_id(), '_elementor_data', true );
		return is_string( $data ) && false !== strpos( $data, '"widgetType":"bcal_' );
	}
);
