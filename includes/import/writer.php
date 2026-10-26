<?php
/**
 * Shared import writer: finds or creates venues, cities, organizers and
 * categories (through names and aliases), recognises a venue and city in a
 * free-text location, and updates events without overwriting fields that
 * someone edited by hand.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Import writer.
 */
class BCal_Import_Writer {

	/**
	 * Cleans a name from a feed.
	 *
	 * @param string $name Name.
	 * @param int    $max  Maximum length.
	 * @return string
	 */
	public static function clean_name( $name, $max = 190 ) {
		// Entities are decoded first and tags removed after, so "&lt;img&gt;"
		// in a feed cannot turn into a real tag. A lone "<" (as in "<3") stays
		// as text, encoded, instead of cutting off the rest of the name.
		$name = html_entity_decode( (string) $name, ENT_QUOTES, 'UTF-8' );
		if ( false !== strpos( $name, '<' ) ) {
			$name = wp_pre_kses_less_than( $name );
		}
		$name = wp_strip_all_tags( $name );
		$name = trim( preg_replace( '/\s+/u', ' ', $name ) );
		if ( function_exists( 'mb_substr' ) && mb_strlen( $name ) > $max ) {
			$name = trim( mb_substr( $name, 0, $max ) );
		}
		return $name;
	}

	/**
	 * Finds a term by name, slug or alias, or creates it and logs that.
	 *
	 * @param string $taxonomy   Taxonomy.
	 * @param string $name       Name.
	 * @param string $session_id Session ID.
	 * @param bool   $created    Set to true when the term was created.
	 * @param bool   $create     Whether creating is allowed.
	 * @return int Term ID or 0.
	 */
	public static function term( $taxonomy, $name, $session_id, &$created = false, $create = true ) {
		$created = false;
		$name    = self::clean_name( $name );
		if ( '' === $name ) {
			return 0;
		}
		$id = bcal_resolve_term( $taxonomy, $name, false );
		if ( $id || ! $create ) {
			return $id;
		}
		$result = wp_insert_term( $name, $taxonomy );
		if ( is_wp_error( $result ) ) {
			$existing = $result->get_error_data( 'term_exists' );
			return $existing ? (int) $existing : 0;
		}
		$created = true;
		$id      = (int) $result['term_id'];
		BCal_Import::log( $session_id, 'term', $id, 'created', array( 'taxonomy' => $taxonomy ) );
		return $id;
	}

	/**
	 * Fills an empty term field. Values edited by hand are never replaced.
	 *
	 * @param int    $term_id      Term ID.
	 * @param string $key          Meta key.
	 * @param mixed  $value        Value.
	 * @param string $session_id   Session ID.
	 * @param bool   $term_created Whether the term was created by this import.
	 * @return bool
	 */
	public static function fill_term_meta( $term_id, $key, $value, $session_id, $term_created ) {
		if ( ! $term_id || '' === (string) $value || '' !== (string) get_term_meta( $term_id, $key, true ) ) {
			return false;
		}
		update_term_meta( $term_id, $key, $value );
		if ( ! $term_created ) {
			BCal_Import::log(
				$session_id,
				'termmeta',
				$term_id,
				'added',
				array(
					'key'   => $key,
					'value' => $value,
				)
			);
		}
		return true;
	}

	/**
	 * Counts a term once per import, under the first counter it meets
	 * (a venue added by the import is not counted again as matched).
	 *
	 * @param array  $session Session (by reference).
	 * @param string $counter Counter key such as "venues_created".
	 * @param int    $term_id Term ID.
	 */
	private static function count_once( &$session, $counter, $term_id ) {
		if ( ! $term_id ) {
			return;
		}
		$group = (string) strtok( $counter, '_' );
		if ( isset( $session['seen'][ $group ][ $term_id ] ) ) {
			return;
		}
		// The list is kept for the run only; very large imports stop tracking.
		if ( ! isset( $session['seen'][ $group ] ) || count( $session['seen'][ $group ] ) < 20000 ) {
			$session['seen'][ $group ][ $term_id ] = 1;
		}
		BCal_Import::count( $session, $counter );
	}

