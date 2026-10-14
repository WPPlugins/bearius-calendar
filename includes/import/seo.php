<?php
/**
 * Imported events on the front end: canonical address of the original,
 * noindex and the "Source" link, as chosen for the import.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Canonical address of the original for the current event, if chosen.
 *
 * @return string
 */
function bcal_import_canonical() {
	if ( ! is_singular( BCAL_PT ) ) {
		return '';
	}
	$id = get_queried_object_id();
	if ( ! get_post_meta( $id, '_bcalimp_canonical', true ) ) {
		return '';
	}
	$url = (string) get_post_meta( $id, '_bcal_source_url', true );
	return preg_match( '#^https?://#i', $url ) ? $url : '';
}

/**
 * Whether the current event should not be indexed.
 *
 * @return bool
 */
function bcal_import_noindex() {
	return is_singular( BCAL_PT ) && (bool) get_post_meta( get_queried_object_id(), '_bcalimp_noindex', true );
}

add_filter(
	'get_canonical_url',
	function ( $url, $post ) {
		if ( $post && BCAL_PT === $post->post_type && is_singular( BCAL_PT ) && (int) $post->ID === (int) get_queried_object_id() ) {
			$source = bcal_import_canonical();
			return $source ? $source : $url;
		}
		return $url;
	},
	20,
	2
);

// Yoast SEO and Rank Math print their own canonical tags.
foreach ( array( 'wpseo_canonical', 'rank_math/frontend/canonical' ) as $bcal_hook ) {
	add_filter(
		$bcal_hook,
		function ( $url ) {
			$source = bcal_import_canonical();
			return $source ? $source : $url;
		},
		20
	);
}
unset( $bcal_hook );

add_filter(
	'wp_robots',
	function ( $robots ) {
		if ( bcal_import_noindex() ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
			unset( $robots['index'] );
		}
		return $robots;
	},
	20
);

add_filter(
	'wpseo_robots',
	function ( $value ) {
		return bcal_import_noindex() ? 'noindex, follow' : $value;
	},
	20
);

add_filter(
	'rank_math/frontend/robots',
	function ( $robots ) {
		if ( bcal_import_noindex() ) {
			$robots['index'] = 'noindex';
		}
		return $robots;
	},
	20
);

/**
 * "Source: example.com" line for an imported event.
 *
 * @param int $post_id Event ID.
 * @return string
 */
function bcal_source_link_html( $post_id ) {
	if ( ! get_post_meta( $post_id, '_bcalimp_showsrc', true ) ) {
		return '';
	}
	$url  = (string) get_post_meta( $post_id, '_bcal_source_url', true );
	$host = preg_match( '#^https?://#i', $url ) ? (string) wp_parse_url( $url, PHP_URL_HOST ) : '';
	if ( '' === $host ) {
		return '';
	}
	return '<p class="bcal-source">' . esc_html__( 'Source:', 'bearius-calendar' ) . ' <a href="' . esc_url( $url ) . '" rel="nofollow noopener" target="_blank">' . esc_html( preg_replace( '/^www\./', '', $host ) ) . '</a></p>';
}
