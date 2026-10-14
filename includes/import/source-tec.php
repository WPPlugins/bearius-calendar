<?php
/**
 * Import from The Events Calendar.
 *
 * Events are converted in place: the post keeps its ID, slug, content,
 * image, comments and SEO data, only its type changes. The Events Calendar
 * data stays untouched (it is read straight from the database, the plugin
 * may be inactive), so the conversion can be undone.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * The Events Calendar source.
 */
class BCal_Import_TEC {

	/*
	 * Converted post statuses, written out in the queries below:
	 * publish, future, draft, pending, private.
	 */


	/**
	 * Whether the Events Calendar 6 tables exist.
	 *
	 * @return bool
	 */
	private static function has_ct1() {
		global $wpdb;
		static $has = null;
		if ( null === $has ) {
			$table = $wpdb->prefix . 'tec_events';
			$has   = $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB
		}
		return $has;
	}

	/**
	 * Whether The Events Calendar is active.
	 *
	 * @return bool
	 */
	public static function plugin_active() {
		return class_exists( 'Tribe__Events__Main' ) || defined( 'TRIBE_EVENTS_FILE' );
	}

	/**
	 * URL bases used by The Events Calendar.
	 *
	 * @return array { archive, single, venue, organizer }
	 */
	public static function slugs() {
		$options = get_option( 'tribe_events_calendar_options', array() );
		$options = is_array( $options ) ? $options : array();
		return array(
			'archive'   => ! empty( $options['eventsSlug'] ) ? sanitize_title( $options['eventsSlug'] ) : 'events',
			'single'    => ! empty( $options['singleEventSlug'] ) ? sanitize_title( $options['singleEventSlug'] ) : 'event',
			'venue'     => 'venue',
			'organizer' => 'organizer',
		);
	}