	/**
	 * Recognises the venue and city of an event.
	 *
	 * Order: the whole location text or its first part matched against
	 * existing venues and their aliases; structured address data (from the
	 * event page) when available; otherwise the text is split into name,
	 * street, postal code and city. Coordinates go to a new venue.
	 *
	 * @param string $location Location text.
	 * @param array  $args     geo (array lat, lng), struct (name, street,
	 *                         postal, city, lat, lng), default_city (term ID).
	 * @param array  $session  Session (by reference).
	 * @return array { venue, city }
	 */
	public static function place( $location, $args, &$session ) {
		$sid      = $session['id'];
		$location = self::clean_name( str_replace( array( "\r", "\n" ), ', ', (string) $location ), 300 );
		$struct   = isset( $args['struct'] ) && is_array( $args['struct'] ) ? $args['struct'] : array();
		$geo      = isset( $args['geo'] ) && is_array( $args['geo'] ) ? $args['geo'] : array();
		$default  = isset( $args['default_city'] ) ? (int) $args['default_city'] : 0;
		$out      = array(
			'venue' => 0,
			'city'  => 0,
		);

		$struct_name = isset( $struct['name'] ) ? self::clean_name( $struct['name'] ) : '';
		if ( '' === $location && '' === $struct_name ) {
			$out['city'] = $default;
			return $out;
		}

		$parts = array_values( array_filter( array_map( 'trim', explode( ',', $location ) ), 'strlen' ) );

		// Known venue?
		$venue = $location ? bcal_resolve_term( 'bcal_venue', $location, false ) : 0;
		if ( ! $venue && count( $parts ) > 1 ) {
			$venue = bcal_resolve_term( 'bcal_venue', $parts[0], false );
		}
		if ( ! $venue && $struct_name ) {
			$venue = bcal_resolve_term( 'bcal_venue', $struct_name, false );
		}

		// Address details.
		$street    = isset( $struct['street'] ) ? self::clean_name( $struct['street'] ) : '';
		$postal    = isset( $struct['postal'] ) ? self::clean_name( $struct['postal'], 20 ) : '';
		$city_name = isset( $struct['city'] ) ? self::clean_name( $struct['city'], 100 ) : '';
		$guessed   = false;

		if ( ! $struct && count( $parts ) > 1 ) {
			$rest        = array_slice( $parts, 1 );
			$street_bits = array();
			foreach ( $rest as $part ) {
				if ( preg_match( '/^(polska|poland|pl|deutschland|germany|czechia|czech republic)$/iu', $part ) ) {
					continue;
				}
				if ( '' === $city_name && preg_match( '/(\d{2}-\d{3})\s+(.+)$/u', $part, $m ) ) {
					$postal    = $m[1];
					$city_name = trim( $m[2] );
					continue;
				}
				if ( '' === $city_name && preg_match( '/^(\d{4,5})\s+(\p{L}.+)$/u', $part, $m ) ) {
					$postal    = $m[1];
					$city_name = trim( $m[2] );
					continue;
				}
				if ( '' === $city_name && bcal_resolve_term( 'bcal_city', $part, false ) ) {
					$city_name = $part;
					continue;
				}
				$street_bits[] = $part;
			}
			if ( '' === $street && $street_bits ) {
				$street = implode( ', ', $street_bits );
			}
			$guessed = true;
		}

		// City.
		$city         = 0;
		$city_created = false;
		if ( '' !== $city_name ) {
			$city = self::term( 'bcal_city', $city_name, $sid, $city_created );
			if ( $city_created ) {
				BCal_Import::count( $session, 'cities_created' );
			}
		} elseif ( $venue ) {
			$venue_city = bcal_venue_city( get_term( $venue, 'bcal_venue' ) );
			$city       = $venue_city ? (int) $venue_city->term_id : 0;
		}
		if ( ! $city ) {
			$city = $default;
		}

		// New venue.
		$created = false;
		if ( ! $venue ) {
			$name = $struct_name ? $struct_name : ( count( $parts ) > 1 ? $parts[0] : $location );
			// A bare address or a city name is not a venue.
			$is_address = (bool) preg_match( '/^(ul\.|al\.|pl\.|os\.|\d)/iu', $name );
			$is_city    = '' !== $city_name && bcal_normalize_name( $name ) === bcal_normalize_name( $city_name );
			if ( '' !== $name && ! $is_address && ! $is_city ) {
				$venue = self::term( 'bcal_venue', $name, $sid, $created );
				if ( $created && $guessed ) {
					BCal_Import::warn( $session, 'venue_guessed', $location );
				}
			}
		}

		if ( $venue ) {
			self::count_once( $session, $created ? 'venues_created' : 'venues_matched', $venue );
			self::fill_term_meta( $venue, 'bcal_address', $street, $sid, $created );
			self::fill_term_meta( $venue, 'bcal_postal', $postal, $sid, $created );
			$lat = isset( $struct['lat'] ) ? $struct['lat'] : ( isset( $geo[0] ) ? $geo[0] : '' );
			$lng = isset( $struct['lng'] ) ? $struct['lng'] : ( isset( $geo[1] ) ? $geo[1] : '' );
			if ( is_numeric( $lat ) && is_numeric( $lng ) ) {
				self::fill_term_meta( $venue, 'bcal_lat', (string) round( (float) $lat, 6 ), $sid, $created );
				self::fill_term_meta( $venue, 'bcal_lng', (string) round( (float) $lng, 6 ), $sid, $created );
			}
			if ( $city ) {
				self::fill_term_meta( $venue, 'bcal_city_id', (int) $city, $sid, $created );
			}
		}

		$out['venue'] = (int) $venue;
		$out['city']  = (int) $city;
		return $out;
	}

