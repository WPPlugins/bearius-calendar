<?php
/**
 * RSS: adds the standard RSS 1.0 Event module fields to event items.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether the current feed contains events.
 *
 * @return bool
 */
function bcal_is_event_feed() {
	return bcal_opt( 'rss_fields' ) && ( is_post_type_archive( BCAL_PT ) || is_tax( array( 'bcal_category', 'bcal_city', 'bcal_venue', 'bcal_organizer' ) ) );
}

add_action(
	'rss2_ns',
	function () {
		if ( bcal_is_event_feed() ) {
			echo 'xmlns:ev="http://purl.org/rss/1.0/modules/event/"' . "\n";
		}
	}
);

add_action(
	'rss2_item',
	function () {
		if ( ! bcal_is_event_feed() || BCAL_PT !== get_post_type() ) {
			return;
		}
		$id    = get_the_ID();
		$event = bcal_get_event( $id );
		if ( ! $event['start'] ) {
			return;
		}

		$venue = bcal_first_term( $id, 'bcal_venue' );
		$city  = bcal_first_term( $id, 'bcal_city' );
		$cat   = bcal_first_term( $id, 'bcal_category' );
		$org   = bcal_first_term( $id, 'bcal_organizer' );
		$place = implode( ', ', array_filter( array( $venue ? $venue->name : '', bcal_venue_address( $venue, $city ) ) ) );

		echo "\t\t<ev:startdate>" . esc_html( bcal_iso( $event['start'], $event['all_day'] ) ) . "</ev:startdate>\n";
		if ( $event['end_effective'] ) {
			echo "\t\t<ev:enddate>" . esc_html( bcal_iso( $event['end_effective'], $event['all_day'] ) ) . "</ev:enddate>\n";
		}
		if ( $place ) {
			echo "\t\t<ev:location>" . esc_html( $place ) . "</ev:location>\n";
		}
		if ( $org ) {
			echo "\t\t<ev:organizer>" . esc_html( $org->name ) . "</ev:organizer>\n";
		}
		if ( $cat ) {
			echo "\t\t<ev:type>" . esc_html( $cat->name ) . "</ev:type>\n";
		}
	}
);
