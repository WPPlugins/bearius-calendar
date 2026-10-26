<?php
/**
 * iCalendar export: ?bcal_ics=<event ID> or ?bcal_ics=feed.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Transient with the finished calendar feed (one file per language).
 */
const BCAL_ICS_FEED_CACHE = 'bcal_ics_feed';

// Settings change what the feed contains.
add_action(
	'update_option_bcal_settings',
	function () {
		delete_transient( BCAL_ICS_FEED_CACHE );
	}
);

add_filter(
	'query_vars',
	function ( $vars ) {
		$vars[] = 'bcal_ics';
		return $vars;
	}
);

/**
 * Escapes an iCalendar text value.
 *
 * @param string $text Text.
 * @return string
 */
function bcal_ics_escape( $text ) {
	$text = wp_strip_all_tags( html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) );
	$text = str_replace( array( '\\', ';', ',', "\r\n", "\n", "\r" ), array( '\\\\', '\;', '\,', '\n', '\n', '' ), $text );
	return $text;
}

/**
 * Folds a content line to 75 octets as required by RFC 5545.
 *
 * @param string $line Line.
 * @return string
 */
function bcal_ics_fold( $line ) {
	$out = '';
	while ( strlen( $line ) > 75 ) {
		$cut = 75;
		// Do not split a multibyte character.
		while ( $cut > 0 && ( ord( $line[ $cut ] ) & 0xC0 ) === 0x80 ) {
			--$cut;
		}
		$out .= substr( $line, 0, $cut ) . "\r\n ";
		$line = substr( $line, $cut );
	}
	return $out . $line . "\r\n";
}

/**
 * UTC timestamp in iCalendar format.
 *
 * @param string $datetime Local datetime.
 * @return string
 */
function bcal_ics_utc( $datetime ) {
	return gmdate( 'Ymd\THis\Z', bcal_ts( $datetime ) );
}

/**
 * RRULE or EXRULE value for export: the saved rule, with UNTIL written in
 * the form RFC 5545 requires (UTC for timed events, a date for all-day ones).
 *
 * @param string $rule    Rule.
 * @param bool   $all_day All-day event.
 * @return string
 */
function bcal_ics_rule( $rule, $all_day ) {
	$parsed = bcal_parse_rrule( $rule );
	if ( ! $parsed ) {
		return '';
	}
	$parts = array();
	foreach ( explode( ';', strtoupper( trim( (string) $rule ) ) ) as $part ) {
		if ( false === strpos( $part, '=' ) ) {
			continue;
		}
		list( $key, $value ) = explode( '=', $part, 2 );
		if ( 'UNTIL' === $key ) {
			if ( empty( $parsed['until_dt'] ) ) {
				continue;
			}
			$value = $all_day ? str_replace( '-', '', substr( $parsed['until_dt'], 0, 10 ) ) : bcal_ics_utc( $parsed['until_dt'] );
		}
		$parts[] = $key . '=' . $value;
	}
	return implode( ';', $parts );
}

/**
 * VEVENT lines.
 *
 * @param object $row    Index row (or the first occurrence of a series).
 * @param array  $series Optional series data: rrule, exrule, rdates, exdates.
 * @param bool   $full   Include the full description as HTML.
 * @return array
 */
