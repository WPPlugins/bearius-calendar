<?php
/**
 * schema.org Event markup.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * ISO 8601 with site offset.
 *
 * @param string $datetime Local datetime.
 * @param bool   $date_only Date only (all-day events).
 * @return string
 */
function bcal_iso( $datetime, $date_only = false ) {
	$ts = bcal_ts( $datetime );
	if ( ! $ts ) {
		return '';
	}
	return $date_only ? wp_date( 'Y-m-d', $ts ) : wp_date( 'c', $ts );
}

/**
 * Builds the Event object.
 *
 * @param int $post_id Event ID.
 * @return array
 */
function bcal_schema_event( $post_id ) {
	$data  = bcal_single_data( $post_id );
	$event = $data['event'];
	$card  = $data['card'];

	if ( ! $card['start'] ) {
		return array();
	}

	$statuses = array(
		'cancelled'    => 'https://schema.org/EventCancelled',
		'postponed'    => 'https://schema.org/EventPostponed',
		'moved_online' => 'https://schema.org/EventMovedOnline',
	);

	$has_place = (bool) ( $data['venue'] || $data['city'] );
	$online    = $event['online'] || 'moved_online' === $event['status'];

	$schema = array(
		'@context'    => 'https://schema.org',
		'@type'       => 'Event',
		'name'        => wp_strip_all_tags( get_the_title( $post_id ) ),
		'url'         => get_permalink( $post_id ),
		'startDate'   => bcal_iso( $card['start'], $card['all_day'] ),
		'eventStatus' => isset( $statuses[ $event['status'] ] ) ? $statuses[ $event['status'] ] : 'https://schema.org/EventScheduled',
	);

	if ( $event['end_effective'] ) {
		$schema['endDate'] = bcal_iso( $card['end'], $card['all_day'] );
	}

	$description = bcal_excerpt( $post_id, 50 );
	if ( $description ) {
		$schema['description'] = $description;
	}

	$image = bcal_machine_image_url( $post_id, 'large' );
	if ( $image ) {
		$schema['image'] = array( $image );
	}

	if ( $online && $has_place ) {
		$schema['eventAttendanceMode'] = 'https://schema.org/MixedEventAttendanceMode';
	} elseif ( $online ) {
		$schema['eventAttendanceMode'] = 'https://schema.org/OnlineEventAttendanceMode';
	} else {
		$schema['eventAttendanceMode'] = 'https://schema.org/OfflineEventAttendanceMode';
	}

	$locations = array();
	if ( $has_place ) {
		$address = array( '@type' => 'PostalAddress' );
		if ( $data['venue'] ) {
			$street = (string) get_term_meta( $data['venue']->term_id, 'bcal_address', true );
			$postal = (string) get_term_meta( $data['venue']->term_id, 'bcal_postal', true );
			if ( $street ) {
				$address['streetAddress'] = $street;
			}
			if ( $postal ) {
				$address['postalCode'] = $postal;
			}
		}
		if ( $data['city'] ) {
			$address['addressLocality'] = $data['city']->name;
		}
		$country = (string) apply_filters( 'bcal_schema_country', bcal_is_polish() ? 'PL' : '' );
		if ( $country ) {
			$address['addressCountry'] = $country;
		}

		$place = array(
			'@type'   => 'Place',
			'name'    => $data['venue'] ? $data['venue']->name : $data['city']->name,
			'address' => $address,
		);
		if ( $data['venue'] ) {
			$lat = (string) get_term_meta( $data['venue']->term_id, 'bcal_lat', true );
			$lng = (string) get_term_meta( $data['venue']->term_id, 'bcal_lng', true );
			if ( is_numeric( $lat ) && is_numeric( $lng ) ) {
				$place['geo'] = array(
					'@type'     => 'GeoCoordinates',
					'latitude'  => (float) $lat,
					'longitude' => (float) $lng,
				);
			}
		}
		$locations[] = $place;
	}
	if ( $online ) {
		$locations[] = array(
			'@type' => 'VirtualLocation',
			'url'   => $event['online_url'] ? $event['online_url'] : get_permalink( $post_id ),
		);
	}
	if ( $locations ) {
		$schema['location'] = 1 === count( $locations ) ? $locations[0] : $locations;
	}

	if ( $event['ticket_url'] || '' !== $event['price'] ) {
		$offer = array(
			'@type'        => 'Offer',
			'url'          => $event['ticket_url'] ? $event['ticket_url'] : get_permalink( $post_id ),
			'availability' => 'soldout' === $event['status'] ? 'https://schema.org/SoldOut' : 'https://schema.org/InStock',
			'validFrom'    => get_post_time( 'c', false, $post_id ),
		);
		$price = str_replace( array( ' ', ',' ), array( '', '.' ), $event['price'] );
		if ( is_numeric( $price ) ) {
			$offer['price']         = (float) $price;
			$offer['priceCurrency'] = strtoupper( $event['currency'] );
		}
		$schema['offers'] = $offer;
	}

	if ( $data['organizer'] ) {
		$organizer = array(
			'@type' => 'Organization',
			'name'  => $data['organizer']->name,
		);
		$url       = (string) get_term_meta( $data['organizer']->term_id, 'bcal_url', true );
		if ( $url ) {
			$organizer['url'] = $url;
		}
		$schema['organizer'] = $organizer;
	}

	return (array) apply_filters( 'bcal_schema_event', $schema, $post_id );
}

/**
 * Prints JSON-LD on single events.
 */
function bcal_print_schema() {
	if ( ! bcal_opt( 'schema' ) || ! is_singular( BCAL_PT ) ) {
		return;
	}
	$schema = bcal_schema_event( get_queried_object_id() );
	if ( $schema ) {
		wp_print_inline_script_tag( wp_json_encode( $schema ), array( 'type' => 'application/ld+json' ) );
	}
}
add_action( 'wp_head', 'bcal_print_schema', 20 );
