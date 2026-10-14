<?php
/**
 * Social previews for events without an image, and the optional
 * "Powered by Bearius" link.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether the current page is an event without its own image and a
 * fallback image is set.
 *
 * @return int Fallback attachment ID or 0.
 */
function bcal_social_fallback_id() {
	if ( ! is_singular( BCAL_PT ) || has_post_thumbnail( get_queried_object_id() ) ) {
		return 0;
	}
	return bcal_fallback_image_id();
}

/**
 * Fallback image URL for social previews.
 *
 * @return string
 */
function bcal_social_fallback_url() {
	$id = bcal_social_fallback_id();
	return $id ? (string) wp_get_attachment_image_url( $id, 'large' ) : '';
}

// Yoast SEO.
add_action(
	'wpseo_add_opengraph_images',
	function ( $images ) {
		$id = bcal_social_fallback_id();
		if ( $id && is_object( $images ) && method_exists( $images, 'add_image_by_id' ) ) {
			$images->add_image_by_id( $id );
		}
	}
);

// Rank Math.
foreach ( array( 'rank_math/opengraph/facebook/image', 'rank_math/opengraph/twitter/image' ) as $bcal_hook ) {
	add_filter(
		$bcal_hook,
		function ( $url ) {
			// Only events without their own image get here, so the site-wide
			// default image of Rank Math is replaced by the calendar fallback.
			$fallback = bcal_social_fallback_url();
			return '' !== $fallback ? $fallback : $url;
		}
	);
}
unset( $bcal_hook );

/*
 * Bearius SEO Light and other plugins: they can ask for the fallback
 * through this filter (URL in, URL out).
 */
add_filter(
	'bearius_seo_og_image',
	function ( $url, $post_id = 0 ) {
		if ( '' !== (string) $url ) {
			return $url;
		}
		$post_id = $post_id ? (int) $post_id : get_queried_object_id();
		if ( BCAL_PT !== get_post_type( $post_id ) || has_post_thumbnail( $post_id ) ) {
			return $url;
		}
		$id = bcal_fallback_image_id();
		return $id ? (string) wp_get_attachment_image_url( $id, 'large' ) : $url;
	},
	10,
	2
);

/**
 * "Powered by Bearius" link. All Bearius plugins fire the same action
 * after printing their link and skip it when the action already ran, so
 * the link appears once even with several plugins.
 */
function bcal_credit() {
	if ( ! bcal_opt( 'credit_link' ) || did_action( 'bearius_credit_printed' ) ) {
		return;
	}

	do_action( 'bearius_credit_printed' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared by all Bearius plugins so the link is printed once.

	printf(
		'<p class="bearius-credit" style="margin:1em 0;font-size:12px;text-align:center;opacity:.7">%s</p>',
		sprintf(
			/* translators: %s: link to Bearius. */
			esc_html__( 'Powered by %s', 'bearius-calendar' ),
			'<a href="https://bearius.org" rel="nofollow">Bearius</a>'
		)
	);
}
add_action( 'wp_footer', 'bcal_credit' );
