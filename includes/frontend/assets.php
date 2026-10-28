<?php
/**
 * Assets: loaded only where the calendar is rendered.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers assets.
 */
function bcal_register_assets() {
	wp_register_style( 'bcal', BCAL_URL . 'assets/css/calendar.css', array(), BCAL_VERSION );
	wp_register_script(
		'bcal',
		BCAL_URL . 'assets/js/calendar.js',
		array(),
		BCAL_VERSION,
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);
}
add_action( 'init', 'bcal_register_assets' );

/**
 * Enqueues assets once. Safe to call while rendering.
 */
function bcal_enqueue_assets() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;

	wp_enqueue_style( 'bcal' );
	wp_add_inline_style( 'bcal', bcal_inline_css() );
	wp_enqueue_script( 'bcal' );

	// Theme switches known to the CSS, so calendar.js reacts to them at once.
	$markers = bcal_mode_markers();
	wp_add_inline_script(
		'bcal',
		'window.bcalModes=' . wp_json_encode(
			array(
				'dark'  => implode( ',', $markers['dark'] ),
				'light' => implode( ',', $markers['light'] ),
			)
		) . ';',
		'before'
	);

	do_action( 'bcal_enqueue_assets' );
}

/**
 * Whether the current request shows the calendar. Lets us enqueue in the
 * head instead of mid-page (no flash of unstyled content in classic themes).
 *
 * @return bool
 */
function bcal_is_calendar_request() {
	if ( is_singular( BCAL_PT ) || is_post_type_archive( BCAL_PT ) || is_tax( array( 'bcal_category', 'bcal_city', 'bcal_venue', 'bcal_organizer' ) ) ) {
		return true;
	}
	if ( is_singular() ) {
		$post = get_post();
		if ( $post && ( has_shortcode( $post->post_content, 'bearius_calendar' ) || has_shortcode( $post->post_content, 'bearius_event' ) || false !== strpos( $post->post_content, '<!-- wp:bearius-calendar/' ) ) ) {
			return true;
		}
	}
	return (bool) apply_filters( 'bcal_is_calendar_request', false );
}

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( bcal_is_calendar_request() ) {
			bcal_enqueue_assets();
		}
	}
);

/**
 * Resolved accent colour.
 *
 * @return array { value: CSS value, hex: colour used for calculations, contrast: text colour on it }
 */
function bcal_accent() {
	$s   = bcal_settings();
	$hex = bcal_normalize_hex( $s['accent'] );
	$hex = $hex ? $hex : '#2A45C4';

	if ( 'theme' === $s['accent_source'] && '' !== (string) $s['theme_color'] ) {
		$slug      = sanitize_key( $s['theme_color'] );
		$theme_hex = bcal_theme_color_hex( $slug );
		$calc      = $theme_hex ? $theme_hex : $hex;
		return array(
			'value'    => 'var(--wp--preset--color--' . $slug . ', ' . $hex . ')',
			'hex'      => $calc,
			'contrast' => bcal_contrast_color( $calc ),
		);
	}

	return array(
		'value'    => $hex,
		'hex'      => $hex,
		'contrast' => bcal_contrast_color( $hex ),
	);
}

/**
 * Colour tokens for every mode, ready for CSS. Contrast is always checked.
 *
 * @return array { light, dark, inherit } each token => value.
 */
function bcal_color_tokens() {
	$s      = bcal_settings();
	$accent = bcal_accent();

	$light = bcal_mode_tokens(
		array(
			'accent'  => $accent['hex'],
			'surface' => $s['surface'],
			'text'    => $s['text'],
			'muted'   => $s['muted'],
			'border'  => $s['border'],
		),
		false,
		true
	);

	$dark_accent = bcal_normalize_hex( $s['dark_accent'] );
	if ( 'theme' === $s['accent_source'] || ! $dark_accent ) {
		$dark_accent = $accent['hex'];
	}
	$dark = bcal_mode_tokens(
		array(
			'accent'  => $dark_accent,
			'surface' => $s['dark_surface'],
			'text'    => $s['dark_text'],
			'muted'   => $s['dark_muted'],
			'border'  => $s['dark_border'],
		),
		true,
		true
	);

	// With a theme colour the fill follows the theme variable in light mode.
	if ( 'theme' === $s['accent_source'] ) {
		$light['accent'] = $accent['value'];
	}

	return array(
		'light'   => $light,
		'dark'    => $dark,
		'inherit' => bcal_inherit_tokens( $accent['value'], $accent['hex'] ),
	);
}

/**
 * Declarations for one state of the calendar.
 *
 * @param array $map Token => value. "@name" keys are plain properties.
 * @return string
 */
