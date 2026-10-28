<?php
/**
 * Import from custom fields (ACF, Meta Box, Pods, JetEngine or plain post meta).
 *
 * Posts of another post type, or regular posts, whose dates and places live
 * in custom fields are converted in place: each post keeps its ID, slug,
 * content, image, comments and SEO data, only its type changes. Calendar
 * fields are read from the custom fields chosen in the mapping. The
 * original fields stay untouched, so the conversion can be undone.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Custom fields source.
 */
class BCal_Import_Fields {

	/*
	 * Converted post statuses, written out in the queries below:
	 * publish, future, draft, pending, private.
	 */

	/**
	 * Option with converted post types, their old URL bases and presets.
	 */
	const CONVERTED = 'bcal_cf_converted';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'redirect' ), 6 );
		add_filter( 'register_post_type_args', array( __CLASS__, 'retire_post_type' ), 20, 2 );
		add_filter( 'register_taxonomy_args', array( __CLASS__, 'retire_taxonomy' ), 20, 3 );
		add_action( 'init', array( __CLASS__, 'legacy_shortcodes' ), 99 );
	}

	/* ----------------------------------------------------------------------
	   Calendar fields and presets
	   ---------------------------------------------------------------------- */

	/**
	 * Calendar fields that can be filled from custom fields.
	 *
	 * @return array key => { label, kind, help }
	 */
	public static function targets() {
		return array(
			'start'        => array( __( 'Start date', 'bearius-calendar' ), 'date', __( 'Date or date and time. Required.', 'bearius-calendar' ) ),
			'start_time'   => array( __( 'Start time', 'bearius-calendar' ), 'time', __( 'Only when the time is kept in a separate field.', 'bearius-calendar' ) ),
			'end'          => array( __( 'End date', 'bearius-calendar' ), 'date', '' ),
			'end_time'     => array( __( 'End time', 'bearius-calendar' ), 'time', '' ),
			'all_day'      => array( __( 'All day', 'bearius-calendar' ), 'bool', __( 'Without this field, events without a time are all-day events.', 'bearius-calendar' ) ),
			'venue'        => array( __( 'Venue name', 'bearius-calendar' ), 'text', __( 'Venues are matched by name and aliases. "Online" marks an online event.', 'bearius-calendar' ) ),
			'address'      => array( __( 'Street address', 'bearius-calendar' ), 'text', '' ),
			'postal'       => array( __( 'Postal code', 'bearius-calendar' ), 'text', '' ),
			'city'         => array( __( 'City', 'bearius-calendar' ), 'text', '' ),
			'map'          => array( __( 'Map field', 'bearius-calendar' ), 'map', __( 'A map field with an address and coordinates, such as the ACF Google Map field.', 'bearius-calendar' ) ),
			'lat'          => array( __( 'Latitude', 'bearius-calendar' ), 'number', '' ),
			'lng'          => array( __( 'Longitude', 'bearius-calendar' ), 'number', '' ),
			'price'        => array( __( 'Price', 'bearius-calendar' ), 'price', '' ),
			'currency'     => array( __( 'Currency', 'bearius-calendar' ), 'text', '' ),
			'ticket_url'   => array( __( 'Ticket link', 'bearius-calendar' ), 'url', '' ),
			'ticket_url_2' => array( __( 'Second ticket link', 'bearius-calendar' ), 'url', '' ),
			'organizer'    => array( __( 'Organizer', 'bearius-calendar' ), 'text', '' ),
			'online_url'   => array( __( 'Online event link', 'bearius-calendar' ), 'url', '' ),
			'status'       => array( __( 'Status', 'bearius-calendar' ), 'text', __( 'Values such as "cancelled", "postponed" or "sold out" are recognised.', 'bearius-calendar' ) ),
			'featured'     => array( __( 'Featured', 'bearius-calendar' ), 'bool', '' ),
			'image'        => array( __( 'Image', 'bearius-calendar' ), 'image', __( 'Used only for events without a featured image. Images are taken from the media library, nothing is downloaded.', 'bearius-calendar' ) ),
		);
	}

	/**
	 * Calendar taxonomies a source taxonomy can go to.
	 *
	 * @return array taxonomy => label
	 */
	public static function tax_targets() {
		return array(
			'bcal_category'  => __( 'Categories', 'bearius-calendar' ),
			'bcal_city'      => __( 'Cities', 'bearius-calendar' ),
			'bcal_venue'     => __( 'Venues', 'bearius-calendar' ),
			'bcal_organizer' => __( 'Organizers', 'bearius-calendar' ),
		);
	}

	/**
	 * Ready mappings for known themes and plugins.
	 *
	 * @return array
	 */
	public static function presets() {
		$presets = array(
			'flavor-core' => array(
				'label'        => 'Flavor Core',
				'post_type'    => 'wydarzenie',
				'detect'       => 'data0',
				'map'          => array(
					'start'        => 'data0',
					'venue'        => 'miejsce0',
					'address'      => 'adres0',
					'postal'       => 'kod0',
					'city'         => 'miasto0',
					'price'        => 'cena0',
					'currency'     => 'currency0',
					'ticket_url'   => 'bilet0',
					'ticket_url_2' => 'bilet1',
				),
				'taxmap'       => array( 'event_city' => 'bcal_city' ),
				'strip_suffix' => 1,
				'bases'        => array(
					'archive' => 'wydarzenia',
					'single'  => 'wydarzenia',
					'tax'     => array( 'event_city' => 'wydarzenia-miasto' ),
				),
				'settings'     => 'fc_settings',
				'notice_key'   => 'events_disclaimer',
				'notice_text'  => 'W tekście znajdują się linki afiliacyjne. Jeżeli zdecydujesz się kliknąć w nie i dokonać zakupu - otrzymamy prowizję.',
				'image_key'    => 'events_og_image',
				'shortcodes'   => array( 'fc_events' ),
			),
		);

		/**
		 * Ready mappings for the custom fields import.
		 *
		 * @param array $presets Presets.
		 */
		return (array) apply_filters( 'bcal_field_presets', $presets );
	}

	/**
	 * One preset with defaults.
	 *
	 * @param string $key Preset key.
	 * @return array|null
	 */
	public static function preset( $key ) {
		$presets = self::presets();
		if ( '' === (string) $key || empty( $presets[ $key ] ) || empty( $presets[ $key ]['post_type'] ) ) {
			return null;
		}
		return array_merge(
			array(
				'label'        => $key,
				'detect'       => '',
				'map'          => array(),
				'taxmap'       => array(),
				'strip_suffix' => 0,
				'bases'        => array(),
				'settings'     => '',
				'notice_key'   => '',
				'notice_text'  => '',
				'image_key'    => '',
				'shortcodes'   => array(),
			),
			$presets[ $key ]
		);
	}

	/**
	 * Presets whose data exists on this site.
	 *
	 * @return array key => number of posts
	 */
	public static function detect_presets() {
		global $wpdb;
		$found = array();
		foreach ( array_keys( self::presets() ) as $key ) {
			$preset = self::preset( $key );
			if ( ! $preset || '' === $preset['detect'] ) {
				continue;
			}
			$count = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->posts} p WHERE p.post_type = %s AND p.post_status IN ( 'publish', 'future', 'draft', 'pending', 'private' ) AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = %s )",
					$preset['post_type'],
					$preset['detect']
				)
			);
			if ( $count ) {
				$found[ $key ] = $count;
			}
		}
		return $found;
	}

	/* ----------------------------------------------------------------------
	   What is on the site
	   ---------------------------------------------------------------------- */

	/**
	 * Post types that are never offered as a source.
	 *
	 * @return array
	 */
	private static function skipped_types() {
		return array( 'page', 'attachment', 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache', 'user_request', 'tribe_events', 'tribe_venue', 'tribe_organizer', 'product_variation', 'shop_order', 'shop_order_refund', 'shop_coupon', 'wpcf7_contact_form', BCAL_PT );
	}

	/**
	 * Post types with posts that could be events.
	 *
	 * @return array type => { label, count, registered }
	 */
	public static function post_types() {
		global $wpdb;
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$rows  = $wpdb->get_results( "SELECT post_type, COUNT(*) AS n FROM {$wpdb->posts} WHERE post_status IN ( 'publish', 'future', 'draft', 'pending', 'private' ) GROUP BY post_type ORDER BY n DESC" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$cache = array();
		foreach ( (array) $rows as $row ) {
			$type = (string) $row->post_type;
			if ( in_array( $type, self::skipped_types(), true ) || preg_match( '/^(acf-|tribe_|wp_|elementor_|e-|jet-|bcal)/', $type ) ) {
				continue;
			}
			$object = get_post_type_object( $type );
			if ( $object && ! $object->public && ! $object->show_ui ) {
				continue;
			}
			$cache[ $type ] = array(
				'label'      => $object ? (string) $object->labels->name : $type,
				'count'      => (int) $row->n,
				'registered' => (bool) $object,
			);
		}
		return $cache;
	}

	/**
	 * Number of posts already converted from a post type.
	 *
	 * @param string $post_type Post type.
	 * @return int
	 */
	public static function converted_count( $post_type ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_bcalimp_cf' AND meta_value = %s", $post_type ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Meta keys that never hold event data.
	 *
	 * @param string $key Meta key.
	 * @return bool
	 */
	private static function internal_key( $key ) {
		$exact = array( '_edit_lock', '_edit_last', '_thumbnail_id', '_wp_old_slug', '_wp_old_date', '_wp_page_template', '_encloseme', '_pingme', '_wp_desired_post_slug', '_wp_trash_meta_status', '_wp_trash_meta_time', 'footnotes', 'panels_data', 'source_id' );
		if ( in_array( $key, $exact, true ) ) {
			return true;
		}
		return (bool) preg_match( '/^(_oembed_|_?yoast|_elementor|_bcal|rank_math|_aioseo|_seopress|_wpml|_icl_|_pll_|_jetpack|_last_editor|_astra|ast-|site-|theme-|_uag|_uabb|_et_|_fl_builder|_wpb_|_genesis|_menu_item|_wp_attach|_wxr_|_dp_original|ekit_|_eael|_kad|_generate|_ocean|_cmplz|_wds_|_wpas|_wp_trash)/i', $key );
	}

	/**
	 * Unserializes a stored value without allowing objects.
	 *
	 * @param mixed $value Raw value.
	 * @return mixed
	 */
	public static function value( $value ) {
		if ( is_string( $value ) && is_serialized( $value ) ) {
			$data = @unserialize( trim( $value ), array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Objects are not allowed.
			return false === $data ? '' : $data;
		}
		return is_string( $value ) ? trim( $value ) : $value;
	}

	/**
	 * First text of a value (a list or a choice field gives its first item).
	 *
	 * @param mixed $value Value.
	 * @param int   $max   Maximum length.
	 * @return string
	 */
	public static function text( $value, $max = 190 ) {
		if ( is_array( $value ) ) {
			if ( isset( $value['label'] ) && is_scalar( $value['label'] ) ) {
				$value = $value['label'];
			} elseif ( isset( $value['address'] ) && is_scalar( $value['address'] ) ) {
				$value = $value['address'];
			} else {
				$first = '';
				foreach ( $value as $item ) {
					if ( is_scalar( $item ) && '' !== trim( (string) $item ) ) {
						$first = (string) $item;
						break;
					}
				}
				$value = $first;
			}
		}
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		return BCal_Import_Writer::clean_name( (string) $value, $max );
	}

	/**
	 * Short text of a sample value for the mapping screen.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function display( $value ) {
		if ( is_array( $value ) ) {
			if ( isset( $value['address'] ) && is_scalar( $value['address'] ) ) {
				$text = (string) $value['address'];
				if ( isset( $value['lat'], $value['lng'] ) && is_scalar( $value['lat'] ) && is_scalar( $value['lng'] ) ) {
					$text .= ' (' . $value['lat'] . ', ' . $value['lng'] . ')';
				}
			} else {
				$parts = array();
				foreach ( $value as $item ) {
					if ( is_scalar( $item ) && '' !== trim( (string) $item ) ) {
						$parts[] = (string) $item;
					}
					if ( count( $parts ) >= 4 ) {
						break;
					}
				}
				$text = implode( ', ', $parts );
			}
		} else {
			$text = is_scalar( $value ) ? (string) $value : '';
		}
		$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) );
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $text ) > 80 ) {
			$text = mb_substr( $text, 0, 79 ) . '…';
		}
		return $text;
	}

	/**
	 * Custom fields used by posts of a type, with field labels and samples.
	 *
	 * @param string $post_type Post type.
	 * @return array key => { label, type, count, samples, dates, times }
	 */
	public static function fields( $post_type ) {
		global $wpdb;
		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ( 'publish', 'future', 'draft', 'pending', 'private' ) ORDER BY ID DESC LIMIT 300", $post_type ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $ids ) {
			return array();
		}

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT meta_key, COUNT(*) AS n FROM {$wpdb->postmeta} WHERE post_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') GROUP BY meta_key ORDER BY n DESC LIMIT 400',
				$ids
			)
		);
		$keys = array();
		foreach ( (array) $rows as $row ) {
			$keys[ (string) $row->meta_key ] = (int) $row->n;
		}

		$out = array();
		foreach ( $keys as $key => $count ) {
			$key = (string) $key;
			if ( '' === $key || self::internal_key( $key ) ) {
				continue;
			}
			// "_name" next to "name" is the ACF reference to the field definition.
			if ( '_' === $key[0] && isset( $keys[ substr( $key, 1 ) ] ) ) {
				continue;
			}
			$out[ $key ] = array(
				'label'   => '',
				'type'    => '',
				'count'   => $count,
				'samples' => array(),
				'dates'   => array(),
				'times'   => array(),
			);
		}
		if ( ! $out ) {
			return array();
		}

		foreach ( self::acf_fields( $post_type, array_keys( $out ) ) as $name => $def ) {
			if ( isset( $out[ $name ] ) ) {
				$out[ $name ]['label'] = $def['label'];
				$out[ $name ]['type']  = $def['type'];
			}
		}

		// Samples from the newest posts.
		$recent = array_slice( $ids, 0, 40 );
		$values = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN (" . implode( ',', array_fill( 0, count( $recent ), '%d' ) ) . ') ORDER BY post_id DESC',
				$recent
			)
		);
		$format = (string) get_option( 'date_format' );
		foreach ( (array) $values as $row ) {
			$key = (string) $row->meta_key;
			if ( ! isset( $out[ $key ] ) || count( $out[ $key ]['samples'] ) >= 3 ) {
				continue;
			}
			$value   = self::value( $row->meta_value );
			$display = self::display( $value );
			if ( '' === $display || in_array( $display, $out[ $key ]['samples'], true ) ) {
				continue;
			}
			$out[ $key ]['samples'][] = $display;
			$date                     = self::parse_date( $value );
			$out[ $key ]['dates'][]   = $date ? ( $date[1] ? bcal_date( $format . ' H:i', $date[0] ) : bcal_date( $format, $date[0] ) ) : '';
			$time                     = self::parse_time( $value );
			$out[ $key ]['times'][]   = $time ? substr( $time, 0, 5 ) : '';
			$out[ $key ]['raw'][]     = $value;
		}

		// Fields with values first, plain keys before hidden ones.
		uksort(
			$out,
			function ( $a, $b ) use ( $out ) {
				$ra = ( $out[ $a ]['samples'] ? 0 : 2 ) + ( '_' === $a[0] ? 1 : 0 );
				$rb = ( $out[ $b ]['samples'] ? 0 : 2 ) + ( '_' === $b[0] ? 1 : 0 );
				return $ra === $rb ? strnatcasecmp( $a, $b ) : $ra <=> $rb;
			}
		);
		return $out;
	}

	/**
	 * Labels and types of ACF fields: from ACF when it is active, otherwise
	 * from field definitions saved in the database.
	 *
	 * @param string $post_type Post type.
	 * @param array  $names     Field names.
	 * @return array name => { label, type }
	 */
	private static function acf_fields( $post_type, $names ) {
		global $wpdb;
		$out = array();
		if ( function_exists( 'acf_get_field_groups' ) && function_exists( 'acf_get_fields' ) ) {
			foreach ( (array) acf_get_field_groups( array( 'post_type' => $post_type ) ) as $group ) {
				foreach ( (array) acf_get_fields( $group ) as $field ) {
					if ( is_array( $field ) && ! empty( $field['name'] ) ) {
						$out[ (string) $field['name'] ] = array(
							'label' => isset( $field['label'] ) ? (string) $field['label'] : '',
							'type'  => isset( $field['type'] ) ? (string) $field['type'] : '',
						);
					}
				}
			}
		}

		$missing = array_values( array_diff( $names, array_keys( $out ) ) );
		if ( $missing ) {
			$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT post_excerpt, post_title, post_content FROM {$wpdb->posts} WHERE post_type = 'acf-field' AND post_excerpt IN (" . implode( ',', array_fill( 0, count( $missing ), '%s' ) ) . ')',
					$missing
				)
			);
			foreach ( (array) $rows as $row ) {
				$type = preg_match( '/s:4:"type";s:\d+:"([a-z0-9_]+)"/', (string) $row->post_content, $m ) ? $m[1] : '';
				if ( ! isset( $out[ (string) $row->post_excerpt ] ) ) {
					$out[ (string) $row->post_excerpt ] = array(
						'label' => (string) $row->post_title,
						'type'  => $type,
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Taxonomies used by posts of a type.
	 *
	 * @param string $post_type Post type.
	 * @return array taxonomy => { label, terms, posts, base }
	 */
	public static function taxonomies( $post_type ) {
		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT tt.taxonomy, COUNT(DISTINCT tt.term_id) AS terms, COUNT(DISTINCT tr.object_id) AS posts FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id WHERE p.post_type = %s AND p.post_status IN ( 'publish', 'future', 'draft', 'pending', 'private' ) GROUP BY tt.taxonomy ORDER BY posts DESC",
				$post_type
			)
		);
		$skip = array( 'post_format', 'language', 'post_translations', 'term_language', 'term_translations', 'translation_priority', 'bcal_category', 'bcal_city', 'bcal_venue', 'bcal_organizer' );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$taxonomy = (string) $row->taxonomy;
			if ( in_array( $taxonomy, $skip, true ) ) {
				continue;
			}
			$object           = get_taxonomy( $taxonomy );
			$out[ $taxonomy ] = array(
				'label' => $object ? (string) $object->labels->name : $taxonomy,
				'terms' => (int) $row->terms,
				'posts' => (int) $row->posts,
				'base'  => ( $object && is_array( $object->rewrite ) && ! empty( $object->rewrite['slug'] ) ) ? (string) $object->rewrite['slug'] : '',
			);
		}
		return $out;
	}

	/**
	 * Terms of a taxonomy for the "only posts in" filter.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return array term_taxonomy_id => name
	 */
	public static function filter_terms( $taxonomy ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT tt.term_taxonomy_id, t.name FROM {$wpdb->term_taxonomy} tt INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tt.taxonomy = %s ORDER BY t.name ASC LIMIT 300", $taxonomy ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row->term_taxonomy_id ] = (string) $row->name;
		}
		return $out;
	}

	/**
	 * Taxonomy of a term (by term_taxonomy_id).
	 *
	 * @param int $term_taxonomy_id Term taxonomy ID.
	 * @return string
	 */
	public static function term_taxonomy( $term_taxonomy_id ) {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT taxonomy FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id = %d", (int) $term_taxonomy_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Numbers for the summary of a preset.
	 *
	 * @param string $post_type Post type.
	 * @param array  $map       Field mapping.
	 * @param array  $taxmap    Taxonomy mapping.
	 * @return array
	 */
	public static function stats( $post_type, $map, $taxmap ) {
		global $wpdb;
		$start  = isset( $map['start'] ) ? (string) $map['start'] : '';
		$filled = function ( $key ) use ( $wpdb, $post_type, $start ) {
			if ( '' === (string) $key || '' === $start ) {
				return 0;
			}
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT m.post_id) FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type = %s AND p.post_status IN ( 'publish', 'future', 'draft', 'pending', 'private' ) AND m.meta_key = %s AND m.meta_value <> '' AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} sm WHERE sm.post_id = p.ID AND sm.meta_key = %s AND sm.meta_value <> '' )", $post_type, $key, $start ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		};
		$venues = 0;
		if ( ! empty( $map['venue'] ) ) {
			$venues = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT m.meta_value) FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type = %s AND p.post_status IN ( 'publish', 'future', 'draft', 'pending', 'private' ) AND m.meta_key = %s AND m.meta_value <> ''", $post_type, $map['venue'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		$cities = 0;
		foreach ( (array) $taxmap as $taxonomy => $target ) {
			if ( 'bcal_city' === $target ) {
				$cities += (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", $taxonomy ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
		return array(
			'events'    => self::count_posts(
				array(
					'post_type' => $post_type,
					'map'       => $map,
				)
			),
			'tickets'   => $filled( isset( $map['ticket_url'] ) ? $map['ticket_url'] : '' ),
			'images'    => $filled( '_thumbnail_id' ),
			'venues'    => $venues,
			'cities'    => $cities,
			'converted' => self::converted_count( $post_type ),
		);
	}

	/**
	 * URL bases of a source post type.
	 *
	 * @param string $post_type Post type.
	 * @param array  $preset    Preset or null.
	 * @return array { archive, single, tax }
	 */
	public static function source_bases( $post_type, $preset = null ) {
		$bases = array(
			'archive' => '',
			'single'  => '',
			'tax'     => array(),
		);
		$object = get_post_type_object( $post_type );
		if ( $object && 'post' !== $post_type && ! empty( $object->rewrite ) && is_array( $object->rewrite ) ) {
			$single           = ! empty( $object->rewrite['slug'] ) ? (string) $object->rewrite['slug'] : $post_type;
			$bases['single']  = $single;
			$bases['archive'] = $object->has_archive ? ( true === $object->has_archive ? $single : (string) $object->has_archive ) : '';
		}
		if ( $preset && ! empty( $preset['bases'] ) && $preset['post_type'] === $post_type ) {
			$bases = array_merge( $bases, array_filter( (array) $preset['bases'] ) );
		}
		return $bases;
	}

	/* ----------------------------------------------------------------------
	   Mapping suggestions
	   ---------------------------------------------------------------------- */

	/**
	 * Name hints for each calendar field: words that usually name such a
	 * field (English, Polish, German, Spanish, French) and the kind of value.
	 *
	 * @return array target => { pattern words, kind }
	 */
	private static function hints() {
		return array(
			'start'        => array( 'start date|date start|event date|data wydarzenia|data rozpoczecia|start|begin|rozpoczecie|date|data|termin|datum|fecha|when|kiedy', 'date' ),
			'start_time'   => array( 'start time|time start|godzina rozpoczecia|godzina|godz|hour|uhrzeit|hora|time|czas', 'time' ),
			'end'          => array( 'end date|date end|data zakonczenia|data do|end|ends|koniec|zakonczenie|finish|until|ende', 'date' ),
			'end_time'     => array( 'end time|time end|godzina zakonczenia|godzina do|koniec', 'time' ),
			'all_day'      => array( 'all day|allday|caly dzien|full day|ganztagig', 'bool' ),
			'venue'        => array( 'venue name|venue|miejsce|location|lokalizacja|place|obiekt|lokal|sala|hall|ort|lugar|lieu', 'text' ),
			'address'      => array( 'street address|address|adres|street|ulica|strasse|direccion|adresse', 'text' ),
			'postal'       => array( 'postal code|post code|postcode|postal|zip|kod pocztowy|kod|plz', 'postal' ),
			'city'         => array( 'city|miasto|town|miejscowosc|stadt|ciudad|ville|locality', 'text' ),
			'map'          => array( 'google map|map|mapa|geo|karte', 'map' ),
			'lat'          => array( 'latitude|lat|szerokosc', 'number' ),
			'lng'          => array( 'longitude|lng|lon|long|dlugosc', 'number' ),
			'price'        => array( 'ticket price|price|cena|cost|koszt|fee|oplata|preis|precio|prix', 'price' ),
			'currency'     => array( 'currency|waluta|wahrung|moneda|devise', 'currency' ),
			'ticket_url'   => array( 'ticket url|ticket link|tickets|ticket|bilety|bilet|booking|rezerwacja|buy|kup|tix', 'url' ),
			'organizer'    => array( 'organizer|organiser|organizator|host|promoter|veranstalter', 'text' ),
			'online_url'   => array( 'online url|livestream|stream|streaming|zoom|meeting|webinar|transmisja|online', 'url' ),
			'status'       => array( 'event status|status', 'text' ),
			'featured'     => array( 'featured|wyrozniony|wyroznione|promowany|highlight', 'bool' ),
			'image'        => array( 'image|img|photo|zdjecie|obraz|picture|poster|plakat|grafika|cover', 'image' ),
		);
	}

	/**
	 * Whether sample values fit a kind of field.
	 *
	 * @param array  $field Field info from fields().
	 * @param string $kind  Kind.
	 * @return bool|null Null when there are no samples.
	 */
	private static function fits( $field, $kind ) {
		$raw = isset( $field['raw'] ) ? (array) $field['raw'] : array();
		if ( ! $raw ) {
			return null;
		}
		foreach ( $raw as $value ) {
			$text = is_scalar( $value ) ? trim( (string) $value ) : '';
			switch ( $kind ) {
				case 'date':
					$ok = null !== self::parse_date( $value );
					break;
				case 'time':
					$ok = (bool) preg_match( '/^\d{1,2}[:.]\d{2}/', $text ) && null !== self::parse_time( $value );
					break;
				case 'bool':
					$ok = in_array( strtolower( $text ), array( '0', '1', 'yes', 'no', 'true', 'false', 'on', 'off', 'tak', 'nie' ), true );
					break;
				case 'number':
					$ok = is_numeric( $text );
					break;
				case 'url':
					$ok = (bool) preg_match( '#^(https?:)?//#i', $text );
					break;
				case 'map':
					$ok = is_array( $value ) && isset( $value['lat'], $value['lng'] );
					break;
				case 'image':
					$ok = ( ctype_digit( $text ) && (int) $text > 0 ) || (bool) preg_match( '#^https?://.+\.(jpe?g|png|gif|webp|avif)(\?.*)?$#i', $text ) || ( is_array( $value ) && ( isset( $value['ID'] ) || isset( $value['id'] ) ) );
					break;
				case 'price':
					$ok = '' !== $text && (bool) preg_match( '/\d|free|gratis|darmo|bezp/iu', $text ) && ! preg_match( '#^https?://#i', $text );
					break;
				case 'postal':
					$ok = (bool) preg_match( '/^[a-z0-9][a-z0-9 -]{2,9}$/i', $text );
					break;
				case 'currency':
					$ok = (bool) preg_match( '/^([a-z]{3}|zł|€|\$|£)$/iu', $text );
					break;
				default:
					$ok = '' !== self::text( $value ) && (bool) preg_match( '/\p{L}/u', self::text( $value ) ) && ! preg_match( '#^https?://#i', $text );
			}
			if ( $ok ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Suggested mapping for the fields and taxonomies of a post type.
	 *
	 * @param array $fields     Fields from fields().
	 * @param array $taxonomies Taxonomies from taxonomies().
	 * @return array { map, taxmap }
	 */
	public static function suggest( $fields, $taxonomies ) {
		$acf_kinds = array(
			'date_picker'      => 'date',
			'date_time_picker' => 'date',
			'time_picker'      => 'time',
			'true_false'       => 'bool',
			'url'              => 'url',
			'image'            => 'image',
			'google_map'       => 'map',
			'number'           => 'number',
		);

		$scores = array();
		foreach ( self::hints() as $target => $hint ) {
			list( $words, $kind ) = $hint;
			$pattern              = '/(?:^| )(' . $words . ')\d*(?: |$)/';
			foreach ( $fields as $key => $field ) {
				$haystack = bcal_normalize_name( str_replace( '_', ' ', $key ) . ' ' . $field['label'] );
				if ( ! preg_match( $pattern, $haystack, $m ) ) {
					continue;
				}
				$fits = self::fits( $field, $kind );
				if ( false === $fits ) {
					continue;
				}
				$score = 50 + strlen( $m[1] ) * 2 + ( null === $fits ? -20 : 0 );
				if ( isset( $acf_kinds[ $field['type'] ] ) ) {
					$score += $acf_kinds[ $field['type'] ] === $kind ? 25 : -30;
				}
				$scores[] = array( $score, $target, $key );
			}
		}
		usort(
			$scores,
			function ( $a, $b ) {
				return $b[0] <=> $a[0];
			}
		);

		$map  = array();
		$used = array();
		foreach ( $scores as $item ) {
			list( , $target, $key ) = $item;
			if ( isset( $map[ $target ] ) || isset( $used[ $key ] ) ) {
				continue;
			}
			$map[ $target ] = $key;
			$used[ $key ]   = true;
		}

		// A second ticket field: another ticket-like link.
		if ( isset( $map['ticket_url'] ) ) {
			foreach ( $scores as $item ) {
				list( , $target, $key ) = $item;
				if ( 'ticket_url' === $target && ! isset( $used[ $key ] ) ) {
					$map['ticket_url_2'] = $key;
					$used[ $key ]        = true;
					break;
				}
			}
		}

		$taxmap = array();
		$rules  = array(
			'bcal_city'      => '/(city|cities|miast|town|location|ort|stadt|ciudad|ville|region)/',
			'bcal_venue'     => '/(venue|miejsc|place|lokal|obiekt|sala)/',
			'bcal_organizer' => '/(organi[sz]|organizator|promoter|host)/',
			'bcal_category'  => '/(categ|kategor|type|typ|genre|gatun|rodzaj)/',
		);
		foreach ( $taxonomies as $taxonomy => $info ) {
			$haystack = bcal_normalize_name( str_replace( '_', ' ', $taxonomy ) . ' ' . $info['label'] );
			$choice   = '';
			foreach ( $rules as $target => $rule ) {
				if ( preg_match( $rule, $haystack ) ) {
					$choice = $target;
					break;
				}
			}
			if ( '' === $choice && 'category' === $taxonomy ) {
				$choice = 'bcal_category';
			}
			$taxmap[ $taxonomy ] = $choice;
		}

		return array(
			'map'    => $map,
			'taxmap' => $taxmap,
		);
	}

	/* ----------------------------------------------------------------------
	   Parsing values
	   ---------------------------------------------------------------------- */

	/**
	 * Parses a date or a date and time in the site time zone.
	 *
	 * Recognises the formats ACF stores (Ymd, Y-m-d H:i:s), ISO dates,
	 * Unix timestamps and dates written by hand such as "05.10.2026 19:00".
	 *
	 * @param mixed $value Value.
	 * @return array|null { "Y-m-d H:i:s", has time }
	 */
	public static function parse_date( $value ) {
		if ( is_array( $value ) ) {
			$value = self::text( $value, 60 );
		}
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( '' === $value || strlen( $value ) > 60 ) {
			return null;
		}

		$date     = '';
		$has_time = false;
		if ( preg_match( '/^(\d{4})(\d{2})(\d{2})$/', $value, $m ) ) {
			// ACF date picker.
			$date = checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? "{$m[1]}-{$m[2]}-{$m[3]} 00:00:00" : '';
		} elseif ( preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $value, $m ) ) {
			$date = checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? sprintf( '%04d-%02d-%02d 00:00:00', $m[1], $m[2], $m[3] ) : '';
		} elseif ( preg_match( '/^(\d{1,2})[.\/](\d{1,2})[.\/](\d{4})(?:[ ,T]+(\d{1,2})[:.](\d{2})(?::(\d{2}))?)?$/', $value, $m ) ) {
			// Day first, unless the first number cannot be a day of a month that the second could be.
			$day   = (int) $m[1];
			$month = (int) $m[2];
			if ( $month > 12 && $day <= 12 ) {
				list( $day, $month ) = array( $month, $day );
			}
			if ( checkdate( $month, $day, (int) $m[3] ) ) {
				$has_time = isset( $m[4] ) && '' !== $m[4];
				$date     = sprintf( '%04d-%02d-%02d %02d:%02d:%02d', $m[3], $month, $day, $has_time ? (int) $m[4] : 0, $has_time ? (int) $m[5] : 0, ! empty( $m[6] ) ? (int) $m[6] : 0 );
			}
		} elseif ( ctype_digit( $value ) && strlen( $value ) >= 9 && strlen( $value ) <= 11 ) {
			$date     = bcal_parse_datetime( $value );
			$has_time = true;
		} elseif ( preg_match( '/^\d{4}-\d{1,2}-\d{1,2}[ T]\d{1,2}:\d{2}/', $value ) || preg_match( '/(?<!\d)(19|20|21)\d{2}(?!\d)/', $value ) ) {
			$has_time = (bool) preg_match( '/\d{1,2}:\d{2}/', $value );
			$date     = bcal_parse_datetime( $value );
		}

		if ( '' === $date || ! preg_match( '/^(\d{4})-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $date, $y ) || (int) $y[1] < 1970 || (int) $y[1] > 2200 ) {
			return null;
		}
		// Midnight usually means "no time given".
		if ( $has_time && '00:00:00' === substr( $date, 11 ) ) {
			$has_time = false;
		}
		return array( $date, $has_time );
	}

	/**
	 * Parses a time such as "19:30", "7.30 pm" or the time of a date.
	 *
	 * @param mixed $value Value.
	 * @return string "H:i:s" or empty string.
	 */
	public static function parse_time( $value ) {
		$value = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
		if ( '' === $value ) {
			return '';
		}
		if ( preg_match( '/^(\d{1,2})[:.](\d{2})(?::(\d{2}))?\s*([ap])?\.?m?\.?$/', $value, $m ) ) {
			$hour = (int) $m[1];
			if ( ! empty( $m[4] ) ) {
				$hour = ( 12 === $hour ? 0 : $hour ) + ( 'p' === $m[4] ? 12 : 0 );
			}
			if ( $hour > 23 || (int) $m[2] > 59 ) {
				return '';
			}
			return sprintf( '%02d:%02d:%02d', $hour, (int) $m[2], isset( $m[3] ) && '' !== $m[3] ? (int) $m[3] : 0 );
		}
		$date = self::parse_date( $value );
		return ( $date && $date[1] ) ? substr( $date[0], 11 ) : '';
	}

	/**
	 * Whether a value means "yes".
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function is_true( $value ) {
		if ( is_array( $value ) ) {
			return (bool) array_filter( $value );
		}
		return in_array( strtolower( trim( (string) $value ) ), array( '1', 'yes', 'true', 'on', 'tak', 'y', 'ja', 'si', 'oui' ), true );
	}

	/**
	 * A web address from a value.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function url( $value ) {
		if ( is_array( $value ) ) {
			$value = isset( $value['url'] ) ? $value['url'] : self::text( $value, 2000 );
		}
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( 0 === strpos( $value, '//' ) ) {
			$value = 'https:' . $value;
		} elseif ( preg_match( '/^www\./i', $value ) ) {
			$value = 'https://' . $value;
		}
		if ( ! preg_match( '#^https?://[^\s/$.?\#].[^\s]*$#i', $value ) ) {
			return '';
		}
		return esc_url_raw( $value, array( 'http', 'https' ) );
	}

	/**
	 * Event status from a value.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function status( $value ) {
		$value = bcal_normalize_name( $value );
		if ( '' === $value ) {
			return '';
		}
		$rules = array(
			'cancelled'    => '/(cancel|odwol|abgesagt|cancelad|annul)/',
			'postponed'    => '/(postpon|przelo|przenies|verschoben|aplazad|report|resched)/',
			'soldout'      => '/(sold ?out|wyprzed|ausverkauft|agotad|complet)/',
			'moved_online' => '/(moved online|online)/',
		);
		foreach ( $rules as $status => $rule ) {
			if ( preg_match( $rule, $value ) ) {
				return $status;
			}
		}
		return '';
	}

	/**
	 * Image attachment from a value: an attachment ID, an image array or the
	 * address of a file in the media library.
	 *
	 * @param mixed $value Value.
	 * @return int
	 */
	public static function image_id( $value ) {
		if ( is_array( $value ) ) {
			$value = isset( $value['ID'] ) ? $value['ID'] : ( isset( $value['id'] ) ? $value['id'] : ( isset( $value['url'] ) ? $value['url'] : '' ) );
		}
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		$id    = 0;
		if ( ctype_digit( $value ) ) {
			$id = (int) $value;
		} elseif ( preg_match( '#^https?://#i', $value ) ) {
			$id = (int) attachment_url_to_postid( $value );
		}
		return ( $id && wp_attachment_is_image( $id ) ) ? $id : 0;
	}

	/* ----------------------------------------------------------------------
	   Import
	   ---------------------------------------------------------------------- */

	/**
	 * Query values for the posts of a session: post type, the optional
	 * term filter (0 = all posts) and the start date field ('' = any post).
	 *
	 * @param array $o Options.
	 * @return array
	 */
	private static function where_args( $o ) {
		return array(
			(string) $o['post_type'],
			! empty( $o['only_term'] ) ? (int) $o['only_term'] : 0,
			! empty( $o['map']['start'] ) ? (string) $o['map']['start'] : '',
		);
	}

	/**
	 * Number of posts a session converts.
	 *
	 * @param array $o Options.
	 * @return int
	 */
	public static function count_posts( $o ) {
		global $wpdb;
		list( $type, $only, $start ) = self::where_args( $o );
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} p WHERE p.post_type = %s AND p.post_status IN ( 'publish', 'future', 'draft', 'pending', 'private' ) AND ( 0 = %d OR EXISTS ( SELECT 1 FROM {$wpdb->term_relationships} tr WHERE tr.object_id = p.ID AND tr.term_taxonomy_id = %d ) ) AND ( '' = %s OR EXISTS ( SELECT 1 FROM {$wpdb->postmeta} sm WHERE sm.post_id = p.ID AND sm.meta_key = %s AND sm.meta_value <> '' ) )",
				$type,
				$only,
				$only,
				$start,
				$start
			)
		);
	}

	/**
	 * Posts without the start field (they stay as they are).
	 *
	 * @param array $o Options.
	 * @return int
	 */
	public static function count_without_date( $o ) {
		$all = $o;
		unset( $all['map']['start'] );
		return max( 0, self::count_posts( $all ) - self::count_posts( $o ) );
	}

	/**
	 * Number of source terms to copy.
	 *
	 * @param array $o Options.
	 * @return int
	 */
	private static function count_terms( $o ) {
		global $wpdb;
		$total = 0;
		foreach ( array_keys( (array) $o['taxmap'] ) as $taxonomy ) {
			$total += (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", $taxonomy ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return $total;
	}

	/**
	 * One batch of work.
	 *
	 * @param array $session  Session (by reference).
	 * @param float $deadline Deadline.
	 * @return bool True when more remain.
	 */
	public static function step( &$session, $deadline ) {
		global $wpdb;
		$o = $session['options'];

		if ( '' === $session['phase'] ) {
			$session['total']  = self::count_posts( $o ) + self::count_terms( $o );
			$session['phase']  = 'terms';
			$session['cursor'] = array(
				'tax' => 0,
				'id'  => 0,
			);
			$skipped           = self::count_without_date( $o );
			if ( $skipped ) {
				BCal_Import::warn( $session, 'no_date_kept', (string) $skipped );
			}
		}

		while ( microtime( true ) < $deadline && ! BCal_Import::memory_tight() ) {
			switch ( $session['phase'] ) {
				case 'terms':
					$taxonomies = array_keys( (array) $o['taxmap'] );
					$index      = (int) $session['cursor']['tax'];
					if ( ! isset( $taxonomies[ $index ] ) ) {
						$session['phase']        = 'events';
						$session['cursor']['id'] = 0;
						break;
					}
					$taxonomy = $taxonomies[ $index ];
					$rows     = $wpdb->get_results( $wpdb->prepare( "SELECT t.term_id, t.name, t.slug, tt.parent, tt.description FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s AND t.term_id > %d ORDER BY t.term_id ASC LIMIT 50", $taxonomy, (int) $session['cursor']['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					if ( ! $rows ) {
						$session['cursor']['tax'] = $index + 1;
						$session['cursor']['id']  = 0;
						break;
					}
					foreach ( $rows as $row ) {
						self::map_term( $taxonomy, (string) $o['taxmap'][ $taxonomy ], $row, $session );
						$session['cursor']['id'] = (int) $row->term_id;
						++$session['done'];
					}
					break;

				case 'events':
					list( $type, $only, $start ) = self::where_args( $o );
					$posts                       = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
						$wpdb->prepare(
							"SELECT p.ID, p.post_title FROM {$wpdb->posts} p WHERE p.post_type = %s AND p.post_status IN ( 'publish', 'future', 'draft', 'pending', 'private' ) AND ( 0 = %d OR EXISTS ( SELECT 1 FROM {$wpdb->term_relationships} tr WHERE tr.object_id = p.ID AND tr.term_taxonomy_id = %d ) ) AND ( '' = %s OR EXISTS ( SELECT 1 FROM {$wpdb->postmeta} sm WHERE sm.post_id = p.ID AND sm.meta_key = %s AND sm.meta_value <> '' ) ) AND p.ID > %d ORDER BY p.ID ASC LIMIT 25",
							$type,
							$only,
							$only,
							$start,
							$start,
							isset( $session['cursor']['id'] ) ? (int) $session['cursor']['id'] : 0
						)
					);
					if ( ! $posts ) {
						$session['phase'] = 'settings';
						break;
					}
					$ids = array_map(
						function ( $post ) {
							return (int) $post->ID;
						},
						$posts
					);
					update_meta_cache( 'post', $ids );
					$terms = self::object_terms( $ids, array_keys( (array) $o['taxmap'] ) );
					foreach ( $posts as $post ) {
						self::convert_post( $post, isset( $terms[ (int) $post->ID ] ) ? $terms[ (int) $post->ID ] : array(), $session );
						$session['cursor']['id'] = (int) $post->ID;
						++$session['done'];
						if ( microtime( true ) >= $deadline ) {
							break;
						}
					}
					break;

				case 'settings':
					self::settings( $session );
					$session['phase'] = 'finish';
					break;

				case 'finish':
					if ( ! BCal_Import::sync_logged( $session, $deadline ) ) {
						return false;
					}
					break;

				default:
					return false;
			}
		}
		return true;
	}

	/**
	 * Source terms of a batch of posts.
	 *
	 * @param array $ids        Post IDs.
	 * @param array $taxonomies Mapped taxonomies.
	 * @return array post ID => { taxonomy => term IDs }
	 */
	private static function object_terms( $ids, $taxonomies ) {
		global $wpdb;
		if ( ! $ids || ! $taxonomies ) {
			return array();
		}
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT tr.object_id, tt.taxonomy, tt.term_id FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tr.object_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') AND tt.taxonomy IN (' . implode( ',', array_fill( 0, count( $taxonomies ), '%s' ) ) . ')',
				array_merge( $ids, $taxonomies )
			)
		);
		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row->object_id ][ (string) $row->taxonomy ][] = (int) $row->term_id;
		}
		return $out;
	}

	/**
	 * Calendar term created from a source term.
	 *
	 * @param string $taxonomy Calendar taxonomy.
	 * @param string $source   Source key such as "cf:event_city:12".
	 * @return int
	 */
	private static function mapped_term( $taxonomy, $source ) {
		static $cache = array();
		$key = $taxonomy . '|' . $source;
		if ( isset( $cache[ $key ] ) ) {
			return $cache[ $key ];
		}
		$found = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'number'     => 1,
				'fields'     => 'ids',
				'meta_key'   => 'bcal_source_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => $source, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		$id = ( ! is_wp_error( $found ) && $found ) ? (int) $found[0] : 0;
		if ( $id ) {
			$cache[ $key ] = $id;
		}
		return $id;
	}

	/**
	 * Copies one source term to a calendar taxonomy, or matches it to an
	 * existing term by name and aliases. Parents are copied first.
	 *
	 * @param string $taxonomy Source taxonomy.
	 * @param string $target   Calendar taxonomy.
	 * @param object $row      Term row (term_id, name, slug, parent, description).
	 * @param array  $session  Session (by reference).
	 * @param int    $depth    Recursion guard.
	 * @return int Term ID.
	 */
	private static function map_term( $taxonomy, $target, $row, &$session, $depth = 0 ) {
		global $wpdb;
		$source = 'cf:' . $taxonomy . ':' . (int) $row->term_id;
		$term   = self::mapped_term( $target, $source );
		if ( $term ) {
			return $term;
		}

		$parent = 0;
		if ( (int) $row->parent && is_taxonomy_hierarchical( $target ) && $depth < 10 ) {
			$parent = self::mapped_term( $target, 'cf:' . $taxonomy . ':' . (int) $row->parent );
			if ( ! $parent ) {
				$parent_row = $wpdb->get_row( $wpdb->prepare( "SELECT t.term_id, t.name, t.slug, tt.parent, tt.description FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s AND t.term_id = %d", $taxonomy, (int) $row->parent ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				if ( $parent_row ) {
					$parent = self::map_term( $taxonomy, $target, $parent_row, $session, $depth + 1 );
				}
			}
		}

		$sid     = $session['id'];
		$created = false;
		$name    = BCal_Import_Writer::clean_name( $row->name );
		$term    = bcal_resolve_term( $target, $name, false );
		if ( ! $term && '' !== $name ) {
			$result = wp_insert_term(
				$name,
				$target,
				array(
					'slug'        => (string) $row->slug,
					'description' => wp_kses_post( (string) $row->description ),
					'parent'      => $parent,
				)
			);
			if ( is_wp_error( $result ) ) {
				$term = (int) $result->get_error_data( 'term_exists' );
			} else {
				$term    = (int) $result['term_id'];
				$created = true;
				BCal_Import::log( $sid, 'term', $term, 'created', array( 'taxonomy' => $target ) );
			}
		}
		if ( ! $term ) {
			return 0;
		}

		$counters = array(
			'bcal_category'  => array( 'cats_created', 'cats_matched' ),
			'bcal_city'      => array( 'cities_created', 'cities_matched' ),
			'bcal_venue'     => array( 'venues_created', 'venues_matched' ),
			'bcal_organizer' => array( 'orgs_created', 'orgs_matched' ),
		);
		if ( isset( $counters[ $target ] ) ) {
			BCal_Import::count( $session, $counters[ $target ][ $created ? 0 : 1 ] );
		}

		// A term can come from several sources, so the key is added, not replaced.
		add_term_meta( $term, 'bcal_source_id', $source );
		if ( ! $created ) {
			BCal_Import::log(
				$sid,
				'termmeta',
				$term,
				'added',
				array(
					'key'   => 'bcal_source_id',
					'value' => $source,
				)
			);
		}
		return $term;
	}

	/**
	 * The most specific term of a list (the one that is not a parent of another).
	 *
	 * @param array  $ids      Term IDs.
	 * @param string $taxonomy Taxonomy.
	 * @return int
	 */
	private static function deepest( $ids, $taxonomy ) {
		$best  = 0;
		$depth = -1;
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			$level = count( get_ancestors( $id, $taxonomy, 'taxonomy' ) );
			if ( $level > $depth ) {
				$best  = $id;
				$depth = $level;
			}
		}
		return $best;
	}

	/**
	 * Venue and city of an event, cached for the request.
	 *
	 * @param array $struct  name, street, postal, city, lat, lng.
	 * @param array $session Session (by reference).
	 * @return array { venue, city }
	 */
	private static function place( $struct, &$session ) {
		static $cache = array();
		$key = md5( wp_json_encode( $struct ) );
		if ( isset( $cache[ $key ] ) ) {
			return $cache[ $key ];
		}
		$out = array(
			'venue' => 0,
			'city'  => 0,
		);
		if ( '' !== $struct['name'] ) {
			$out = BCal_Import_Writer::place( '', array( 'struct' => $struct ), $session );
		} elseif ( '' !== $struct['city'] ) {
			$created     = false;
			$out['city'] = BCal_Import_Writer::term( 'bcal_city', $struct['city'], $session['id'], $created );
			if ( $created ) {
				BCal_Import::count( $session, 'cities_created' );
			}
		}
		if ( count( $cache ) > 2000 ) {
			$cache = array();
		}
		$cache[ $key ] = $out;
		return $out;
	}

	/**
	 * Converts one post.
	 *
	 * @param object $post         Row with ID and post_title.
	 * @param array  $source_terms Source terms: taxonomy => term IDs.
	 * @param array  $session      Session (by reference).
	 */
	private static function convert_post( $post, $source_terms, &$session ) {
		global $wpdb;
		$o   = $session['options'];
		$map = (array) $o['map'];
		$id  = (int) $post->ID;
		$sid = $session['id'];
		$raw = get_post_meta( $id );
		$get = function ( $target ) use ( $map, $raw ) {
			if ( empty( $map[ $target ] ) || ! isset( $raw[ $map[ $target ] ][0] ) ) {
				return '';
			}
			return self::value( $raw[ $map[ $target ] ][0] );
		};

		// Dates.
		$start = self::parse_date( $get( 'start' ) );
		if ( ! $start ) {
			BCal_Import::warn( $session, 'no_date', $post->post_title );
			BCal_Import::count( $session, 'skipped' );
			return;
		}
		list( $start_dt, $has_time ) = $start;
		$start_time                  = self::parse_time( $get( 'start_time' ) );
		if ( $start_time ) {
			$start_dt = substr( $start_dt, 0, 10 ) . ' ' . $start_time;
			$has_time = true;
		}
		$all_day = ! empty( $map['all_day'] ) ? self::is_true( $get( 'all_day' ) ) : ! $has_time;
		if ( $all_day ) {
			$start_dt = substr( $start_dt, 0, 10 ) . ' 00:00:00';
		}

		$end_dt   = '';
		$end      = self::parse_date( $get( 'end' ) );
		$end_time = self::parse_time( $get( 'end_time' ) );
		if ( $end ) {
			list( $end_dt, $end_has_time ) = $end;
			if ( $end_time ) {
				$end_dt       = substr( $end_dt, 0, 10 ) . ' ' . $end_time;
				$end_has_time = true;
			}
			if ( $all_day || ! $end_has_time ) {
				$end_dt = substr( $end_dt, 0, 10 ) . ' 23:59:00';
			}
		} elseif ( $end_time && ! $all_day ) {
			$end_dt = substr( $start_dt, 0, 10 ) . ' ' . $end_time;
			if ( $end_dt <= $start_dt ) {
				// Ends after midnight.
				$next   = date_create( substr( $start_dt, 0, 10 ), wp_timezone() );
				$end_dt = $next ? $next->modify( '+1 day' )->format( 'Y-m-d' ) . ' ' . $end_time : '';
			}
		}
		if ( $end_dt && ( $end_dt <= $start_dt || ( $all_day && substr( $end_dt, 0, 10 ) === substr( $start_dt, 0, 10 ) ) ) ) {
			$end_dt = '';
		}

		if ( ! empty( $o['future_only'] ) && substr( $end_dt ? $end_dt : $start_dt, 0, 10 ) < current_time( 'Y-m-d' ) ) {
			BCal_Import::warn( $session, 'past', $post->post_title );
			BCal_Import::count( $session, 'skipped' );
			return;
		}

		// Place.
		$location = $get( 'map' );
		$location = is_array( $location ) ? $location : array();
		$struct   = array(
			'name'   => self::text( $get( 'venue' ) ),
			'street' => self::text( $get( 'address' ) ),
			'postal' => self::text( $get( 'postal' ), 20 ),
			'city'   => self::text( $get( 'city' ), 100 ),
			'lat'    => is_numeric( $get( 'lat' ) ) ? (string) $get( 'lat' ) : '',
			'lng'    => is_numeric( $get( 'lng' ) ) ? (string) $get( 'lng' ) : '',
		);
		if ( $location ) {
			$street = trim( ( isset( $location['street_name'] ) && is_scalar( $location['street_name'] ) ? $location['street_name'] : '' ) . ' ' . ( isset( $location['street_number'] ) && is_scalar( $location['street_number'] ) ? $location['street_number'] : '' ) );
			$fill   = array(
				'street' => '' !== $street ? $street : ( isset( $location['address'] ) ? $location['address'] : '' ),
				'postal' => isset( $location['post_code'] ) ? $location['post_code'] : '',
				'city'   => isset( $location['city'] ) ? $location['city'] : '',
				'lat'    => isset( $location['lat'] ) ? $location['lat'] : '',
				'lng'    => isset( $location['lng'] ) ? $location['lng'] : '',
				'name'   => isset( $location['name'] ) ? $location['name'] : '',
			);
			foreach ( $fill as $key => $value ) {
				if ( '' === $struct[ $key ] && is_scalar( $value ) && '' !== trim( (string) $value ) ) {
					$struct[ $key ] = in_array( $key, array( 'lat', 'lng' ), true ) ? ( is_numeric( $value ) ? (string) $value : '' ) : self::text( $value, 'postal' === $key ? 20 : 190 );
				}
			}
		}

		$online = false;
		if ( preg_match( '/^(online|on line|on-line|internet|livestream|live stream|stream|wirtualnie|virtual|virtuell)$/i', $struct['name'] ) ) {
			$online         = true;
			$struct['name'] = '';
		}
		$place = self::place( $struct, $session );

		// Terms from mapped taxonomies.
		$terms = array();
		foreach ( $source_terms as $taxonomy => $term_ids ) {
			$target = isset( $o['taxmap'][ $taxonomy ] ) ? (string) $o['taxmap'][ $taxonomy ] : '';
			foreach ( $term_ids as $term_id ) {
				$mapped = $target ? self::mapped_term( $target, 'cf:' . $taxonomy . ':' . (int) $term_id ) : 0;
				if ( $mapped ) {
					$terms[ $target ][] = $mapped;
				}
			}
		}
		$city  = ! empty( $terms['bcal_city'] ) ? self::deepest( $terms['bcal_city'], 'bcal_city' ) : (int) $place['city'];
		$venue = ! empty( $terms['bcal_venue'] ) ? (int) $terms['bcal_venue'][0] : (int) $place['venue'];
		unset( $terms['bcal_city'], $terms['bcal_venue'] );
		if ( $venue ) {
			$terms['bcal_venue'] = array( $venue );
			if ( $city ) {
				BCal_Import_Writer::fill_term_meta( $venue, 'bcal_city_id', $city, $sid, false );
			} else {
				$venue_city = bcal_venue_city( get_term( $venue, 'bcal_venue' ) );
				$city       = $venue_city ? (int) $venue_city->term_id : 0;
			}
		}
		if ( $city ) {
			$terms['bcal_city'] = array( $city );
		}
		$organizer = BCal_Import_Writer::organizer( self::text( $get( 'organizer' ) ), '', $session );
		if ( $organizer ) {
			$terms['bcal_organizer'][] = $organizer;
		}
		if ( empty( $terms['bcal_category'] ) && ! empty( $o['default_category'] ) && term_exists( (int) $o['default_category'], 'bcal_category' ) ) {
			$terms['bcal_category'] = array( (int) $o['default_category'] );
		}
		foreach ( $terms as $taxonomy => $ids ) {
			$terms[ $taxonomy ] = array_values( array_unique( array_map( 'intval', $ids ) ) );
		}

		// Price, tickets and the rest.
		$price_text = self::text( $get( 'price' ), 60 );
		$price      = BCal_Import_Writer::price( $price_text );
		if ( '' === $price['price'] && '' !== $price_text ) {
			$price['price'] = $price_text;
		}
		$currency = '';
		if ( '' !== $price['price'] ) {
			$currency = bcal_sanitize_currency( self::text( $get( 'currency' ), 10 ) );
			if ( 3 !== strlen( $currency ) ) {
				$symbol   = '' !== self::text( $get( 'currency' ), 10 ) ? BCal_Import_Writer::price( '1 ' . self::text( $get( 'currency' ), 10 ) ) : array( 'currency' => '' );
				$currency = '' !== $symbol['currency'] ? $symbol['currency'] : $price['currency'];
			}
		}

		$tickets = array();
		foreach ( array( 'ticket_url', 'ticket_url_2' ) as $field ) {
			$value = $get( $field );
			$url   = self::url( $value );
			if ( '' !== $url ) {
				$tickets[] = $url;
			} elseif ( '' !== self::text( $value ) ) {
				BCal_Import::warn( $session, 'bad_url', self::text( $value ) );
			}
		}
		$tickets    = array_values( array_unique( $tickets ) );
		$online_url = self::url( $get( 'online_url' ) );
		$online     = $online || '' !== $online_url;
		$image      = self::image_id( $get( 'image' ) );

		// Title without a trailing number in brackets, e.g. "Concert (123)".
		$update       = array( 'post_type' => BCAL_PT );
		$title_before = '';
		if ( ! empty( $o['strip_suffix'] ) ) {
			$clean = trim( (string) preg_replace( '/\s*\(\d+\)\s*$/u', '', (string) $post->post_title ) );
			if ( '' !== $clean && $clean !== $post->post_title ) {
				$title_before         = (string) $post->post_title;
				$update['post_title'] = $clean;
				BCal_Import::count( $session, 'titles_cleaned' );
			}
		}

		// Convert.
		$wpdb->update( $wpdb->posts, $update, array( 'ID' => $id ), array_fill( 0, count( $update ), '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		clean_post_cache( $id );

		$values  = array(
			'start'        => $start_dt,
			'end'          => $end_dt,
			'all_day'      => $all_day ? 1 : '',
			'ticket_url'   => isset( $tickets[0] ) ? $tickets[0] : '',
			'ticket_url_2' => isset( $tickets[1] ) ? $tickets[1] : '',
			'price'        => $price['price'],
			'currency'     => $currency,
			'status'       => self::status( self::text( $get( 'status' ) ) ),
			'online'       => $online ? 1 : '',
			'online_url'   => $online_url,
			'featured'     => ! empty( $map['featured'] ) && self::is_true( $get( 'featured' ) ) ? 1 : '',
			'source_id'    => 'cf:' . $o['post_type'] . ':' . $id,
		);
		// Only empty fields are written. The meta read above tells which are
		// empty, so each value is a single insert.
		$has     = function ( $key ) use ( $raw ) {
			return isset( $raw[ $key ][0] ) && '' !== (string) $raw[ $key ][0];
		};
		$written = array();
		foreach ( $values as $key => $value ) {
			if ( '' === (string) $value || $has( '_bcal_' . $key ) ) {
				continue;
			}
			add_post_meta( $id, '_bcal_' . $key, $value );
			$written[] = '_bcal_' . $key;
		}
		if ( $image && ! $has( '_thumbnail_id' ) ) {
			add_post_meta( $id, '_thumbnail_id', $image );
			$written[] = '_thumbnail_id';
		}
		if ( ! $has( '_bcalimp_cf' ) ) {
			add_post_meta( $id, '_bcalimp_cf', (string) $o['post_type'] );
			$written[] = '_bcalimp_cf';
		}

		foreach ( $terms as $taxonomy => $ids ) {
			wp_set_object_terms( $id, $ids, $taxonomy, true );
		}

		$log = array(
			'from'  => (string) $o['post_type'],
			'meta'  => $written,
			'terms' => $terms,
		);
		if ( '' !== $title_before ) {
			$log['title'] = $title_before;
		}
		BCal_Import::log( $sid, 'post', $id, 'converted', $log );
		BCal_Import::stamp( $id );
		BCal_Import::count( $session, 'converted' );
	}

	/**
	 * Settings after the conversion: URL bases, texts and images taken over
	 * from the source, and the record used for old addresses.
	 *
	 * @param array $session Session (by reference).
	 */
	private static function settings( &$session ) {
		global $wpdb;
		$o        = $session['options'];
		$preset   = self::preset( isset( $o['preset'] ) ? (string) $o['preset'] : '' );
		$settings = get_option( 'bcal_settings', array() );
		$settings = is_array( $settings ) ? $settings : array();
		$before   = array();
		$set      = function ( $key, $value ) use ( &$settings, &$before ) {
			if ( ! array_key_exists( $key, $before ) ) {
				$before[ $key ] = bcal_opt( $key );
			}
			$settings[ $key ] = $value;
		};

		if ( ! empty( $o['use_slugs'] ) ) {
			$archive = sanitize_title( (string) $o['slug_archive'] );
			$single  = sanitize_title( (string) $o['slug_single'] );
			$city    = sanitize_title( (string) $o['slug_city'] );
			if ( '' !== $archive ) {
				$set( 'slug', $archive );
			}
			$set( 'slug_single', ( '' === $single || $single === ( '' !== $archive ? $archive : bcal_opt( 'slug' ) ) ) ? '' : $single );
			if ( '' !== $city ) {
				$set( 'slug_city', $city );
			}
		}

		if ( $preset && '' !== $preset['settings'] ) {
			$theme = get_option( $preset['settings'], array() );
			$theme = is_array( $theme ) ? $theme : array();
			if ( ! empty( $o['copy_notice'] ) && '' !== $preset['notice_key'] && '' === trim( (string) bcal_opt( 'notice_default' ) ) ) {
				$text = array_key_exists( $preset['notice_key'], $theme ) ? (string) $theme[ $preset['notice_key'] ] : (string) $preset['notice_text'];
				if ( '' !== trim( $text ) ) {
					$set( 'notice_default', sanitize_textarea_field( $text ) );
				}
			}
			if ( ! empty( $o['copy_image'] ) && '' !== $preset['image_key'] && ! bcal_fallback_image_id() && ! empty( $theme[ $preset['image_key'] ] ) ) {
				$url        = (string) $theme[ $preset['image_key'] ];
				$attachment = (int) attachment_url_to_postid( $url );
				if ( $attachment && wp_attachment_is_image( $attachment ) ) {
					$set( 'fallback_image', $attachment );
				} else {
					BCal_Import::warn( $session, 'fallback_missing', $url );
				}
			}
		}

		if ( $before ) {
			update_option( 'bcal_settings', $settings );
			bcal_settings( true );
			BCal_Import::log( $session['id'], 'setting', 0, 'changed', array( 'before' => $before ) );
		}

		// Remembered for old addresses, the old post type and old shortcodes.
		$converted = get_option( self::CONVERTED, array() );
		$converted = is_array( $converted ) ? $converted : array();
		$type      = (string) $o['post_type'];
		BCal_Import::log(
			$session['id'],
			'option',
			0,
			'changed',
			array(
				'name'    => self::CONVERTED,
				'key'     => $type,
				'existed' => array_key_exists( $type, $converted ),
				'before'  => array_key_exists( $type, $converted ) ? $converted[ $type ] : null,
			)
		);
		$bases              = isset( $o['bases'] ) && is_array( $o['bases'] ) ? $o['bases'] : array();
		$remaining          = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ( 'publish', 'future', 'draft', 'pending', 'private' )", $type ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$converted[ $type ] = array(
			// The old post type gives up its addresses when nothing is left in
			// it or when the calendar took over its addresses.
			'retire'     => ( 'post' !== $type && ( 0 === $remaining || ! empty( $o['use_slugs'] ) ) ) ? 1 : 0,
			'archive'    => isset( $bases['archive'] ) ? sanitize_title( (string) $bases['archive'] ) : '',
			'single'     => isset( $bases['single'] ) ? sanitize_title( (string) $bases['single'] ) : '',
			'tax'        => array_intersect_key( isset( $bases['tax'] ) ? array_map( 'sanitize_title', (array) $bases['tax'] ) : array(), (array) $o['taxmap'] ),
			'taxmap'     => (array) $o['taxmap'],
			'shortcodes' => $preset ? array_map( 'sanitize_key', (array) $preset['shortcodes'] ) : array(),
		);
		update_option( self::CONVERTED, $converted, true );
		update_option( 'bcal_flush_rewrite', 1, false );
	}

	/* ----------------------------------------------------------------------
	   After the conversion
	   ---------------------------------------------------------------------- */

	/**
	 * Converted post types.
	 *
	 * @return array
	 */
	public static function converted() {
		$converted = get_option( self::CONVERTED, array() );
		return is_array( $converted ) ? $converted : array();
	}

	/**
	 * A converted post type no longer claims public addresses, so its old
	 * rewrite rules do not compete with the calendar (the theme or plugin
	 * that registers it may still be active).
	 *
	 * @param array  $args      Arguments.
	 * @param string $post_type Post type.
	 * @return array
	 */
	public static function retire_post_type( $args, $post_type ) {
		if ( 'post' === $post_type || BCAL_PT === $post_type ) {
			return $args;
		}
		$converted = self::converted();
		if ( ! empty( $converted[ $post_type ]['retire'] ) ) {
			$args['rewrite']             = false;
			$args['has_archive']         = false;
			$args['query_var']           = false;
			$args['publicly_queryable']  = false;
			$args['exclude_from_search'] = true;
			// Nothing is left in it, so it no longer needs a place in the
			// admin menu next to the calendar either.
			$args['show_ui']           = false;
			$args['show_in_menu']      = false;
			$args['show_in_nav_menus'] = false;
			$args['show_in_admin_bar'] = false;
		}
		return $args;
	}

	/**
	 * Same for taxonomies used only by converted post types.
	 *
	 * @param array        $args        Arguments.
	 * @param string       $taxonomy    Taxonomy.
	 * @param string|array $object_type Post types.
	 * @return array
	 */
	public static function retire_taxonomy( $args, $taxonomy, $object_type ) {
		if ( in_array( $taxonomy, array( 'category', 'post_tag', 'post_format' ), true ) || 0 === strpos( $taxonomy, 'bcal_' ) ) {
			return $args;
		}
		$converted = self::converted();
		$types     = array_filter( (array) $object_type );
		if ( ! $types || array_diff( $types, array_keys( $converted ) ) ) {
			return $args;
		}
		foreach ( $types as $type ) {
			if ( ! empty( $converted[ $type ]['retire'] ) && ! empty( $converted[ $type ]['taxmap'][ $taxonomy ] ) ) {
				$args['rewrite']            = false;
				$args['query_var']          = false;
				$args['publicly_queryable'] = false;
				$args['show_ui']            = false;
				$args['show_in_menu']       = false;
				$args['show_in_nav_menus']  = false;
				$args['show_admin_column']  = false;
				break;
			}
		}
		return $args;
	}

	/**
	 * Shortcodes of the old calendar show the new calendar, so pages that
	 * use them keep working.
	 */
	public static function legacy_shortcodes() {
		foreach ( self::converted() as $type => $info ) {
			foreach ( isset( $info['shortcodes'] ) ? (array) $info['shortcodes'] : array() as $tag ) {
				if ( '' === $tag ) {
					continue;
				}
				remove_shortcode( $tag );
				add_shortcode(
					$tag,
					function ( $atts ) use ( $type, $info ) {
						$atts = is_array( $atts ) ? $atts : array();
						$args = array();
						if ( ! empty( $atts['count'] ) ) {
							$args['count'] = max( 1, min( 100, absint( $atts['count'] ) ) );
						}
						if ( ! empty( $atts['city'] ) ) {
							$args['city'] = self::legacy_city( sanitize_title( (string) $atts['city'] ), $info );
						}
						if ( empty( $args['city'] ) && is_tax( 'bcal_city' ) ) {
							$args['city'] = (string) get_queried_object_id();
						}
						return bcal_render_calendar( $args );
					}
				);
			}
		}
	}

	/**
	 * Calendar city for a city slug of the old calendar.
	 *
	 * @param string $slug Slug.
	 * @param array  $info Converted post type info.
	 * @return string Term ID or slug.
	 */
	private static function legacy_city( $slug, $info ) {
		global $wpdb;
		foreach ( (array) ( isset( $info['taxmap'] ) ? $info['taxmap'] : array() ) as $taxonomy => $target ) {
			if ( 'bcal_city' !== $target ) {
				continue;
			}
			$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT t.term_id FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s AND t.slug = %s LIMIT 1", $taxonomy, $slug ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( $id ) {
				$mapped = self::mapped_term( 'bcal_city', 'cf:' . $taxonomy . ':' . $id );
				if ( $mapped ) {
					return (string) $mapped;
				}
			}
		}
		return $slug;
	}

	/**
	 * Old addresses of converted posts, archives and taxonomy pages redirect
	 * to their calendar counterparts.
	 */
	public static function redirect() {
		if ( ! is_404() ) {
			return;
		}
		$converted = self::converted();
		if ( ! $converted ) {
			return;
		}
		global $wpdb;

		$request = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
		$home    = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$path    = trim( (string) substr( $request, strlen( rtrim( $home, '/' ) ) ), '/' );
		$path    = (string) preg_replace( '#/page/\d+$#', '', $path );
		if ( '' === $path || strlen( $path ) > 400 ) {
			return;
		}
		$target = '';

		foreach ( $converted as $info ) {
			foreach ( isset( $info['tax'] ) ? (array) $info['tax'] : array() as $taxonomy => $base ) {
				$calendar_tax = isset( $info['taxmap'][ $taxonomy ] ) ? (string) $info['taxmap'][ $taxonomy ] : '';
				if ( '' === $base || '' === $calendar_tax || ! preg_match( '#^' . preg_quote( $base, '#' ) . '/(?:.+/)?([^/]+)$#', $path, $m ) ) {
					continue;
				}
				$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT t.term_id FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s AND t.slug = %s LIMIT 1", $taxonomy, sanitize_title( $m[1] ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$to = $id ? self::mapped_term( $calendar_tax, 'cf:' . $taxonomy . ':' . $id ) : 0;
				if ( $to ) {
					$link   = get_term_link( $to, $calendar_tax );
					$target = is_wp_error( $link ) ? '' : $link;
					break 2;
				}
			}
			if ( ! empty( $info['archive'] ) && $path === $info['archive'] ) {
				$target = (string) get_post_type_archive_link( BCAL_PT );
				break;
			}
		}

		if ( '' === $target ) {
			$parts = explode( '/', $path );
			$slug  = sanitize_title( (string) end( $parts ) );
			if ( '' !== $slug && ! ctype_digit( $slug ) ) {
				$id     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_bcalimp_cf' WHERE p.post_name = %s AND p.post_type = %s AND p.post_status = 'publish' LIMIT 1", $slug, BCAL_PT ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$target = $id ? (string) get_permalink( $id ) : '';
			}
		}

		if ( '' !== $target && trim( (string) wp_parse_url( $target, PHP_URL_PATH ), '/' ) !== trim( $request, '/' ) ) {
			wp_safe_redirect( $target, 301 );
			exit;
		}
	}
}

BCal_Import_Fields::init();
