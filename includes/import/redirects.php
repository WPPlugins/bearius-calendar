<?php
/**
 * Old addresses after converting from The Events Calendar.
 *
 * Event addresses stay the same when the URL bases match (the converter
 * can set them). Venue, organizer, category and calendar view pages of
 * The Events Calendar redirect to their calendar counterparts, so links
 * and search results keep working.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'template_redirect',
	function () {
		if ( ! is_404() || ! get_option( 'bcal_tec_converted' ) || BCal_Import_TEC::plugin_active() ) {
			return;
		}

		$request = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
		$home    = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$path    = trim( substr( $request, strlen( rtrim( $home, '/' ) ) ), '/' );
		if ( '' === $path ) {
			return;
		}

		global $wpdb;
		$slugs  = BCal_Import_TEC::slugs();
		$target = '';

		$find_term = function ( $taxonomy, $source ) {
			$ids = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'number'     => 1,
					'fields'     => 'ids',
					'meta_key'   => 'bcal_source_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value' => $source, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				)
			);
			if ( is_wp_error( $ids ) || ! $ids ) {
				return '';
			}
			$link = get_term_link( (int) $ids[0], $taxonomy );
			return is_wp_error( $link ) ? '' : $link;
		};

		if ( preg_match( '#^' . preg_quote( $slugs['venue'], '#' ) . '/([^/]+)$#', $path, $m ) ) {
			$id     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'tribe_venue' AND post_name = %s LIMIT 1", sanitize_title( $m[1] ) ) ); // phpcs:ignore WordPress.DB
			$target = $id ? $find_term( 'bcal_venue', 'tec-venue:' . $id ) : '';
		} elseif ( preg_match( '#^' . preg_quote( $slugs['organizer'], '#' ) . '/([^/]+)$#', $path, $m ) ) {
			$id     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'tribe_organizer' AND post_name = %s LIMIT 1", sanitize_title( $m[1] ) ) ); // phpcs:ignore WordPress.DB
			$target = $id ? $find_term( 'bcal_organizer', 'tec-org:' . $id ) : '';
		} elseif ( preg_match( '#^' . preg_quote( $slugs['archive'], '#' ) . '/category/(?:.+/)?([^/]+)$#', $path, $m ) ) {
			$id     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT t.term_id FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = 'tribe_events_cat' AND t.slug = %s LIMIT 1", sanitize_title( $m[1] ) ) ); // phpcs:ignore WordPress.DB
			$target = $id ? $find_term( 'bcal_category', 'tec-cat:' . $id ) : '';
		} elseif ( preg_match( '#^' . preg_quote( $slugs['archive'], '#' ) . '/(list|month|day|week|photo|map|summary|today|upcoming|past|\d{4}-\d{2}(-\d{2})?)(/.*)?$#', $path ) ) {
			$target = (string) get_post_type_archive_link( BCAL_PT );
		}

		if ( $target ) {
			wp_safe_redirect( $target, 301 );
			exit;
		}
	},
	5
);