function bcal_css_declarations( $map ) {
	$out = '';
	foreach ( $map as $name => $value ) {
		$name = (string) $name;
		if ( '' === $name || '_' === $name[0] ) {
			continue;
		}
		$out .= ( '@' === $name[0] ? substr( $name, 1 ) : '--bcal-' . $name ) . ':' . $value . ';';
	}
	return $out;
}

/**
 * Calendar colours on a light page and on a dark page for the chosen mode.
 *
 * @return array { light: map, dark: map }
 */
function bcal_color_states() {
	$s      = bcal_settings();
	$tokens = bcal_color_tokens();
	$mode   = in_array( $s['color_mode'], array( 'auto', 'light', 'dark', 'inherit' ), true ) ? $s['color_mode'] : 'auto';

	switch ( $mode ) {
		case 'light':
			$sets   = array( $tokens['light'], $tokens['light'] );
			$scheme = array( 'light', 'light' );
			break;
		case 'dark':
			$sets   = array( $tokens['dark'], $tokens['dark'] );
			$scheme = array( 'dark', 'dark' );
			break;
		case 'inherit':
			$sets   = array( $tokens['inherit'], $tokens['inherit'] );
			$scheme = array( '', '' );
			break;
		default:
			$sets   = array( $tokens['light'], $tokens['dark'] );
			$scheme = array( 'light', 'dark' );
	}

	$states = array();
	foreach ( array( 'light' => 0, 'dark' => 1 ) as $page => $i ) {
		$map             = $sets[ $i ];
		$map['page-ink'] = bcal_page_ink( isset( $map['_accent_hex'] ) ? $map['_accent_hex'] : '', 'dark' === $page );
		if ( '' !== $scheme[ $i ] ) {
			$map['@color-scheme'] = $scheme[ $i ];
		}
		$states[ $page ] = $map;
	}
	return $states;
}

/**
 * CSS custom properties from settings.
 *
 * The calendar starts in the state of the site default (light unless the
 * theme settings say dark). Known theme switches on <html> or <body> flip it
 * without JavaScript. calendar.js then measures the real background behind
 * each calendar and sets "bcal--on-dark" or "bcal--on-light", which wins.
 *
 * @return string
 */
function bcal_inline_css() {
	$s      = bcal_settings();
	$radius = max( 0, min( 32, (int) $s['radius'] ) );
	$states = bcal_color_states();

	// Only plain CSS values take part, internal "_" entries are dropped.
	foreach ( $states as $page => $map ) {
		foreach ( $map as $key => $value ) {
			if ( '_' === $key[0] || ! is_scalar( $value ) ) {
				unset( $states[ $page ][ $key ] );
			}
		}
	}

	$base_dark = bcal_site_base_dark();
	$base      = $base_dark ? $states['dark'] : $states['light'];
	$other     = $base_dark ? $states['light'] : $states['dark'];
	$diff_keys = array_keys( array_diff_assoc( $other, $base ) );
	// A key present in only one state (color-scheme) must be reset in the other.
	foreach ( array_keys( array_diff_key( $base, $other ) ) as $key ) {
		if ( ! in_array( $key, $diff_keys, true ) ) {
			$diff_keys[] = $key;
		}
	}

	$css = '.bcal{--bcal-radius:' . $radius . 'px;--bcal-radius-sm:' . max( 0, $radius - 4 ) . 'px;' . bcal_css_declarations( $base ) . '}';
	if ( ! $diff_keys ) {
		return $css;
	}

	$pick = function ( $map ) use ( $diff_keys ) {
		$out = array();
		foreach ( $diff_keys as $key ) {
			if ( isset( $map[ $key ] ) ) {
				$out[ $key ] = $map[ $key ];
			} elseif ( '@color-scheme' === $key ) {
				$out[ $key ] = 'normal';
			}
		}
		return bcal_css_declarations( $out );
	};

	$markers = bcal_mode_markers();
	$flip    = $base_dark ? $markers['light'] : $markers['dark'];
	if ( $flip ) {
		$css .= ':where(' . implode( ',', $flip ) . ') .bcal{' . $pick( $other ) . '}';
	}
	if ( ! $base_dark && bcal_theme_follows_system() ) {
		$not  = $markers['light'] ? '.bcal:where(:not(:is(' . implode( ',', $markers['light'] ) . ') *))' : '.bcal';
		$css .= '@media (prefers-color-scheme:dark){' . $not . '{' . $pick( $states['dark'] ) . '}}';
	}
	$css .= '.bcal.bcal--on-dark{' . $pick( $states['dark'] ) . '}.bcal.bcal--on-light{' . $pick( $states['light'] ) . '}';

	return $css;
}
