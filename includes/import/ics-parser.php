<?php
/**
 * iCalendar (.ics) parser.
 *
 * Reads the file line by line (low memory, large feeds are fine), unfolds
 * lines, understands parameters, time zones (IANA names, Windows names and
 * the prefixes some generators add), all-day dates, durations, repeat rules,
 * extra and skipped dates and changed single occurrences.
 *
 * Parsing writes raw events; they are normalized later, in batches, with
 * the calendar-wide details (time zones) known.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * iCalendar parser.
 */
class BCal_ICS_Parser {

	/**
	 * Reads a file and passes each raw event to a callback.
	 *
	 * @param string   $path     File path.
	 * @param callable $callback Receives array of array( name, params, value ).
	 * @param int      $max      Maximum number of events.
	 * @return array { ok, calendar, events, truncated }
	 */
	public static function parse_file( $path, $callback, $max = 20000 ) {
		$result = array(
			'ok'        => false,
			'calendar'  => array(
				'props' => array(),
				'tz'    => array(),
			),
			'events'    => 0,
			'truncated' => false,
		);

		$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $handle ) {
			return $result;
		}

		$stack   = array();
		$event   = null;
		$tzone   = null;
		$current = null;
		$first   = true;

		$handle_line = function ( $line ) use ( &$stack, &$event, &$tzone, &$result, $callback, $max ) {
			$prop = self::split_line( $line );
			if ( ! $prop ) {
				return true;
			}
			list( $name, $params, $value ) = $prop;

			if ( 'BEGIN' === $name ) {
				$component = strtoupper( trim( $value ) );
				$stack[]   = $component;
				if ( 'VCALENDAR' === $component ) {
					$result['ok'] = true;
				} elseif ( 'VEVENT' === $component ) {
					$event = array();
				} elseif ( 'VTIMEZONE' === $component ) {
					$tzone = array(
						'id'  => '',
						'loc' => '',
					);
				}
				return true;
			}

			if ( 'END' === $name ) {
				$component = strtoupper( trim( $value ) );
				array_pop( $stack );
				if ( 'VEVENT' === $component && null !== $event ) {
					if ( $result['events'] >= $max ) {
						$result['truncated'] = true;
						$event               = null;
						return false;
					}
					call_user_func( $callback, $event );
					++$result['events'];
					$event = null;
				} elseif ( 'VTIMEZONE' === $component && $tzone ) {
					if ( '' !== $tzone['id'] ) {
						$result['calendar']['tz'][ $tzone['id'] ] = '' !== $tzone['loc'] ? $tzone['loc'] : $tzone['id'];
					}
					$tzone = null;
				}
				return true;
			}

			$top = $stack ? end( $stack ) : '';
			if ( 'VEVENT' === $top && null !== $event ) {
				if ( count( $event ) < 400 ) {
					$event[] = array( $name, $params, $value );
				}
			} elseif ( 'VTIMEZONE' === $top && $tzone ) {
				if ( 'TZID' === $name ) {
					$tzone['id'] = trim( $value );
				} elseif ( 'X-LIC-LOCATION' === $name ) {
					$tzone['loc'] = trim( $value );
				}
			} elseif ( 'VCALENDAR' === $top ) {
				if ( in_array( $name, array( 'PRODID', 'X-WR-CALNAME', 'NAME', 'X-WR-TIMEZONE', 'X-WR-CALDESC', 'REFRESH-INTERVAL', 'X-PUBLISHED-TTL' ), true ) ) {
					$result['calendar']['props'][ $name ] = self::unescape( $value );
				}
			}
			return true;
		};

