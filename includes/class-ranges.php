<?php
/**
 * Date ranges: the first and last month with events, for the whole calendar
 * and for every city, venue, category and organizer.
 *
 * A small table holds one row per scope, so a page needs one primary key
 * lookup to know where the month navigation ends. New dates widen the rows at
 * once; everything else is recounted in the background, once per batch of
 * changes.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Range storage and lookups.
 */
class BCal_Ranges {

	/**
	 * Background recount hook.
	 */
	const HOOK = 'bcal_ranges_rebuild';

	/**
	 * Option with the number of the last finished recount.
	 */
	const OPTION = 'bcal_ranges_rev';

	/**
	 * Earliest month of the navigation. Older dates are typing errors in
	 * imported data far more often than real events.
	 */
	const FLOOR = '1970-01';

	/**
	 * How many years ahead the navigation can reach.
	 */
	const YEARS_AHEAD = 10;

	/**
	 * Rows to widen at the end of the request.
	 *
	 * @var array
	 */
	private static $widen = array();

	/**
	 * Whether a recount is needed.
	 *
	 * @var bool
	 */
	private static $dirty = false;

	/**
	 * Rows read in this request.
	 *
	 * @var array
	 */
	private static $rows = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		// After BCal_Index::flush(), which writes the dates.
		add_action( 'shutdown', array( __CLASS__, 'flush' ), 20 );
		add_action( self::HOOK, array( __CLASS__, 'rebuild' ) );
		add_action( 'bcal_daily', array( __CLASS__, 'mark_dirty' ), 20 );
		add_action( 'edited_term', array( __CLASS__, 'on_term' ), 10, 3 );
		add_action( 'delete_term', array( __CLASS__, 'on_term' ), 10, 3 );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'bcal_ranges';
	}

	/**
	 * Asks for a recount in the background.
	 */
	public static function mark_dirty() {
		self::$dirty = true;
	}

	/**
	 * A changed or deleted term can move events between parents.
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy.
	 */
	public static function on_term( $term_id, $tt_id, $taxonomy ) {
		if ( in_array( $taxonomy, array( 'bcal_category', 'bcal_organizer', 'bcal_city', 'bcal_venue' ), true ) ) {
			self::mark_dirty();
		}
	}

	/**
	 * Notes the dates of an event, so its months open at once.
	 *
	 * @param int    $post_id Event ID.
	 * @param int    $city    City term ID.
	 * @param int    $venue   Venue term ID.
	 * @param string $first   First day, "Y-m-d".
	 * @param string $last    Last day, "Y-m-d".
	 * @param int    $count   Number of dates.
	 */
	public static function widen( $post_id, $city, $venue, $first, $last, $count ) {
		$scopes = array( 'all:0' );
		if ( $city ) {
			$scopes[] = 'city:' . (int) $city;
		}
		if ( $venue ) {
			$scopes[] = 'venue:' . (int) $venue;
		}
		foreach ( array( 'bcal_category', 'bcal_organizer' ) as $taxonomy ) {
			$terms = get_the_terms( $post_id, $taxonomy );
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				foreach ( array_merge( array( (int) $term->term_id ), get_ancestors( (int) $term->term_id, $taxonomy, 'taxonomy' ) ) as $term_id ) {
					$scopes[] = 'term:' . (int) $term_id;
				}
			}
		}
		foreach ( array_unique( $scopes ) as $scope ) {
			if ( isset( self::$widen[ $scope ] ) ) {
				self::$widen[ $scope ] = array(
					min( self::$widen[ $scope ][0], $first ),
					max( self::$widen[ $scope ][1], $last ),
					self::$widen[ $scope ][2] + $count,
				);
			} else {
				self::$widen[ $scope ] = array( $first, $last, $count );
			}
		}
	}

	/**
	 * End of the request: writes the noted dates and schedules one recount.
	 */
	public static function flush() {
		$built = (int) get_option( self::OPTION );

		if ( self::$widen && $built ) {
			// Revision 0 marks rows added between two recounts.
			self::write( self::$widen, 0 );
		}
		self::$widen = array();

		if ( self::$dirty ) {
			self::$dirty = false;
			// A running import ends up here many times: one recount is enough.
			if ( ! wp_next_scheduled( self::HOOK ) ) {
				wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, self::HOOK );
			}
		}
	}

	/**
	 * Writes rows in batches. Revision 0 only widens what is there.
	 *
	 * @param array $rows "scope:id" => array( first, last, count ).
	 * @param int   $rev  Revision.
	 */
	private static function write( $rows, $rev ) {
		global $wpdb;

		foreach ( array_chunk( $rows, 300, true ) as $chunk ) {
			$params = array( self::table() );
			foreach ( $chunk as $key => $row ) {
				list( $scope, $id ) = explode( ':', $key );
				array_push( $params, $scope, (int) $id, $row[0], $row[1], (int) $row[2], $rev );
			}
			$values = implode( ', ', array_fill( 0, count( $chunk ), '( %s, %d, %s, %s, %d, %d )' ) );
			$update = $rev
				? 'first_day = VALUES( first_day ), last_day = VALUES( last_day ), dates = VALUES( dates ), rev = VALUES( rev )'
				: 'first_day = LEAST( first_day, VALUES( first_day ) ), last_day = GREATEST( last_day, VALUES( last_day ) ), dates = dates + VALUES( dates )';
			$wpdb->query( $wpdb->prepare( 'INSERT INTO %i ( scope, object_id, first_day, last_day, dates, rev ) VALUES ' . $values . ' ON DUPLICATE KEY UPDATE ' . $update, ...$params ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed fragments, every value is a placeholder.
		}
		self::$rows = array();
	}

	/**
	 * Recounts every range. Old rows stay readable until the new ones are in.
	 *
	 * @return bool False when another request is already counting.
	 */
	public static function rebuild() {
		global $wpdb;

		$lock = substr( md5( DB_NAME . self::table() ), 0, 24 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 0 )', 'bcal_' . $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return false;
		}

		$dates = BCal_Install::table();
		$table = self::table();
		$rev   = max( 1, (int) get_option( self::OPTION ) ) + 1;
		$rows  = array();

		// Rows added since the last recount are checked like all others.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET rev = 1 WHERE rev = 0', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$all = $wpdb->get_row( $wpdb->prepare( 'SELECT MIN( start_date ) AS first_day, DATE( MAX( end_dt ) ) AS last_day, COUNT(*) AS dates FROM %i WHERE hidden = 0', $dates ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $all && $all->dates ) {
			$rows['all:0'] = array( $all->first_day, $all->last_day, (int) $all->dates );
		}

		foreach ( array( 'city' => 'city_id', 'venue' => 'venue_id' ) as $scope => $column ) {
			$found = $wpdb->get_results( $wpdb->prepare( 'SELECT %i AS id, MIN( start_date ) AS first_day, DATE( MAX( end_dt ) ) AS last_day, COUNT(*) AS dates FROM %i WHERE hidden = 0 AND %i > 0 GROUP BY %i', $column, $dates, $column, $column ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			foreach ( (array) $found as $row ) {
				$rows[ $scope . ':' . (int) $row->id ] = array( $row->first_day, $row->last_day, (int) $row->dates );
			}
		}

		$found = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT tt.term_id AS id, tt.taxonomy, MIN( o.start_date ) AS first_day, DATE( MAX( o.end_dt ) ) AS last_day, COUNT(*) AS dates
				FROM {$wpdb->term_taxonomy} tt
				INNER JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
				INNER JOIN %i o ON o.event_id = tr.object_id
				WHERE tt.taxonomy IN ( 'bcal_category', 'bcal_organizer' ) AND o.hidden = 0
				GROUP BY tt.term_id, tt.taxonomy",
				$dates
			)
		);
		foreach ( (array) $found as $row ) {
			// A parent category lists the events of its children too.
			foreach ( array_merge( array( (int) $row->id ), get_ancestors( (int) $row->id, $row->taxonomy, 'taxonomy' ) ) as $term_id ) {
				$key = 'term:' . (int) $term_id;
				if ( isset( $rows[ $key ] ) ) {
					$rows[ $key ] = array( min( $rows[ $key ][0], $row->first_day ), max( $rows[ $key ][1], $row->last_day ), $rows[ $key ][2] + (int) $row->dates );
				} else {
					$rows[ $key ] = array( $row->first_day, $row->last_day, (int) $row->dates );
				}
			}
		}

		self::write( $rows, $rev );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE rev > 0 AND rev <> %d', $table, $rev ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		update_option( self::OPTION, $rev, true );
		self::$rows = array();

		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', 'bcal_' . $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		return true;
	}

	/**
	 * Rows of the given scopes.
	 *
	 * @param array $keys "scope:id" keys.
	 * @return array key => array( first, last, count ), null when the scope has no events.
	 */
	private static function rows( $keys ) {
		global $wpdb;

		$missing = array();
		foreach ( $keys as $key ) {
			if ( ! array_key_exists( $key, self::$rows ) ) {
				$missing[]          = $key;
				self::$rows[ $key ] = null;
			}
		}
		if ( $missing ) {
			$params = array( self::table() );
			foreach ( $missing as $key ) {
				list( $scope, $id ) = explode( ':', $key );
				array_push( $params, $scope, (int) $id );
			}
			$where = implode( ' OR ', array_fill( 0, count( $missing ), '( scope = %s AND object_id = %d )' ) );
			$found = $wpdb->get_results( $wpdb->prepare( 'SELECT scope, object_id, first_day, last_day, dates FROM %i WHERE ' . $where, ...$params ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed fragments, every value is a placeholder.
			foreach ( (array) $found as $row ) {
				self::$rows[ $row->scope . ':' . (int) $row->object_id ] = array( $row->first_day, $row->last_day, (int) $row->dates );
			}
		}
		return array_intersect_key( self::$rows, array_flip( $keys ) );
	}

	/**
	 * Months visitors can browse.
	 *
	 * @param array $query City, venue, categories and organizers, as for BCal_Query::get().
	 * @return array { first: "Y-m", last: "Y-m", dates: int } The current month is always inside.
	 */
	public static function get( $query = array() ) {
		$now     = new DateTimeImmutable( 'now', wp_timezone() );
		$current = $now->format( 'Y-m' );
		$month   = $now->modify( 'first day of this month' );
		$first   = self::FLOOR;
		$last    = $month->modify( '+' . self::YEARS_AHEAD . ' years' )->format( 'Y-m' );
		$dates   = PHP_INT_MAX;

		// First visit after the update. While another request counts, only
		// the outer limits apply.
		if ( get_option( self::OPTION ) || self::rebuild() ) {
			$groups = array( array( 'all:0' ) );
			if ( ! empty( $query['city'] ) ) {
				$groups[] = array( 'city:' . (int) $query['city'] );
			}
			if ( ! empty( $query['venue'] ) ) {
				$groups[] = array( 'venue:' . (int) $query['venue'] );
			}
			foreach ( array( 'categories', 'organizers' ) as $arg ) {
				$ids = empty( $query[ $arg ] ) ? array() : array_filter( array_map( 'intval', (array) $query[ $arg ] ) );
				if ( $ids ) {
					$groups[] = array_map(
						function ( $id ) {
							return 'term:' . $id;
						},
						array_values( array_unique( $ids ) )
					);
				}
			}

			$rows = self::rows( array_unique( array_merge( ...$groups ) ) );
			foreach ( $groups as $keys ) {
				$found = array_values( array_filter( array_intersect_key( $rows, array_flip( $keys ) ) ) );
				if ( ! $found ) {
					$first = $current;
					$last  = $current;
					$dates = 0;
					break;
				}
				// Several categories in one calendar: from the earliest to the latest.
				$first = max( $first, substr( min( array_column( $found, 0 ) ), 0, 7 ) );
				$last  = min( $last, substr( max( array_column( $found, 1 ) ), 0, 7 ) );
				$dates = min( $dates, array_sum( array_column( $found, 2 ) ) );
			}
			if ( $first > $last ) {
				$first = $current;
				$last  = $current;
			}
		}

		$back = (int) bcal_opt( 'months_back' );
		if ( $back > 0 ) {
			$first = max( $first, $month->modify( '-' . $back . ' months' )->format( 'Y-m' ) );
		}

		return array(
			'first' => min( $first, $current ),
			'last'  => max( $last, $current ),
			'dates' => $dates,
		);
	}
}
