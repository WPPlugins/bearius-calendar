<?php
/**
 * Small building blocks shared by blocks, shortcodes and page builder
 * widgets: the "Upcoming events" list and single event parts.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Compact "Upcoming events" list (sidebars, footers, home pages).
 *
 * @param array $atts Attributes.
 * @return string
 */
function bcal_render_upcoming( $atts = array() ) {
	$atts = shortcode_atts(
		array(
			'count'      => 5,
			'category'   => '',
			'city'       => '',
			'venue'      => '',
			'featured'   => '0',
			'title'      => '',
			'show_place' => '1',
			'show_time'  => '1',
			'more'       => '1',
		),
		$atts,
		'bearius_upcoming'
	);

	bcal_enqueue_assets();

	$count     = max( 1, min( 20, absint( $atts['count'] ) ) );
	$city_ids  = bcal_terms_to_ids( $atts['city'], 'bcal_city' );
	$venue_ids = bcal_terms_to_ids( $atts['venue'], 'bcal_venue' );
	$rows      = BCal_Query::get(
		array(
			'categories' => bcal_terms_to_ids( $atts['category'], 'bcal_category' ),
			'city'       => $city_ids ? $city_ids[0] : 0,
			'venue'      => $venue_ids ? $venue_ids[0] : 0,
			'featured'   => bcal_bool( $atts['featured'] ),
			'limit'      => $count * 3,
		)
	);

	$data = array(
		'cards'      => array_map( 'bcal_card', BCal_Query::unique_events( $rows, $count ) ),
		'title'      => trim( (string) $atts['title'] ),
		'show_place' => bcal_bool( $atts['show_place'] ),
		'show_time'  => bcal_bool( $atts['show_time'] ),
		'more_url'   => bcal_bool( $atts['more'] ) ? (string) get_post_type_archive_link( BCAL_PT ) : '',
	);

	return '<div class="bcal bcal--upcoming">' . bcal_get_template_html( 'views/upcoming', $data ) . '</div>';
}

add_shortcode(
	'bearius_upcoming',
	function ( $atts ) {
		return bcal_render_upcoming( (array) $atts );
	}
);

/**
 * Event parts for custom single event templates (blocks, builders).
 *
 * @return array part => label
 */
function bcal_event_parts() {
	return array(
		'date'       => __( 'Date and time', 'bearius-calendar' ),
		'place'      => __( 'Venue and address', 'bearius-calendar' ),
		'tickets'    => __( 'Ticket buttons', 'bearius-calendar' ),
		'directions' => __( 'Directions link', 'bearius-calendar' ),
		'price'      => __( 'Price', 'bearius-calendar' ),
	);
}

/**
 * One part of an event.
 *
 * @param string $part    Part key.
 * @param int    $post_id Event ID (0 = current).
 * @return string
 */
function bcal_render_event_part( $part, $post_id = 0 ) {
	$post_id = $post_id ? (int) $post_id : (int) get_the_ID();
	if ( ! $post_id && is_singular( BCAL_PT ) ) {
		$post_id = (int) get_queried_object_id();
	}
	if ( ! $post_id || BCAL_PT !== get_post_type( $post_id ) || ! bcal_event_visible( $post_id ) ) {
		return '';
	}

	bcal_enqueue_assets();

	static $cache = array();
	if ( ! isset( $cache[ $post_id ] ) ) {
		$cache[ $post_id ] = bcal_single_data( $post_id );
	}
	$data = $cache[ $post_id ];
	$card = $data['card'];
	$html = '';

	switch ( $part ) {
		case 'date':
			if ( $card['day'] ) {
				$html  = '<div class="bcal-datebox"><span class="bcal-datebox__num">' . esc_html( $card['day'] ) . '</span><span class="bcal-datebox__txt"><span class="bcal-datebox__wd">' . esc_html( $card['weekday'] ) . '</span><span class="bcal-datebox__my">' . esc_html( $card['month'] . ' ' . $data['year'] ) . '</span></span></div>';
				$html .= $data['time'] ? '<p class="bcal-panel__line">' . bcal_icon( 'clock' ) . esc_html( $data['time'] ) . '</p>' : '';
			}
			break;
		case 'place':
			if ( $data['venue'] || $data['address'] ) {
				$html = '<div class="bcal-panel__place">' . bcal_icon( 'pin' ) . '<div>';
				if ( $data['venue'] ) {
					$link  = get_term_link( $data['venue'] );
					$html .= '<a class="bcal-panel__venue" href="' . esc_url( is_wp_error( $link ) ? '#' : $link ) . '">' . esc_html( $data['venue']->name ) . '</a>';
				}
				if ( $data['address'] ) {
					$html .= '<span class="bcal-panel__address">' . esc_html( $data['address'] ) . '</span>';
				}
				$html .= '</div></div>';
			}
			break;
		case 'tickets':
			if ( ! $data['is_past'] ) {
				$buttons = bcal_ticket_buttons_html( $data['event'], 'lg' );
				$html    = '' !== $buttons ? '<div class="bcal-panel__buttons">' . $buttons . '</div>' . bcal_notice_html( $data['event'], 'ticket' ) : '';
			}
			break;
		case 'directions':
			$html = bcal_map_link_html( $data['map'] );
			break;
		case 'price':
			$html = $card['price'] ? '<p class="bcal-panel__price"><span>' . esc_html__( 'Tickets', 'bearius-calendar' ) . '</span><strong>' . esc_html( $card['price'] ) . '</strong></p>' : '';
			break;
	}

	return '' !== $html ? '<div class="bcal bcal-part bcal-part--' . esc_attr( $part ) . '">' . $html . '</div>' : '';
}

add_shortcode(
	'bearius_event_part',
	function ( $atts ) {
		$atts = shortcode_atts(
			array(
				'part' => 'date',
				'id'   => 0,
			),
			(array) $atts,
			'bearius_event_part'
		);
		return bcal_render_event_part( sanitize_key( $atts['part'] ), absint( $atts['id'] ) );
	}
);
