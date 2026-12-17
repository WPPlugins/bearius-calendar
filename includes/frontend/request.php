<?php
/**
 * Calendar parameters in addresses: checked before WordPress runs its main
 * query, so an address that cannot show anything costs next to nothing.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Parameters and their checks.
 *
 * Each item has a "check": view, period, category, city, month, day, date,
 * page, ics, or a callable that gets the value and a function returning the
 * month range { first, last, dates } and returns true for a valid value.
 * "page" => true marks parameters that make another version of a calendar
 * page; those pages stay out of search results.
 *
 * @return array
 */
function bcal_request_params() {
	$params = array(
		'bcal_view'   => array( 'check' => 'view', 'page' => true ),
		'bcal_period' => array( 'check' => 'period', 'page' => true ),
		'bcal_month'  => array( 'check' => 'month', 'page' => true ),
		'bcal_day'    => array( 'check' => 'day', 'page' => true ),
		'bcal_page'   => array( 'check' => 'page', 'page' => true ),
		'bcal_cat'    => array( 'check' => 'category', 'page' => true ),
		'bcal_city'   => array( 'check' => 'city', 'page' => true ),
		'bcal_date'   => array( 'check' => 'date' ),
		'bcal_ics'    => array( 'check' => 'ics' ),
	);

	/**
	 * Calendar parameters. Add-ons with their own views add theirs here.
	 *
	 * @param array $params Parameters.
	 */
	return (array) apply_filters( 'bcal_request_params', $params );
}

/**
 * Whether a value is a real day ("Y-m-d").
 *
 * @param string $value Value.
 * @return bool
 */
function bcal_is_day( $value ) {
	return (bool) preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', (string) $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
}

/**
 * Whether a value is a month ("Y-m").
 *
 * @param string $value Value.
 * @return bool
 */
function bcal_is_month( $value ) {
	return (bool) preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/D', (string) $value );
}

/**
 * Whether a month or a day lies in a range.
 *
 * @param string $value "Y-m" or "Y-m-d".
 * @param array  $range { first, last }.
 * @return bool
 */
function bcal_in_range( $value, $range ) {
	$month = substr( (string) $value, 0, 7 );
	return $month >= $range['first'] && $month <= $range['last'];
}

/**
 * Whether a view shows the month from the address.
 *
 * @param string $view View key.
 * @return bool
 */
function bcal_view_uses_month( $view ) {
	if ( 'month' === $view ) {
		return true;
	}
	$views = bcal_views();
	if ( ! isset( $views[ $view ] ) ) {
		return false;
	}
	// Views of other add-ons that build their own data may use it.
	return isset( $views[ $view ]['uses_month'] ) ? (bool) $views[ $view ]['uses_month'] : ! empty( $views[ $view ]['data'] );
}

/**
 * Term archive of the current page or of a parsed request. Filters chosen by
 * the visitor do not count: changing a filter keeps the month, and a month
 * without events of that category is not a wrong address.
 *
 * @param array $vars Query vars.
 * @return array|null City, venue, categories, organizers; null when a term does not exist.
 */
