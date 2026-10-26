<?php
/**
 * Import from .ics files and subscriptions.
 *
 * Phases: fetch (download, or take the uploaded file) -> parse (stream the
 * calendar into a line-per-event work file) -> events (batches) -> removed
 * (subscriptions: events gone from the source) -> media (event pages and
 * images, slowest, in the background) -> finish (date index).
 *
 * Events are recognised by their UID, so running an import again updates
 * events instead of adding duplicates. Fields edited by hand are kept.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * .ics source.
 */
class BCal_Import_ICS {

	/**
	 * Default options of an .ics import or subscription.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'status_new'       => 'publish',
			'on_removed'       => 'keep',
			'images'           => 0,
			'rights'           => array(),
			'credit'           => 1,
			'enrich'           => 0,
			'keep_images'      => 0,
			'seo'              => 'none',
			'show_source'      => 1,
			'default_category' => 0,
			'default_city'     => 0,
			'cat_new'          => 'create',
			'cat_map'          => array(),
			'include'          => '',
			'exclude'          => '', // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Keyword filter for imported events, not a query argument.
			'past'             => 0,
		);
	}

	/**
	 * Options in effect for a session: the subscription settings, or the
	 * options chosen for a one-time import.
	 *
	 * @param array $session Session.
	 * @return array
	 */
	public static function settings( $session ) {
		$settings = self::defaults();
		if ( '' !== $session['feed'] ) {
			$feed = BCal_Import_Feeds::get( $session['feed'] );
			if ( $feed ) {
				$settings = array_merge( $settings, $feed );
			}
		} else {
			$settings = array_merge( $settings, (array) $session['options'] );
		}
		// Downloading images needs a confirmation of the rights.
		if ( ! empty( $settings['images'] ) && empty( $settings['rights'] ) ) {
			$settings['images'] = 0;
		}
		return $settings;
	}

	/**
	 * One batch of work.
	 *
	 * @param array $session  Session (by reference).
	 * @param float $deadline Deadline.
	 * @return bool True when more remain.
	 */
	public static function step( &$session, $deadline ) {
		$settings = self::settings( $session );
		$dir      = BCal_Import::work_dir();
		if ( ! $dir ) {
			throw new Exception( esc_html__( 'The uploads folder is not writable.', 'bearius-calendar' ) );
		}
		$ics   = $dir . $session['id'] . '.ics';
		$jsonl = $dir . $session['id'] . '.jsonl';
		$mode  = isset( $session['options']['mode'] ) ? $session['options']['mode'] : 'url';

		if ( '' === $session['phase'] ) {
			$session['phase'] = 'purge' === $mode ? 'purge' : 'fetch';
		}

		while ( microtime( true ) < $deadline && ! BCal_Import::memory_tight() ) {
			switch ( $session['phase'] ) {
				case 'fetch':
					$result = self::fetch( $session, $ics, $mode );
					if ( 'not_modified' === $result ) {
						$session['message'] = 'not_modified';
						self::feed_state( $session, true );
						return false;
					}
					if ( true !== $result ) {
						return self::fail( $session, '' );
					}
					$session['phase'] = 'parse';
					break;

				case 'parse':
					if ( ! self::parse( $session, $ics, $jsonl ) ) {
						return self::fail( $session, '' );
					}
					$session['phase'] = 'events';
					break;

				case 'events':
					if ( ! self::events( $session, $settings, $jsonl, $deadline ) ) {
						$session['phase'] = '' !== $session['feed'] ? 'removed' : 'media';
						unset( $session['cursor']['id'] );
					}
					break;

				case 'removed':
					if ( ! self::removed( $session, $settings, $deadline ) ) {
						$session['phase'] = 'media';
					}
					break;

				case 'media':
					if ( ! self::media_batch( $session, $settings, $deadline ) ) {
						$session['phase'] = 'finish';
					}
					break;

				case 'finish':
					if ( ! BCal_Import::sync_logged( $session, $deadline ) ) {
						self::feed_state( $session, false );
						BCal_Import::cleanup_files( $session );
						return false;
					}
					break;

				case 'purge':
					return self::purge( $session, $deadline );

				default:
					return false;
			}
		}
		return true;
	}

	/**
	 * Marks a session as failed.
	 *
	 * @param array  $session Session (by reference).
	 * @param string $message Message.
	 * @return bool False.
	 */
	private static function fail( &$session, $message ) {
		$session['status']   = 'failed';
		$session['finished'] = time();
		if ( $message ) {
			$session['message'] = $message;
		}
		self::feed_state( $session, false, true );
		BCal_Import::cleanup_files( $session );
		return false;
	}