	/**
	 * Maps category names from a source to calendar categories.
	 *
	 * @param array $names   Names from the source.
	 * @param array $options cat_map (normalized name => auto|skip|term ID),
	 *                       cat_new (create|skip), default_category (term ID).
	 * @param array $session Session (by reference).
	 * @return array Term IDs.
	 */
	public static function categories( $names, $options, &$session ) {
		$map    = isset( $options['cat_map'] ) && is_array( $options['cat_map'] ) ? $options['cat_map'] : array();
		$create = ! isset( $options['cat_new'] ) || 'create' === $options['cat_new'];
		$ids    = array();

		foreach ( (array) $names as $name ) {
			$name = self::clean_name( $name, 120 );
			if ( '' === $name ) {
				continue;
			}
			$norm   = bcal_normalize_name( $name );
			$choice = isset( $map[ $norm ] ) ? (string) $map[ $norm ] : 'auto';
			if ( 'skip' === $choice ) {
				continue;
			}
			if ( ctype_digit( $choice ) && term_exists( (int) $choice, 'bcal_category' ) ) {
				$ids[] = (int) $choice;
				continue;
			}
			$created = false;
			$id      = self::term( 'bcal_category', $name, $session['id'], $created, $create );
			if ( $id ) {
				$ids[] = $id;
				self::count_once( $session, $created ? 'cats_created' : 'cats_matched', $id );
			}
		}

		if ( ! $ids && ! empty( $options['default_category'] ) && term_exists( (int) $options['default_category'], 'bcal_category' ) ) {
			$ids[] = (int) $options['default_category'];
		}

		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		sort( $ids );
		return $ids;
	}

	/**
	 * Finds or creates an organizer.
	 *
	 * @param string $name    Name.
	 * @param string $url     Website.
	 * @param array  $session Session (by reference).
	 * @return int Term ID or 0.
	 */
	public static function organizer( $name, $url, &$session ) {
		$name = self::clean_name( $name );
		if ( '' === $name || is_email( $name ) ) {
			return 0;
		}
		$created = false;
		$id      = self::term( 'bcal_organizer', $name, $session['id'], $created );
		if ( $id ) {
			self::count_once( $session, $created ? 'orgs_created' : 'orgs_matched', $id );
			if ( $url && preg_match( '#^https?://#i', $url ) ) {
				self::fill_term_meta( $id, 'bcal_url', esc_url_raw( $url ), $session['id'], $created );
			}
		}
		return $id;
	}

	/* ----------------------------------------------------------------------
	   Lock-aware updates
	   ---------------------------------------------------------------------- */

