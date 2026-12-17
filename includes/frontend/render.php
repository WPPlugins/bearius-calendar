<?php
/**
 * Front-end rendering.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads a request parameter.
 *
 * @param string $key     Key.
 * @param string $pattern Optional regex the value must match.
 * @return string
 */
function bcal_request( $key, $pattern = '' ) {
	if ( ! isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return '';
	}
	$value = sanitize_text_field( wp_unslash( $_GET[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( $pattern && ! preg_match( $pattern, $value ) ) {
		return '';
	}
	return $value;
}

/**
 * Base URL of the page showing the calendar.
 *
 * @return string
 */
function bcal_base_url() {
	if ( is_post_type_archive( BCAL_PT ) ) {
		return (string) get_post_type_archive_link( BCAL_PT );
	}
	if ( is_tax() || is_category() || is_tag() ) {
		$link = get_term_link( get_queried_object() );
		return is_wp_error( $link ) ? home_url( '/' ) : $link;
	}
	if ( is_singular() ) {
		return (string) get_permalink();
	}
	return home_url( '/' );
}

/**
 * Builds a calendar URL keeping the current view and filters.
 *
 * @param array $state Current state.
 * @param array $args  Changes. Null removes a key.
 * @return string
 */
function bcal_state_url( $state, $args ) {
	$query = array(
		'bcal_view'   => $state['view_param'],
		'bcal_cat'    => $state['cat'],
		'bcal_city'   => $state['city'],
		'bcal_period' => $state['period'],
		'bcal_day'    => $state['day'],
		'bcal_month'  => $state['month'],
	);
	foreach ( $args as $key => $value ) {
		$query[ $key ] = $value;
	}
	// A month in the address of a list would only multiply addresses.
	$view = '' !== (string) $query['bcal_view'] ? (string) $query['bcal_view'] : (string) $state['view'];
	if ( ! bcal_view_uses_month( $view ) ) {
		$query['bcal_month'] = null;
	}
	$query = array_filter(
		$query,
		function ( $value ) {
			return null !== $value && '' !== $value;
		}
	);
	$base = remove_query_arg( array( 'bcal_view', 'bcal_cat', 'bcal_city', 'bcal_period', 'bcal_day', 'bcal_month', 'bcal_page' ), $state['base'] );
	return add_query_arg( array_map( 'rawurlencode', $query ), $base );
}

/**
 * Date range for a period filter.
 *
 * @param string $period all|today|week|weekend|month.
 * @return array { from, to }
 */
function bcal_period_range( $period ) {
	$tz   = wp_timezone();
	$now  = new DateTimeImmutable( 'now', $tz );
	$from = substr( $now->format( 'Y-m-d H:i:s' ), 0, 16 ) . ':00';

	switch ( $period ) {
		case 'today':
			return array( $from, $now->format( 'Y-m-d' ) . ' 23:59:59' );
		case 'week':
			return array( $from, $now->modify( '+7 days' )->format( 'Y-m-d' ) . ' 23:59:59' );
		case 'month':
			return array( $from, $now->modify( '+30 days' )->format( 'Y-m-d' ) . ' 23:59:59' );
		case 'weekend':
			$dow = (int) $now->format( 'N' );
			if ( $dow >= 6 ) {
				$sunday = 7 === $dow ? $now : $now->modify( '+1 day' );
				return array( $from, $sunday->format( 'Y-m-d' ) . ' 23:59:59' );
			}
			$friday = $now->modify( '+' . ( 5 - $dow ) . ' days' );
			$start  = $friday->format( 'Y-m-d' ) . ' 16:00:00';
			return array( $start > $from ? $start : $from, $friday->modify( '+2 days' )->format( 'Y-m-d' ) . ' 23:59:59' );
		default:
			return array( $from, '' );
	}
}

/**
 * Period filter labels.
 *
 * @return array
 */
function bcal_periods() {
	return array(
		''        => __( 'All upcoming', 'bearius-calendar' ),
		'today'   => __( 'Today', 'bearius-calendar' ),
		'weekend' => __( 'This weekend', 'bearius-calendar' ),
		'week'    => __( 'Next 7 days', 'bearius-calendar' ),
		'month'   => __( 'Next 30 days', 'bearius-calendar' ),
	);
}

/**
 * Renders the calendar (shortcode, blocks, archives).
 *
 * @param array $atts Attributes.
 * @return string
 */
function bcal_render_calendar( $atts = array() ) {
	$s = bcal_settings();

	$atts = shortcode_atts(
		array(
			'view'        => '',
			'view_tablet' => '',
			'view_phone'  => '',
			'count'       => 0,
			'category'  => '',
			'city'      => '',
			'venue'     => '',
			'organizer' => '',
			'featured'  => '0',
			'filters'   => '',
			'switcher'  => '',
			'title'     => '',
			'days'      => 0,
			'paginate'  => '1',
			'orderby'   => 'start',
			'context'   => '',
		),
		$atts,
		'bearius_calendar'
	);

	bcal_enqueue_assets();

	if ( $s['no_cache_lists'] && ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard constant read by page cache plugins.
	}

	$views   = bcal_views();
	$enabled = array_values( array_intersect( (array) $s['enabled_views'], array_keys( $views ) ) );
	if ( ! $enabled ) {
		$enabled = array( 'list' );
	}

	$default_view  = ( $atts['view'] && isset( $views[ $atts['view'] ] ) ) ? $atts['view'] : $s['default_view'];
	$show_switcher = '' === $atts['switcher'] ? (bool) $s['show_switcher'] : bcal_bool( $atts['switcher'] );
	$show_filters  = '' === $atts['filters'] ? (bool) $s['show_filters'] : bcal_bool( $atts['filters'] );

	$requested = sanitize_key( bcal_request( 'bcal_view' ) );
	$view      = ( $show_switcher && $requested && in_array( $requested, $enabled, true ) ) ? $requested : $default_view;
	if ( ! isset( $views[ $view ] ) ) {
		$view = 'list';
	}

	$state = array(
		'base'       => bcal_base_url(),
		'view'       => $view,
		'view_param' => ( $requested && $requested === $view ) ? $view : '',
		'cat'        => $show_filters ? sanitize_title( bcal_request( 'bcal_cat' ) ) : '',
		'city'       => $show_filters ? sanitize_title( bcal_request( 'bcal_city' ) ) : '',
		'period'     => $show_filters ? sanitize_key( bcal_request( 'bcal_period' ) ) : '',
		'day'        => bcal_request( 'bcal_day' ),
		'month'      => bcal_request( 'bcal_month' ),
		'page'       => max( 1, absint( bcal_request( 'bcal_page' ) ) ),
		'locked'     => array(),
	);
	$periods = bcal_periods();
	if ( ! isset( $periods[ $state['period'] ] ) ) {
		$state['period'] = '';
	}

	// Query built from attributes, archive context and visitor filters.
	$query = array(
		'categories' => bcal_terms_to_ids( $atts['category'], 'bcal_category' ),
		'organizers' => bcal_terms_to_ids( $atts['organizer'], 'bcal_organizer' ),
		'featured'   => bcal_bool( $atts['featured'] ),
		'orderby'    => 'score' === $atts['orderby'] ? 'score' : 'start',
	);
	$city_ids  = bcal_terms_to_ids( $atts['city'], 'bcal_city' );
	$venue_ids = bcal_terms_to_ids( $atts['venue'], 'bcal_venue' );
	$query['city']  = $city_ids ? $city_ids[0] : 0;
	$query['venue'] = $venue_ids ? $venue_ids[0] : 0;

	if ( 'archive' === $atts['context'] && is_tax() ) {
		$term = get_queried_object();
		if ( $term instanceof WP_Term ) {
			$state['locked'][] = $term->taxonomy;
			switch ( $term->taxonomy ) {
				case 'bcal_category':
					$query['categories'] = array( (int) $term->term_id );
					break;
				case 'bcal_city':
					$query['city'] = (int) $term->term_id;
					break;
				case 'bcal_venue':
					$query['venue'] = (int) $term->term_id;
					break;
				case 'bcal_organizer':
					$query['organizers'] = array( (int) $term->term_id );
					break;
			}
		}
	}

	if ( $state['cat'] && ! in_array( 'bcal_category', $state['locked'], true ) ) {
		$term = get_term_by( 'slug', $state['cat'], 'bcal_category' );
		if ( $term ) {
			$query['categories'] = array( (int) $term->term_id );
		}
	}
	if ( $state['city'] && ! in_array( 'bcal_city', $state['locked'], true ) ) {
		$term = get_term_by( 'slug', $state['city'], 'bcal_city' );
		if ( $term ) {
			$query['city'] = (int) $term->term_id;
		}
	}

	// Months this calendar can show, never more than the page allows.
	$range          = BCal_Ranges::get( $query );
	$page_range     = bcal_page_range();
	$state['range'] = array(
		'first' => max( $range['first'], $page_range['first'] ),
		'last'  => min( $range['last'], $page_range['last'] ),
	);
	$state['scope'] = array(
		'city'       => $query['city'],
		'venue'      => $query['venue'],
		'organizers' => $query['organizers'],
	);
	if ( ! bcal_is_day( $state['day'] ) || ! bcal_in_range( $state['day'], $page_range ) ) {
		$state['day'] = '';
	}
	if ( ! bcal_is_month( $state['month'] ) ) {
		$state['month'] = '';
	} elseif ( ! bcal_in_range( $state['month'], $state['range'] ) ) {
		$state['month'] = $state['month'] < $state['range']['first'] ? $state['range']['first'] : $state['range']['last'];
	}

	list( $query['from'], $query['to'] ) = bcal_period_range( $state['period'] );
	if ( (int) $atts['days'] > 0 && '' === $query['to'] ) {
		$query['to'] = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '+' . (int) $atts['days'] . ' days' )->format( 'Y-m-d' ) . ' 23:59:59';
	}

	$per_page = min( 200, $atts['count'] ? max( 1, absint( $atts['count'] ) ) : max( 1, (int) $s['per_page'] ) );

	// One view for every device, unless the visitor picked one or the
	// settings (or attributes) give tablets and phones their own default.
	$variants = array( $view => array( 'desktop', 'tablet', 'phone' ) );
	if ( '' === $state['view_param'] ) {
		$variants = bcal_device_variants( $atts, $s, $views, $view );
	}

	$html = '';
	foreach ( $variants as $variant => $devices ) {
		$state_v               = $state;
		$state_v['view']       = $variant;
		$state_v['no_period']  = 'month' === $variant || ! empty( $views[ $variant ]['no_period'] );
		$block                 = bcal_render_view_block( $variant, $state_v, $query, $atts, $per_page, $enabled, $show_switcher, $show_filters, $views );
		if ( count( $variants ) > 1 ) {
			$classes = array( 'bcal-dev' );
			foreach ( $devices as $device ) {
				$classes[] = 'bcal-dev--' . $device;
			}
			$block = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '">' . $block . '</div>';
		}
		$html .= $block;
	}

	return count( $variants ) > 1 ? '<div class="bcal-devices">' . $html . '</div>' : $html;
}

/**
 * Default view per device: desktop (above 1024 px), tablet and phone
 * (up to 640 px). Grouped so each distinct view is rendered once; CSS
 * shows the right one, which keeps pages cacheable.
 *
 * @param array  $atts    Attributes.
 * @param array  $s       Settings.
 * @param array  $views   Registered views.
 * @param string $desktop Desktop view.
 * @return array view => devices
 */
function bcal_device_variants( $atts, $s, $views, $desktop ) {
	$explicit = '' !== (string) $atts['view'];
	$pick     = function ( $value, $fallback ) use ( $views ) {
		$value = sanitize_key( (string) $value );
		return ( '' !== $value && isset( $views[ $value ] ) ) ? $value : $fallback;
	};

	$tablet = $pick( isset( $atts['view_tablet'] ) ? $atts['view_tablet'] : '', $explicit ? $desktop : $pick( $s['default_view_tablet'], $desktop ) );
	$phone  = $pick( isset( $atts['view_phone'] ) ? $atts['view_phone'] : '', $explicit ? $tablet : $pick( $s['default_view_phone'], $tablet ) );

	$out = array();
	foreach ( array( 'desktop' => $desktop, 'tablet' => $tablet, 'phone' => $phone ) as $device => $view ) {
		$out[ $view ][] = $device;
	}
	return $out;
}

/**
 * Renders one view with its toolbar, filters and pagination.
 *
 * @param string $view          View key.
 * @param array  $state         State.
 * @param array  $query         Base query.
 * @param array  $atts          Attributes.
 * @param int    $per_page      Page size.
 * @param array  $enabled       Views visitors can switch to.
 * @param bool   $show_switcher Show the switcher.
 * @param bool   $show_filters  Show filters.
 * @param array  $views         Registered views.
 * @return string
 */
function bcal_render_view_block( $view, $state, $query, $atts, $per_page, $enabled, $show_switcher, $show_filters, $views ) {
	$def  = $views[ $view ];
	$data = array(
		'state' => $state,
		'atts'  => $atts,
	);

	if ( ! empty( $def['data'] ) && is_callable( $def['data'] ) ) {
		// Add-on views build their own data (a week, a day, a month...).
		$data = array_merge( $data, (array) call_user_func( $def['data'], $query, $state, $atts, $per_page ) );
	} elseif ( 'month' === $view ) {
		$data = array_merge( $data, bcal_month_data( $query, $state ) );
	} else {
		if ( $state['day'] ) {
			$query['day'] = $state['day'];
		}
		$query['limit']  = $per_page;
		$query['offset'] = ( $state['page'] - 1 ) * $per_page;
		$rows            = BCal_Query::get( $query );
		$total           = bcal_bool( $atts['paginate'] ) ? (int) BCal_Query::get( array_merge( $query, array( 'count' => true ) ) ) : count( $rows );

		$data['cards'] = array_map( 'bcal_card', $rows );
		$data['pages'] = (int) ceil( $total / $per_page );
		$data['total'] = $total;
	}

	// A page number past the end: an empty list, and "not found" when the
	// page is a calendar archive and nothing was sent yet.
	if ( empty( $state['no_period'] ) && $state['page'] > 1 && isset( $data['pages'] ) && $state['page'] > (int) $data['pages'] ) {
		$data['pages'] = 0;
		if ( 'archive' === $atts['context'] && ! headers_sent() ) {
			status_header( 404 );
			nocache_headers();
		}
	}

	$html  = '<div class="bcal bcal--' . esc_attr( $view ) . '">';
	$html .= bcal_toolbar_html( $atts, $state, $enabled, $show_switcher, $views );
	if ( $show_filters ) {
		$html .= bcal_filters_html( $state );
	}
	if ( $state['day'] && empty( $state['no_period'] ) ) {
		$html .= '<p class="bcal-daynote">' . esc_html( bcal_ucfirst( bcal_date( 'l, j F Y', $state['day'] . ' 12:00:00' ) ) ) . ' <a href="' . esc_url( bcal_state_url( $state, array( 'bcal_day' => null ) ) ) . '" rel="nofollow">' . esc_html__( 'Show all dates', 'bearius-calendar' ) . '</a></p>';
	}
	$cards = isset( $data['cards'] ) ? $data['cards'] : array();
	$html .= bcal_list_notice_html( $cards, 'top' );
	$html .= bcal_get_template_html( $def['template'], $data );
	$html .= bcal_list_notice_html( $cards, 'bottom' );
	if ( empty( $state['no_period'] ) && ! empty( $data['pages'] ) && $data['pages'] > 1 ) {
		$html .= bcal_pagination_html( $state, (int) $data['pages'] );
	}
	$html .= '</div>';

	return $html;
}

/**
 * Title and view switcher.
 *
 * @param array $atts          Attributes.
 * @param array $state         State.
 * @param array $enabled       Enabled views.
 * @param bool  $show_switcher Show switcher.
 * @param array $views         Views.
 * @return string
 */
function bcal_toolbar_html( $atts, $state, $enabled, $show_switcher, $views ) {
	$title    = trim( (string) $atts['title'] );
	$switcher = $show_switcher && count( $enabled ) > 1;

	if ( '' === $title && ! $switcher ) {
		return '';
	}

	$html = '<div class="bcal-toolbar">';
	if ( '' !== $title ) {
		$html .= '<h2 class="bcal-heading">' . esc_html( $title ) . '</h2>';
	}
	if ( $switcher ) {
		$html .= '<nav class="bcal-switcher" aria-label="' . esc_attr__( 'Calendar view', 'bearius-calendar' ) . '">';
		foreach ( $enabled as $key ) {
			$current = $key === $state['view'];
			$html   .= '<a class="bcal-switcher__item' . ( $current ? ' is-active' : '' ) . '" href="' . esc_url( bcal_state_url( $state, array( 'bcal_view' => $key, 'bcal_day' => null ) ) ) . '" rel="nofollow"' . ( $current ? ' aria-current="page"' : '' ) . '>' . esc_html( $views[ $key ]['label'] ) . '</a>';
		}
		$html .= '</nav>';
	}
	$html .= '</div>';

	return $html;
}

/**
 * Filters: category chips plus city and period selects. Works without JS.
 *
 * @param array $state State.
 * @return string
 */
function bcal_filters_html( $state ) {
	$html = '<div class="bcal-filters">';

	if ( ! in_array( 'bcal_category', $state['locked'], true ) ) {
		$cats = get_terms(
			array(
				'taxonomy'   => 'bcal_category',
				'parent'     => 0,
				'hide_empty' => true,
				'number'     => 12,
				'orderby'    => 'count',
				'order'      => 'DESC',
			)
		);
		if ( ! is_wp_error( $cats ) && $cats ) {
			$html .= '<nav class="bcal-chips" aria-label="' . esc_attr__( 'Categories', 'bearius-calendar' ) . '">';
			$html .= '<a class="bcal-chip' . ( '' === $state['cat'] ? ' is-active' : '' ) . '" href="' . esc_url( bcal_state_url( $state, array( 'bcal_cat' => null ) ) ) . '" rel="nofollow">' . esc_html__( 'All', 'bearius-calendar' ) . '</a>';
			foreach ( $cats as $cat ) {
				$active = $cat->slug === $state['cat'];
				$change = array( 'bcal_cat' => $cat->slug );
				// Keep the month or day only when the category has events then.
				if ( ! $active && ( '' !== $state['month'] || '' !== $state['day'] ) ) {
					$range = BCal_Ranges::get( array_merge( $state['scope'], array( 'categories' => array( (int) $cat->term_id ) ) ) );
					foreach ( array( 'month', 'day' ) as $key ) {
						if ( '' !== $state[ $key ] && ! bcal_in_range( $state[ $key ], $range ) ) {
							$change[ 'bcal_' . $key ] = null;
						}
					}
				}
				$html  .= '<a class="bcal-chip' . ( $active ? ' is-active' : '' ) . '" href="' . esc_url( bcal_state_url( $state, $change ) ) . '" rel="nofollow"' . ( $active ? ' aria-current="true"' : '' ) . '>' . esc_html( $cat->name ) . '</a>';
			}
			$html .= '</nav>';
		}
	}

	$uid   = wp_unique_id( 'bcal-f-' );
	$html .= '<form class="bcal-selects" method="get" action="' . esc_url( $state['base'] ) . '">';

	// Keep query args of the base URL (plain permalinks).
	$base_query = wp_parse_url( $state['base'], PHP_URL_QUERY );
	if ( $base_query ) {
		parse_str( $base_query, $base_args );
		foreach ( $base_args as $key => $value ) {
			if ( is_scalar( $value ) && 0 !== strpos( $key, 'bcal_' ) ) {
				$html .= '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
			}
		}
	}
	foreach ( array( 'bcal_view' => $state['view_param'], 'bcal_cat' => $state['cat'] ) as $key => $value ) {
		if ( '' !== $value ) {
			$html .= '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
		}
	}

	if ( ! in_array( 'bcal_city', $state['locked'], true ) ) {
		$cities = get_terms(
			array(
				'taxonomy'   => 'bcal_city',
				'hide_empty' => true,
				'number'     => 150,
				'orderby'    => 'name',
			)
		);
		if ( ! is_wp_error( $cities ) && $cities ) {
			$html .= '<label class="screen-reader-text" for="' . esc_attr( $uid ) . '-city">' . esc_html__( 'City', 'bearius-calendar' ) . '</label>';
			$html .= '<select class="bcal-select" id="' . esc_attr( $uid ) . '-city" name="bcal_city"><option value="">' . esc_html__( 'All cities', 'bearius-calendar' ) . '</option>';
			foreach ( $cities as $city ) {
				$html .= '<option value="' . esc_attr( $city->slug ) . '"' . selected( $city->slug, $state['city'], false ) . '>' . esc_html( $city->name ) . '</option>';
			}
			$html .= '</select>';
		}
	}

	if ( empty( $state['no_period'] ) ) {
		$html .= '<label class="screen-reader-text" for="' . esc_attr( $uid ) . '-period">' . esc_html__( 'Period', 'bearius-calendar' ) . '</label>';
		$html .= '<select class="bcal-select" id="' . esc_attr( $uid ) . '-period" name="bcal_period">';
		foreach ( bcal_periods() as $key => $label ) {
			$html .= '<option value="' . esc_attr( $key ) . '"' . selected( $key, $state['period'], false ) . '>' . esc_html( $label ) . '</option>';
		}
		$html .= '</select>';
	} elseif ( '' !== $state['month'] && bcal_view_uses_month( $state['view'] ) ) {
		$html .= '<input type="hidden" name="bcal_month" value="' . esc_attr( $state['month'] ) . '">';
	}

	$html .= '<button type="submit" class="bcal-btn bcal-btn--ghost bcal-filters__submit">' . esc_html__( 'Show', 'bearius-calendar' ) . '</button>';
	$html .= '</form></div>';

	return $html;
}

/**
 * Previous / next pagination.
 *
 * @param array $state State.
 * @param int   $pages Page count.
 * @return string
 */
function bcal_pagination_html( $state, $pages ) {
	$page = (int) $state['page'];
	$url  = function ( $n ) use ( $state ) {
		$link = bcal_state_url( $state, array() );
		return $n > 1 ? add_query_arg( 'bcal_page', $n, $link ) : $link;
	};

	$html = '<nav class="bcal-pagination" aria-label="' . esc_attr__( 'Pages', 'bearius-calendar' ) . '">';
	if ( $page > 1 ) {
		$html .= '<a class="bcal-btn bcal-btn--ghost" rel="prev nofollow" href="' . esc_url( $url( $page - 1 ) ) . '">' . bcal_icon( 'left' ) . esc_html__( 'Previous', 'bearius-calendar' ) . '</a>';
	}
	/* translators: 1: current page, 2: total pages */
	$html .= '<span class="bcal-pagination__info">' . esc_html( sprintf( __( 'Page %1$d of %2$d', 'bearius-calendar' ), $page, $pages ) ) . '</span>';
	if ( $page < $pages ) {
		$html .= '<a class="bcal-btn bcal-btn--ghost" rel="next nofollow" href="' . esc_url( $url( $page + 1 ) ) . '">' . esc_html__( 'Next', 'bearius-calendar' ) . bcal_icon( 'right' ) . '</a>';
	}
	$html .= '</nav>';

	return $html;
}

/**
 * Month grid data.
 *
 * @param array $query Base query.
 * @param array $state State.
 * @return array
 */
function bcal_month_data( $query, $state ) {
	$tz    = wp_timezone();
	$today = new DateTimeImmutable( 'now', $tz );
	$first = $state['month'] ? date_create_immutable( $state['month'] . '-01 00:00:00', $tz ) : $today->modify( 'first day of this month' )->setTime( 0, 0, 0 );
	if ( ! $first ) {
		$first = $today->modify( 'first day of this month' )->setTime( 0, 0, 0 );
	}

	$grid_start = $first->modify( '-' . ( (int) $first->format( 'N' ) - 1 ) . ' days' );
	$last       = $first->modify( 'last day of this month' );
	$grid_end   = $last->modify( '+' . ( 7 - (int) $last->format( 'N' ) ) . ' days' );

	$query['from']   = $grid_start->format( 'Y-m-d' ) . ' 00:00:00';
	$query['to']     = $grid_end->format( 'Y-m-d' ) . ' 23:59:59';
	$query['limit']  = 20000;
	$query['offset'] = 0;
	$query['fields'] = 'light';

	$rows   = BCal_Query::get( $query );
	$by_day = array();
	foreach ( $rows as $row ) {
		$key = max( $row->start_date, $grid_start->format( 'Y-m-d' ) );
		if ( ! isset( $by_day[ $key ] ) ) {
			$by_day[ $key ] = array(
				'count' => 0,
				'items' => array(),
			);
		}
		++$by_day[ $key ]['count'];
		if ( count( $by_day[ $key ]['items'] ) < 3 ) {
			$by_day[ $key ]['items'][] = $row;
		}
	}

	$range   = isset( $state['range'] ) ? $state['range'] : bcal_page_range();
	$days    = array();
	$cursor  = $grid_start;
	$current = $first->format( 'Y-m' );
	$today_s = $today->format( 'Y-m-d' );

	while ( $cursor <= $grid_end ) {
		$key    = $cursor->format( 'Y-m-d' );
		// Days of a neighbouring month visitors cannot open stay empty.
		$open   = isset( $by_day[ $key ] ) && bcal_in_range( $key, $range );
		$items  = $open ? $by_day[ $key ]['items'] : array();
		$count  = $open ? $by_day[ $key ]['count'] : 0;
		$chips  = array();
		foreach ( $items as $row ) {
			$chips[] = array(
				'url'   => bcal_occurrence_url( (int) $row->event_id, $row->start_dt ),
				'title' => get_the_title( (int) $row->event_id ),
				'time'  => $row->all_day ? '' : bcal_date( (string) get_option( 'time_format' ), $row->start_dt ),
			);
		}
		$days[] = array(
			'date'    => $key,
			'num'     => $cursor->format( 'j' ),
			'muted'   => $cursor->format( 'Y-m' ) !== $current,
			'today'   => $key === $today_s,
			'weekend' => (int) $cursor->format( 'N' ) >= 6,
			'count'   => $count,
			'more'    => max( 0, $count - count( $chips ) ),
			'chips'   => $chips,
			'url'     => bcal_state_url(
				$state,
				array(
					'bcal_view'  => 'list',
					'bcal_day'   => $key,
					'bcal_month' => null,
				)
			),
		);
		$cursor = $cursor->modify( '+1 day' );
	}

	$weekdays = array();
	$monday   = new DateTimeImmutable( '2024-01-01 12:00:00', $tz );
	for ( $i = 0; $i < 7; $i++ ) {
		$weekdays[] = wp_date( 'D', $monday->modify( '+' . $i . ' days' )->getTimestamp() );
	}

	$prev = $first->modify( '-1 month' )->format( 'Y-m' );
	$next = $first->modify( '+1 month' )->format( 'Y-m' );

	return array(
		'month_label' => bcal_ucfirst( wp_date( 'F Y', $first->modify( '+14 days' )->getTimestamp() ) ),
		'prev_url'    => bcal_in_range( $prev, $range ) ? bcal_state_url( $state, array( 'bcal_month' => $prev, 'bcal_view' => 'month', 'bcal_day' => null ) ) : '',
		'next_url'    => bcal_in_range( $next, $range ) ? bcal_state_url( $state, array( 'bcal_month' => $next, 'bcal_view' => 'month', 'bcal_day' => null ) ) : '',
		'weekdays'    => $weekdays,
		'days'        => $days,
	);
}

/* ==========================================================================
   Single event
   ========================================================================== */

/**
 * Everything the single templates need.
 *
 * @param int $post_id Event ID.
 * @return array
 */
function bcal_single_data( $post_id ) {
	$event     = bcal_get_event( $post_id );
	$upcoming  = BCal_Query::get(
		array(
			'event'          => $post_id,
			'limit'          => 25,
			'include_hidden' => true,
		)
	);
	$requested = bcal_requested_date( $post_id );
	$selected  = null;

	if ( $requested ) {
		foreach ( $upcoming as $row ) {
			if ( substr( $row->start_dt, 0, 10 ) === $requested ) {
				$selected = $row;
				break;
			}
		}
		if ( ! $selected ) {
			$found = BCal_Query::get(
				array(
					'event'          => $post_id,
					'day'            => $requested,
					'limit'          => 1,
					'include_hidden' => true,
				)
			);
			$selected = $found ? $found[0] : null;
		}
	}

	if ( $selected ) {
		$occurrence = $selected;
		$is_past    = false;
	} elseif ( $upcoming ) {
		$occurrence = $upcoming[0];
		$is_past    = false;
	} else {
		$start      = $event['start'];
		$end        = $event['end_effective'] ? $event['end_effective'] : ( $start ? substr( $start, 0, 10 ) . ' 23:59:59' : '' );
		$occurrence = (object) array(
			'event_id' => $post_id,
			'start_dt' => $start,
			'end_dt'   => $end,
			'all_day'  => $event['all_day'] ? 1 : 0,
			'featured' => $event['featured'] ? 1 : 0,
		);
		$is_past    = true;
	}

	$card      = bcal_card( $occurrence );
	$venue     = $card['venue'];
	$city      = $card['city'];
	$organizer = bcal_first_term( $post_id, 'bcal_organizer' );
	$end_ts    = bcal_ts( $occurrence->end_dt );
	$end_time  = ( ! $occurrence->all_day && $event['end_effective'] && $end_ts ) ? wp_date( (string) get_option( 'time_format' ), $end_ts ) : '';

	$related = array();
	if ( bcal_opt( 'show_related' ) ) {
		$args = array(
			'exclude_event' => $post_id,
			'limit'         => 12,
		);
		if ( $venue ) {
			$args['venue'] = (int) $venue->term_id;
		} else {
			$cat = bcal_first_term( $post_id, 'bcal_category' );
			if ( $cat ) {
				$args['categories'] = array( (int) $cat->term_id );
			}
		}
		if ( isset( $args['venue'] ) || isset( $args['categories'] ) ) {
			$related = array_map( 'bcal_card', BCal_Query::unique_events( BCal_Query::get( $args ), 3 ) );
		}
	}

	// Dates of a recurring event: plain strings (kept for template overrides
	// and add-ons) and structured items for the date tiles.
	$dates      = array();
	$date_items = array();
	$time_fmt   = (string) get_option( 'time_format' );
	if ( bcal_is_recurring( $event ) && count( $upcoming ) > 1 ) {
		$pool = $upcoming;
		if ( $selected && ! in_array( $selected, $pool, true ) ) {
			array_unshift( $pool, $selected );
		}
		foreach ( array_slice( $pool, 0, 24 ) as $row ) {
			$ts      = bcal_ts( $row->start_dt );
			$current = (int) $row->id === (int) ( isset( $occurrence->id ) ? $occurrence->id : 0 );
			if ( ! $current && count( $dates ) < 10 ) {
				$dates[] = bcal_ucfirst( wp_date( 'l, j F', $ts ) ) . ( $row->all_day ? '' : ', ' . wp_date( $time_fmt, $ts ) );
			}
			$date_items[] = array(
				'url'     => bcal_occurrence_url( $post_id, $row->start_dt ),
				'date'    => substr( $row->start_dt, 0, 10 ),
				'weekday' => bcal_ucfirst( wp_date( 'D', $ts ) ),
				'day'     => wp_date( 'j', $ts ),
				'month'   => wp_date( 'M', $ts ),
				'time'    => $row->all_day ? '' : wp_date( $time_fmt, $ts ),
				'label'   => bcal_ucfirst( wp_date( 'l, j F Y', $ts ) ) . ( $row->all_day ? '' : ', ' . wp_date( $time_fmt, $ts ) ),
				'current' => $current,
			);
		}
	}

	$selected_date = $selected ? substr( $selected->start_dt, 0, 10 ) : '';
	$page_url      = $selected ? bcal_occurrence_url( $post_id, $selected->start_dt ) : (string) get_permalink( $post_id );

	return array(
		'post_id'    => $post_id,
		'event'      => $event,
		'card'       => $card,
		'is_past'    => $is_past,
		'time'       => $card['time'] . ( $end_time && $end_time !== $card['time'] ? ' - ' . $end_time : '' ),
		'year'       => $card['ts'] ? wp_date( 'Y', $card['ts'] ) : '',
		'venue'      => $venue,
		'city'       => $city,
		'address'    => bcal_venue_address( $venue, $city ),
		'organizer'  => $organizer,
		'map'        => bcal_opt( 'show_map_link' ) ? bcal_map_links( $venue, $city ) : null,
		'related'    => $related,
		'dates'      => $dates,
		'date_items' => $date_items,
		'selected'   => $selected_date,
		'page_url'   => $page_url,
		'ics'        => ( bcal_opt( 'ics' ) && bcal_opt( 'show_ics' ) && ! $is_past ) ? bcal_ics_url( $post_id, $selected_date ) : '',
		'share'      => (bool) bcal_opt( 'show_share' ),
		'sticky'     => (bool) bcal_opt( 'sticky_bar' ) && ! $is_past && $event['ticket_url'],
		'content'    => '',
	);
}

/**
 * Date tiles of a recurring event. Each tile opens the event page on
 * that date; the date being viewed is highlighted.
 *
 * @param array $data Single event data.
 * @return string
 */
function bcal_dates_html( $data ) {
	$items = isset( $data['date_items'] ) ? $data['date_items'] : array();
	if ( count( $items ) < 2 ) {
		return '';
	}

	$visible = 12;
	$tile    = function ( $item ) {
		return '<li><a class="bcal-date' . ( $item['current'] ? ' is-current' : '' ) . '" href="' . esc_url( $item['url'] ) . '"' . ( $item['current'] ? ' aria-current="date"' : '' ) . ' aria-label="' . esc_attr( $item['label'] ) . '">'
			. '<span class="bcal-date__wd">' . esc_html( $item['weekday'] ) . '</span>'
			. '<span class="bcal-date__day">' . esc_html( $item['day'] ) . ' <small>' . esc_html( $item['month'] ) . '</small></span>'
			. ( $item['time'] ? '<span class="bcal-date__time">' . esc_html( $item['time'] ) . '</span>' : '' )
			. '</a></li>';
	};

	$html = '<section class="bcal-dates"><h2 class="bcal-dates__title">' . bcal_icon( 'repeat' ) . esc_html__( 'Upcoming dates', 'bearius-calendar' ) . '</h2><ul class="bcal-dates__grid" role="list">';
	foreach ( array_slice( $items, 0, $visible ) as $item ) {
		$html .= $tile( $item );
	}
	$html .= '</ul>';

	$rest = array_slice( $items, $visible );
	if ( $rest ) {
		/* translators: %d: number of further dates */
		$html .= '<details class="bcal-dates__more"><summary>' . esc_html( sprintf( _n( 'Show %d more date', 'Show %d more dates', count( $rest ), 'bearius-calendar' ), count( $rest ) ) ) . bcal_icon( 'down' ) . '</summary><ul class="bcal-dates__grid" role="list">';
		foreach ( $rest as $item ) {
			$html .= $tile( $item );
		}
		$html .= '</ul></details>';
	}

	return $html . '</section>';
}

/**
 * Renders a single event with the chosen layout.
 *
 * @param int    $post_id Event ID.
 * @param string $layout  Layout key, empty for the setting.
 * @return string
 */
function bcal_render_single( $post_id = 0, $layout = '' ) {
	static $rendering = array();

	$post_id = $post_id ? (int) $post_id : (int) get_the_ID();
	if ( ! $post_id || BCAL_PT !== get_post_type( $post_id ) || isset( $rendering[ $post_id ] ) || ! bcal_event_visible( $post_id ) ) {
		return '';
	}
	$rendering[ $post_id ] = true;

	bcal_enqueue_assets();

	$layouts = bcal_single_layouts();
	$layout  = $layout ? $layout : (string) bcal_opt( 'single_layout' );
	if ( ! isset( $layouts[ $layout ] ) ) {
		$layout = 'classic';
	}

	$data = bcal_single_data( $post_id );

	// Run the_content with the right global post (works inside and outside the loop).
	global $post;
	$previous = $post;
	$post     = get_post( $post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	setup_postdata( $post );
	$data['content'] = apply_filters( 'the_content', get_the_content( null, false, $post ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	$post            = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	if ( $previous ) {
		setup_postdata( $previous );
	}

	$html = '<article class="bcal bcal-single bcal-single--' . esc_attr( $layout ) . '" id="bcal-event-' . (int) $post_id . '">' . bcal_get_template_html( $layouts[ $layout ]['template'], $data ) . '</article>';

	unset( $rendering[ $post_id ] );
	return $html;
}

/**
 * Shared ticket buttons.
 *
 * @param array  $event Event data.
 * @param string $size  Button size modifier.
 * @return string
 */
function bcal_ticket_buttons_html( $event, $size = '' ) {
	if ( in_array( $event['status'], array( 'cancelled' ), true ) ) {
		return '';
	}
	$html = '';
	if ( $event['ticket_url'] ) {
		$label = 'soldout' === $event['status'] ? __( 'Check availability', 'bearius-calendar' ) : __( 'Buy tickets', 'bearius-calendar' );
		$html .= '<a class="bcal-btn bcal-btn--primary' . ( $size ? ' bcal-btn--' . esc_attr( $size ) : '' ) . '" href="' . esc_url( $event['ticket_url'] ) . '" target="_blank" rel="noopener sponsored">' . esc_html( $label ) . '</a>';
	}
	if ( $event['ticket_url_2'] ) {
		$label = $event['ticket_label_2'] ? $event['ticket_label_2'] : __( 'Buy from another seller', 'bearius-calendar' );
		$html .= '<a class="bcal-btn bcal-btn--outline" href="' . esc_url( $event['ticket_url_2'] ) . '" target="_blank" rel="noopener sponsored">' . esc_html( $label ) . '</a>';
	}
	if ( $event['online'] && $event['online_url'] ) {
		$html .= '<a class="bcal-btn bcal-btn--outline" href="' . esc_url( $event['online_url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Join online', 'bearius-calendar' ) . '</a>';
	}
	return $html;
}

/**
 * "Add to calendar" and "Share" buttons.
 *
 * @param array $data Single data.
 * @return string
 */
function bcal_utility_buttons_html( $data ) {
	$html = '';
	if ( $data['ics'] ) {
		$html .= '<a class="bcal-btn bcal-btn--ghost" href="' . esc_url( $data['ics'] ) . '" rel="nofollow">' . bcal_icon( 'plus-cal' ) . esc_html__( 'Add to calendar', 'bearius-calendar' ) . '</a>';
	}
	if ( $data['share'] ) {
		$html .= '<button type="button" class="bcal-btn bcal-btn--ghost bcal-share" data-url="' . esc_url( ! empty( $data['page_url'] ) ? $data['page_url'] : get_permalink( $data['post_id'] ) ) . '" data-title="' . esc_attr( get_the_title( $data['post_id'] ) ) . '" data-done="' . esc_attr__( 'Link copied', 'bearius-calendar' ) . '">' . bcal_icon( 'share' ) . '<span>' . esc_html__( 'Share', 'bearius-calendar' ) . '</span></button>';
	}
	return $html ? '<div class="bcal-utility">' . $html . '</div>' : '';
}

/**
 * Map link markup.
 *
 * @param array|null $map Map links.
 * @return string
 */
function bcal_map_link_html( $map ) {
	if ( ! $map ) {
		return '';
	}
	return '<a class="bcal-maplink" href="' . esc_url( $map['href'] ) . '"' . ( $map['apple'] ? ' data-apple="' . esc_url( $map['apple'] ) . '"' : '' ) . ' target="_blank" rel="noopener noreferrer nofollow">' . bcal_icon( 'nav' ) . esc_html__( 'Get directions', 'bearius-calendar' ) . '</a>';
}

/**
 * Event image or the typographic fallback tile.
 *
 * @param array  $card   Card data.
 * @param int    $width  Width.
 * @param int    $height Height.
 * @param string $sizes  Sizes attribute.
 * @param bool   $eager  Eager loading.
 * @param string $class  Wrapper class.
 * @return string
 */
function bcal_media_html( $card, $width, $height, $sizes, $eager = false, $class = 'bcal-media' ) {
	if ( ! bcal_opt( 'show_images' ) ) {
		return '';
	}
	if ( $card['has_image'] ) {
		return '<div class="' . esc_attr( $class ) . '">' . bcal_image( $card['id'], $width, $height, $sizes, $eager ) . '</div>';
	}
	if ( bcal_opt( 'fallback_tile' ) ) {
		$label = '' !== $card['category'] ? $card['category'] : $card['day'];
		return '<div class="' . esc_attr( $class ) . ' bcal-media--fallback" aria-hidden="true"><span>' . esc_html( $label ) . '</span></div>';
	}
	return '';
}
