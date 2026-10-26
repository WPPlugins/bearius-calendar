<?php
/**
 * Import core: sessions, a background queue and the undo log.
 *
 * Every import is a session. Work runs in small batches from WP-Cron (and
 * faster while the Import screen is open), each batch within a time and
 * memory budget, so thousands of events import on modest hosting. Whatever
 * a session creates or changes is written to a log, so it can be undone
 * until the session is approved.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Import sessions and queue.
 */
class BCal_Import {

	const OPTION = 'bcal_import_sessions';
	const LOCK   = 'bcal_import_lock';

	/**
	 * Source handlers: key => class.
	 *
	 * @var array
	 */
	private static $sources = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_sources' ), 20 );
		add_action( 'bcal_import_tick', array( __CLASS__, 'cron_tick' ) );
		add_action( 'bcal_daily', array( __CLASS__, 'cleanup' ) );
		add_action( 'wp_ajax_bcal_import_tick', array( __CLASS__, 'ajax_tick' ) );
	}

	/**
	 * Registers source handlers. Add-ons can add their own.
	 */
	public static function register_sources() {
		self::$sources = (array) apply_filters(
			'bcal_import_sources',
			array(
				'tec'    => 'BCal_Import_TEC',
				'ics'    => 'BCal_Import_ICS',
				'fields' => 'BCal_Import_Fields',
			)
		);
	}

	/**
	 * Handler class of a source.
	 *
	 * @param string $source Source key.
	 * @return string Class name or empty string.
	 */
	public static function handler( $source ) {
		if ( ! self::$sources ) {
			self::register_sources();
		}
		return isset( self::$sources[ $source ] ) && class_exists( self::$sources[ $source ] ) ? self::$sources[ $source ] : '';
	}

	/* ----------------------------------------------------------------------
	   Sessions
	   ---------------------------------------------------------------------- */

	/**
	 * All sessions, newest first.
	 *
	 * @param bool $fresh Bypass the object cache (another request may have changed it).
	 * @return array
	 */
	public static function sessions( $fresh = false ) {
		if ( $fresh ) {
			wp_cache_delete( self::OPTION, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
		$all = get_option( self::OPTION, array() );
		$all = is_array( $all ) ? $all : array();
		uasort(
			$all,
			function ( $a, $b ) {
				return (int) $b['created'] <=> (int) $a['created'];
			}
		);
		return $all;
	}

	/**
	 * One session.
	 *
	 * @param string $id    Session ID.
	 * @param bool   $fresh Bypass the object cache.
	 * @return array|null
	 */
	public static function get( $id, $fresh = false ) {
		$all = self::sessions( $fresh );
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * Saves a session.
	 *
	 * @param array $session Session.
	 */
	public static function save( $session ) {
		$all                   = self::sessions( true );
		$all[ $session['id'] ] = $session;
		update_option( self::OPTION, $all, false );
	}

	/**
	 * Creates and queues a session.
	 *
	 * @param string $source  Source key.
	 * @param string $label   Label shown in the history.
	 * @param array  $options Source options.
	 * @param string $feed    Subscription ID or empty.
	 * @return string Session ID.
	 */
	public static function create( $source, $label, $options = array(), $feed = '' ) {
		$id      = strtolower( wp_generate_password( 16, false, false ) );
		$session = array(
			'id'       => $id,
			'source'   => $source,
			'label'    => $label,
			'feed'     => (string) $feed,
			'status'   => 'queued',
			'phase'    => '',
			'cursor'   => array(),
			'counts'   => array(),
			'total'    => 0,
			'done'     => 0,
			'warnings' => array(),
			'options'  => $options,
			'created'  => time(),
			'updated'  => time(),
			'finished' => 0,
			'user'     => get_current_user_id(),
			'undo'     => array(),
			'message'  => '',
		);

		$all        = self::sessions( true );
		$all[ $id ] = $session;
		$all        = self::trim( $all );
		update_option( self::OPTION, $all, false );

		self::kick();
		return $id;
	}

	/**
	 * Keeps the history short: old finished sessions are removed together
	 * with their log (they can no longer be undone anyway).
	 *
	 * @param array $all Sessions.
	 * @return array
	 */
	private static function trim( $all ) {
		if ( count( $all ) <= 40 ) {
			return $all;
		}
		uasort(
			$all,
			function ( $a, $b ) {
				return (int) $b['created'] <=> (int) $a['created'];
			}
		);
		$keep = 0;
		foreach ( $all as $id => $session ) {
			++$keep;
			$removable = in_array( $session['status'], array( 'approved', 'undone', 'failed' ), true ) || ( '' !== $session['feed'] && 'done' === $session['status'] );
			if ( $keep > 40 && $removable ) {
				self::delete_log( $id );
				unset( $all[ $id ] );
			}
		}
		return $all;
	}

	/**
	 * Changes the status of a session from the admin screen.
	 *
	 * @param string $id     Session ID.
	 * @param string $action pause|resume|cancel|undo|approve.
	 * @param array  $args   Extra arguments (keep_edited for undo).
	 * @return bool
	 */
	public static function control( $id, $action, $args = array() ) {
		$session = self::get( $id, true );
		if ( ! $session ) {
			return false;
		}

		switch ( $action ) {
			case 'pause':
				if ( in_array( $session['status'], array( 'queued', 'running', 'undoing' ), true ) ) {
					$session['undo']['paused_from'] = $session['status'];
					$session['status']              = 'paused';
				}
				break;
			case 'resume':
				if ( 'paused' === $session['status'] ) {
					$session['status'] = ! empty( $session['undo']['paused_from'] ) ? $session['undo']['paused_from'] : 'queued';
					if ( 'running' === $session['status'] ) {
						$session['status'] = 'queued';
					}
				}
				break;
			case 'cancel':
				$from_undo = isset( $session['undo']['paused_from'] ) && 'undoing' === $session['undo']['paused_from'];
				if ( in_array( $session['status'], array( 'queued', 'running' ), true ) || ( 'paused' === $session['status'] && ! $from_undo ) ) {
					$session['status']   = 'cancelled';
					$session['finished'] = time();
					self::cleanup_files( $session );
				}
				break;
			case 'undo':
				if ( in_array( $session['status'], array( 'done', 'cancelled', 'failed' ), true ) ) {
					$session['status']              = 'undoing';
					$session['undo']['cursor']      = 0;
					$session['undo']['keep_edited'] = ! empty( $args['keep_edited'] );
					$session['undo']['kept']        = 0;
					$session['undo']['removed']     = 0;
				}
				break;
			case 'approve':
				if ( in_array( $session['status'], array( 'done', 'cancelled', 'failed' ), true ) ) {
					self::delete_log( $id );
					$session['status'] = 'approved';
				}
				break;
			default:
				return false;
		}

		$session['updated'] = time();
		self::save( $session );
		self::kick();
		return true;
	}

	/* ----------------------------------------------------------------------
	   Queue
	   ---------------------------------------------------------------------- */

	/**
	 * Makes sure the queue runs soon.
	 *
	 * @param int $delay Seconds.
	 */
	public static function kick( $delay = 3 ) {
		if ( ! self::active() ) {
			return;
		}
		if ( ! wp_next_scheduled( 'bcal_import_tick' ) ) {
			wp_schedule_single_event( time() + $delay, 'bcal_import_tick' );
		}
	}

	/**
	 * The session that should run now: undo first, then the oldest queued.
	 *
	 * @return array|null
	 */
	public static function active() {
		$candidates = array();
		foreach ( self::sessions( true ) as $session ) {
			if ( in_array( $session['status'], array( 'queued', 'running', 'undoing' ), true ) ) {
				$candidates[] = $session;
			}
		}
		if ( ! $candidates ) {
			return null;
		}
		usort(
			$candidates,
			function ( $a, $b ) {
				$pa = 'undoing' === $a['status'] ? 0 : 1;
				$pb = 'undoing' === $b['status'] ? 0 : 1;
				if ( $pa !== $pb ) {
					return $pa <=> $pb;
				}
				// Undo the newest import first, so terms shared by several
				// imports are removed by the last one that still uses them.
				if ( 0 === $pa ) {
					return (int) $b['created'] <=> (int) $a['created'];
				}
				return (int) $a['created'] <=> (int) $b['created'];
			}
		);
		return $candidates[0];
	}

	/**
	 * Takes the lock. A lock older than two minutes is considered stale.
	 *
	 * @return bool
	 */
	private static function lock() {
		if ( add_option( self::LOCK, time(), '', false ) ) {
			return true;
		}
		wp_cache_delete( self::LOCK, 'options' );
		$since = (int) get_option( self::LOCK );
		if ( $since && $since < time() - 120 ) {
			update_option( self::LOCK, time(), false );
			return true;
		}
		return false;
	}

	/**
	 * Releases the lock.
	 */
	private static function unlock() {
		delete_option( self::LOCK );
	}

	/**
	 * Seconds available for one run.
	 *
	 * @param int $wanted Wanted budget.
	 * @return float
	 */
	private static function budget( $wanted ) {
		$max = (int) ini_get( 'max_execution_time' );
		if ( $max > 0 ) {
			$wanted = min( $wanted, max( 5, (int) floor( $max * 0.5 ) ) );
		}
		return (float) $wanted;
	}

	/**
	 * Whether memory use is getting close to the limit.
	 *
	 * @return bool
	 */
	public static function memory_tight() {
		$limit = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		if ( $limit <= 0 ) {
			return false;
		}
		return memory_get_usage( true ) > $limit * 0.75;
	}

	/**
	 * WP-Cron entry.
	 */
	public static function cron_tick() {
		self::tick( 20 );
	}

	/**
	 * Runs queued work for a limited time.
	 *
	 * @param int $seconds Budget.
	 * @return bool False when another run holds the lock.
	 */
	public static function tick( $seconds ) {
		if ( ! self::lock() ) {
			return false;
		}

		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'admin' );
		}

		$deadline = microtime( true ) + self::budget( $seconds );

		while ( microtime( true ) < $deadline && ! self::memory_tight() ) {
			$session = self::active();
			if ( ! $session ) {
				break;
			}

			if ( 'queued' === $session['status'] ) {
				$session['status'] = 'running';
				self::save( $session );
			}

			self::begin_work();
			try {
				if ( 'undoing' === $session['status'] ) {
					$more = self::undo_step( $session, $deadline );
				} else {
					$class = self::handler( $session['source'] );
					if ( ! $class ) {
						throw new Exception( 'Unknown import source.' );
					}
					$more = call_user_func_array( array( $class, 'step' ), array( &$session, $deadline ) );
				}
			} catch ( Throwable $e ) {
				$more                = false;
				$session['status']   = 'failed';
				$session['message']  = $e->getMessage();
				$session['finished'] = time();
				self::cleanup_files( $session );
			}
			self::end_work();

			if ( ! $more && in_array( $session['status'], array( 'running', 'undoing' ), true ) ) {
				unset( $session['seen'] );
				$session['status']   = 'undoing' === $session['status'] ? 'undone' : 'done';
				$session['finished'] = time();
				if ( 'undone' === $session['status'] ) {
					self::delete_log( $session['id'] );
				}
				// Nothing to review: subscription checks without changes and
				// deliberate deletions are approved at once.
				$purge = isset( $session['options']['mode'] ) && 'purge' === $session['options']['mode'];
				if ( 'done' === $session['status'] && ( $purge || ( '' !== $session['feed'] && ! self::has_changes( $session ) ) ) ) {
					$session['status'] = 'approved';
					if ( ! $purge && '' === $session['message'] ) {
						$session['message'] = 'no_changes';
					}
					self::delete_log( $session['id'] );
				}
				do_action( 'bcal_import_finished', $session );
			}

			$session['updated'] = time();
			self::store_after_run( $session );
		}

		self::unlock();

		if ( self::active() ) {
			wp_clear_scheduled_hook( 'bcal_import_tick' );
			wp_schedule_single_event( time() + 10, 'bcal_import_tick' );
		}
		return true;
	}

	/**
	 * Whether a session added or changed anything.
	 *
	 * @param array $session Session.
	 * @return bool
	 */
	public static function has_changes( $session ) {
		foreach ( array( 'created', 'updated', 'removed', 'converted', 'images_saved', 'images_linked', 'fields_filled' ) as $key ) {
			if ( ! empty( $session['counts'][ $key ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Saves a session after a run without undoing a pause or a cancel that
	 * arrived from the admin screen in the meantime.
	 *
	 * @param array $session Session.
	 */
	private static function store_after_run( $session ) {
		$stored = self::get( $session['id'], true );
		if ( $stored && in_array( $stored['status'], array( 'paused', 'cancelled' ), true ) && in_array( $session['status'], array( 'running', 'undoing' ), true ) ) {
			$session['status'] = $stored['status'];
			$session['undo']   = array_merge( $session['undo'], $stored['undo'] );
			if ( 'cancelled' === $stored['status'] ) {
				$session['finished'] = $stored['finished'];
			}
		}
		self::save( $session );
	}

	/**
	 * Switches off per-change work that imports do in bulk at the end.
	 */
	private static function begin_work() {
		BCal_Index::pause();
		wp_defer_term_counting( true );
	}

	/**
	 * Restores per-change work and recounts terms.
	 */
	private static function end_work() {
		wp_defer_term_counting( false );
		BCal_Index::resume();
	}

	/**
	 * AJAX: runs a short batch while the Import screen is open and returns
	 * the state of all sessions.
	 */
	public static function ajax_tick() {
		check_ajax_referer( 'bcal_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		if ( self::active() ) {
			self::tick( 8 );
		}
		$out = array();
		foreach ( self::sessions( true ) as $session ) {
			$out[] = self::public_state( $session );
		}
		wp_send_json_success(
			array(
				'sessions' => $out,
				'active'   => (bool) self::active(),
			)
		);
	}

	/**
	 * State of a session for the admin screen.
	 *
	 * @param array $session Session.
	 * @return array
	 */
	public static function public_state( $session ) {
		$labels = self::status_labels();
		$phases = self::phase_labels();
		$total  = max( 0, (int) $session['total'] );
		$done   = min( $total ? $total : (int) $session['done'], (int) $session['done'] );
		return array(
			'id'      => $session['id'],
			'status'  => $session['status'],
			'label'   => isset( $labels[ $session['status'] ] ) ? $labels[ $session['status'] ] : $session['status'],
			'phase'   => isset( $phases[ $session['phase'] ] ) ? $phases[ $session['phase'] ] : '',
			'done'    => $done,
			'total'   => $total,
			'percent' => $total ? (int) floor( $done / $total * 100 ) : ( in_array( $session['status'], array( 'done', 'approved' ), true ) ? 100 : 0 ),
			'counts'  => $session['counts'],
		);
	}

	/* ----------------------------------------------------------------------
	   Remote requests
	   ---------------------------------------------------------------------- */

	/**
	 * Whether an address points to a public server.
	 *
	 * On top of the core check (wp_http_validate_url: http(s), allowed ports,
	 * no private IPv4 ranges), every address the host resolves to must be
	 * public: no loopback, private, link-local (cloud metadata), shared or
	 * reserved IPv4 and IPv6 ranges. Addresses in calendars and on event
	 * pages come from other websites, so they are never trusted.
	 *
	 * @param string $url Address.
	 * @return bool
	 */
	public static function public_url( $url ) {
		return null !== self::public_ips( $url );
	}

	/**
	 * Addresses a public URL resolves to, all of them checked.
	 *
	 * @param string $url Address.
	 * @return array|null IP addresses, or null when the address is not allowed.
	 */
	private static function public_ips( $url ) {
		$url = (string) $url;
		if ( ! preg_match( '#^https?://#i', $url ) || ! wp_http_validate_url( $url ) ) {
			return null;
		}
		$host = strtolower( trim( (string) wp_parse_url( $url, PHP_URL_HOST ), '[]' ) );
		if ( '' === $host ) {
			return null;
		}

		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			$ips = array( $host );
		} else {
			$ips = gethostbynamel( $host );
			$ips = is_array( $ips ) ? $ips : array();
			if ( function_exists( 'dns_get_record' ) ) {
				$records = @dns_get_record( $host, DNS_AAAA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A failed lookup only means no IPv6 address.
				foreach ( is_array( $records ) ? $records : array() as $record ) {
					if ( ! empty( $record['ipv6'] ) ) {
						$ips[] = $record['ipv6'];
					}
				}
			}
		}
		if ( ! $ips ) {
			return null;
		}

		foreach ( $ips as $ip ) {
			if ( ! self::public_ip( $ip ) ) {
				/**
				 * Allows imports from local or private addresses, for example
				 * a calendar server in the company network.
				 *
				 * @param bool   $allow Whether to allow the address.
				 * @param string $url   Address.
				 */
				return apply_filters( 'bcal_allow_private_url', false, $url ) ? $ips : null;
			}
		}
		return $ips;
	}

	/**
	 * Whether one IP address is public.
	 *
	 * IPv6 addresses that carry an IPv4 address (IPv4-mapped ::ffff:0:0/96,
	 * IPv4-compatible ::/96 and NAT64 64:ff9b::/96) are checked as that IPv4
	 * address: PHP treats "::ffff:127.0.0.1" as public, but a connection to
	 * it ends up on the local machine.
	 *
	 * @param string $ip IP address.
	 * @return bool
	 */
	public static function public_ip( $ip ) {
		$ip  = (string) $ip;
		$bin = filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ? inet_pton( $ip ) : false;
		if ( is_string( $bin ) && 16 === strlen( $bin ) ) {
			$prefix = substr( $bin, 0, 12 );
			if ( str_repeat( "\0", 10 ) . "\xff\xff" === $prefix || str_repeat( "\0", 12 ) === $prefix || "\x00\x64\xff\x9b" . str_repeat( "\0", 8 ) === $prefix ) {
				$v4 = inet_ntop( substr( $bin, 12 ) );
				if ( false === $v4 ) {
					return false;
				}
				$ip = $v4;
			}
		}

		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return false;
		}
		// Shared address space (100.64.0.0/10), not covered by the flags above.
		return ! preg_match( '/^100\.(6[4-9]|[7-9]\d|1[01]\d|12[0-7])\./', $ip );
	}

	/**
	 * Makes cURL connect to an address that was checked, so a host cannot
	 * answer with a public address for the check and a local one for the
	 * connection (DNS rebinding). Other HTTP transports resolve on their own.
	 *
	 * @param string $url Address.
	 * @param array  $ips Checked addresses.
	 * @return callable|null Hook to remove after the request.
	 */
	private static function pin_address( $url, $ips ) {
		$host = strtolower( trim( (string) wp_parse_url( $url, PHP_URL_HOST ), '[]' ) );
		if ( '' === $host || filter_var( $host, FILTER_VALIDATE_IP ) || ! defined( 'CURLOPT_RESOLVE' ) ) {
			return null;
		}
		$ip = '';
		foreach ( $ips as $candidate ) {
			if ( filter_var( $candidate, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
				$ip = $candidate;
				break;
			}
		}
		if ( '' === $ip ) {
			// Without brackets: understood by old and new versions of libcurl.
			$ip = (string) $ips[0];
		}
		$port = (int) wp_parse_url( $url, PHP_URL_PORT );
		if ( ! $port ) {
			$port = 0 === stripos( $url, 'https://' ) ? 443 : 80;
		}
		$entry = $host . ':' . $port . ':' . $ip;

		$hook = static function ( $handle, $args, $request_url ) use ( $url, $entry ) {
			if ( (string) $request_url === $url ) {
				curl_setopt( $handle, CURLOPT_RESOLVE, array( $entry ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Pins the checked address on the handle WordPress created.
			}
		};
		add_action( 'http_api_curl', $hook, 10, 3 );
		return $hook;
	}

	/**
	 * GET request that checks every address on the way: each redirect is
	 * followed by hand and checked with public_url() before it is requested.
	 *
	 * @param string $url  Address.
	 * @param array  $args Arguments for wp_safe_remote_get(); "redirection" is the number of redirects to follow.
	 * @return array|WP_Error
	 */
	public static function remote_get( $url, $args = array() ) {
		$hops                = isset( $args['redirection'] ) ? max( 0, (int) $args['redirection'] ) : 3;
		$args['redirection'] = 0;
		$url                 = (string) $url;

		for ( $hop = 0; $hop <= $hops; $hop++ ) {
			$ips = self::public_ips( $url );
			if ( null === $ips ) {
				return new WP_Error( 'bcal_unsafe_url', __( 'This address is not allowed (for example a local network).', 'bearius-calendar' ) );
			}
			$pin      = self::pin_address( $url, $ips );
			$response = wp_safe_remote_get( $url, $args );
			if ( $pin ) {
				remove_action( 'http_api_curl', $pin, 10 );
			}
			if ( is_wp_error( $response ) ) {
				return $response;
			}
			$code     = (int) wp_remote_retrieve_response_code( $response );
			$location = wp_remote_retrieve_header( $response, 'location' );
			if ( is_array( $location ) ) {
				$location = end( $location );
			}
			if ( $code < 300 || $code > 399 || 304 === $code || '' === (string) $location ) {
				return $response;
			}
			$url = WP_Http::make_absolute_url( (string) $location, $url );
		}
		return new WP_Error( 'http_request_failed', __( 'Too many redirects.', 'bearius-calendar' ) );
	}

	/* ----------------------------------------------------------------------
	   Log and report helpers used by sources
	   ---------------------------------------------------------------------- */

	/**
	 * Writes a log entry.
	 *
	 * @param string $session Session ID.
	 * @param string $type    post|term|attachment|postmeta|termmeta|setting.
	 * @param int    $obj_id  Object ID.
	 * @param string $action  created|converted|updated|status|added|mapped|changed.
	 * @param mixed  $data    Data needed to undo.
	 */
	public static function log( $session, $type, $obj_id, $action, $data = null ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			BCal_Install::log_table(),
			array(
				'session'  => $session,
				'obj_type' => $type,
				'obj_id'   => (int) $obj_id,
				'action'   => $action,
				'data'     => null === $data ? null : wp_json_encode( $data ),
				'created'  => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%d', '%s', '%s', '%s' )
		);
	}

	/**
	 * Deletes the log of a session.
	 *
	 * @param string $session Session ID.
	 */
	public static function delete_log( $session ) {
		global $wpdb;
		$wpdb->delete( BCal_Install::log_table(), array( 'session' => $session ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Adds to a counter of the session.
	 *
	 * @param array  $session Session (by reference).
	 * @param string $key     Counter.
	 * @param int    $by      Amount.
	 */
	public static function count( &$session, $key, $by = 1 ) {
		$session['counts'][ $key ] = ( isset( $session['counts'][ $key ] ) ? (int) $session['counts'][ $key ] : 0 ) + $by;
	}

	/**
	 * Records a warning with a few examples.
	 *
	 * @param array  $session Session (by reference).
	 * @param string $code    Warning code.
	 * @param string $sample  Example, e.g. an event title or a file address.
	 */
	public static function warn( &$session, $code, $sample = '' ) {
		if ( ! isset( $session['warnings'][ $code ] ) ) {
			$session['warnings'][ $code ] = array(
				'count'   => 0,
				'samples' => array(),
			);
		}
		++$session['warnings'][ $code ]['count'];
		$sample = wp_strip_all_tags( (string) $sample );
		if ( '' !== $sample && count( $session['warnings'][ $code ]['samples'] ) < 8 ) {
			$session['warnings'][ $code ]['samples'][] = function_exists( 'mb_substr' ) ? mb_substr( $sample, 0, 160 ) : substr( $sample, 0, 160 );
		}
	}

	/**
	 * Marks a post as last written by an import, so undo can tell whether
	 * someone edited it afterwards.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function stamp( $post_id ) {
		clean_post_cache( $post_id );
		$post = get_post( $post_id );
		if ( $post ) {
			update_post_meta( $post_id, '_bcalimp_mod', $post->post_modified_gmt );
		}
	}

	/**
	 * Whether a post was edited by someone after the import wrote it.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	public static function edited_since_import( $post ) {
		$stamp = (string) get_post_meta( $post->ID, '_bcalimp_mod', true );
		return '' !== $stamp && $stamp !== $post->post_modified_gmt;
	}

	/**
	 * Syncs the index of events written by a session, in batches.
	 *
	 * @param array $session  Session (by reference). Uses cursor "sync".
	 * @param float $deadline Deadline.
	 * @return bool True when more remain.
	 */
	public static function sync_logged( &$session, $deadline ) {
		global $wpdb;
		$after = isset( $session['cursor']['sync'] ) ? (int) $session['cursor']['sync'] : 0;
		$table = BCal_Install::log_table();

		while ( microtime( true ) < $deadline ) {
			$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT id, obj_id FROM %i WHERE session = %s AND obj_type = 'post' AND id > %d ORDER BY id ASC LIMIT 50",
					$table,
					$session['id'],
					$after
				)
			);
			if ( ! $rows ) {
				unset( $session['cursor']['sync'] );
				return false;
			}
			foreach ( $rows as $row ) {
				BCal_Index::sync_event( (int) $row->obj_id );
				$after = (int) $row->id;
			}
			$session['cursor']['sync'] = $after;
		}
		return true;
	}

	/* ----------------------------------------------------------------------
	   Undo
	   ---------------------------------------------------------------------- */

	/**
	 * One batch of undo, newest log entries first.
	 *
	 * @param array $session  Session (by reference).
	 * @param float $deadline Deadline.
	 * @return bool True when more remain.
	 */
	private static function undo_step( &$session, $deadline ) {
		global $wpdb;
		$table  = BCal_Install::log_table();
		$cursor = ! empty( $session['undo']['cursor'] ) ? (int) $session['undo']['cursor'] : PHP_INT_MAX;

		while ( microtime( true ) < $deadline && ! self::memory_tight() ) {
			$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					'SELECT * FROM %i WHERE session = %s AND id < %d ORDER BY id DESC LIMIT 40',
					$table,
					$session['id'],
					$cursor
				)
			);
			if ( ! $rows ) {
				if ( ! empty( $session['undo']['flush'] ) ) {
					update_option( 'bcal_flush_rewrite', 1, false );
				}
				return false;
			}
			foreach ( $rows as $row ) {
				self::revert( $row, $session );
				$cursor                    = (int) $row->id;
				$session['undo']['cursor'] = $cursor;
				if ( microtime( true ) >= $deadline ) {
					return true;
				}
			}
		}
		return true;
	}

	/**
	 * Reverts one log entry.
	 *
	 * @param object $row     Log row.
	 * @param array  $session Session (by reference).
	 */
	private static function revert( $row, &$session ) {
		global $wpdb;
		$data = null === $row->data ? array() : json_decode( (string) $row->data, true );
		$data = is_array( $data ) ? $data : array();
		$id   = (int) $row->obj_id;
		$keep = ! empty( $session['undo']['keep_edited'] );

		switch ( $row->obj_type ) {
			case 'post':
				$post = get_post( $id );
				if ( ! $post ) {
					return;
				}
				if ( $keep && in_array( $row->action, array( 'created', 'converted', 'updated' ), true ) && self::edited_since_import( $post ) ) {
					++$session['undo']['kept'];
					return;
				}
				if ( 'created' === $row->action ) {
					wp_delete_post( $id, true );
					++$session['undo']['removed'];
				} elseif ( 'converted' === $row->action ) {
					foreach ( (array) ( isset( $data['meta'] ) ? $data['meta'] : array() ) as $key ) {
						delete_post_meta( $id, (string) $key );
					}
					foreach ( (array) ( isset( $data['terms'] ) ? $data['terms'] : array() ) as $taxonomy => $ids ) {
						if ( taxonomy_exists( $taxonomy ) ) {
							wp_remove_object_terms( $id, array_map( 'intval', (array) $ids ), $taxonomy );
						}
					}
					if ( ! empty( $data['from'] ) ) {
						$restore = array( 'post_type' => sanitize_key( $data['from'] ) );
						if ( isset( $data['title'] ) && '' !== (string) $data['title'] ) {
							$restore['post_title'] = (string) $data['title'];
						}
						$wpdb->update( $wpdb->posts, $restore, array( 'ID' => $id ), array_fill( 0, count( $restore ), '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					}
					delete_post_meta( $id, '_bcalimp_mod' );
					clean_post_cache( $id );
					BCal_Index::delete_event( $id );
					++$session['undo']['removed'];
				} elseif ( 'updated' === $row->action || 'status' === $row->action ) {
					self::restore_fields( $id, $data );
				}
				break;

			case 'term':
				if ( 'created' !== $row->action || empty( $data['taxonomy'] ) ) {
					return;
				}
				$taxonomy = (string) $data['taxonomy'];
				$term     = get_term( $id, $taxonomy );
				if ( ! $term || is_wp_error( $term ) ) {
					return;
				}
				// Keep terms that are still used by something outside this import.
				$used = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB
					$wpdb->prepare(
						"SELECT COUNT(*) FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.term_id = %d AND tt.taxonomy = %s",
						$id,
						$taxonomy
					)
				);
				if ( ! $used ) {
					wp_delete_term( $id, $taxonomy );
				}
				break;

			case 'termmeta':
				if ( ! empty( $data['key'] ) ) {
					delete_term_meta( $id, (string) $data['key'], isset( $data['value'] ) ? $data['value'] : '' );
				}
				break;

			case 'postmeta':
				$post = get_post( $id );
				if ( $post && $keep && self::edited_since_import( $post ) ) {
					return;
				}
				if ( ! empty( $data['key'] ) && $post ) {
					if ( array_key_exists( 'before', $data ) && null !== $data['before'] && '' !== $data['before'] ) {
						update_post_meta( $id, (string) $data['key'], $data['before'] );
					} else {
						delete_post_meta( $id, (string) $data['key'] );
					}
				}
				break;

			case 'attachment':
				if ( 'created' !== $row->action || ! get_post( $id ) ) {
					return;
				}
				$used = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB
					$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value = %s", (string) $id )
				);
				if ( ! $used ) {
					wp_delete_attachment( $id, true );
				}
				break;

			case 'option':
				// One key of an option array written by an import.
				if ( ! empty( $data['name'] ) && isset( $data['key'] ) && in_array( $data['name'], array( 'bcal_cf_converted' ), true ) ) {
					$option = get_option( (string) $data['name'], array() );
					$option = is_array( $option ) ? $option : array();
					if ( ! empty( $data['existed'] ) ) {
						$option[ (string) $data['key'] ] = isset( $data['before'] ) ? $data['before'] : null;
					} else {
						unset( $option[ (string) $data['key'] ] );
					}
					update_option( (string) $data['name'], $option );
					$session['undo']['flush'] = true;
				}
				break;

			case 'setting':
				if ( ! empty( $data['before'] ) && is_array( $data['before'] ) ) {
					$settings = get_option( 'bcal_settings', array() );
					$settings = is_array( $settings ) ? $settings : array();
					foreach ( $data['before'] as $key => $value ) {
						$settings[ $key ] = $value;
					}
					update_option( 'bcal_settings', $settings );
					bcal_settings( true );
					$session['undo']['flush'] = true;
				}
				break;
		}
	}

	/**
	 * Restores fields saved before an update.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $data    { post: {field: value}, meta: {key: value}, terms: {taxonomy: ids} }.
	 */
	private static function restore_fields( $post_id, $data ) {
		if ( ! empty( $data['post'] ) && is_array( $data['post'] ) ) {
			$update = array( 'ID' => $post_id );
			foreach ( array( 'post_title', 'post_content', 'post_status' ) as $field ) {
				if ( isset( $data['post'][ $field ] ) ) {
					$update[ $field ] = $data['post'][ $field ];
				}
			}
			if ( count( $update ) > 1 ) {
				wp_update_post( wp_slash( $update ) );
			}
		}
		if ( ! empty( $data['meta'] ) && is_array( $data['meta'] ) ) {
			foreach ( $data['meta'] as $key => $value ) {
				if ( '' === $value || null === $value ) {
					delete_post_meta( $post_id, $key );
				} else {
					update_post_meta( $post_id, $key, $value );
				}
			}
		}
		if ( ! empty( $data['terms'] ) && is_array( $data['terms'] ) ) {
			foreach ( $data['terms'] as $taxonomy => $ids ) {
				if ( taxonomy_exists( $taxonomy ) ) {
					wp_set_object_terms( $post_id, array_map( 'intval', (array) $ids ), $taxonomy, false );
				}
			}
		}
		BCal_Index::sync_event( $post_id );
		self::stamp( $post_id );
	}

	/* ----------------------------------------------------------------------
	   Files and housekeeping
	   ---------------------------------------------------------------------- */

	/**
	 * Private working directory for downloaded and parsed files.
	 *
	 * The folder has a random name: .htaccess protects it on Apache, but
	 * servers that deliver files without Apache (nginx) ignore it, and a name
	 * nobody knows cannot be requested there.
	 *
	 * @return string Path with trailing slash, or empty string.
	 */
	public static function work_dir() {
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) ) {
			return '';
		}
		$base    = trailingslashit( $uploads['basedir'] );
		$name    = (string) get_option( 'bcal_work_dir', '' );
		$created = false;
		if ( ! preg_match( '/^bcal-import-[a-z0-9]{20}$/', $name ) ) {
			$name = 'bcal-import-' . strtolower( wp_generate_password( 20, false, false ) );
			if ( add_option( 'bcal_work_dir', $name, '', false ) ) {
				$created = true;
				// The folder of an earlier version moves along with its files.
				if ( is_dir( $base . 'bcal-import' ) && ! file_exists( $base . $name ) ) {
					@rename( $base . 'bcal-import', $base . $name ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- A failed move only leaves an empty old folder.
				}
			} else {
				// Another request picked the name at the same moment.
				wp_cache_delete( 'bcal_work_dir', 'options' );
				$name = (string) get_option( 'bcal_work_dir', '' );
				if ( ! preg_match( '/^bcal-import-[a-z0-9]{20}$/', $name ) ) {
					return '';
				}
			}
		}
		$dir = $base . $name . '/';
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		if ( $created || ! file_exists( $dir . 'index.php' ) ) {
			file_put_contents( $dir . 'index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			file_put_contents( $dir . '.htaccess', "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return $dir;
	}

	/**
	 * Removes working files of a session.
	 *
	 * @param array $session Session.
	 */
	public static function cleanup_files( $session ) {
		$dir = self::work_dir();
		if ( ! $dir ) {
			return;
		}
		foreach ( array( '.ics', '.jsonl' ) as $ext ) {
			$file = $dir . $session['id'] . $ext;
			if ( file_exists( $file ) ) {
				wp_delete_file( $file );
			}
		}
	}

	/**
	 * Daily housekeeping: subscription runs are approved after two weeks,
	 * old history and stray files are removed.
	 */
	public static function cleanup() {
		$all     = self::sessions( true );
		$changed = false;
		foreach ( $all as $id => $session ) {
			$age = time() - (int) $session['created'];
			if ( '' !== $session['feed'] && 'done' === $session['status'] && $age > 14 * DAY_IN_SECONDS ) {
				self::delete_log( $id );
				$all[ $id ]['status'] = 'approved';
				$changed              = true;
			}
			if ( in_array( $session['status'], array( 'approved', 'undone', 'failed', 'cancelled' ), true ) && $age > 90 * DAY_IN_SECONDS ) {
				self::delete_log( $id );
				unset( $all[ $id ] );
				$changed = true;
			}
		}
		if ( $changed ) {
			update_option( self::OPTION, $all, false );
		}

		$dir = self::work_dir();
		if ( $dir ) {
			$files = array_merge( (array) glob( $dir . '*.ics' ), (array) glob( $dir . '*.jsonl' ) );
			foreach ( $files as $file ) {
				if ( $file && filemtime( $file ) < time() - 2 * DAY_IN_SECONDS ) {
					wp_delete_file( $file );
				}
			}
		}
	}

	/* ----------------------------------------------------------------------
	   Labels
	   ---------------------------------------------------------------------- */

	/**
	 * Session statuses.
	 *
	 * @return array
	 */
	public static function status_labels() {
		return array(
			'queued'    => __( 'Waiting', 'bearius-calendar' ),
			'running'   => __( 'Importing', 'bearius-calendar' ),
			'paused'    => __( 'Paused', 'bearius-calendar' ),
			'cancelled' => __( 'Stopped', 'bearius-calendar' ),
			'failed'    => __( 'Failed', 'bearius-calendar' ),
			'done'      => __( 'Finished, can be undone', 'bearius-calendar' ),
			'undoing'   => __( 'Undoing', 'bearius-calendar' ),
			'undone'    => __( 'Undone', 'bearius-calendar' ),
			'approved'  => __( 'Approved', 'bearius-calendar' ),
		);
	}

	/**
	 * Work phases.
	 *
	 * @return array
	 */
	public static function phase_labels() {
		return array(
			'fetch'      => __( 'Downloading the calendar', 'bearius-calendar' ),
			'parse'      => __( 'Reading the calendar', 'bearius-calendar' ),
			'terms'      => __( 'Cities, venues and categories', 'bearius-calendar' ),
			'venues'     => __( 'Venues', 'bearius-calendar' ),
			'organizers' => __( 'Organizers', 'bearius-calendar' ),
			'categories' => __( 'Categories', 'bearius-calendar' ),
			'events'     => __( 'Events', 'bearius-calendar' ),
			'removed'    => __( 'Events removed from the source', 'bearius-calendar' ),
			'media'      => __( 'Images and details from event pages', 'bearius-calendar' ),
			'settings'   => __( 'Addresses', 'bearius-calendar' ),
			'finish'     => __( 'Updating the date index', 'bearius-calendar' ),
			'purge'      => __( 'Deleting events', 'bearius-calendar' ),
		);
	}

	/**
	 * Counter labels for summaries.
	 *
	 * @return array
	 */
	public static function count_labels() {
		return array(
			'converted'        => __( 'Events converted', 'bearius-calendar' ),
			'created'          => __( 'Events added', 'bearius-calendar' ),
			'updated'          => __( 'Events updated', 'bearius-calendar' ),
			'unchanged'        => __( 'Events without changes', 'bearius-calendar' ),
			'skipped'          => __( 'Events skipped', 'bearius-calendar' ),
			'removed'          => __( 'Events no longer in the source', 'bearius-calendar' ),
			'venues_created'   => __( 'Venues added', 'bearius-calendar' ),
			'venues_matched'   => __( 'Venues matched to existing ones', 'bearius-calendar' ),
			'orgs_created'     => __( 'Organizers added', 'bearius-calendar' ),
			'orgs_matched'     => __( 'Organizers matched to existing ones', 'bearius-calendar' ),
			'cats_created'     => __( 'Categories added', 'bearius-calendar' ),
			'cats_matched'     => __( 'Categories matched to existing ones', 'bearius-calendar' ),
			'cities_created'   => __( 'Cities added', 'bearius-calendar' ),
			'cities_matched'   => __( 'Cities matched to existing ones', 'bearius-calendar' ),
			'titles_cleaned'   => __( 'Titles without the number at the end', 'bearius-calendar' ),
			'images_linked'    => __( 'Images found in the media library', 'bearius-calendar' ),
			'images_saved'     => __( 'Images downloaded', 'bearius-calendar' ),
			'images_rejected'  => __( 'Images rejected', 'bearius-calendar' ),
			'pages_read'       => __( 'Event pages read', 'bearius-calendar' ),
			'fields_filled'    => __( 'Details filled from event pages', 'bearius-calendar' ),
			'locked_fields'    => __( 'Fields kept because they were edited by hand', 'bearius-calendar' ),
		);
	}

	/**
	 * Warning labels for summaries.
	 *
	 * @return array
	 */
	public static function warning_labels() {
		return array(
			'rule_listed'      => __( 'Repeat rule turned into a list of dates', 'bearius-calendar' ),
			'rule_unsupported' => __( 'Repeat rule not supported, only the first date imported', 'bearius-calendar' ),
			'legacy_series'    => __( 'Older recurring series: dates taken from the series', 'bearius-calendar' ),
			'no_date'          => __( 'Event without a date, skipped', 'bearius-calendar' ),
			'no_date_kept'     => __( 'Posts without a date in the start field were left as they are', 'bearius-calendar' ),
			'bad_url'          => __( 'Ticket link skipped: not a web address', 'bearius-calendar' ),
			'fallback_missing' => __( 'The fallback image is not in the media library; choose it in the settings', 'bearius-calendar' ),
			'past'             => __( 'Past event, skipped', 'bearius-calendar' ),
			'private'          => __( 'Private event, skipped', 'bearius-calendar' ),
			'filtered'         => __( 'Skipped by the keyword filter', 'bearius-calendar' ),
			'cancelled_new'    => __( 'Cancelled event not added', 'bearius-calendar' ),
			'venue_guessed'    => __( 'Venue recognised from the location text', 'bearius-calendar' ),
			'img_not_image'    => __( 'Image skipped: the file is not an image', 'bearius-calendar' ),
			'img_type'         => __( 'Image skipped: format not allowed (SVG and others)', 'bearius-calendar' ),
			'img_size'         => __( 'Image skipped: file too large', 'bearius-calendar' ),
			'img_pixels'       => __( 'Image skipped: dimensions too large', 'bearius-calendar' ),
			'img_http'         => __( 'Image skipped: could not be downloaded', 'bearius-calendar' ),
			'img_unsafe'       => __( 'Image skipped: address not allowed (for example a local network)', 'bearius-calendar' ),
			'img_encode'       => __( 'Image skipped: could not be processed safely', 'bearius-calendar' ),
			'img_limit'        => __( 'Daily image limit reached, the rest waits for tomorrow', 'bearius-calendar' ),
			'page_failed'      => __( 'Event page could not be read', 'bearius-calendar' ),
			'fetch_failed'     => __( 'The calendar could not be downloaded', 'bearius-calendar' ),
			'parse_failed'     => __( 'The file is not a valid calendar', 'bearius-calendar' ),
			'too_many'         => __( 'The calendar has more events than one import handles; the rest was skipped', 'bearius-calendar' ),
			'tec_active'       => __( 'The Events Calendar is still active. Deactivate it so both plugins do not use the same addresses.', 'bearius-calendar' ),
			'tags_kept'        => __( 'Tags stay in the database but are not shown for events', 'bearius-calendar' ),
		);
	}
}
