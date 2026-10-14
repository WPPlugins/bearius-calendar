<?php
/**
 * .ics subscriptions: calendars checked on a schedule, with new events
 * added and changed ones updated automatically.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Subscriptions.
 */
class BCal_Import_Feeds {

	const OPTION = 'bcal_feeds';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'bcal_feeds_check', array( __CLASS__, 'check' ) );
	}

	/**
	 * Check intervals in seconds.
	 *
	 * @return array key => array( seconds, label )
	 */
	public static function intervals() {
		return array(
			'hourly'  => array( HOUR_IN_SECONDS, __( 'Every hour', 'bearius-calendar' ) ),
			'6h'      => array( 6 * HOUR_IN_SECONDS, __( 'Every 6 hours', 'bearius-calendar' ) ),
			'12h'     => array( 12 * HOUR_IN_SECONDS, __( 'Twice a day', 'bearius-calendar' ) ),
			'daily'   => array( DAY_IN_SECONDS, __( 'Once a day', 'bearius-calendar' ) ),
			'weekly'  => array( WEEK_IN_SECONDS, __( 'Once a week', 'bearius-calendar' ) ),
		);
	}

	/**
	 * Defaults of a subscription.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array_merge(
			BCal_Import_ICS::defaults(),
			array(
				'id'       => '',
				'name'     => '',
				'url'      => '',
				'enabled'  => 1,
				'interval' => 'daily',
				'owner'    => 0,
				'created'  => 0,
				'state'    => array(),
			)
		);
	}

	/**
	 * All subscriptions.
	 *
	 * @return array
	 */
	public static function all() {
		wp_cache_delete( self::OPTION, 'options' );
		$feeds = get_option( self::OPTION, array() );
		$feeds = is_array( $feeds ) ? $feeds : array();
		foreach ( $feeds as $id => $feed ) {
			$feeds[ $id ] = array_merge( self::defaults(), (array) $feed );
		}
		return $feeds;
	}

	/**
	 * One subscription.
	 *
	 * @param string $id ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		$feeds = self::all();
		return isset( $feeds[ $id ] ) ? $feeds[ $id ] : null;
	}

	/**
	 * Saves a subscription.
	 *
	 * @param array $feed Subscription.
	 * @return string ID.
	 */
	public static function save( $feed ) {
		$feeds = self::all();
		if ( empty( $feed['id'] ) ) {
			$feed['id']      = 'f' . strtolower( wp_generate_password( 10, false, false ) );
			$feed['created'] = time();
		}
		$feeds[ $feed['id'] ] = array_merge( self::defaults(), $feed );
		update_option( self::OPTION, $feeds, false );
		return $feed['id'];
	}

	/**
	 * Removes a subscription (its events stay unless purged).
	 *
	 * @param string $id ID.
	 */
	public static function delete( $id ) {
		$feeds = self::all();
		unset( $feeds[ $id ] );
		update_option( self::OPTION, $feeds, false );
	}

	/**
	 * Whether a subscription has a run queued or in progress.
	 *
	 * @param string $id ID.
	 * @return bool
	 */
	public static function busy( $id ) {
		foreach ( BCal_Import::sessions( true ) as $session ) {
			if ( $session['feed'] === $id && in_array( $session['status'], array( 'queued', 'running', 'paused', 'undoing' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Starts a run of a subscription.
	 *
	 * @param string $id    ID.
	 * @param bool   $force Ignore "not modified" answers.
	 * @return string Session ID or empty string.
	 */
	public static function start( $id, $force = false ) {
		$feed = self::get( $id );
		if ( ! $feed || self::busy( $id ) ) {
			return '';
		}
		$label = '' !== $feed['name'] ? $feed['name'] : (string) wp_parse_url( $feed['url'], PHP_URL_HOST );
		return BCal_Import::create(
			'ics',
			$label,
			array(
				'mode'  => 'url',
				'force' => $force ? 1 : 0,
			),
			$id
		);
	}

	/**
	 * Hourly check: starts the subscriptions that are due.
	 */
	public static function check() {
		$intervals = self::intervals();
		foreach ( self::all() as $id => $feed ) {
			if ( empty( $feed['enabled'] ) || '' === $feed['url'] ) {
				continue;
			}
			$every = isset( $intervals[ $feed['interval'] ] ) ? $intervals[ $feed['interval'] ][0] : DAY_IN_SECONDS;
			$last  = isset( $feed['state']['last_run'] ) ? (int) $feed['state']['last_run'] : 0;
			// Five minutes of slack, so an hourly check does not skip a turn.
			if ( time() - $last >= $every - 5 * MINUTE_IN_SECONDS ) {
				self::start( $id );
			}
		}
	}
}
BCal_Import_Feeds::init();