	/**
	 * Downloads the calendar, or takes the uploaded file.
	 *
	 * @param array  $session Session (by reference).
	 * @param string $ics     Target path.
	 * @param string $mode    url|file.
	 * @return bool|string True, false or "not_modified".
	 */
	private static function fetch( &$session, $ics, $mode ) {
		if ( 'file' === $mode ) {
			$source = BCal_Import::work_dir() . wp_basename( (string) $session['options']['file'] );
			if ( file_exists( $source ) && ! file_exists( $ics ) ) {
				rename( $source, $ics ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
			if ( ! file_exists( $ics ) ) {
				BCal_Import::warn( $session, 'parse_failed' );
				return false;
			}
			return self::looks_like_calendar( $ics, $session );
		}

		$url = self::feed_url( $session );
		if ( ! $url ) {
			BCal_Import::warn( $session, 'fetch_failed' );
			return false;
		}

		$headers = array( 'Accept' => 'text/calendar, text/plain;q=0.8, */*;q=0.5' );
		$feed    = '' !== $session['feed'] ? BCal_Import_Feeds::get( $session['feed'] ) : null;
		if ( $feed && empty( $session['options']['force'] ) ) {
			if ( ! empty( $feed['state']['etag'] ) ) {
				$headers['If-None-Match'] = $feed['state']['etag'];
			}
			if ( ! empty( $feed['state']['modified'] ) ) {
				$headers['If-Modified-Since'] = $feed['state']['modified'];
			}
		}

		$response = BCal_Import::remote_get(
			$url,
			array(
				'timeout'             => 30,
				'redirection'         => 5,
				'stream'              => true,
				'filename'            => $ics,
				'limit_response_size' => 20 * MB_IN_BYTES,
				'headers'             => $headers,
				'user-agent'          => 'Mozilla/5.0 (compatible; BeariusCalendar/' . BCAL_VERSION . ')',
			)
		);

		if ( is_wp_error( $response ) ) {
			BCal_Import::warn( $session, 'fetch_failed', $response->get_error_message() );
			return false;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 304 === $code ) {
			if ( file_exists( $ics ) ) {
				wp_delete_file( $ics );
			}
			return 'not_modified';
		}
		if ( 200 !== $code ) {
			BCal_Import::warn( $session, 'fetch_failed', 'HTTP ' . $code );
			return false;
		}

		$session['cursor']['etag']     = (string) wp_remote_retrieve_header( $response, 'etag' );
		$session['cursor']['modified'] = (string) wp_remote_retrieve_header( $response, 'last-modified' );

		return self::looks_like_calendar( $ics, $session );
	}

	/**
	 * Address to download, webcal:// changed to https://.
	 *
	 * @param array $session Session.
	 * @return string
	 */
	public static function feed_url( $session ) {
		$url = isset( $session['options']['url'] ) ? (string) $session['options']['url'] : '';
		if ( '' === $url && '' !== $session['feed'] ) {
			$feed = BCal_Import_Feeds::get( $session['feed'] );
			$url  = $feed ? (string) $feed['url'] : '';
		}
		return self::normalize_url( $url );
	}

	/**
	 * Normalizes a calendar address.
	 *
	 * @param string $url Address.
	 * @return string Valid http(s) address or empty string.
	 */
	public static function normalize_url( $url ) {
		$url = trim( (string) $url );
		$url = preg_replace( '#^webcals?://#i', 'https://', $url );
		$url = esc_url_raw( $url, array( 'http', 'https' ) );
		return ( $url && wp_http_validate_url( $url ) ) ? $url : '';
	}

	/**
	 * Checks that a file starts like a calendar.
	 *
	 * @param string $path    Path.
	 * @param array  $session Session (by reference).
	 * @return bool
	 */
	private static function looks_like_calendar( $path, &$session ) {
		$head = (string) file_get_contents( $path, false, null, 0, 2048 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$head = preg_replace( '/^\xEF\xBB\xBF/', '', ltrim( $head ) );
		if ( 0 !== stripos( $head, 'BEGIN:VCALENDAR' ) ) {
			BCal_Import::warn( $session, 'parse_failed' );
			wp_delete_file( $path );
			return false;
		}
		return true;
	}

	/**
	 * Streams the calendar into the work file.
	 *
	 * @param array  $session Session (by reference).
	 * @param string $ics     Calendar path.
	 * @param string $jsonl   Work file path.
	 * @return bool
	 */
	private static function parse( &$session, $ics, $jsonl ) {
		$out = fopen( $jsonl, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $out || ! file_exists( $ics ) ) {
			BCal_Import::warn( $session, 'parse_failed' );
			return false;
		}
		$result = BCal_ICS_Parser::parse_file(
			$ics,
			function ( $raw ) use ( $out ) {
				$line = wp_json_encode( $raw );
				if ( $line ) {
					fwrite( $out, $line . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				}
			},
			20000
		);
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		wp_delete_file( $ics );

		if ( ! $result['ok'] ) {
			BCal_Import::warn( $session, 'parse_failed' );
			return false;
		}
		if ( $result['truncated'] ) {
			BCal_Import::warn( $session, 'too_many' );
		}

		$session['cursor']['cal']    = $result['calendar'];
		$session['cursor']['offset'] = 0;
		$session['total']            = (int) $result['events'];
		$session['done']             = 0;
		return true;
	}

	/**
	 * Processes events from the work file.
	 *
	 * @param array  $session  Session (by reference).
	 * @param array  $settings Options.
	 * @param string $jsonl    Work file.
	 * @param float  $deadline Deadline.
	 * @return bool True when more remain.
	 */
	private static function events( &$session, $settings, $jsonl, $deadline ) {
		$handle = file_exists( $jsonl ) ? fopen( $jsonl, 'rb' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $handle ) {
			return false;
		}
		fseek( $handle, (int) $session['cursor']['offset'] );
		$calendar = isset( $session['cursor']['cal'] ) ? (array) $session['cursor']['cal'] : array();

		while ( microtime( true ) < $deadline && ! BCal_Import::memory_tight() ) {
			$line = fgets( $handle );
			if ( false === $line ) {
				fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				return false;
			}
			$session['cursor']['offset'] = ftell( $handle );
			$raw                         = json_decode( $line, true );
			if ( is_array( $raw ) ) {
				self::process( BCal_ICS_Parser::normalize( $raw, $calendar ), $settings, $session );
			}
			++$session['done'];
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return true;
	}

	/**
	 * Key that identifies an event from a calendar.
	 *
	 * @param string $uid        UID.
	 * @param string $recurrence Local start of a changed occurrence, or empty.
	 * @return string
	 */
	public static function source_key( $uid, $recurrence = '' ) {
		$uid = preg_replace( '/[^\x21-\x7E]/', '', (string) $uid );
		if ( strlen( $uid ) > 150 ) {
			$uid = md5( $uid );
		}
		return 'ics:' . $uid . ( $recurrence ? '@' . preg_replace( '/[^0-9]/', '', substr( $recurrence, 0, 16 ) ) : '' );
	}

	/**
	 * Event imported earlier with a key.
	 *
	 * @param string $key Key.
	 * @return array { id, status } or empty array.
	 */
	private static function find_post( $key ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT p.ID, p.post_status FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_bcal_source_id' AND m.meta_value = %s AND p.post_type = %s LIMIT 1", $key, BCAL_PT ) ); // phpcs:ignore WordPress.DB
		return $row ? array(
			'id'     => (int) $row->ID,
			'status' => (string) $row->post_status,
		) : array();
	}

	/**
	 * First non-empty extra property.
	 *
	 * @param array $x     Extra properties.
	 * @param array $names Names.
	 * @return string
	 */
	private static function x( $x, $names ) {
		foreach ( $names as $name ) {
			if ( isset( $x[ $name ] ) && '' !== trim( (string) $x[ $name ] ) ) {
				return trim( (string) $x[ $name ] );
			}
		}
		return '';
	}

	/**
	 * Words of a keyword filter.
	 *
	 * @param string $list Comma or newline separated words.
	 * @return array
	 */
	private static function words( $list ) {
		$out = array();
		foreach ( preg_split( '/[\n,]+/', (string) $list ) as $word ) {
			$word = trim( function_exists( 'mb_strtolower' ) ? mb_strtolower( $word ) : strtolower( $word ) );
			if ( '' !== $word ) {
				$out[] = $word;
			}
		}
		return $out;
	}

	/**
	 * Imports one event.
	 *
	 * @param array $r        Normalized record.
	 * @param array $settings Options.
	 * @param array $session  Session (by reference).
	 */
	private static function process( $r, $settings, &$session ) {
		$sid = $session['id'];

		if ( ! empty( $r['error'] ) ) {
			BCal_Import::warn( $session, 'no_date', isset( $r['summary'] ) ? $r['summary'] : '' );
			BCal_Import::count( $session, 'skipped' );
			return;
		}
		if ( in_array( $r['class'], array( 'PRIVATE', 'CONFIDENTIAL' ), true ) ) {
			BCal_Import::warn( $session, 'private' );
			BCal_Import::count( $session, 'skipped' );
			return;
		}

		// Range of the source, used to find events removed from it.
		if ( ! isset( $session['cursor']['min'] ) || $r['start'] < $session['cursor']['min'] ) {
			$session['cursor']['min'] = $r['start'];
		}
		if ( ! isset( $session['cursor']['max'] ) || $r['start'] > $session['cursor']['max'] ) {
			$session['cursor']['max'] = $r['start'];
		}

		// Categories seen, for the mapping screen.
		foreach ( $r['categories'] as $name ) {
			if ( ! isset( $session['cursor']['cats'][ $name ] ) && count( isset( $session['cursor']['cats'] ) ? $session['cursor']['cats'] : array() ) >= 200 ) {
				continue;
			}
			$session['cursor']['cats'][ $name ] = isset( $session['cursor']['cats'][ $name ] ) ? $session['cursor']['cats'][ $name ] + 1 : 1;
		}

		$key       = self::source_key( $r['uid'], $r['recurrence_id'] );
		$existing  = self::find_post( $key );
		$recurring = '' !== $r['rrule'] || ! empty( $r['rdates'] );

		if ( $existing && 'trash' === $existing['status'] ) {
			// Deleted by hand: do not bring it back.
			BCal_Import::count( $session, 'skipped' );
			return;
		}

		// Past events.
		if ( empty( $settings['past'] ) && ! $existing ) {
			$now = bcal_now();
			$old = false;
			if ( ! $recurring ) {
				$last = '' !== $r['end'] ? $r['end'] : substr( $r['start'], 0, 10 ) . ' 23:59:59';
				$old  = $last < $now;
			} elseif ( '' !== $r['rrule'] && empty( $r['rdates'] ) ) {
				$rule = bcal_parse_rrule( $r['rrule'] );
				$old  = $rule && $rule['until_dt'] && $rule['until_dt'] < $now;
			}
			if ( $old ) {
				BCal_Import::warn( $session, 'past' );
				BCal_Import::count( $session, 'skipped' );
				return;
			}
		}

		// Keyword filter.
		$text = $r['summary'] . ' ' . $r['description'];
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text );
		$in   = self::words( $settings['include'] );
		$out  = self::words( $settings['exclude'] );
		$pass = ! $in;
		foreach ( $in as $word ) {
			if ( false !== strpos( $text, $word ) ) {
				$pass = true;
				break;
			}
		}
		foreach ( $out as $word ) {
			if ( false !== strpos( $text, $word ) ) {
				$pass = false;
				break;
			}
		}
		if ( ! $pass ) {
			BCal_Import::warn( $session, 'filtered', $r['summary'] );
			BCal_Import::count( $session, 'skipped' );
			return;
		}

		$cancelled = 'CANCELLED' === $r['status'];
		if ( $cancelled && ! $existing ) {
			BCal_Import::warn( $session, 'cancelled_new', $r['summary'] );
			BCal_Import::count( $session, 'skipped' );
			return;
		}

		// A changed single occurrence: skip that date in the series.
		if ( '' !== $r['recurrence_id'] ) {
			$master = self::find_post( self::source_key( $r['uid'] ) );
			$day    = substr( $r['recurrence_id'], 0, 10 );
			if ( $master ) {
				self::exclude_on_master( $master['id'], $day, $sid );
			} else {
				$session['cursor']['ridx'][ self::source_key( $r['uid'] ) ][] = $day;
			}
		}

		$hash = md5( wp_json_encode( $r ) . '|' . wp_json_encode( array( $settings['cat_map'], $settings['default_category'], $settings['default_city'], $settings['keep_images'] ) ) );
		if ( $existing && get_post_meta( $existing['id'], '_bcalimp_hash', true ) === $hash ) {
			update_post_meta( $existing['id'], '_bcalimp_run', $sid );
			BCal_Import::count( $session, 'unchanged' );
			return;
		}

		// Repeat rules the calendar cannot expand fully.
		$rrule  = $r['rrule'];
		$exrule = $r['exrule'];
		if ( '' !== $rrule && ! bcal_rrule_supported( $rrule ) ) {
			BCal_Import::warn( $session, 'rule_unsupported', $r['summary'] );
			$rrule  = '';
			$exrule = '';
		}
		if ( '' !== $exrule && ! bcal_rrule_supported( $exrule ) ) {
			$exrule = '';
		}

		$exdates = $r['exdates'];
		$ridx    = $existing ? (array) get_post_meta( $existing['id'], '_bcalimp_ridx', true ) : array();
		if ( ! empty( $session['cursor']['ridx'][ $key ] ) ) {
			$ridx = array_merge( $ridx, (array) $session['cursor']['ridx'][ $key ] );
		}
		$exdates = array_values( array_unique( array_filter( array_merge( $exdates, $ridx ) ) ) );
		sort( $exdates );

		// Details that .ics has no standard fields for (price, tickets).
		$x      = $r['x'];
		$ticket = self::x( $x, array( 'X-BCAL-TICKETS', 'X-TICKETS-URL', 'X-TICKET-URL' ) );
		$ticket = preg_match( '#^https?://#i', $ticket ) ? esc_url_raw( $ticket ) : '';
		if ( '' !== self::x( $x, array( 'X-BCAL-PRICE' ) ) ) {
			$price = array(
				'price'    => (string) preg_replace( '/[^0-9.]/', '', str_replace( ',', '.', self::x( $x, array( 'X-BCAL-PRICE' ) ) ) ),
				'currency' => bcal_sanitize_currency( self::x( $x, array( 'X-BCAL-CURRENCY' ) ) ),
			);
		} else {
			$price = BCal_Import_Writer::price( self::x( $x, array( 'X-COST', 'X-PRICE' ) ) );
		}

		$status = $cancelled ? 'cancelled' : '';
		$custom = sanitize_key( self::x( $x, array( 'X-BCAL-STATUS' ) ) );
		if ( ! $cancelled && '' !== $custom && 'scheduled' !== $custom && array_key_exists( $custom, bcal_status_labels() ) ) {
			$status = $custom;
		}

		$online_url = '' !== $r['conference'] ? $r['conference'] : self::x( $x, array( 'X-BCAL-ONLINE' ) );
		$online_url = preg_match( '#^https?://#i', $online_url ) ? esc_url_raw( $online_url ) : '';

		// Place: our own export carries a structured address.
		$struct = array();
		if ( '' !== self::x( $x, array( 'X-BCAL-VENUE' ) ) ) {
			$struct = array(
				'name'   => self::x( $x, array( 'X-BCAL-VENUE' ) ),
				'street' => self::x( $x, array( 'X-BCAL-ADDRESS' ) ),
				'postal' => self::x( $x, array( 'X-BCAL-POSTAL' ) ),
				'city'   => self::x( $x, array( 'X-BCAL-CITY' ) ),
			);
			if ( $r['geo'] ) {
				$struct['lat'] = $r['geo'][0];
				$struct['lng'] = $r['geo'][1];
			}
		}
		$place = BCal_Import_Writer::place(
			$r['location'],
			array(
				'geo'          => $r['geo'],
				'struct'       => $struct,
				'default_city' => (int) $settings['default_city'],
			),
			$session
		);

		$organizer = 0;
		$org_name  = ! empty( $r['organizer']['name'] ) ? $r['organizer']['name'] : self::x( $x, array( 'X-BCAL-ORGANIZER' ) );
		if ( '' !== $org_name ) {
			$organizer = BCal_Import_Writer::organizer( $org_name, ! empty( $r['organizer']['url'] ) ? $r['organizer']['url'] : '', $session );
		}
		$categories = BCal_Import_Writer::categories( $r['categories'], $settings, $session );

		// Description.
		$is_html  = '' !== $r['html'];
		$raw_text = $is_html ? $r['html'] : $r['description'];
		$images   = $r['images'];
		if ( $is_html && preg_match( '/<img\b[^>]*\bsrc=["\']([^"\']+)["\']/i', $raw_text, $m ) && preg_match( '#^https?://#i', $m[1] ) ) {
			$images[] = esc_url_raw( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) );
		}
		$content = BCal_Import_Writer::clean_content( $raw_text, $is_html, ! empty( $settings['keep_images'] ) );
		$title   = BCal_Import_Writer::clean_name( $r['summary'], 250 );
		if ( '' === $title ) {
			$title = __( '(no title)', 'bearius-calendar' );
		}

		$values = array(
			'title'      => $title,
			'content'    => $content,
			'start'      => $r['start'],
			'end'        => $r['end'],
			'all_day'    => $r['all_day'] ? 1 : '',
			'rrule'      => $rrule,
			'rdates'     => implode( ',', $r['rdates'] ),
			'exdates'    => ( '' !== $rrule || $r['rdates'] ) ? implode( ',', $exdates ) : '',
			'exrule'     => $exrule,
			'status'     => $status,
			'ticket_url' => $ticket,
			'price'      => $price['price'],
			'currency'   => $price['currency'],
			'online'     => $online_url ? 1 : '',
			'online_url' => $online_url,
			'source_url' => $r['url'],
			'venue'      => $place['venue'],
			'city'       => $place['city'],
			'organizer'  => $organizer ? array( $organizer ) : array(),
			'categories' => $categories,
		);

		if ( $existing ) {
			$post_id  = $existing['id'];
			$snapshot = get_post_meta( $post_id, '_bcalimp_snap', true );
			$result   = BCal_Import_Writer::apply( $post_id, $values, is_array( $snapshot ) ? $snapshot : array(), false, $session );
			if ( $result['changed'] ) {
				BCal_Import::log( $sid, 'post', $post_id, 'updated', $result['before'] );
				BCal_Import::count( $session, 'updated' );
			} else {
				BCal_Import::count( $session, 'unchanged' );
			}
			$is_new = false;
		} else {
			$author  = ! empty( $settings['owner'] ) ? (int) $settings['owner'] : (int) $session['user'];
			$post_id = wp_insert_post(
				wp_slash(
					array(
						'post_type'    => BCAL_PT,
						'post_status'  => in_array( $settings['status_new'], array( 'publish', 'draft', 'pending' ), true ) ? $settings['status_new'] : 'draft',
						'post_title'   => $title,
						'post_content' => $content,
						'post_author'  => $author,
					)
				),
				true
			);
			if ( is_wp_error( $post_id ) || ! $post_id ) {
				BCal_Import::count( $session, 'skipped' );
				return;
			}
			BCal_Import::log( $sid, 'post', $post_id, 'created' );
			$result = BCal_Import_Writer::apply( $post_id, $values, array(), true, $session );
			BCal_Import::count( $session, 'created' );
			$is_new = true;
		}

		update_post_meta( $post_id, '_bcal_source_id', $key );
		update_post_meta( $post_id, '_bcalimp_hash', $hash );
		update_post_meta( $post_id, '_bcalimp_snap', wp_slash( $result['snapshot'] ) );
		update_post_meta( $post_id, '_bcalimp_run', $sid );
		if ( $ridx ) {
			update_post_meta( $post_id, '_bcalimp_ridx', array_values( array_unique( $ridx ) ) );
		}
		if ( '' !== $session['feed'] ) {
			update_post_meta( $post_id, '_bcalimp_feed', $session['feed'] );
		}
		self::flag( $post_id, '_bcalimp_canonical', 'canonical' === $settings['seo'] && '' !== $r['url'] );
		self::flag( $post_id, '_bcalimp_noindex', 'noindex' === $settings['seo'] );
		self::flag( $post_id, '_bcalimp_showsrc', ! empty( $settings['show_source'] ) && '' !== $r['url'] );

		// Images and details from the event page come later, in the background.
		$enrich = ! empty( $settings['enrich'] ) && '' !== $r['url'] && ( $is_new || $result['changed'] );
		if ( $enrich || ( $images && ! has_post_thumbnail( $post_id ) ) || ( ! empty( $settings['images'] ) && '' !== $r['url'] && ! has_post_thumbnail( $post_id ) ) ) {
			update_post_meta(
				$post_id,
				'_bcalimp_m_' . $sid,
				wp_slash(
					array(
						'url'    => $r['url'],
						'imgs'   => array_values( array_unique( $images ) ),
						'enrich' => $enrich,
					)
				)
			);
		}

		BCal_Import::stamp( $post_id );
	}

	/**
	 * Sets or removes a flag meta.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Meta key.
	 * @param bool   $on      Whether the flag is on.
	 */
	private static function flag( $post_id, $key, $on ) {
		if ( $on ) {
			update_post_meta( $post_id, $key, 1 );
		} else {
			delete_post_meta( $post_id, $key );
		}
	}

	/**
	 * Skips a date on the series whose single occurrence was changed.
	 *
	 * @param int    $master Series event ID.
	 * @param string $day    "Y-m-d".
	 * @param string $sid    Session ID.
	 */
	private static function exclude_on_master( $master, $day, $sid ) {
		$ridx = (array) get_post_meta( $master, '_bcalimp_ridx', true );
		if ( ! in_array( $day, $ridx, true ) ) {
			$ridx[] = $day;
			update_post_meta( $master, '_bcalimp_ridx', array_values( array_filter( $ridx ) ) );
		}
		$before = (string) get_post_meta( $master, '_bcal_exdates', true );
		$dates  = array_filter( array_map( 'trim', explode( ',', $before ) ) );
		if ( in_array( $day, $dates, true ) ) {
			return;
		}
		$dates[] = $day;
		sort( $dates );
		update_post_meta( $master, '_bcal_exdates', implode( ',', array_unique( $dates ) ) );
		// Keep the snapshot in step, so this is not taken for a manual edit.
		$snapshot = get_post_meta( $master, '_bcalimp_snap', true );
		if ( is_array( $snapshot ) ) {
			$snapshot['exdates'] = implode( ',', array_unique( $dates ) );
			update_post_meta( $master, '_bcalimp_snap', wp_slash( $snapshot ) );
		}
		BCal_Import::log(
			$sid,
			'postmeta',
			$master,
			'changed',
			array(
				'key'    => '_bcal_exdates',
				'before' => $before,
			)
		);
		BCal_Import::log( $sid, 'post', $master, 'touched' );
	}

	/**
	 * Subscriptions: events that disappeared from the source.
	 *
	 * Only events within the date range the source still covers are
	 * affected, and only future ones, so a feed that lists the next three
	 * months does not "remove" everything beyond them.
	 *
	 * @param array $session  Session (by reference).
	 * @param array $settings Options.
	 * @param float $deadline Deadline.
	 * @return bool True when more remain.
	 */
	private static function removed( &$session, $settings, $deadline ) {
		global $wpdb;
		$action = $settings['on_removed'];
		if ( 'keep' === $action || empty( $session['cursor']['min'] ) || empty( $session['cursor']['max'] ) ) {
			return false;
		}
		$from  = max( (string) $session['cursor']['min'], bcal_now() );
		$to    = (string) $session['cursor']['max'];
		$after = isset( $session['cursor']['id'] ) ? (int) $session['cursor']['id'] : 0;

		while ( microtime( true ) < $deadline ) {
			$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB
				$wpdb->prepare(
					"SELECT p.ID FROM {$wpdb->posts} p
					INNER JOIN {$wpdb->postmeta} f ON f.post_id = p.ID AND f.meta_key = '_bcalimp_feed' AND f.meta_value = %s
					INNER JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = '_bcal_start'
					LEFT JOIN {$wpdb->postmeta} r ON r.post_id = p.ID AND r.meta_key = '_bcalimp_run'
					WHERE p.post_type = %s AND p.post_status IN ('publish','future','pending','draft')
					AND ( r.meta_value IS NULL OR r.meta_value <> %s )
					AND s.meta_value >= %s AND s.meta_value <= %s AND p.ID > %d
					ORDER BY p.ID ASC LIMIT 30",
					$session['feed'],
					BCAL_PT,
					$session['id'],
					$from,
					$to,
					$after
				)
			);
			if ( ! $ids ) {
				return false;
			}
			foreach ( $ids as $id ) {
				$id   = (int) $id;
				$post = get_post( $id );
				if ( 'draft' === $action && $post && 'draft' !== $post->post_status ) {
					BCal_Import::log( $session['id'], 'post', $id, 'status', array( 'post' => array( 'post_status' => $post->post_status ) ) );
					wp_update_post(
						array(
							'ID'          => $id,
							'post_status' => 'draft',
						)
					);
				} elseif ( 'cancelled' === $action ) {
					$before = (string) get_post_meta( $id, '_bcal_status', true );
					if ( 'cancelled' !== $before ) {
						BCal_Import::log( $session['id'], 'post', $id, 'status', array( 'meta' => array( '_bcal_status' => $before ) ) );
						update_post_meta( $id, '_bcal_status', 'cancelled' );
						$snapshot = get_post_meta( $id, '_bcalimp_snap', true );
						if ( is_array( $snapshot ) ) {
							$snapshot['status'] = 'cancelled';
							update_post_meta( $id, '_bcalimp_snap', wp_slash( $snapshot ) );
						}
					}
				}
				update_post_meta( $id, '_bcalimp_run', $session['id'] );
				BCal_Import::stamp( $id );
				BCal_Import::count( $session, 'removed' );
				$after                   = $id;
				$session['cursor']['id'] = $id;
			}
		}
		return true;
	}

	/**
	 * Images and event pages, a few per batch.
	 *
	 * @param array $session  Session (by reference).
	 * @param array $settings Options.
	 * @param float $deadline Deadline.
	 * @return bool True when more remain.
	 */
	private static function media_batch( &$session, $settings, $deadline ) {
		global $wpdb;
		$key = '_bcalimp_m_' . $session['id'];

		if ( ! isset( $session['cursor']['media_total'] ) ) {
			$count                           = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s", $key ) ); // phpcs:ignore WordPress.DB
			$session['cursor']['media_total'] = $count;
			$session['total']                = $count;
			$session['done']                 = 0;
		}

		while ( microtime( true ) < $deadline ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT 5", $key ) ); // phpcs:ignore WordPress.DB
			if ( ! $rows ) {
				return false;
			}
			foreach ( $rows as $row ) {
				$data = maybe_unserialize( $row->meta_value );
				delete_post_meta( (int) $row->post_id, $key );
				if ( is_array( $data ) && get_post( (int) $row->post_id ) ) {
					self::media( (int) $row->post_id, $data, $settings, $session );
				}
				++$session['done'];
				if ( microtime( true ) >= $deadline ) {
					return true;
				}
			}
		}
		return true;
	}

	/**
	 * Waits so one host is asked at most every 1.5 seconds.
	 *
	 * @param string $url     Address.
	 * @param array  $session Session (by reference).
	 */
	private static function polite( $url, &$session ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$last = isset( $session['cursor']['hosts'][ $host ] ) ? (float) $session['cursor']['hosts'][ $host ] : 0;
		$wait = 1.5 - ( microtime( true ) - $last );
		if ( $wait > 0 ) {
			usleep( (int) ( min( 1.5, $wait ) * 1000000 ) );
		}
		$session['cursor']['hosts'][ $host ] = microtime( true );
		if ( count( $session['cursor']['hosts'] ) > 50 ) {
			$session['cursor']['hosts'] = array_slice( $session['cursor']['hosts'], -50, null, true );
		}
	}

	/**
	 * Details from the event page and the event image.
	 *
	 * @param int   $post_id  Event ID.
	 * @param array $data     url, imgs, enrich.
	 * @param array $settings Options.
	 * @param array $session  Session (by reference).
	 */
	private static function media( $post_id, $data, $settings, &$session ) {
		$sid        = $session['id'];
		$candidates = isset( $data['imgs'] ) ? (array) $data['imgs'] : array();
		$url        = isset( $data['url'] ) ? (string) $data['url'] : '';

		if ( '' !== $url && ( ! empty( $data['enrich'] ) || ( ! empty( $settings['images'] ) && ! has_post_thumbnail( $post_id ) ) ) ) {
			self::polite( $url, $session );
			$page = BCal_Import_Scraper::fetch( $url );
			if ( is_wp_error( $page ) ) {
				BCal_Import::warn( $session, 'page_failed', $url );
			} else {
				BCal_Import::count( $session, 'pages_read' );
				if ( ! empty( $data['enrich'] ) && $page['event'] ) {
					self::enrich( $post_id, $page['event'], $settings, $session );
				}
				if ( ! empty( $page['event']['image'] ) ) {
					$candidates[] = $page['event']['image'];
				}
				if ( ! empty( $page['image'] ) ) {
					$candidates[] = $page['image'];
				}
			}
		}

		if ( has_post_thumbnail( $post_id ) ) {
			return;
		}

		$title = get_the_title( $post_id );
		foreach ( array_values( array_unique( array_filter( $candidates ) ) ) as $image ) {
			$local = BCal_Import_Images::find_local( $image );
			if ( ! $local ) {
				$local = BCal_Import_Images::by_source( $image );
			}
			if ( $local ) {
				self::set_thumbnail( $post_id, $local, $sid );
				BCal_Import::count( $session, 'images_linked' );
				return;
			}
			if ( empty( $settings['images'] ) ) {
				continue;
			}

			$limit_key = 'bcal_imgday_' . md5( ( '' !== $session['feed'] ? $session['feed'] : $sid ) . gmdate( 'Ymd' ) );
			$used      = (int) get_transient( $limit_key );
			if ( $used >= max( 10, (int) bcal_opt( 'import_images_day' ) ) ) {
				BCal_Import::warn( $session, 'img_limit' );
				return;
			}

			self::polite( $image, $session );
			$result = BCal_Import_Images::download(
				$image,
				$post_id,
				$title,
				array(
					'max_bytes' => max( 1, (int) bcal_opt( 'import_max_image_mb' ) ) * MB_IN_BYTES,
					'credit'    => ! empty( $settings['credit'] ),
					'author'    => ! empty( $settings['owner'] ) ? (int) $settings['owner'] : (int) $session['user'],
				)
			);
			if ( is_wp_error( $result ) ) {
				BCal_Import::warn( $session, $result->get_error_code(), $image );
				BCal_Import::count( $session, 'images_rejected' );
				continue;
			}

			set_transient( $limit_key, $used + 1, DAY_IN_SECONDS );
			if ( $result['created'] ) {
				BCal_Import::log( $sid, 'attachment', $result['id'], 'created' );
				BCal_Import::count( $session, 'images_saved' );
			} else {
				BCal_Import::count( $session, 'images_linked' );
			}
			self::set_thumbnail( $post_id, $result['id'], $sid );
			return;
		}
	}

	/**
	 * Sets the event image and logs it.
	 *
	 * @param int    $post_id       Event ID.
	 * @param int    $attachment_id Image ID.
	 * @param string $sid           Session ID.
	 */
	private static function set_thumbnail( $post_id, $attachment_id, $sid ) {
		set_post_thumbnail( $post_id, $attachment_id );
		BCal_Import::log(
			$sid,
			'postmeta',
			$post_id,
			'added',
			array(
				'key'    => '_thumbnail_id',
				'before' => '',
			)
		);
	}

	/**
	 * Fills empty fields from the event page data. Never replaces a value.
	 *
	 * @param int   $post_id  Event ID.
	 * @param array $event    Data from the page.
	 * @param array $settings Options.
	 * @param array $session  Session (by reference).
	 */
	private static function enrich( $post_id, $event, $settings, &$session ) {
		$current = BCal_Import_Writer::current( $post_id );
		$fill    = array();

		if ( '' !== $event['ticket_url'] && '' === $current['ticket_url'] ) {
			$fill['ticket_url'] = $event['ticket_url'];
		}
		if ( '' !== $event['price'] && '' === $current['price'] ) {
			$fill['price'] = $event['price'];
			if ( '' !== $event['currency'] && '' === $current['currency'] ) {
				$fill['currency'] = $event['currency'];
			}
		}
		if ( '' !== $event['status'] && in_array( $current['status'], array( '', 'scheduled' ), true ) ) {
			$fill['status'] = $event['status'];
		}
		if ( '' !== $event['online_url'] && '' === $current['online_url'] ) {
			$fill['online_url'] = $event['online_url'];
			$fill['online']     = 1;
		}
		if ( ! $current['venue'] && $event['struct'] ) {
			$place = BCal_Import_Writer::place(
				'',
				array(
					'struct'       => $event['struct'],
					'default_city' => (int) $settings['default_city'],
				),
				$session
			);
			if ( $place['venue'] ) {
				$fill['venue'] = $place['venue'];
			}
			if ( $place['city'] && ! $current['city'] ) {
				$fill['city'] = $place['city'];
			}
		}
		if ( ! $current['organizer'] && ! empty( $event['organizer']['name'] ) ) {
			$org = BCal_Import_Writer::organizer( $event['organizer']['name'], $event['organizer']['url'], $session );
			if ( $org ) {
				$fill['organizer'] = array( $org );
			}
		}
		if ( ! $fill ) {
			return;
		}

		$snapshot = get_post_meta( $post_id, '_bcalimp_snap', true );
		$result   = BCal_Import_Writer::apply( $post_id, $fill, is_array( $snapshot ) ? $snapshot : array(), false, $session );
		if ( $result['changed'] ) {
			BCal_Import::log( $session['id'], 'post', $post_id, 'updated', $result['before'] );
			BCal_Import::count( $session, 'fields_filled', count( $fill ) );
			update_post_meta( $post_id, '_bcalimp_snap', wp_slash( $result['snapshot'] ) );
			BCal_Import::stamp( $post_id );
		}
	}

	/**
	 * Deletes the events of a subscription (when the subscription is removed
	 * together with its events). Not logged: this is a deliberate cleanup.
	 *
	 * @param array $session  Session (by reference).
	 * @param float $deadline Deadline.
	 * @return bool True when more remain.
	 */
	private static function purge( &$session, $deadline ) {
		global $wpdb;
		$feed = isset( $session['options']['purge_feed'] ) ? (string) $session['options']['purge_feed'] : '';
		if ( '' === $feed ) {
			return false;
		}
		if ( empty( $session['total'] ) ) {
			$session['total'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_bcalimp_feed' AND meta_value = %s", $feed ) ); // phpcs:ignore WordPress.DB
		}
		while ( microtime( true ) < $deadline ) {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_bcalimp_feed' AND meta_value = %s LIMIT 20", $feed ) ); // phpcs:ignore WordPress.DB
			if ( ! $ids ) {
				return false;
			}
			foreach ( $ids as $id ) {
				wp_delete_post( (int) $id, true );
				BCal_Import::count( $session, 'removed' );
				++$session['done'];
			}
		}
		return true;
	}

	/**
	 * Saves the result of a subscription run on the subscription.
	 *
	 * @param array $session      Session.
	 * @param bool  $not_modified The source said nothing changed.
	 * @param bool  $failed       The run failed.
	 */
	private static function feed_state( $session, $not_modified, $failed = false ) {
		if ( '' === $session['feed'] ) {
			return;
		}
		$feed = BCal_Import_Feeds::get( $session['feed'] );
		if ( ! $feed ) {
			return;
		}
		$state             = isset( $feed['state'] ) ? (array) $feed['state'] : array();
		$state['last_run'] = time();
		$state['session']  = $session['id'];

		if ( $failed ) {
			$labels         = BCal_Import::warning_labels();
			$codes          = array_keys( $session['warnings'] );
			$last           = end( $codes );
			$state['error'] = $last && isset( $labels[ $last ] ) ? $labels[ $last ] : __( 'Something went wrong. Try again.', 'bearius-calendar' );
			if ( $last && ! empty( $session['warnings'][ $last ]['samples'] ) ) {
				$state['error'] .= ' (' . $session['warnings'][ $last ]['samples'][0] . ')';
			}
		} else {
			$state['error']   = '';
			$state['last_ok'] = time();
			if ( ! $not_modified ) {
				$state['etag']     = isset( $session['cursor']['etag'] ) ? (string) $session['cursor']['etag'] : '';
				$state['modified'] = isset( $session['cursor']['modified'] ) ? (string) $session['cursor']['modified'] : '';
				$state['counts']   = $session['counts'];
				$seen              = isset( $state['seen_cats'] ) ? (array) $state['seen_cats'] : array();
				foreach ( isset( $session['cursor']['cats'] ) ? (array) $session['cursor']['cats'] : array() as $name => $count ) {
					$seen[ $name ] = (int) $count;
				}
				$state['seen_cats'] = array_slice( $seen, 0, 200, true );
				$props              = isset( $session['cursor']['cal']['props'] ) ? (array) $session['cursor']['cal']['props'] : array();
				$state['refresh']   = isset( $props['REFRESH-INTERVAL'] ) ? (string) $props['REFRESH-INTERVAL'] : ( isset( $props['X-PUBLISHED-TTL'] ) ? (string) $props['X-PUBLISHED-TTL'] : '' );
				$state['calname']   = isset( $props['X-WR-CALNAME'] ) ? (string) $props['X-WR-CALNAME'] : ( isset( $props['NAME'] ) ? (string) $props['NAME'] : '' );
			}
		}
		$feed['state'] = $state;
		BCal_Import_Feeds::save( $feed );
	}
}