function bcal_scope_from_vars( $vars ) {
	$scope = array();
	$map   = array(
		'bcal_city'      => 'city',
		'bcal_venue'     => 'venue',
		'bcal_category'  => 'categories',
		'bcal_organizer' => 'organizers',
	);
	foreach ( $map as $taxonomy => $arg ) {
		if ( empty( $vars[ $taxonomy ] ) || ! is_string( $vars[ $taxonomy ] ) || ( 'bcal_city' === $taxonomy && isset( $_GET['bcal_city'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only whether it is there.
			continue;
		}
		$term = get_term_by( 'slug', sanitize_title( wp_basename( $vars[ $taxonomy ] ) ), $taxonomy );
		if ( ! $term ) {
			return null;
		}
		$scope[ $arg ] = in_array( $arg, array( 'city', 'venue' ), true ) ? (int) $term->term_id : array( (int) $term->term_id );
	}
	return $scope;
}

/**
 * Months the current page can show. Calendars placed on it never link
 * further than that.
 *
 * @return array { first, last, dates }
 */
function bcal_page_range() {
	global $wp_query;

	static $cache = array();

	$vars = $wp_query instanceof WP_Query ? array_intersect_key( (array) $wp_query->query_vars, array_flip( array( 'bcal_city', 'bcal_venue', 'bcal_category', 'bcal_organizer' ) ) ) : array();
	$key  = md5( (string) wp_json_encode( $vars ) );

	if ( ! isset( $cache[ $key ] ) ) {
		$scope         = bcal_scope_from_vars( $vars );
		$cache[ $key ] = BCal_Ranges::get( null === $scope ? array() : $scope );
	}
	return $cache[ $key ];
}

/**
 * Checks one value.
 *
 * @param string|callable $check Check.
 * @param string          $value Value.
 * @param callable        $range Returns the month range.
 * @return bool
 */
function bcal_request_valid( $check, $value, $range ) {
	switch ( $check ) {
		case 'view':
			return array_key_exists( $value, bcal_views() );
		case 'period':
			return array_key_exists( $value, bcal_periods() );
		case 'category':
			return (bool) get_term_by( 'slug', sanitize_title( $value ), 'bcal_category' );
		case 'city':
			return (bool) get_term_by( 'slug', sanitize_title( wp_basename( $value ) ), 'bcal_city' );
		case 'month':
			return bcal_is_month( $value ) && bcal_in_range( $value, $range() );
		case 'day':
			return bcal_is_day( $value ) && bcal_in_range( $value, $range() );
		case 'date':
			// Past dates of a series stay valid, so only the outer limits apply.
			return bcal_is_day( $value ) && substr( $value, 0, 7 ) >= BCal_Ranges::FLOOR && (int) substr( $value, 0, 4 ) <= (int) wp_date( 'Y' ) + BCal_Ranges::YEARS_AHEAD;
		case 'page':
			return (bool) preg_match( '/^[1-9]\d{0,5}$/D', $value ) && (int) $value <= max( 1, $range()['dates'] );
		case 'ics':
			return (bool) preg_match( '/^(feed|[1-9]\d{0,18})$/D', $value );
	}
	return is_callable( $check ) ? (bool) call_user_func( $check, $value, $range ) : true;
}

/**
 * Decides what to do with the calendar parameters of a request.
 *
 * @param array $vars Query vars of the request.
 * @return bool|string True: go on, false: not found, string: redirect there.
 */
function bcal_judge_request( $vars ) {
	$values = array();
	$params = bcal_request_params();
	foreach ( $params as $key => $param ) {
		if ( ! isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public, read-only addresses.
			continue;
		}
		if ( ! is_string( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}
		$raw   = trim( wp_unslash( $_GET[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Anything that sanitizing would change is refused below.
		$value = sanitize_text_field( $raw );
		if ( $value !== $raw ) {
			return false;
		}
		// Filter forms send empty fields.
		if ( '' !== $value ) {
			$values[ $key ] = $value;
		}
	}
	if ( ! $values ) {
		return true;
	}

	$found = null;
	$range = function () use ( $vars, &$found ) {
		if ( null === $found ) {
			$scope = bcal_scope_from_vars( $vars );
			// Unknown term: a range nothing fits in.
			$found = null === $scope ? array( 'first' => '9999-12', 'last' => '0000-01', 'dates' => 0 ) : BCal_Ranges::get( $scope );
		}
		return $found;
	};

	foreach ( $values as $key => $value ) {
		if ( ! bcal_request_valid( $params[ $key ]['check'], $value, $range ) ) {
			return false;
		}
	}

	// Lists do not depend on the month: one address instead of one per month.
	if ( isset( $values['bcal_month'], $values['bcal_view'] ) && ! bcal_view_uses_month( $values['bcal_view'] ) && isset( $_SERVER['REQUEST_URI'] ) ) {
		return remove_query_arg( 'bcal_month', '/' . ltrim( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), '/' ) );
	}

	return true;
}

/**
 * Answers requests that cannot show a calendar before the main query runs.
 *
 * @param WP $wp WordPress environment.
 */
function bcal_check_request( $wp ) {
	if ( is_admin() || ! empty( $wp->query_vars['rest_route'] ) ) {
		return;
	}

	$result = bcal_judge_request( $wp->query_vars );
	if ( true === $result ) {
		return;
	}
	if ( is_string( $result ) ) {
		wp_safe_redirect( $result, 301 );
		exit;
	}

	/**
	 * Wrong calendar addresses get a short page without the theme, which
	 * keeps them cheap. Return false to show the 404 page of the theme.
	 *
	 * @param bool $short Whether to send the short page.
	 */
	if ( ! apply_filters( 'bcal_short_not_found', true ) ) {
		$wp->query_vars = array( 'error' => '404' );
		return;
	}

	nocache_headers();
	header( 'X-Robots-Tag: noindex, follow' );
	wp_die(
		'<p>' . esc_html__( 'There are no events at this address.', 'bearius-calendar' ) . '</p><p><a href="' . esc_url( (string) get_post_type_archive_link( BCAL_PT ) ) . '">' . esc_html__( 'Events calendar', 'bearius-calendar' ) . '</a></p>',
		esc_html__( 'Page not found', 'bearius-calendar' ),
		array( 'response' => 404 )
	);
}
add_action( 'parse_request', 'bcal_check_request', 5 );

/**
 * Whether the page is a version of a calendar page made by parameters.
 *
 * @return bool
 */
function bcal_is_param_page() {
	static $found = null;
	if ( null === $found ) {
		$found = false;
		foreach ( bcal_request_params() as $key => $param ) {
			if ( ! empty( $param['page'] ) && '' !== bcal_request( $key ) ) {
				$found = true;
				break;
			}
		}
	}
	return $found;
}

/*
 * Robots: one directive through the tag WordPress prints itself, or through
 * the SEO plugin that replaces it. Nothing is printed here, so the tag never
 * appears twice. Canonical addresses are left to the theme and SEO plugins.
 */
add_filter(
	'wp_robots',
	function ( $robots ) {
		if ( bcal_is_param_page() ) {
			unset( $robots['index'], $robots['nofollow'], $robots['max-image-preview'] );
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}
		return $robots;
	},
	30
);

add_filter(
	'wpseo_robots',
	function ( $value ) {
		return bcal_is_param_page() ? 'noindex, follow' : $value;
	},
	30
);

add_filter(
	'rank_math/frontend/robots',
	function ( $robots ) {
		if ( bcal_is_param_page() ) {
			$robots['index']  = 'noindex';
			$robots['follow'] = 'follow';
		}
		return $robots;
	},
	30
);