	/**
	 * Fields the importer writes, with where they live.
	 *
	 * @return array field => post|meta|term|terms
	 */
	public static function fields() {
		return array(
			'title'      => 'post',
			'content'    => 'post',
			'start'      => 'meta',
			'end'        => 'meta',
			'all_day'    => 'meta',
			'rrule'      => 'meta',
			'rdates'     => 'meta',
			'exdates'    => 'meta',
			'exrule'     => 'meta',
			'status'     => 'meta',
			'ticket_url' => 'meta',
			'price'      => 'meta',
			'currency'   => 'meta',
			'online'     => 'meta',
			'online_url' => 'meta',
			'source_url' => 'meta',
			'venue'      => 'term',
			'city'       => 'term',
			'organizer'  => 'terms',
			'categories' => 'terms',
		);
	}

	/**
	 * Taxonomy of a term field.
	 *
	 * @param string $field Field.
	 * @return string
	 */
	private static function taxonomy( $field ) {
		$map = array(
			'venue'      => 'bcal_venue',
			'city'       => 'bcal_city',
			'organizer'  => 'bcal_organizer',
			'categories' => 'bcal_category',
		);
		return $map[ $field ];
	}

	/**
	 * Comparable form of a value.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function norm( $value ) {
		if ( is_array( $value ) ) {
			$value = array_map( 'strval', $value );
			sort( $value );
			return implode( ',', $value );
		}
		if ( is_bool( $value ) ) {
			return $value ? '1' : '';
		}
		return trim( (string) $value );
	}

	/**
	 * Current values of an event for the fields the importer writes.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function current( $post_id ) {
		$post = get_post( $post_id );
		$out  = array();
		foreach ( self::fields() as $field => $where ) {
			switch ( $where ) {
				case 'post':
					$out[ $field ] = $post ? ( 'title' === $field ? $post->post_title : $post->post_content ) : '';
					break;
				case 'meta':
					$out[ $field ] = (string) get_post_meta( $post_id, '_bcal_' . $field, true );
					if ( 'status' === $field && 'scheduled' === $out[ $field ] ) {
						// The editor saves "scheduled" for the default status.
						$out[ $field ] = '';
					}
					break;
				case 'term':
					$ids           = wp_get_object_terms( $post_id, self::taxonomy( $field ), array( 'fields' => 'ids' ) );
					$out[ $field ] = ( ! is_wp_error( $ids ) && $ids ) ? (int) $ids[0] : 0;
					break;
				case 'terms':
					$ids           = wp_get_object_terms( $post_id, self::taxonomy( $field ), array( 'fields' => 'ids' ) );
					$ids           = is_wp_error( $ids ) ? array() : array_map( 'intval', $ids );
					$out[ $field ] = $ids;
					break;
			}
		}
		return $out;
	}

	/**
	 * Writes values to an event. A field whose current value differs from
	 * what the import wrote last time was edited by hand and is kept.
	 *
	 * @param int   $post_id  Post ID.
	 * @param array $values   field => value.
	 * @param array $snapshot Values written by the previous import (empty for new events).
	 * @param bool  $is_new   Whether the event was just created.
	 * @param array $session  Session (by reference).
	 * @return array { snapshot, changed (bool), before (for undo) }
	 */
	public static function apply( $post_id, $values, $snapshot, $is_new, &$session ) {
		$fields   = self::fields();
		$current  = $is_new ? array() : self::current( $post_id );
		$snapshot = is_array( $snapshot ) ? $snapshot : array();
		$new_snap = $snapshot;
		$changed  = false;
		$update   = array();
		$before   = array(
			'post'  => array(),
			'meta'  => array(),
			'terms' => array(),
		);

		foreach ( $values as $field => $value ) {
			if ( ! isset( $fields[ $field ] ) ) {
				continue;
			}
			$where = $fields[ $field ];

			if ( $is_new && 'post' === $where ) {
				$new_snap[ $field ] = $value;
				continue;
			}

			if ( ! $is_new ) {
				$now = isset( $current[ $field ] ) ? self::norm( $current[ $field ] ) : '';
				if ( array_key_exists( $field, $snapshot ) && self::norm( $snapshot[ $field ] ) !== $now ) {
					// Edited by hand since the last import: keep it.
					BCal_Import::count( $session, 'locked_fields' );
					continue;
				}
				if ( $now === self::norm( $value ) ) {
					$new_snap[ $field ] = $value;
					continue;
				}
			}

			switch ( $where ) {
				case 'post':
					$key                    = 'title' === $field ? 'post_title' : 'post_content';
					$update[ $key ]         = $value;
					$before['post'][ $key ] = $current[ $field ];
					break;
				case 'meta':
					if ( ! $is_new ) {
						$before['meta'][ '_bcal_' . $field ] = $current[ $field ];
					}
					if ( '' === self::norm( $value ) ) {
						delete_post_meta( $post_id, '_bcal_' . $field );
					} else {
						update_post_meta( $post_id, '_bcal_' . $field, is_bool( $value ) ? ( $value ? 1 : '' ) : $value );
					}
					break;
				case 'term':
				case 'terms':
					$taxonomy = self::taxonomy( $field );
					if ( ! $is_new ) {
						$before['terms'][ $taxonomy ] = (array) $current[ $field ];
					}
					$ids = array_filter( array_map( 'intval', (array) $value ) );
					wp_set_object_terms( $post_id, array_values( $ids ), $taxonomy, false );
					break;
			}

			$new_snap[ $field ] = $value;
			$changed            = true;
		}

		if ( $update ) {
			$update['ID'] = $post_id;
			wp_update_post( wp_slash( $update ) );
		}

		// Title and content as WordPress stored them (filters may change
		// them), so an untouched event is not mistaken for an edited one.
		if ( $update || ( $is_new && ( isset( $values['title'] ) || isset( $values['content'] ) ) ) ) {
			clean_post_cache( $post_id );
			$stored = get_post( $post_id );
			if ( $stored ) {
				if ( isset( $values['title'] ) && array_key_exists( 'title', $new_snap ) ) {
					$new_snap['title'] = $stored->post_title;
				}
				if ( isset( $values['content'] ) && array_key_exists( 'content', $new_snap ) ) {
					$new_snap['content'] = $stored->post_content;
				}
			}
		}

		return array(
			'snapshot' => $new_snap,
			'changed'  => $changed,
			'before'   => $before,
		);
	}

