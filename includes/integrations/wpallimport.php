<?php
/**
 * WP All Import integration through its Rapid Add-On API, which works with
 * the free version of WP All Import. Fields appear in step 3 of an import
 * targeting events.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Add-on wrapper.
 */
class BCal_WP_All_Import {

	/**
	 * Add-on instance.
	 *
	 * @var object|null
	 */
	private static $addon = null;

	/**
	 * Registers the add-on when WP All Import is active.
	 */
	public static function init() {
		if ( ! class_exists( 'PMXI_Plugin' ) || ! class_exists( 'PMXI_RapidAddon' ) ) {
			return;
		}

		self::$addon = new PMXI_RapidAddon( 'Bearius Calendar', 'bcal_wpai' );

		$fields = array(
			'bcal_start'          => __( 'Start date and time', 'bearius-calendar' ),
			'bcal_end'            => __( 'End date and time', 'bearius-calendar' ),
			'bcal_all_day'        => __( 'All-day event (1 or 0)', 'bearius-calendar' ),
			'bcal_venue'          => __( 'Venue name', 'bearius-calendar' ),
			'bcal_venue_address'  => __( 'Venue street address', 'bearius-calendar' ),
			'bcal_venue_postal'   => __( 'Venue postal code', 'bearius-calendar' ),
			'bcal_venue_lat'      => __( 'Venue latitude', 'bearius-calendar' ),
			'bcal_venue_lng'      => __( 'Venue longitude', 'bearius-calendar' ),
			'bcal_city'           => __( 'City', 'bearius-calendar' ),
			'bcal_categories'     => __( 'Categories (comma separated)', 'bearius-calendar' ),
			'bcal_organizer'      => __( 'Organizer', 'bearius-calendar' ),
			'bcal_ticket_url'     => __( 'Ticket URL', 'bearius-calendar' ),
			'bcal_ticket_url_2'   => __( 'Second ticket URL', 'bearius-calendar' ),
			'bcal_ticket_label_2' => __( 'Second ticket button label', 'bearius-calendar' ),
			'bcal_price'          => __( 'Price (number or text)', 'bearius-calendar' ),
			'bcal_currency'       => __( 'Currency code', 'bearius-calendar' ),
			'bcal_status'         => __( 'Status (scheduled, cancelled, postponed, soldout, moved_online)', 'bearius-calendar' ),
			'bcal_online_url'     => __( 'Online event URL', 'bearius-calendar' ),
			'bcal_featured'       => __( 'Featured (1 or 0)', 'bearius-calendar' ),
			'bcal_source_id'      => __( 'Source ID (for duplicate checks)', 'bearius-calendar' ),
		);

		foreach ( $fields as $key => $label ) {
			self::$addon->add_field( $key, $label, 'text' );
		}
		self::$addon->add_field( 'bcal_image', __( 'Event image', 'bearius-calendar' ), 'image' );

		self::$addon->set_import_function( array( __CLASS__, 'import' ) );
		self::$addon->run( array( 'post_types' => array( BCAL_PT ) ) );
	}

	/**
	 * Whether a field may be written in this import.
	 *
	 * @param string $field   Field key.
	 * @param array  $data    Row data.
	 * @param array  $options Import options.
	 * @return bool
	 */
	private static function can( $field, $data, $options ) {
		if ( empty( $data['ID'] ) ) {
			return true;
		}
		if ( self::$addon && method_exists( self::$addon, 'can_update_meta' ) ) {
			return (bool) self::$addon->can_update_meta( $field, $options );
		}
		return true;
	}

