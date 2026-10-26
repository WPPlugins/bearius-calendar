<?php
/**
 * Event page reader.
 *
 * Not a crawler: for one event it fetches the page given in the feed and
 * reads only metadata - og:image and schema.org Event data (JSON-LD), which
 * add what an .ics file cannot carry: price, ticket link, a structured
 * address, the organizer's website and the event status.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Event page reader.
 */
class BCal_Import_Scraper {

	/**
	 * Reads an event page. Results are cached for a week.
	 *
	 * @param string $url Page address.
	 * @return array|WP_Error { image, event }
	 */
	public static function fetch( $url ) {
		$url = esc_url_raw( (string) $url );
		if ( ! preg_match( '#^https?://#i', $url ) || ! wp_http_validate_url( $url ) ) {
			return new WP_Error( 'page_failed' );
		}

		$key    = 'bcal_pg_' . md5( $url );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$response = BCal_Import::remote_get(
			$url,
			array(
				'timeout'             => 10,
				'redirection'         => 3,
				'limit_response_size' => 786432,
				'user-agent'          => 'Mozilla/5.0 (compatible; BeariusCalendar/' . BCAL_VERSION . ')',
				'headers'             => array( 'Accept' => 'text/html,application/xhtml+xml' ),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return new WP_Error( 'page_failed' );
		}
		$type = (string) wp_remote_retrieve_header( $response, 'content-type' );
		if ( $type && false === stripos( $type, 'html' ) ) {
			return new WP_Error( 'page_failed' );
		}

		$data = self::extract( (string) wp_remote_retrieve_body( $response ), $url );
		set_transient( $key, $data, WEEK_IN_SECONDS );
		return $data;
	}

	/**
	 * Reads metadata from HTML.
	 *
	 * @param string $html HTML.
	 * @param string $base Page address, for relative links.
	 * @return array { image, event }
	 */
	public static function extract( $html, $base ) {
		$out = array(
			'image' => '',
			'event' => array(),
		);

		// Meta tags, whatever the attribute order.
		if ( preg_match_all( '/<meta\b[^>]*>/i', $html, $tags ) ) {
			$found = array();
			foreach ( $tags[0] as $tag ) {
				$attrs = self::attributes( $tag );
				$name  = strtolower( isset( $attrs['property'] ) ? $attrs['property'] : ( isset( $attrs['name'] ) ? $attrs['name'] : '' ) );
				if ( in_array( $name, array( 'og:image:secure_url', 'og:image', 'og:image:url', 'twitter:image', 'twitter:image:src' ), true ) && ! empty( $attrs['content'] ) && ! isset( $found[ $name ] ) ) {
					$found[ $name ] = $attrs['content'];
				}
			}
			foreach ( array( 'og:image:secure_url', 'og:image', 'og:image:url', 'twitter:image', 'twitter:image:src' ) as $name ) {
				if ( ! empty( $found[ $name ] ) ) {
					$out['image'] = self::absolute( html_entity_decode( $found[ $name ], ENT_QUOTES, 'UTF-8' ), $base );
					break;
				}
			}
		}

		// schema.org Event data.
		if ( preg_match_all( '#<script\b[^>]*type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $blocks ) ) {
			foreach ( $blocks[1] as $json ) {
				$json = trim( preg_replace( '/^\s*(<!--|<!\[CDATA\[)|(-->|\]\]>)\s*$/', '', trim( $json ) ) );
				$data = json_decode( $json, true, 64 );
				if ( ! is_array( $data ) ) {
					continue;
				}
				$event = self::find_event( $data );
				if ( $event ) {
					$out['event'] = self::map_event( $event, $base );
					break;
				}
			}
		}

		return $out;
	}

	/**
	 * Attributes of one HTML tag.
	 *
	 * @param string $tag Tag.
	 * @return array
	 */
	private static function attributes( $tag ) {
		$attrs = array();
		if ( preg_match_all( '/([a-zA-Z:_-]+)\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/', $tag, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $match ) {
				$value                            = isset( $match[5] ) && '' !== $match[5] ? $match[5] : ( isset( $match[4] ) && '' !== $match[4] ? $match[4] : $match[3] );
				$attrs[ strtolower( $match[1] ) ] = $value;
			}
		}
		return $attrs;
	}

	/**
	 * Makes a link absolute.
	 *
	 * @param string $url  Link.
	 * @param string $base Page address.
	 * @return string
	 */
	private static function absolute( $url, $base ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		if ( 0 === strpos( $url, '//' ) ) {
			$url = 'https:' . $url;
		} elseif ( ! preg_match( '#^https?://#i', $url ) ) {
			$url = WP_Http::make_absolute_url( $url, $base );
		}
		return preg_match( '#^https?://#i', $url ) ? esc_url_raw( $url ) : '';
	}

	/**
	 * Finds an Event (or a subtype such as MusicEvent) in JSON-LD, including @graph.
	 *
	 * @param array $data  Data.
	 * @param int   $depth Depth.
	 * @return array|null
	 */
	private static function find_event( $data, $depth = 0 ) {
		if ( $depth > 6 || ! is_array( $data ) ) {
			return null;
		}
		if ( isset( $data['@type'] ) ) {
			foreach ( (array) $data['@type'] as $type ) {
				if ( is_string( $type ) && preg_match( '/Event$/', $type ) && 'EventSeries' !== $type ) {
					return $data;
				}
			}
		}
		foreach ( $data as $key => $value ) {
			if ( is_array( $value ) && ( '@graph' === $key || is_int( $key ) ) ) {
				$found = self::find_event( $value, $depth + 1 );
				if ( $found ) {
					return $found;
				}
			}
		}
		return null;
	}

	/**
	 * First item of a value that may be a list.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function one( $value ) {
		if ( is_array( $value ) && isset( $value[0] ) ) {
			return $value[0];
		}
		return $value;
	}

	/**
	 * Text of a value.
	 *
	 * @param mixed $value Value.
	 * @param int   $max   Maximum length.
	 * @return string
	 */
	private static function text( $value, $max = 300 ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$text = trim( wp_strip_all_tags( html_entity_decode( (string) $value, ENT_QUOTES, 'UTF-8' ) ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
	}

	/**
	 * Maps Event data to calendar fields.
	 *
	 * @param array  $event Event.
	 * @param string $base  Page address.
	 * @return array
	 */
	private static function map_event( $event, $base ) {
		$out = array(
			'price'      => '',
			'currency'   => '',
			'ticket_url' => '',
			'status'     => '',
			'online'     => false,
			'online_url' => '',
			'struct'     => array(),
			'organizer'  => array(),
			'image'      => '',
		);

		$status = isset( $event['eventStatus'] ) ? (string) self::one( $event['eventStatus'] ) : '';
		$map    = array(
			'EventCancelled'   => 'cancelled',
			'EventPostponed'   => 'postponed',
			'EventRescheduled' => '',
			'EventMovedOnline' => 'moved_online',
		);
		foreach ( $map as $suffix => $value ) {
			if ( '' !== $status && preg_match( '/' . $suffix . '$/', $status ) ) {
				$out['status'] = $value;
			}
		}

		$mode = isset( $event['eventAttendanceMode'] ) ? (string) self::one( $event['eventAttendanceMode'] ) : '';
		if ( preg_match( '/(Online|Mixed)EventAttendanceMode$/', $mode ) ) {
			$out['online'] = true;
		}

		$locations = isset( $event['location'] ) ? $event['location'] : array();
		$locations = ( is_array( $locations ) && isset( $locations[0] ) ) ? $locations : array( $locations );
		foreach ( $locations as $location ) {
			if ( is_string( $location ) ) {
				if ( empty( $out['struct']['name'] ) ) {
					$out['struct']['name'] = self::text( $location );
				}
				continue;
			}
			if ( ! is_array( $location ) ) {
				continue;
			}
			$type = isset( $location['@type'] ) ? (string) self::one( $location['@type'] ) : '';
			if ( 'VirtualLocation' === $type ) {
				$url = isset( $location['url'] ) ? self::absolute( (string) self::one( $location['url'] ), $base ) : '';
				if ( $url ) {
					$out['online']     = true;
					$out['online_url'] = $url;
				}
				continue;
			}
			$struct = array( 'name' => isset( $location['name'] ) ? self::text( $location['name'] ) : '' );
			$addr   = isset( $location['address'] ) ? self::one( $location['address'] ) : null;
			if ( is_array( $addr ) ) {
				$struct['street'] = isset( $addr['streetAddress'] ) ? self::text( $addr['streetAddress'] ) : '';
				$struct['postal'] = isset( $addr['postalCode'] ) ? self::text( $addr['postalCode'], 20 ) : '';
				$struct['city']   = isset( $addr['addressLocality'] ) ? self::text( $addr['addressLocality'], 100 ) : '';
			} elseif ( is_string( $addr ) ) {
				$struct['street'] = self::text( $addr );
			}
			if ( isset( $location['geo'] ) && is_array( $location['geo'] ) ) {
				$geo = $location['geo'];
				if ( isset( $geo['latitude'], $geo['longitude'] ) && is_numeric( $geo['latitude'] ) && is_numeric( $geo['longitude'] ) ) {
					$struct['lat'] = (float) $geo['latitude'];
					$struct['lng'] = (float) $geo['longitude'];
				}
			}
			$out['struct'] = array_filter(
				$struct,
				function ( $value ) {
					return '' !== $value && null !== $value;
				}
			);
		}

		$offers = isset( $event['offers'] ) ? $event['offers'] : array();
		$offers = ( is_array( $offers ) && isset( $offers[0] ) ) ? $offers : array( $offers );
		foreach ( $offers as $offer ) {
			if ( ! is_array( $offer ) ) {
				continue;
			}
			$price = isset( $offer['price'] ) ? $offer['price'] : ( isset( $offer['lowPrice'] ) ? $offer['lowPrice'] : '' );
			if ( '' === $out['price'] && is_scalar( $price ) && '' !== (string) $price ) {
				$parsed       = BCal_Import_Writer::price( (string) $price );
				$out['price'] = $parsed['price'];
			}
			if ( '' === $out['currency'] && ! empty( $offer['priceCurrency'] ) && is_string( $offer['priceCurrency'] ) ) {
				$out['currency'] = bcal_sanitize_currency( $offer['priceCurrency'] );
			}
			if ( '' === $out['ticket_url'] && ! empty( $offer['url'] ) && is_string( $offer['url'] ) ) {
				$out['ticket_url'] = self::absolute( $offer['url'], $base );
			}
			if ( '' === $out['status'] && isset( $offer['availability'] ) && is_string( $offer['availability'] ) && preg_match( '/SoldOut$/', $offer['availability'] ) ) {
				$out['status'] = 'soldout';
			}
		}

		$organizer = isset( $event['organizer'] ) ? self::one( $event['organizer'] ) : null;
		if ( is_array( $organizer ) && ! empty( $organizer['name'] ) ) {
			$out['organizer'] = array(
				'name' => self::text( $organizer['name'] ),
				'url'  => isset( $organizer['url'] ) && is_string( $organizer['url'] ) ? self::absolute( $organizer['url'], $base ) : '',
			);
		}

		$image = isset( $event['image'] ) ? self::one( $event['image'] ) : '';
		if ( is_array( $image ) ) {
			$image = isset( $image['url'] ) ? self::one( $image['url'] ) : ( isset( $image['contentUrl'] ) ? $image['contentUrl'] : '' );
		}
		if ( is_string( $image ) ) {
			$out['image'] = self::absolute( $image, $base );
		}

		return $out;
	}
}