	/**
	 * Cleans an imported description: allowed post HTML only, external
	 * images removed unless kept on purpose.
	 *
	 * @param string $html        HTML or plain text.
	 * @param bool   $is_html     Whether the input is HTML.
	 * @param bool   $keep_images Keep <img> tags.
	 * @return string
	 */
	public static function clean_content( $html, $is_html, $keep_images = false ) {
		$html = (string) $html;
		if ( ! $is_html ) {
			$html = wpautop( make_clickable( esc_html( trim( $html ) ) ) );
		}
		if ( ! $keep_images ) {
			$html = preg_replace( '/<img\b[^>]*>/i', '', $html );
			$html = preg_replace( '/<(picture|source|figure)\b[^>]*>\s*<\/\1>/i', '', $html );
		}
		// Tracking and embeds never come through an import.
		$html = preg_replace( '#<(script|style|iframe|object|embed|form)\b[^>]*>.*?</\1>#is', '', $html );
		return trim( wp_kses_post( $html ) );
	}

	/**
	 * Splits a price text such as "od 49 zł", "20-40 EUR" or "Free".
	 *
	 * @param string $text Text.
	 * @return array { price, currency }
	 */
	public static function price( $text ) {
		$text = trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) );
		$out  = array(
			'price'    => '',
			'currency' => '',
		);
		if ( '' === $text ) {
			return $out;
		}
		if ( preg_match( '/\b(free|gratis|darmo|bezpłatn|wstęp wolny)/iu', $text ) ) {
			$out['price'] = '0';
			return $out;
		}
		if ( preg_match( '/(\d+(?:[.,]\d{1,2})?)/', str_replace( ' ', '', $text ), $m ) ) {
			$out['price'] = str_replace( ',', '.', $m[1] );
		}
		$symbols = array(
			'zł'  => 'PLN',
			'pln' => 'PLN',
			'€'   => 'EUR',
			'eur' => 'EUR',
			'$'   => 'USD',
			'usd' => 'USD',
			'£'   => 'GBP',
			'gbp' => 'GBP',
			'kč'  => 'CZK',
			'czk' => 'CZK',
		);
		$lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text );
		foreach ( $symbols as $symbol => $code ) {
			if ( false !== strpos( $lower, $symbol ) ) {
				$out['currency'] = $code;
				break;
			}
		}
		return $out;
	}
}