		while ( false !== ( $raw = fgets( $handle ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition
			if ( $first ) {
				// Byte order mark.
				$raw   = preg_replace( '/^\xEF\xBB\xBF/', '', $raw );
				$first = false;
			}
			$raw = rtrim( $raw, "\r\n" );
			if ( '' !== $raw && ( ' ' === $raw[0] || "\t" === $raw[0] ) ) {
				if ( null !== $current ) {
					$current .= substr( $raw, 1 );
				}
				continue;
			}
			if ( null !== $current && false === $handle_line( $current ) ) {
				$current = null;
				break;
			}
			$current = '' === $raw ? null : $raw;
		}
		if ( null !== $current ) {
			$handle_line( $current );
		}

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return $result;
	}

	/**
	 * Splits a content line into name, parameters and value.
	 *
	 * @param string $line Unfolded line.
	 * @return array|null
	 */
	public static function split_line( $line ) {
		$len    = strlen( $line );
		$quoted = false;
		$colon  = -1;
		for ( $i = 0; $i < $len; $i++ ) {
			$char = $line[ $i ];
			if ( '"' === $char ) {
				$quoted = ! $quoted;
			} elseif ( ':' === $char && ! $quoted ) {
				$colon = $i;
				break;
			}
		}
		if ( $colon < 1 ) {
			return null;
		}

		$head  = substr( $line, 0, $colon );
		$value = (string) substr( $line, $colon + 1 );

		$parts  = array();
		$buffer = '';
		$quoted = false;
		$hlen   = strlen( $head );
		for ( $i = 0; $i < $hlen; $i++ ) {
			$char = $head[ $i ];
			if ( '"' === $char ) {
				$quoted  = ! $quoted;
				$buffer .= $char;
			} elseif ( ';' === $char && ! $quoted ) {
				$parts[] = $buffer;
				$buffer  = '';
			} else {
				$buffer .= $char;
			}
		}
		$parts[] = $buffer;

		$name = strtoupper( trim( (string) array_shift( $parts ) ) );
		$dot  = strrpos( $name, '.' );
		if ( false !== $dot ) {
			// Grouped properties such as "item1.X-ABLABEL".
			$name = substr( $name, $dot + 1 );
		}
		if ( '' === $name || ! preg_match( '/^[A-Z0-9-]+$/', $name ) ) {
			return null;
		}

		$params = array();
		foreach ( $parts as $part ) {
			$pair = explode( '=', $part, 2 );
			if ( 2 !== count( $pair ) ) {
				continue;
			}
			$key            = strtoupper( trim( $pair[0] ) );
			$params[ $key ] = trim( $pair[1], " \t\"" );
		}

		return array( $name, $params, $value );
	}

	/**
	 * Unescapes a TEXT value.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function unescape( $text ) {
		return strtr(
			(string) $text,
			array(
				'\\\\' => '\\',
				'\\n'  => "\n",
				'\\N'  => "\n",
				'\\,'  => ',',
				'\\;'  => ';',
			)
		);
	}

	/**
	 * Splits a list value on commas that are not escaped.
	 *
	 * @param string $value Value.
	 * @return array Unescaped items.
	 */
	public static function split_list( $value ) {
		$items = preg_split( '/(?<!\\\\),/', (string) $value );
		$out   = array();
		foreach ( (array) $items as $item ) {
			$item = trim( self::unescape( $item ) );
			if ( '' !== $item ) {
				$out[] = $item;
			}
		}
		return $out;
	}

	/**
	 * Resolves a TZID to a PHP time zone.
	 *
	 * @param string $tzid     TZID.
	 * @param array  $calendar Calendar details (tz map from VTIMEZONE).
	 * @return DateTimeZone|null
	 */
	public static function zone( $tzid, $calendar = array() ) {
		static $valid = null;
		static $cache = array();

		$tzid = trim( (string) $tzid, " \t\"" );
		if ( '' === $tzid ) {
			return null;
		}
		if ( isset( $cache[ $tzid ] ) ) {
			return $cache[ $tzid ] ? new DateTimeZone( $cache[ $tzid ] ) : null;
		}
		if ( null === $valid ) {
			$valid = array_flip( DateTimeZone::listIdentifiers() );
		}

		$candidates = array( $tzid );
		if ( ! empty( $calendar['tz'][ $tzid ] ) ) {
			array_unshift( $candidates, $calendar['tz'][ $tzid ] );
		}
		// Prefixes such as "/freeassociation.sourceforge.net/Tzfile/Europe/Warsaw".
		$segments = array_values( array_filter( explode( '/', $tzid ), 'strlen' ) );
		$count    = count( $segments );
		if ( $count >= 2 ) {
			$candidates[] = $segments[ $count - 2 ] . '/' . $segments[ $count - 1 ];
		}
		if ( $count >= 3 ) {
			$candidates[] = $segments[ $count - 3 ] . '/' . $segments[ $count - 2 ] . '/' . $segments[ $count - 1 ];
		}
		$windows = self::windows_zones();
		if ( isset( $windows[ $tzid ] ) ) {
			$candidates[] = $windows[ $tzid ];
		}
		if ( in_array( strtoupper( $tzid ), array( 'UTC', 'GMT', 'Z', 'ETC/UTC' ), true ) ) {
			$candidates[] = 'UTC';
		}

		foreach ( $candidates as $candidate ) {
			if ( isset( $valid[ $candidate ] ) || 'UTC' === $candidate ) {
				$cache[ $tzid ] = $candidate;
				return new DateTimeZone( $candidate );
			}
		}
		$cache[ $tzid ] = '';
		return null;
	}

	/**
	 * Common Windows time zone names used by Outlook and Exchange.
	 *
	 * @return array
	 */
	private static function windows_zones() {
		return array(
			'Central European Standard Time' => 'Europe/Warsaw',
			'Central Europe Standard Time'   => 'Europe/Budapest',
			'W. Europe Standard Time'        => 'Europe/Berlin',
			'Romance Standard Time'          => 'Europe/Paris',
			'GMT Standard Time'              => 'Europe/London',
			'Greenwich Standard Time'        => 'Atlantic/Reykjavik',
			'E. Europe Standard Time'        => 'Europe/Chisinau',
			'FLE Standard Time'              => 'Europe/Kiev',
			'GTB Standard Time'              => 'Europe/Bucharest',
			'Russian Standard Time'          => 'Europe/Moscow',
			'Eastern Standard Time'          => 'America/New_York',
			'Central Standard Time'          => 'America/Chicago',
			'Mountain Standard Time'         => 'America/Denver',
			'Pacific Standard Time'          => 'America/Los_Angeles',
			'UTC'                            => 'UTC',
		);
	}

	/**
	 * Converts a date or date-time value to the site time zone.
	 *
	 * @param string $value    Value.
	 * @param array  $params   Parameters (VALUE, TZID).
	 * @param array  $calendar Calendar details.
	 * @return array|null array( local "Y-m-d H:i:s", date_only ) or null.
	 */
	public static function datetime( $value, $params, $calendar ) {
		$value = strtoupper( trim( (string) $value ) );
		$site  = wp_timezone();

		$date_only = ( isset( $params['VALUE'] ) && 'DATE' === strtoupper( $params['VALUE'] ) ) || preg_match( '/^\d{8}$/', $value );
		if ( $date_only ) {
			if ( ! preg_match( '/^(\d{4})(\d{2})(\d{2})/', $value, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
				return null;
			}
			return array( $m[1] . '-' . $m[2] . '-' . $m[3] . ' 00:00:00', true );
		}

		if ( ! preg_match( '/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})?(Z)?$/', $value, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return null;
		}
		$stamp = sprintf( '%s-%s-%s %s:%s:%s', $m[1], $m[2], $m[3], $m[4], $m[5], isset( $m[6] ) && '' !== $m[6] ? $m[6] : '00' );
		// The calendar works with minutes; seconds are dropped after conversion.

		if ( ! empty( $m[7] ) ) {
			$zone = new DateTimeZone( 'UTC' );
		} elseif ( ! empty( $params['TZID'] ) ) {
			$zone = self::zone( $params['TZID'], $calendar );
		} else {
			$zone = null;
		}
		if ( ! $zone && ! empty( $calendar['props']['X-WR-TIMEZONE'] ) ) {
			$zone = self::zone( $calendar['props']['X-WR-TIMEZONE'], $calendar );
		}
		if ( ! $zone ) {
			$zone = $site;
		}

		try {
			$date = new DateTimeImmutable( $stamp, $zone );
		} catch ( Exception $e ) {
			return null;
		}
		return array( $date->setTimezone( $site )->format( 'Y-m-d H:i:00' ), false );
	}

	/**
	 * Length of an iCalendar DURATION in seconds.
	 *
	 * @param string $value Value such as PT1H30M or P1D.
	 * @return int|null
	 */
	public static function duration( $value ) {
		if ( ! preg_match( '/^([+-])?P(?:(\d+)W)?(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?)?$/', strtoupper( trim( (string) $value ) ), $m ) ) {
			return null;
		}
		$seconds = ( isset( $m[2] ) ? (int) $m[2] : 0 ) * WEEK_IN_SECONDS
			+ ( isset( $m[3] ) ? (int) $m[3] : 0 ) * DAY_IN_SECONDS
			+ ( isset( $m[4] ) ? (int) $m[4] : 0 ) * HOUR_IN_SECONDS
			+ ( isset( $m[5] ) ? (int) $m[5] : 0 ) * MINUTE_IN_SECONDS
			+ ( isset( $m[6] ) ? (int) $m[6] : 0 );
		return ( isset( $m[1] ) && '-' === $m[1] ) ? -$seconds : $seconds;
	}

	/**
	 * Whether a text looks like HTML.
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	public static function looks_like_html( $text ) {
		return (bool) preg_match( '/<(p|br|a|div|span|strong|b|em|i|ul|ol|li|h[1-6]|img)\b[^>]*>/i', (string) $text );
	}

	/**
	 * Turns a raw event into a normalized record.
	 *
	 * @param array $raw      Raw properties.
	 * @param array $calendar Calendar details.
	 * @return array Record; contains "error" when unusable.
	 */
	public static function normalize( $raw, $calendar ) {
		$props = array();
		foreach ( (array) $raw as $prop ) {
			if ( is_array( $prop ) && 3 === count( $prop ) ) {
				$props[ $prop[0] ][] = array( (array) $prop[1], (string) $prop[2] );
			}
		}

		$first = function ( $name ) use ( $props ) {
			return isset( $props[ $name ][0] ) ? $props[ $name ][0] : null;
		};
		$text  = function ( $name, $max = 0 ) use ( $first ) {
			$prop = $first( $name );
			if ( ! $prop ) {
				return '';
			}
			$value = trim( self::unescape( $prop[1] ) );
			if ( $max && function_exists( 'mb_substr' ) ) {
				$value = mb_substr( $value, 0, $max );
			}
			return $value;
		};

		$summary = $text( 'SUMMARY', 300 );
		$uid     = $text( 'UID', 500 );

		$record = array(
			'uid'           => $uid,
			'recurrence_id' => '',
			'sequence'      => (int) $text( 'SEQUENCE' ),
			'last_modified' => $text( 'LAST-MODIFIED' ),
			'summary'       => $summary,
			'description'   => $text( 'DESCRIPTION', 100000 ),
			'html'          => '',
			'start'         => '',
			'end'           => '',
			'all_day'       => false,
			'rrule'         => '',
			'rdates'        => array(),
			'exdates'       => array(),
			'exrule'        => '',
			'location'      => $text( 'LOCATION', 500 ),
			'geo'           => array(),
			'organizer'     => array(),
			'categories'    => array(),
			'url'           => '',
			'status'        => strtoupper( $text( 'STATUS' ) ),
			'class'         => strtoupper( $text( 'CLASS' ) ),
			'images'        => array(),
			'conference'    => '',
			'x'             => array(),
		);

		$dtstart = $first( 'DTSTART' );
		$start   = $dtstart ? self::datetime( $dtstart[1], $dtstart[0], $calendar ) : null;
		if ( ! $start ) {
			$record['error'] = 'no_date';
			return $record;
		}
		$record['start']   = $start[0];
		$record['all_day'] = $start[1];

		if ( '' === $record['uid'] ) {
			// Some generators leave out the UID: a stable one from the content.
			$record['uid'] = 'bcal-' . md5( $summary . '|' . $dtstart[1] . '|' . $record['location'] );
		}

		// End.
		$end     = '';
		$dtend   = $first( 'DTEND' );
		$dur     = $first( 'DURATION' );
		$start_d = date_create_immutable( $record['start'], wp_timezone() );
		if ( $dtend ) {
			$parsed = self::datetime( $dtend[1], $dtend[0], $calendar );
			$end    = $parsed ? $parsed[0] : '';
		} elseif ( $dur && $start_d ) {
			$seconds = self::duration( $dur[1] );
			if ( null !== $seconds && $seconds > 0 ) {
				$end = $start_d->modify( '+' . $seconds . ' seconds' )->format( 'Y-m-d H:i:s' );
			}
		}
		if ( $record['all_day'] ) {
			// DTEND of an all-day event is exclusive: the last day is the day before.
			$last = '';
			if ( $end ) {
				$end_d = date_create_immutable( substr( $end, 0, 10 ) . ' 00:00:00', wp_timezone() );
				$last  = $end_d ? $end_d->modify( '-1 day' )->format( 'Y-m-d' ) : '';
			}
			$record['end'] = ( $last && $last > substr( $record['start'], 0, 10 ) ) ? $last . ' 23:59:00' : '';
		} else {
			$record['end'] = ( $end && $end > $record['start'] ) ? $end : '';
		}

		// Repeat.
		$rrule = $first( 'RRULE' );
		if ( $rrule ) {
			$record['rrule'] = strtoupper( trim( $rrule[1] ) );
		}
		$exrule = $first( 'EXRULE' );
		if ( $exrule ) {
			$record['exrule'] = strtoupper( trim( $exrule[1] ) );
		}
		foreach ( array( 'RDATE' => 'rdates', 'EXDATE' => 'exdates' ) as $name => $key ) {
			if ( empty( $props[ $name ] ) ) {
				continue;
			}
			foreach ( $props[ $name ] as $prop ) {
				foreach ( explode( ',', $prop[1] ) as $item ) {
					$item   = strtok( trim( $item ), '/' ); // RDATE periods: keep the start.
					$parsed = self::datetime( (string) $item, $prop[0], $calendar );
					if ( $parsed ) {
						$record[ $key ][] = 'exdates' === $key ? substr( $parsed[0], 0, 10 ) : $parsed[0];
					}
				}
			}
			$record[ $key ] = array_values( array_unique( $record[ $key ] ) );
			sort( $record[ $key ] );
		}

		$rid = $first( 'RECURRENCE-ID' );
		if ( $rid ) {
			$parsed                  = self::datetime( $rid[1], $rid[0], $calendar );
			$record['recurrence_id'] = $parsed ? $parsed[0] : '';
		}

		// Description as HTML.
		$alt = $first( 'X-ALT-DESC' );
		if ( $alt && ( empty( $alt[0]['FMTTYPE'] ) || false !== stripos( $alt[0]['FMTTYPE'], 'html' ) ) ) {
			$record['html'] = self::unescape( $alt[1] );
		} elseif ( self::looks_like_html( $record['description'] ) ) {
			$record['html'] = $record['description'];
		}

		// Place.
		$geo = $first( 'GEO' );
		if ( $geo && preg_match( '/^\s*(-?\d+(?:\.\d+)?)\s*[;,]\s*(-?\d+(?:\.\d+)?)\s*$/', $geo[1], $m ) ) {
			$lat = (float) $m[1];
			$lng = (float) $m[2];
			if ( abs( $lat ) <= 90 && abs( $lng ) <= 180 ) {
				$record['geo'] = array( $lat, $lng );
			}
		}

		$org = $first( 'ORGANIZER' );
		if ( $org ) {
			$email = preg_replace( '/^mailto:/i', '', trim( $org[1] ) );
			$record['organizer'] = array(
				'name'  => isset( $org[0]['CN'] ) ? self::unescape( $org[0]['CN'] ) : '',
				'url'   => isset( $org[0]['DIR'] ) && preg_match( '#^https?://#i', $org[0]['DIR'] ) ? $org[0]['DIR'] : ( preg_match( '#^https?://#i', trim( $org[1] ) ) ? trim( $org[1] ) : '' ),
				'email' => is_email( $email ) ? $email : '',
			);
		}

		if ( ! empty( $props['CATEGORIES'] ) ) {
			foreach ( $props['CATEGORIES'] as $prop ) {
				foreach ( self::split_list( $prop[1] ) as $category ) {
					$record['categories'][] = $category;
				}
			}
			$record['categories'] = array_slice( array_values( array_unique( $record['categories'] ) ), 0, 20 );
		}

		$url = trim( $text( 'URL' ) );
		if ( preg_match( '#^https?://#i', $url ) ) {
			$record['url'] = esc_url_raw( $url );
		}

		// Images: ATTACH with an image type or an image file, IMAGE (RFC 7986).
		foreach ( array( 'IMAGE', 'ATTACH' ) as $name ) {
			if ( empty( $props[ $name ] ) ) {
				continue;
			}
			foreach ( $props[ $name ] as $prop ) {
				$value = trim( $prop[1] );
				if ( ! preg_match( '#^https?://#i', $value ) ) {
					continue;
				}
				$type     = isset( $prop[0]['FMTTYPE'] ) ? strtolower( $prop[0]['FMTTYPE'] ) : '';
				$is_image = 'IMAGE' === $name || 0 === strpos( $type, 'image/' ) || preg_match( '/\.(jpe?g|png|gif|webp|avif)(\?|$)/i', $value );
				if ( $is_image ) {
					$record['images'][] = esc_url_raw( $value );
				}
			}
		}
		$record['images'] = array_slice( array_values( array_unique( $record['images'] ) ), 0, 5 );

		$conference = $first( 'CONFERENCE' );
		if ( $conference && preg_match( '#^https?://#i', trim( $conference[1] ) ) ) {
			$record['conference'] = esc_url_raw( trim( $conference[1] ) );
		}

		// Extra properties, read by source profiles (price, tickets and more).
		foreach ( $props as $name => $list ) {
			if ( 0 === strpos( $name, 'X-' ) && 'X-ALT-DESC' !== $name && count( $record['x'] ) < 40 ) {
				$value = self::unescape( $list[0][1] );
				if ( function_exists( 'mb_substr' ) ) {
					$value = mb_substr( $value, 0, 2000 );
				}
				$record['x'][ $name ] = $value;
			}
		}

		return $record;
	}
}