function bcal_ics_vevent( $row, $series = array(), $full = false ) {
	$id      = (int) $row->event_id;
	$event   = bcal_get_event( $id );
	$card    = bcal_card( $row );
	$post    = get_post( $id );
	$host    = wp_parse_url( home_url(), PHP_URL_HOST );
	$all_day = ! empty( $row->all_day );
	$lines   = array( 'BEGIN:VEVENT' );

	// A stable UID for whole events; single dates of a series get their own.
	$lines[] = ( $series || ! bcal_is_recurring( $event ) ) ? 'UID:bcal-' . $id . '@' . $host : 'UID:bcal-' . $id . '-' . gmdate( 'YmdHis', bcal_ts( $row->start_dt ) ) . '@' . $host;
	$lines[] = 'DTSTAMP:' . gmdate( 'Ymd\THis\Z' );
	if ( $post && '0000-00-00 00:00:00' !== $post->post_modified_gmt ) {
		$lines[] = 'LAST-MODIFIED:' . gmdate( 'Ymd\THis\Z', strtotime( $post->post_modified_gmt . ' UTC' ) );
	}

	if ( $all_day ) {
		$lines[] = 'DTSTART;VALUE=DATE:' . str_replace( '-', '', substr( $row->start_dt, 0, 10 ) );
		$end_day = date_create_immutable( substr( $row->end_dt, 0, 10 ), wp_timezone() );
		$lines[] = 'DTEND;VALUE=DATE:' . ( $end_day ? $end_day->modify( '+1 day' )->format( 'Ymd' ) : str_replace( '-', '', substr( $row->start_dt, 0, 10 ) ) );
	} else {
		$lines[] = 'DTSTART:' . bcal_ics_utc( $row->start_dt );
		// Without an end time (and no default duration) assume two hours,
		// which calendar apps display sensibly.
		$end_ts  = $event['end_effective'] ? bcal_ts( $row->end_dt ) : bcal_ts( $row->start_dt ) + 2 * HOUR_IN_SECONDS;
		$lines[] = 'DTEND:' . gmdate( 'Ymd\THis\Z', $end_ts );
	}

	if ( $series ) {
		$time = substr( $row->start_dt, 11 );
		if ( ! empty( $series['rrule'] ) ) {
			$rule = bcal_ics_rule( $series['rrule'], $all_day );
			if ( $rule ) {
				$lines[] = 'RRULE:' . $rule;
			}
		}
		if ( ! empty( $series['exrule'] ) ) {
			$rule = bcal_ics_rule( $series['exrule'], $all_day );
			if ( $rule ) {
				$lines[] = 'EXRULE:' . $rule;
			}
		}
		if ( ! empty( $series['rdates'] ) ) {
			$values = array();
			foreach ( (array) $series['rdates'] as $date ) {
				$values[] = $all_day ? str_replace( '-', '', substr( $date, 0, 10 ) ) : bcal_ics_utc( $date );
			}
			$lines[] = ( $all_day ? 'RDATE;VALUE=DATE:' : 'RDATE:' ) . implode( ',', $values );
		}
		foreach ( (array) ( isset( $series['exdates'] ) ? $series['exdates'] : array() ) as $date ) {
			$lines[] = $all_day ? 'EXDATE;VALUE=DATE:' . str_replace( '-', '', $date ) : 'EXDATE:' . bcal_ics_utc( $date . ' ' . $time );
		}
	}

	$lines[] = 'SUMMARY:' . bcal_ics_escape( get_the_title( $id ) );
	if ( $card['place'] ) {
		$address = bcal_venue_address( $card['venue'], $card['city'] );
		$lines[] = 'LOCATION:' . bcal_ics_escape( trim( ( $card['venue'] ? $card['venue']->name . ', ' : '' ) . $address, ', ' ) );
	}
	$lines[] = 'DESCRIPTION:' . bcal_ics_escape( bcal_excerpt( $id, 60 ) . "\n\n" . get_permalink( $id ) );
	if ( $full && $post && '' === $post->post_password && '' !== trim( $post->post_content ) && strlen( $post->post_content ) < 30000 ) {
		$html    = wpautop( wp_kses_post( strip_shortcodes( $post->post_content ) ) );
		$html    = str_replace( array( '\\', ';', ',', "\r\n", "\n", "\r" ), array( '\\\\', '\;', '\,', '\n', '\n', '' ), $html );
		$lines[] = 'X-ALT-DESC;FMTTYPE=text/html:' . $html;
	}
	$lines[] = 'URL:' . get_permalink( $id );

	if ( 'cancelled' === $event['status'] ) {
		$lines[] = 'STATUS:CANCELLED';
	} else {
		$lines[] = 'STATUS:CONFIRMED';
	}

	// Venue details.
	if ( $card['venue'] ) {
		$venue_id = (int) $card['venue']->term_id;
		$lat      = get_term_meta( $venue_id, 'bcal_lat', true );
		$lng      = get_term_meta( $venue_id, 'bcal_lng', true );
		if ( is_numeric( $lat ) && is_numeric( $lng ) ) {
			$lines[] = 'GEO:' . round( (float) $lat, 6 ) . ';' . round( (float) $lng, 6 );
		}
		$lines[] = 'X-BCAL-VENUE:' . bcal_ics_escape( $card['venue']->name );
		$street  = (string) get_term_meta( $venue_id, 'bcal_address', true );
		$postal  = (string) get_term_meta( $venue_id, 'bcal_postal', true );
		if ( '' !== $street ) {
			$lines[] = 'X-BCAL-ADDRESS:' . bcal_ics_escape( $street );
		}
		if ( '' !== $postal ) {
			$lines[] = 'X-BCAL-POSTAL:' . bcal_ics_escape( $postal );
		}
	}
	if ( $card['city'] ) {
		$lines[] = 'X-BCAL-CITY:' . bcal_ics_escape( $card['city']->name );
	}

	// Organizers and categories.
	$organizers = wp_get_object_terms( $id, 'bcal_organizer' );
	if ( ! is_wp_error( $organizers ) && $organizers ) {
		$org = $organizers[0];
		$url = (string) get_term_meta( $org->term_id, 'bcal_url', true );
		$cn  = str_replace( array( '"', "\r", "\n" ), array( "'", '', '' ), wp_strip_all_tags( html_entity_decode( $org->name, ENT_QUOTES, 'UTF-8' ) ) );
		if ( preg_match( '#^https?://#i', $url ) ) {
			$lines[] = 'ORGANIZER;CN="' . $cn . '":' . esc_url_raw( $url );
		}
		$lines[] = 'X-BCAL-ORGANIZER:' . bcal_ics_escape( $org->name );
	}
	$categories = wp_get_object_terms( $id, 'bcal_category', array( 'fields' => 'names' ) );
	if ( ! is_wp_error( $categories ) && $categories ) {
		$lines[] = 'CATEGORIES:' . implode( ',', array_map( 'bcal_ics_escape', $categories ) );
	}

	// Image.
	$thumb = get_post_thumbnail_id( $id );
	if ( $thumb ) {
		$src  = wp_get_attachment_image_url( $thumb, 'large' );
		$mime = get_post_mime_type( $thumb );
		if ( $src ) {
			$lines[] = 'IMAGE;VALUE=URI;DISPLAY=BADGE:' . $src;
			$lines[] = 'ATTACH;FMTTYPE=' . ( $mime ? $mime : 'image/jpeg' ) . ':' . $src;
		}
	}

	// Online, tickets and price.
	if ( $event['online_url'] ) {
		$lines[] = 'CONFERENCE;VALUE=URI;FEATURE=VIDEO:' . esc_url_raw( $event['online_url'] );
		$lines[] = 'X-BCAL-ONLINE:' . esc_url_raw( $event['online_url'] );
	}
	if ( $event['ticket_url'] ) {
		$lines[] = 'X-BCAL-TICKETS:' . esc_url_raw( $event['ticket_url'] );
	}
	if ( '' !== $event['price'] ) {
		$lines[] = 'X-BCAL-PRICE:' . bcal_ics_escape( $event['price'] );
		if ( $event['currency'] ) {
			$lines[] = 'X-BCAL-CURRENCY:' . bcal_ics_escape( $event['currency'] );
		}
	}
	if ( $event['status'] && 'scheduled' !== $event['status'] ) {
		$lines[] = 'X-BCAL-STATUS:' . bcal_ics_escape( $event['status'] );
	}

	$lines[] = 'END:VEVENT';

	return $lines;
}

