<?php
/**
 * Images for imported events.
 *
 * Images already in the media library are reused (also from a CDN or an
 * offload bucket). Downloads accept images only: the address must be
 * public, the size and dimensions are limited, the real file type is
 * checked (SVG is always refused), every image is re-encoded (which drops
 * anything appended to it and the EXIF data) and saved under our own name.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Image import.
 */
class BCal_Import_Images {

	/**
	 * Allowed image types and their extensions.
	 *
	 * @return array
	 */
	public static function types() {
		return array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/gif'  => 'gif',
			'image/webp' => 'webp',
			'image/avif' => 'avif',
		);
	}

	/**
	 * Hosts of this site's media library.
	 *
	 * @return array Lower-case hosts.
	 */
	public static function media_hosts() {
		static $hosts = null;
		if ( null !== $hosts ) {
			return $hosts;
		}
		$list    = array( wp_parse_url( home_url(), PHP_URL_HOST ), wp_parse_url( site_url(), PHP_URL_HOST ) );
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['baseurl'] ) ) {
			$list[] = wp_parse_url( $uploads['baseurl'], PHP_URL_HOST );
		}
		foreach ( preg_split( '/[\s,]+/', (string) bcal_opt( 'import_media_hosts' ) ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$host   = wp_parse_url( false === strpos( $line, '://' ) ? 'https://' . $line : $line, PHP_URL_HOST );
			$list[] = $host;
		}
		$hosts = array();
		foreach ( $list as $host ) {
			$host = strtolower( (string) $host );
			if ( '' !== $host ) {
				$hosts[] = $host;
				$hosts[] = 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : 'www.' . $host;
			}
		}
		$hosts = array_values( array_unique( $hosts ) );
		return $hosts;
	}

	/**
	 * Finds an image of the media library by its address, also when the
	 * address points to a resized copy ("-300x200") or the original of a
	 * scaled image.
	 *
	 * @param string $url Image address.
	 * @return int Attachment ID or 0.
	 */
	public static function find_local( $url ) {
		global $wpdb;

		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $host || ! in_array( $host, self::media_hosts(), true ) ) {
			return 0;
		}
		$path = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		$file = wp_basename( $path );
		if ( '' === $file || ! preg_match( '/\.(jpe?g|png|gif|webp|avif)$/i', $file ) ) {
			return 0;
		}

		$dir = '';
		if ( preg_match( '#(\d{4}/\d{2})/[^/]+$#', $path, $m ) ) {
			$dir = $m[1] . '/';
		}

		$original = preg_replace( '/-\d+x\d+(?=\.[a-z0-9]+$)/i', '', $file );
		$base     = preg_replace( '/-scaled(?=\.[a-z0-9]+$)/i', '', $original );
		$ext      = pathinfo( $base, PATHINFO_EXTENSION );
		$scaled   = substr( $base, 0, -strlen( $ext ) - 1 ) . '-scaled.' . $ext;
		$names    = array_values( array_unique( array( $file, $original, $base, $scaled ) ) );

		foreach ( $names as $name ) {
			if ( $dir ) {
				$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s LIMIT 1", $dir . $name ) ); // phpcs:ignore WordPress.DB
				if ( $id && wp_attachment_is_image( $id ) ) {
					return $id;
				}
			}
			$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND ( meta_value = %s OR meta_value LIKE %s ) LIMIT 1", $name, '%/' . $wpdb->esc_like( $name ) ) ); // phpcs:ignore WordPress.DB
			if ( $id && wp_attachment_is_image( $id ) ) {
				return $id;
			}
		}
		return 0;
	}

	/**
	 * Image downloaded earlier from the same address.
	 *
	 * @param string $url Image address.
	 * @return int Attachment ID or 0.
	 */
	public static function by_source( $url ) {
		global $wpdb;
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_bcalimp_src' AND meta_value = %s LIMIT 1", md5( $url ) ) ); // phpcs:ignore WordPress.DB
		return ( $id && get_post( $id ) ) ? $id : 0;
	}

	/**
	 * Downloads an image safely and adds it to the media library.
	 *
	 * @param string $url     Image address.
	 * @param int    $post_id Event the image belongs to.
	 * @param string $title   Title used for the file name and the image.
	 * @param array  $opts    max_bytes, credit (bool), author (user ID).
	 * @return array|WP_Error { id, created } or an error whose code is a warning code.
	 */
	public static function download( $url, $post_id, $title, $opts = array() ) {
		$url = esc_url_raw( trim( (string) $url ) );
		if ( ! preg_match( '#^https?://#i', $url ) || ! BCal_Import::public_url( $url ) ) {
			return new WP_Error( 'img_unsafe' );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$max = isset( $opts['max_bytes'] ) ? (int) $opts['max_bytes'] : 8 * MB_IN_BYTES;
		$tmp = wp_tempnam( 'bcal-img' );
		if ( ! $tmp ) {
			return new WP_Error( 'img_http' );
		}

		$response = BCal_Import::remote_get(
			$url,
			array(
				'timeout'             => 20,
				'redirection'         => 3,
				'stream'              => true,
				'filename'            => $tmp,
				'limit_response_size' => $max + 1,
				'user-agent'          => 'Mozilla/5.0 (compatible; BeariusCalendar/' . BCAL_VERSION . ')',
				'headers'             => array( 'Accept' => 'image/avif,image/webp,image/png,image/jpeg,image/gif;q=0.9' ),
			)
		);

		$fail = function ( $code, $files = array() ) use ( $tmp ) {
			foreach ( array_merge( array( $tmp ), $files ) as $file ) {
				if ( $file && file_exists( $file ) ) {
					wp_delete_file( $file );
				}
			}
			return new WP_Error( $code );
		};

		if ( is_wp_error( $response ) ) {
			return $fail( 'bcal_unsafe_url' === $response->get_error_code() ? 'img_unsafe' : 'img_http' );
		}
		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return $fail( 'img_http' );
		}
		$length = (int) wp_remote_retrieve_header( $response, 'content-length' );
		clearstatcache( true, $tmp );
		$size = (int) filesize( $tmp );
		if ( $length > $max || $size > $max ) {
			return $fail( 'img_size' );
		}
		if ( $size <= 0 ) {
			return $fail( 'img_http' );
		}

		// Real type from the file content, not the name or the headers.
		$mime = wp_get_image_mime( $tmp );
		if ( ! $mime ) {
			$head = (string) file_get_contents( $tmp, false, null, 0, 512 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			return $fail( false !== stripos( $head, '<svg' ) ? 'img_type' : 'img_not_image' );
		}
		$types = self::types();
		if ( ! isset( $types[ $mime ] ) ) {
			return $fail( 'img_type' );
		}

		$info = @getimagesize( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! $info || empty( $info[0] ) || empty( $info[1] ) ) {
			return $fail( 'img_not_image' );
		}
		if ( $info[0] > 12000 || $info[1] > 12000 || $info[0] * $info[1] > 50000000 ) {
			return $fail( 'img_pixels' );
		}

		$clean = self::reencode( $tmp, $mime );
		if ( is_wp_error( $clean ) ) {
			return $fail( 'img_encode' );
		}
		wp_delete_file( $tmp );

		// The same picture downloaded before from another address.
		$hash = md5_file( $clean['path'] );
		if ( $hash ) {
			global $wpdb;
			$existing = (int) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_bcalimp_hash' AND meta_value = %s LIMIT 1", $hash ) ); // phpcs:ignore WordPress.DB
			if ( $existing && get_post( $existing ) ) {
				wp_delete_file( $clean['path'] );
				update_post_meta( $existing, '_bcalimp_src', md5( $url ) );
				return array(
					'id'      => $existing,
					'created' => false,
				);
			}
		}

		$slug = sanitize_title( $title );
		$slug = $slug ? substr( $slug, 0, 60 ) : 'event';
		$name = sanitize_file_name( $slug . '-' . substr( md5( $url ), 0, 8 ) . '.' . $types[ $clean['mime'] ] );

		$host    = (string) wp_parse_url( $url, PHP_URL_HOST );
		$caption = '';
		if ( ! empty( $opts['credit'] ) && $host ) {
			/* translators: %s: website address */
			$caption = sprintf( __( 'Source: %s', 'bearius-calendar' ), preg_replace( '/^www\./', '', $host ) );
		}

		// Only image types can be saved during our upload.
		$mimes = function () {
			return array(
				'jpg|jpeg|jpe' => 'image/jpeg',
				'png'          => 'image/png',
				'gif'          => 'image/gif',
				'webp'         => 'image/webp',
				'avif'         => 'image/avif',
			);
		};
		add_filter( 'upload_mimes', $mimes, 999 );
		$attachment = media_handle_sideload(
			array(
				'name'     => $name,
				'tmp_name' => $clean['path'],
			),
			$post_id,
			$title,
			array(
				'post_author'  => isset( $opts['author'] ) ? (int) $opts['author'] : 0,
				'post_excerpt' => $caption,
			)
		);
		remove_filter( 'upload_mimes', $mimes, 999 );

		if ( is_wp_error( $attachment ) ) {
			if ( file_exists( $clean['path'] ) ) {
				wp_delete_file( $clean['path'] );
			}
			return new WP_Error( 'img_encode' );
		}

		update_post_meta( $attachment, '_bcalimp_src', md5( $url ) );
		if ( $hash ) {
			update_post_meta( $attachment, '_bcalimp_hash', $hash );
		}
		update_post_meta( $attachment, '_wp_attachment_image_alt', sanitize_text_field( $title ) );

		return array(
			'id'      => (int) $attachment,
			'created' => true,
		);
	}

	/**
	 * Re-encodes an image from its pixels. GD is preferred: it never keeps
	 * metadata or bytes appended to the file.
	 *
	 * @param string $path Downloaded file.
	 * @param string $mime Detected type.
	 * @return array|WP_Error { path, mime }
	 */
	private static function reencode( $path, $mime ) {
		$only_gd = function ( $editors ) {
			return in_array( 'WP_Image_Editor_GD', (array) $editors, true ) ? array( 'WP_Image_Editor_GD' ) : $editors;
		};
		add_filter( 'wp_image_editors', $only_gd );
		$editor = wp_get_image_editor( $path );
		remove_filter( 'wp_image_editors', $only_gd );
		$is_gd = ! is_wp_error( $editor ) && $editor instanceof WP_Image_Editor_GD;

		if ( is_wp_error( $editor ) ) {
			$editor = wp_get_image_editor( $path );
		}
		if ( is_wp_error( $editor ) ) {
			return $editor;
		}

		$target = $mime;
		if ( ! $editor->supports_mime_type( $target ) ) {
			$target = in_array( $mime, array( 'image/png', 'image/gif' ), true ) ? 'image/png' : 'image/jpeg';
		}

		$size = $editor->get_size();
		$long = max( (int) $size['width'], (int) $size['height'] );
		if ( $long > 3000 ) {
			$editor->resize( 3000, 3000, false );
		} elseif ( ! $is_gd && $long > 2 ) {
			// Imagick keeps metadata on a plain save; resizing makes it strip them.
			$editor->resize( max( 1, (int) $size['width'] - 1 ), max( 1, (int) $size['height'] - 1 ), false );
		}

		$types = self::types();
		$base  = wp_tempnam( 'bcal-clean' );
		$out   = $base . '.' . $types[ $target ];
		$saved = $editor->save( $out, $target );
		if ( $base && file_exists( $base ) ) {
			wp_delete_file( $base );
		}
		if ( is_wp_error( $saved ) || empty( $saved['path'] ) || ! file_exists( $saved['path'] ) ) {
			return new WP_Error( 'img_encode' );
		}

		$real = wp_get_image_mime( $saved['path'] );
		if ( ! $real || ! isset( $types[ $real ] ) ) {
			wp_delete_file( $saved['path'] );
			return new WP_Error( 'img_encode' );
		}

		return array(
			'path' => $saved['path'],
			'mime' => $real,
		);
	}
}