	/**
	 * Import callback.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $data    Parsed field values.
	 * @param array $options Import options.
	 */
	public static function import( $post_id, $data, $options = array() ) {
		$value = function ( $key ) use ( $data ) {
			return isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ? trim( (string) $data[ $key ] ) : '';
		};

		// Dates.
		foreach ( array( 'start', 'end' ) as $key ) {
			if ( self::can( 'bcal_' . $key, $data, $options ) && '' !== $value( 'bcal_' . $key ) ) {
				$parsed = bcal_parse_datetime( $value( 'bcal_' . $key ) );
				if ( $parsed ) {
					update_post_meta( $post_id, '_bcal_' . $key, $parsed );
				}
			}
		}

		// Plain fields.
		$plain = array(
			'bcal_ticket_url'     => array( 'ticket_url', 'esc_url_raw' ),
			'bcal_ticket_url_2'   => array( 'ticket_url_2', 'esc_url_raw' ),
			'bcal_ticket_label_2' => array( 'ticket_label_2', 'sanitize_text_field' ),
			'bcal_price'          => array( 'price', 'sanitize_text_field' ),
			'bcal_currency'       => array( 'currency', 'bcal_sanitize_currency' ),
			'bcal_online_url'     => array( 'online_url', 'esc_url_raw' ),
			'bcal_source_id'      => array( 'source_id', 'sanitize_text_field' ),
		);
		foreach ( $plain as $field => $def ) {
			if ( self::can( $field, $data, $options ) && '' !== $value( $field ) ) {
				update_post_meta( $post_id, '_bcal_' . $def[0], call_user_func( $def[1], $value( $field ) ) );
			}
		}

		foreach ( array( 'bcal_all_day' => 'all_day', 'bcal_featured' => 'featured' ) as $field => $meta ) {
			if ( self::can( $field, $data, $options ) && '' !== $value( $field ) ) {
				update_post_meta( $post_id, '_bcal_' . $meta, bcal_bool( $value( $field ) ) ? 1 : 0 );
			}
		}

		if ( self::can( 'bcal_status', $data, $options ) && '' !== $value( 'bcal_status' ) ) {
			$status = sanitize_key( $value( 'bcal_status' ) );
			if ( array_key_exists( $status, bcal_status_labels() ) ) {
				update_post_meta( $post_id, '_bcal_status', $status );
			}
		}

		if ( '' !== $value( 'bcal_online_url' ) ) {
			update_post_meta( $post_id, '_bcal_online', 1 );
		}

		// Terms, matched by name, slug or alias.
		if ( self::can( 'bcal_city', $data, $options ) && '' !== $value( 'bcal_city' ) ) {
			$city = bcal_resolve_term( 'bcal_city', $value( 'bcal_city' ) );
			if ( $city ) {
				wp_set_object_terms( $post_id, array( $city ), 'bcal_city', false );
			}
		}

		if ( self::can( 'bcal_venue', $data, $options ) && '' !== $value( 'bcal_venue' ) ) {
			$venue = bcal_resolve_term( 'bcal_venue', $value( 'bcal_venue' ) );
			if ( $venue ) {
				wp_set_object_terms( $post_id, array( $venue ), 'bcal_venue', false );
				$venue_meta = array(
					'bcal_venue_address' => 'bcal_address',
					'bcal_venue_postal'  => 'bcal_postal',
					'bcal_venue_lat'     => 'bcal_lat',
					'bcal_venue_lng'     => 'bcal_lng',
				);
				foreach ( $venue_meta as $field => $meta ) {
					// Fill gaps only, never overwrite data edited by hand.
					if ( '' !== $value( $field ) && '' === (string) get_term_meta( $venue, $meta, true ) ) {
						update_term_meta( $venue, $meta, sanitize_text_field( $value( $field ) ) );
					}
				}
			}
		}

		if ( self::can( 'bcal_organizer', $data, $options ) && '' !== $value( 'bcal_organizer' ) ) {
			$organizer = bcal_resolve_term( 'bcal_organizer', $value( 'bcal_organizer' ) );
			if ( $organizer ) {
				wp_set_object_terms( $post_id, array( $organizer ), 'bcal_organizer', false );
			}
		}

		if ( self::can( 'bcal_categories', $data, $options ) && '' !== $value( 'bcal_categories' ) ) {
			$ids = array();
			foreach ( preg_split( '/[,|;]+/', $value( 'bcal_categories' ) ) as $name ) {
				$id = bcal_resolve_term( 'bcal_category', $name );
				if ( $id ) {
					$ids[] = $id;
				}
			}
			if ( $ids ) {
				wp_set_object_terms( $post_id, $ids, 'bcal_category', false );
			}
		}

		// Image.
		if ( self::can( 'bcal_image', $data, $options ) && ! empty( $data['bcal_image']['attachment_id'] ) ) {
			$attachment_id = (int) $data['bcal_image']['attachment_id'];
			set_post_thumbnail( $post_id, $attachment_id );
			if ( ! wp_get_post_parent_id( $attachment_id ) ) {
				wp_update_post(
					array(
						'ID'          => $attachment_id,
						'post_parent' => $post_id,
					)
				);
			}
		}

		BCal_Index::sync_event( $post_id );
	}
}
add_action( 'init', array( 'BCal_WP_All_Import', 'init' ), 20 );

/**
 * Sanitizes a currency code.
 *
 * @param string $value Value.
 * @return string
 */
function bcal_sanitize_currency( $value ) {
	return substr( preg_replace( '/[^A-Z]/', '', strtoupper( (string) $value ) ), 0, 3 );
}