/**
 * First occurrence and series data of an event, for exporting it whole.
 *
 * @param int   $id    Event ID.
 * @param array $event Event data.
 * @return array array( row, series )
 */
function bcal_ics_series( $id, $event ) {
	$end = $event['end_effective'] ? $event['end_effective'] : substr( $event['start'], 0, 10 ) . ' 23:59:59';
	$row = (object) array(
		'event_id' => $id,
		'start_dt' => $event['start'],
		'end_dt'   => $end,
		'all_day'  => $event['all_day'] ? 1 : 0,
		'featured' => 0,
	);
	$series = array(
		'rrule'   => $event['rrule'],
		'exrule'  => $event['exrule'],
		'rdates'  => $event['rdates'],
		'exdates' => $event['exdates'],
	);
	return array( $row, $series );
}

/**
 * Serves ICS files.
 */
function bcal_serve_ics() {
	$request = get_query_var( 'bcal_ics' );
	if ( '' === $request || null === $request || ! bcal_opt( 'ics' ) ) {
		return;
	}

	$lines = array(
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'PRODID:-//Bearius Calendar//' . BCAL_VERSION . '//EN',
		'CALSCALE:GREGORIAN',
		'METHOD:PUBLISH',
		'X-WR-CALNAME:' . bcal_ics_escape( get_bloginfo( 'name' ) ),
	);

	$filename = 'events.ics';

	if ( 'feed' === $request ) {
		// The feed is public and not covered by page caches: the finished file
		// is kept for a while and dropped when events change.
		$locale = determine_locale();
		$cached = get_transient( BCAL_ICS_FEED_CACHE );
		if ( is_array( $cached ) && isset( $cached[ $locale ] ) && is_string( $cached[ $locale ] ) ) {
			bcal_ics_send( $cached[ $locale ], $filename );
		}

		// Recurring events go out once, as a series; other events as they are.
		$rows = BCal_Query::get( array( 'limit' => 300 ) );
		$done = array();
		foreach ( $rows as $row ) {
			$id = (int) $row->event_id;
			if ( isset( $done[ $id ] ) ) {
				continue;
			}
			$event = bcal_get_event( $id );
			if ( bcal_is_recurring( $event ) && $event['start'] ) {
				$done[ $id ] = true;
				list( $first, $series ) = bcal_ics_series( $id, $event );
				$lines = array_merge( $lines, bcal_ics_vevent( $first, $series ) );
			} else {
				$lines = array_merge( $lines, bcal_ics_vevent( $row ) );
			}
		}
	} else {
		$id   = absint( $request );
		$post = get_post( $id );
		if ( ! $post || BCAL_PT !== $post->post_type || 'publish' !== $post->post_status ) {
			status_header( 404 );
			exit;
		}
		$event = bcal_get_event( $id );
		if ( ! $event['start'] ) {
			status_header( 404 );
			exit;
		}

		// One date of a recurring event: export just that occurrence.
		$date = isset( $_GET['bcal_date'] ) ? sanitize_text_field( wp_unslash( $_GET['bcal_date'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$one  = null;
		if ( bcal_is_recurring( $event ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			$found = BCal_Query::get(
				array(
					'event'          => $id,
					'day'            => $date,
					'limit'          => 1,
					'include_hidden' => true,
				)
			);
			$one   = $found ? $found[0] : null;
		}

		if ( $one ) {
			$lines = array_merge( $lines, bcal_ics_vevent( $one, array(), true ) );
		} else {
			list( $first, $series ) = bcal_ics_series( $id, $event );
			$lines = array_merge( $lines, bcal_ics_vevent( $first, bcal_is_recurring( $event ) ? $series : array(), true ) );
		}

		$filename = sanitize_file_name( $post->post_name ? $post->post_name : 'event' ) . '.ics';
	}

	$lines[] = 'END:VCALENDAR';

	$output = '';
	foreach ( $lines as $line ) {
		$output .= bcal_ics_fold( $line );
	}

	if ( 'feed' === $request ) {
		$cached            = get_transient( BCAL_ICS_FEED_CACHE );
		$cached            = is_array( $cached ) ? $cached : array();
		$cached[ $locale ] = $output;
		set_transient( BCAL_ICS_FEED_CACHE, $cached, 15 * MINUTE_IN_SECONDS );
	}

	bcal_ics_send( $output, $filename );
}
add_action( 'template_redirect', 'bcal_serve_ics', 1 );

/**
 * Sends a calendar file and ends the request.
 *
 * @param string $output   File body.
 * @param string $filename File name.
 */
function bcal_ics_send( $output, $filename ) {
	nocache_headers();
	header( 'Content-Type: text/calendar; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
	header( 'X-Robots-Tag: noindex, nofollow' );
	echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Body of a text/calendar file, not HTML; every value is escaped for iCalendar when the file is built.
	exit;
}