	/**
	 * What would be imported (dry run). Cheap queries only.
	 *
	 * @return array
	 */
	public static function detect() {
		global $wpdb;
		$out = array(
			'events'     => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE p.post_type = 'tribe_events' AND p.post_status IN ( 'publish', 'future', 'draft', 'pending', 'private' ) AND NOT EXISTS ( SELECT 1 FROM {$wpdb->posts} parent WHERE parent.ID = p.post_parent AND parent.post_type = 'tribe_events' )" ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'occurrence' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p INNER JOIN {$wpdb->posts} parent ON parent.ID = p.post_parent WHERE p.post_type = 'tribe_events' AND parent.post_type = 'tribe_events' AND p.post_status IN ( 'publish', 'future', 'draft', 'pending', 'private' )" ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'venues'     => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'tribe_venue' AND post_status IN ( 'publish', 'future', 'draft', 'pending', 'private' )" ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'organizers' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'tribe_organizer' AND post_status IN ( 'publish', 'future', 'draft', 'pending', 'private' )" ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'categories' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'tribe_events_cat'" ), // phpcs:ignore WordPress.DB
			'images'     => (int) $wpdb->get_var( "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_thumbnail_id' WHERE p.post_type = 'tribe_events' AND p.post_status IN ( 'publish', 'future', 'draft', 'pending', 'private' )" ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'tagged'     => (int) $wpdb->get_var( "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'post_tag' WHERE p.post_type = 'tribe_events' AND p.post_status IN ( 'publish', 'future', 'draft', 'pending', 'private' )" ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'converted'  => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_bcalimp_tec' WHERE p.post_type = %s", BCAL_PT ) ), // phpcs:ignore WordPress.DB
			'recurring'  => 0,
			'listed'     => 0,
			'active'     => self::plugin_active(),
			'slugs'      => self::slugs(),
		);

		if ( self::has_ct1() ) {
			$rsets = $wpdb->get_col( $wpdb->prepare( "SELECT e.rset FROM %i e INNER JOIN {$wpdb->posts} p ON p.ID = e.post_id WHERE p.post_type = 'tribe_events' AND e.rset IS NOT NULL AND e.rset <> '' LIMIT 20000", $wpdb->prefix . 'tec_events' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			foreach ( $rsets as $rset ) {
				++$out['recurring'];
				$parsed = self::parse_rset( $rset );
				if ( '' === $parsed['rrule'] || ! bcal_rrule_supported( $parsed['rrule'] ) || ( '' !== $parsed['exrule'] && ! bcal_rrule_supported( $parsed['exrule'] ) ) ) {
					++$out['listed'];
				}
			}
		}

		return $out;
	}

	/**
	 * Parses a recurrence set as stored by The Events Calendar 6.
	 *
	 * @param string $rset Recurrence set (iCalendar lines).
	 * @return array { rrule, exrule, rdates, exdates }
	 */
	public static function parse_rset( $rset ) {
		$out = array(
			'rrule'   => '',
			'exrule'  => '',
			'rdates'  => array(),
			'exdates' => array(),
		);
		foreach ( preg_split( '/[\r\n]+/', (string) $rset ) as $line ) {
			$prop = BCal_ICS_Parser::split_line( trim( $line ) );
			if ( ! $prop ) {
				continue;
			}
			list( $name, $params, $value ) = $prop;
			switch ( $name ) {
				case 'RRULE':
					$out['rrule'] = strtoupper( trim( $value ) );
					break;
				case 'EXRULE':
					$out['exrule'] = strtoupper( trim( $value ) );
					break;
				case 'RDATE':
				case 'EXDATE':
					foreach ( explode( ',', $value ) as $item ) {
						$parsed = BCal_ICS_Parser::datetime( (string) strtok( trim( $item ), '/' ), $params, array() );
						if ( $parsed ) {
							if ( 'RDATE' === $name ) {
								$out['rdates'][] = $parsed[0];
							} else {
								$out['exdates'][] = substr( $parsed[0], 0, 10 );
							}
						}
					}
					break;
			}
		}
		return $out;
	}

	/**
	 * One batch of work.
	 *
	 * @param array $session  Session (by reference).
	 * @param float $deadline Deadline.
	 * @return bool True when more remain.
	 */
	public static function step( &$session, $deadline ) {
		global $wpdb;
		if ( '' === $session['phase'] ) {
			$info             = self::detect();
			$session['total'] = $info['venues'] + $info['organizers'] + $info['categories'] + $info['events'];
			$session['phase'] = 'venues';
			if ( $info['active'] ) {
				BCal_Import::warn( $session, 'tec_active' );
			}
			if ( $info['tagged'] ) {
				BCal_Import::warn( $session, 'tags_kept', (string) $info['tagged'] );
			}
		}

		while ( microtime( true ) < $deadline && ! BCal_Import::memory_tight() ) {
			switch ( $session['phase'] ) {
				case 'venues':
				case 'organizers':
					$type  = 'venues' === $session['phase'] ? 'tribe_venue' : 'tribe_organizer';
					$after = isset( $session['cursor']['id'] ) ? (int) $session['cursor']['id'] : 0;
					$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ( 'publish', 'future', 'draft', 'pending', 'private' ) AND ID > %d ORDER BY ID ASC LIMIT 25", $type, $after ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					if ( ! $ids ) {
						$session['cursor']['id'] = 0;
						$session['phase']        = 'venues' === $session['phase'] ? 'organizers' : 'categories';
						break;
					}
					foreach ( $ids as $id ) {
						if ( 'tribe_venue' === $type ) {
							self::venue_term( (int) $id, $session );
						} else {
							self::organizer_term( (int) $id, $session );
						}
						$session['cursor']['id'] = (int) $id;
						++$session['done'];
					}
					break;

				case 'categories':
					self::categories( $session );
					$session['phase']        = 'events';
					$session['cursor']['id'] = 0;
					break;

				case 'events':
					$after = isset( $session['cursor']['id'] ) ? (int) $session['cursor']['id'] : 0;
					$posts = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_title FROM {$wpdb->posts} p WHERE p.post_type = 'tribe_events' AND p.post_status IN ( 'publish', 'future', 'draft', 'pending', 'private' ) AND p.ID > %d AND NOT EXISTS ( SELECT 1 FROM {$wpdb->posts} parent WHERE parent.ID = p.post_parent AND parent.post_type = 'tribe_events' ) ORDER BY p.ID ASC LIMIT 20", $after ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					if ( ! $posts ) {
						$session['phase'] = 'settings';
						break;
					}
					foreach ( $posts as $post ) {
						self::convert_event( $post, $session );
						$session['cursor']['id'] = (int) $post->ID;
						++$session['done'];
						if ( microtime( true ) >= $deadline ) {
							break;
						}
					}
					break;

				case 'settings':
					if ( ! empty( $session['options']['use_slugs'] ) ) {
						$before   = array(
							'slug'        => bcal_opt( 'slug' ),
							'slug_single' => bcal_opt( 'slug_single' ),
						);
						$archive  = sanitize_title( (string) ( isset( $session['options']['slug_archive'] ) ? $session['options']['slug_archive'] : '' ) );
						$single   = sanitize_title( (string) ( isset( $session['options']['slug_single'] ) ? $session['options']['slug_single'] : '' ) );
						$settings = get_option( 'bcal_settings', array() );
						$settings = is_array( $settings ) ? $settings : array();
						if ( '' !== $archive ) {
							$settings['slug'] = $archive;
						}
						$settings['slug_single'] = $single === $archive ? '' : $single;
						update_option( 'bcal_settings', $settings );
						bcal_settings( true );
						update_option( 'bcal_flush_rewrite', 1, false );
						BCal_Import::log( $session['id'], 'setting', 0, 'changed', array( 'before' => $before ) );
					}
					update_option( 'bcal_tec_converted', 1, false );
					$session['phase'] = 'finish';
					break;

				case 'finish':
					if ( ! BCal_Import::sync_logged( $session, $deadline ) ) {
						return false;
					}
					break;

				default:
					return false;
			}
		}
		return true;
	}

	/**
	 * Term already created from a source object.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $source   Source key such as "tec-venue:12".
	 * @return int
	 */
	private static function mapped_term( $taxonomy, $source ) {
		$found = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'number'     => 1,
				'fields'     => 'ids',
				'meta_key'   => 'bcal_source_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => $source, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		return ( ! is_wp_error( $found ) && $found ) ? (int) $found[0] : 0;
	}

	/**
	 * Marks a term with its source object.
	 *
	 * @param int    $term_id Term ID.
	 * @param string $source  Source key.
	 * @param string $sid     Session ID.
	 * @param bool   $created Whether the term was created by this import.
	 */
	private static function mark_term( $term_id, $source, $sid, $created ) {
		if ( ! get_term_meta( $term_id, 'bcal_source_id', true ) ) {
			BCal_Import_Writer::fill_term_meta( $term_id, 'bcal_source_id', $source, $sid, $created );
		}
	}

	/**
	 * Venue post to a venue term.
	 *
	 * @param int   $id      Venue post ID.
	 * @param array $session Session (by reference).
	 * @return int Term ID.
	 */
	private static function venue_term( $id, &$session ) {
		static $cache = array();
		if ( isset( $cache[ $id ] ) ) {
			return $cache[ $id ];
		}
		$source = 'tec-venue:' . $id;
		$term   = self::mapped_term( 'bcal_venue', $source );
		if ( $term ) {
			$cache[ $id ] = $term;
			return $term;
		}
		$post = get_post( $id );
		if ( ! $post || 'tribe_venue' !== $post->post_type ) {
			$cache[ $id ] = 0;
			return 0;
		}

		$sid     = $session['id'];
		$created = false;
		$term    = BCal_Import_Writer::term( 'bcal_venue', $post->post_title, $sid, $created );
		if ( $term ) {
			BCal_Import::count( $session, $created ? 'venues_created' : 'venues_matched' );
			$meta = function ( $key ) use ( $id ) {
				return trim( (string) get_post_meta( $id, $key, true ) );
			};
			BCal_Import_Writer::fill_term_meta( $term, 'bcal_address', sanitize_text_field( $meta( '_VenueAddress' ) ), $sid, $created );
			BCal_Import_Writer::fill_term_meta( $term, 'bcal_postal', sanitize_text_field( $meta( '_VenueZip' ) ), $sid, $created );
			if ( is_numeric( $meta( '_VenueLat' ) ) && is_numeric( $meta( '_VenueLng' ) ) ) {
				BCal_Import_Writer::fill_term_meta( $term, 'bcal_lat', (string) round( (float) $meta( '_VenueLat' ), 6 ), $sid, $created );
				BCal_Import_Writer::fill_term_meta( $term, 'bcal_lng', (string) round( (float) $meta( '_VenueLng' ), 6 ), $sid, $created );
			}
			if ( '' !== $meta( '_VenueCity' ) ) {
				$city_created = false;
				$city         = BCal_Import_Writer::term( 'bcal_city', $meta( '_VenueCity' ), $sid, $city_created );
				if ( $city_created ) {
					BCal_Import::count( $session, 'cities_created' );
				}
				BCal_Import_Writer::fill_term_meta( $term, 'bcal_city_id', (int) $city, $sid, $created );
			}
			if ( $created && '' !== trim( $post->post_content ) ) {
				wp_update_term( $term, 'bcal_venue', array( 'description' => wp_kses_post( $post->post_content ) ) );
			}
			self::mark_term( $term, $source, $sid, $created );
		}
		$cache[ $id ] = $term;
		return $term;
	}

	/**
	 * Organizer post to an organizer term.
	 *
	 * @param int   $id      Organizer post ID.
	 * @param array $session Session (by reference).
	 * @return int Term ID.
	 */
	private static function organizer_term( $id, &$session ) {
		static $cache = array();
		if ( isset( $cache[ $id ] ) ) {
			return $cache[ $id ];
		}
		$source = 'tec-org:' . $id;
		$term   = self::mapped_term( 'bcal_organizer', $source );
		if ( $term ) {
			$cache[ $id ] = $term;
			return $term;
		}
		$post = get_post( $id );
		if ( ! $post || 'tribe_organizer' !== $post->post_type ) {
			$cache[ $id ] = 0;
			return 0;
		}
		$sid     = $session['id'];
		$created = false;
		$term    = BCal_Import_Writer::term( 'bcal_organizer', $post->post_title, $sid, $created );
		if ( $term ) {
			BCal_Import::count( $session, $created ? 'orgs_created' : 'orgs_matched' );
			$url = trim( (string) get_post_meta( $id, '_OrganizerWebsite', true ) );
			if ( $url && preg_match( '#^https?://#i', $url ) ) {
				BCal_Import_Writer::fill_term_meta( $term, 'bcal_url', esc_url_raw( $url ), $sid, $created );
			}
			self::mark_term( $term, $source, $sid, $created );
		}
		$cache[ $id ] = $term;
		return $term;
	}

	/**
	 * Categories with their hierarchy and slugs.
	 *
	 * @param array $session Session (by reference).
	 */
	private static function categories( &$session ) {
		global $wpdb;
		$sid  = $session['id'];
		$rows = $wpdb->get_results( "SELECT t.term_id, t.name, t.slug, tt.parent, tt.description FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = 'tribe_events_cat' ORDER BY tt.parent ASC, t.term_id ASC" ); // phpcs:ignore WordPress.DB
		$map  = array();
		$new  = array();

		foreach ( $rows as $row ) {
			$source = 'tec-cat:' . (int) $row->term_id;
			$term   = self::mapped_term( 'bcal_category', $source );
			if ( ! $term ) {
				$term = bcal_resolve_term( 'bcal_category', $row->name, false );
				if ( $term ) {
					BCal_Import::count( $session, 'cats_matched' );
					self::mark_term( $term, $source, $sid, false );
				} else {
					$result = wp_insert_term(
						$row->name,
						'bcal_category',
						array(
							'slug'        => $row->slug,
							'description' => $row->description,
						)
					);
					if ( ! is_wp_error( $result ) ) {
						$term = (int) $result['term_id'];
						BCal_Import::log( $sid, 'term', $term, 'created', array( 'taxonomy' => 'bcal_category' ) );
						BCal_Import::count( $session, 'cats_created' );
						self::mark_term( $term, $source, $sid, true );
						$new[ (int) $row->term_id ] = (int) $row->parent;
					}
				}
			}
			if ( $term ) {
				$map[ (int) $row->term_id ] = (int) $term;
			}
			++$session['done'];
		}

		// Parents of new categories, once every category is known.
		foreach ( $new as $source_id => $source_parent ) {
			if ( $source_parent && isset( $map[ $source_parent ] ) ) {
				wp_update_term( $map[ $source_id ], 'bcal_category', array( 'parent' => $map[ $source_parent ] ) );
			}
		}

		$session['cursor']['catmap'] = $map;
	}

	/**
	 * Local time of a date from The Events Calendar.
	 *
	 * @param string $utc   UTC value.
	 * @param string $local Value in the event time zone.
	 * @param string $zone  Event time zone.
	 * @return string Local "Y-m-d H:i:s" or empty string.
	 */
	private static function local( $utc, $local, $zone ) {
		$site    = wp_timezone();
		$pattern = '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/';
		try {
			if ( preg_match( $pattern, $utc ) ) {
				$date = new DateTimeImmutable( $utc, new DateTimeZone( 'UTC' ) );
				return $date->setTimezone( $site )->format( 'Y-m-d H:i:s' );
			}
			if ( preg_match( $pattern, $local ) ) {
				$tz   = $zone ? BCal_ICS_Parser::zone( $zone ) : null;
				$date = new DateTimeImmutable( $local, $tz ? $tz : $site );
				return $date->setTimezone( $site )->format( 'Y-m-d H:i:s' );
			}
		} catch ( Exception $e ) {
			return '';
		}
		return '';
	}

	/**
	 * Converts one event.
	 *
	 * @param object $post    Row with ID and post_title.
	 * @param array  $session Session (by reference).
	 */
	private static function convert_event( $post, &$session ) {
		global $wpdb;
		$id  = (int) $post->ID;
		$sid = $session['id'];
		$m   = get_post_meta( $id );
		$get = function ( $key ) use ( $m ) {
			return isset( $m[ $key ][0] ) ? trim( (string) $m[ $key ][0] ) : '';
		};

		$all_day = in_array( strtolower( $get( '_EventAllDay' ) ), array( 'yes', '1', 'true' ), true );
		$start   = self::local( $get( '_EventStartDateUTC' ), $get( '_EventStartDate' ), $get( '_EventTimezone' ) );
		$end     = self::local( $get( '_EventEndDateUTC' ), $get( '_EventEndDate' ), $get( '_EventTimezone' ) );

		if ( $all_day ) {
			// All-day dates are calendar days: take them as written.
			$start_day = substr( '' !== $get( '_EventStartDate' ) ? $get( '_EventStartDate' ) : $start, 0, 10 );
			$end_day   = substr( '' !== $get( '_EventEndDate' ) ? $get( '_EventEndDate' ) : $end, 0, 10 );
			$start     = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start_day ) ? $start_day . ' 00:00:00' : '';
			$end       = ( $start && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $end_day ) && $end_day > $start_day ) ? $end_day . ' 23:59:00' : '';
		} elseif ( $end && $end <= $start ) {
			$end = '';
		}

		if ( ! $start ) {
			BCal_Import::warn( $session, 'no_date', $post->post_title );
			BCal_Import::count( $session, 'skipped' );
			return;
		}

		// Repeats.
		$rrule   = '';
		$exrule  = '';
		$rdates  = array();
		$exdates = array();
		if ( self::has_ct1() ) {
			$rset = (string) $wpdb->get_var( $wpdb->prepare( "SELECT rset FROM {$wpdb->prefix}tec_events WHERE post_id = %d LIMIT 1", $id ) ); // phpcs:ignore WordPress.DB
			if ( '' !== trim( $rset ) ) {
				$parsed  = self::parse_rset( $rset );
				$rrule   = $parsed['rrule'];
				$exrule  = $parsed['exrule'];
				$rdates  = $parsed['rdates'];
				$exdates = $parsed['exdates'];
				$ok      = '' !== $rrule && bcal_rrule_supported( $rrule ) && ( '' === $exrule || bcal_rrule_supported( $exrule ) );
				if ( ! $ok ) {
					// Exact dates as The Events Calendar computed them.
					$dates   = $wpdb->get_col( $wpdb->prepare( "SELECT start_date FROM {$wpdb->prefix}tec_occurrences WHERE post_id = %d ORDER BY start_date ASC LIMIT 1000", $id ) ); // phpcs:ignore WordPress.DB
					$rrule   = '';
					$exrule  = '';
					$exdates = array();
					$rdates  = array();
					foreach ( $dates as $date ) {
						$local = self::local( '', (string) $date, $get( '_EventTimezone' ) );
						if ( $local && $local !== $start ) {
							$rdates[] = $local;
						}
					}
					BCal_Import::warn( $session, 'rule_listed', $post->post_title );
				}
			}
		}

		// Older recurring series: every date was a separate child post.
		$children = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_parent = %d AND post_type = 'tribe_events' AND post_status NOT IN ('trash','auto-draft') ORDER BY ID ASC LIMIT 1000", $id ) ); // phpcs:ignore WordPress.DB
		if ( $children ) {
			foreach ( $children as $child ) {
				$child_start = self::local( (string) get_post_meta( $child, '_EventStartDateUTC', true ), (string) get_post_meta( $child, '_EventStartDate', true ), $get( '_EventTimezone' ) );
				if ( $child_start && $child_start !== $start ) {
					$rdates[] = $child_start;
				}
			}
			BCal_Import::warn( $session, 'legacy_series', $post->post_title );
		}
		$rdates = bcal_normalize_rdates( $rdates, substr( $start, 11 ) );

		// Price and currency.
		$price    = BCal_Import_Writer::price( $get( '_EventCost' ) );
		$currency = bcal_sanitize_currency( $get( '_EventCurrencyCode' ) );
		if ( '' === $currency && '' !== $get( '_EventCurrencySymbol' ) ) {
			$symbol   = BCal_Import_Writer::price( '1 ' . $get( '_EventCurrencySymbol' ) );
			$currency = $symbol['currency'];
		}
		if ( '' === $currency ) {
			$currency = $price['currency'];
		}

		$status_map = array(
			'canceled'  => 'cancelled',
			'cancelled' => 'cancelled',
			'postponed' => 'postponed',
		);
		$status     = isset( $status_map[ strtolower( $get( '_tribe_events_status' ) ) ] ) ? $status_map[ strtolower( $get( '_tribe_events_status' ) ) ] : '';
		$online     = in_array( strtolower( $get( '_tribe_events_is_virtual' ) ), array( 'yes', '1', 'true' ), true );
		$online_url = $online ? esc_url_raw( $get( '_tribe_events_virtual_url' ) ) : '';
		$ticket     = ! empty( $session['options']['website_to_ticket'] ) ? esc_url_raw( $get( '_EventURL' ) ) : '';

		// Terms.
		$terms    = array();
		$venue_id = 0;
		foreach ( isset( $m['_EventVenueID'] ) ? (array) $m['_EventVenueID'] : array() as $venue_post ) {
			$venue_id = self::venue_term( (int) $venue_post, $session );
			if ( $venue_id ) {
				break;
			}
		}
		if ( $venue_id ) {
			$terms['bcal_venue'] = array( $venue_id );
			$city                = (int) get_term_meta( $venue_id, 'bcal_city_id', true );
			if ( $city ) {
				$terms['bcal_city'] = array( $city );
			}
		}
		$orgs = array();
		foreach ( isset( $m['_EventOrganizerID'] ) ? (array) $m['_EventOrganizerID'] : array() as $org_post ) {
			$org = self::organizer_term( (int) $org_post, $session );
			if ( $org ) {
				$orgs[] = $org;
			}
		}
		if ( $orgs ) {
			$terms['bcal_organizer'] = array_values( array_unique( $orgs ) );
		}
		$map    = isset( $session['cursor']['catmap'] ) ? (array) $session['cursor']['catmap'] : array();
		$source = $wpdb->get_col( $wpdb->prepare( "SELECT tt.term_id FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tr.object_id = %d AND tt.taxonomy = 'tribe_events_cat'", $id ) ); // phpcs:ignore WordPress.DB
		$cats   = array();
		foreach ( $source as $cat ) {
			if ( isset( $map[ (int) $cat ] ) ) {
				$cats[] = (int) $map[ (int) $cat ];
			}
		}
		if ( $cats ) {
			$terms['bcal_category'] = array_values( array_unique( $cats ) );
		}

		// Convert.
		$wpdb->update( $wpdb->posts, array( 'post_type' => BCAL_PT ), array( 'ID' => $id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		clean_post_cache( $id );

		$values  = array(
			'start'      => $start,
			'end'        => $end,
			'all_day'    => $all_day ? 1 : '',
			'rrule'      => $rrule,
			'exrule'     => $exrule,
			'rdates'     => implode( ',', $rdates ),
			'exdates'    => implode( ',', array_unique( $exdates ) ),
			'ticket_url' => $ticket,
			'price'      => $price['price'],
			'currency'   => $currency,
			'status'     => $status,
			'online'     => $online ? 1 : '',
			'online_url' => $online_url,
			'featured'   => in_array( strtolower( $get( '_tribe_featured' ) ), array( 'yes', '1', 'true' ), true ) ? 1 : '',
			'source_id'  => 'tec:' . $id,
		);
		$written = array();
		foreach ( $values as $key => $value ) {
			if ( '' === (string) $value || '' !== (string) get_post_meta( $id, '_bcal_' . $key, true ) ) {
				continue;
			}
			update_post_meta( $id, '_bcal_' . $key, $value );
			$written[] = '_bcal_' . $key;
		}
		update_post_meta( $id, '_bcalimp_tec', 1 );
		$written[] = '_bcalimp_tec';

		foreach ( $terms as $taxonomy => $ids ) {
			wp_set_object_terms( $id, $ids, $taxonomy, true );
		}

		BCal_Import::log(
			$sid,
			'post',
			$id,
			'converted',
			array(
				'from'  => 'tribe_events',
				'meta'  => $written,
				'terms' => $terms,
			)
		);
		BCal_Import::stamp( $id );
		BCal_Import::count( $session, 'converted' );
	}
}
