<?php
/**
 * Shortcodes. Work in any page builder.
 *
 * [bearius_calendar view="list" count="20" category="concerts" city="poznan" featured="1" filters="1" switcher="1" title="" orderby="start|score"]
 * [bearius_event id="123" layout="classic"]
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

add_shortcode(
	'bearius_calendar',
	function ( $atts ) {
		return bcal_render_calendar( (array) $atts );
	}
);

add_shortcode(
	'bearius_event',
	function ( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'     => 0,
				'layout' => '',
			),
			(array) $atts,
			'bearius_event'
		);
		return bcal_render_single( absint( $atts['id'] ), sanitize_key( $atts['layout'] ) );
	}
);
