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
 * Colour tokens for every mode, ready for CSS.
 *
 * @return array { light, dark, inherit } each token => value.
 */
function bcal_color_tokens() {
	$s      = bcal_settings();
	$accent = bcal_accent();
	$auto   = ! empty( $s['auto_contrast'] );

	$light = bcal_mode_tokens(
		array(
			'accent'  => $accent['hex'],
			'surface' => $s['surface'],
			'text'    => $s['text'],
			'muted'   => $s['muted'],
			'border'  => $s['border'],
		),
		false,
		$auto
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
		$auto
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
 * CSS custom properties from settings.
 *
 * @return string
 */
function bcal_inline_css() {
	$s      = bcal_settings();
	$radius = max( 0, min( 32, (int) $s['radius'] ) );
	$tokens = bcal_color_tokens();

	$vars = function ( $map ) {
		$out = '';
		foreach ( $map as $name => $value ) {
			if ( '_' === $name[0] ) {
				continue;
			}
			$out .= '--bcal-' . $name . ':' . $value . ';';
		}
		return $out;
	};

	$base = '--bcal-radius:' . $radius . 'px;--bcal-radius-sm:' . max( 0, $radius - 4 ) . 'px;';

	switch ( $s['color_mode'] ) {
		case 'dark':
			return '.bcal{' . $base . $vars( $tokens['dark'] ) . 'color-scheme:dark;}';
		case 'light':
			return '.bcal{' . $base . $vars( $tokens['light'] ) . 'color-scheme:light;}';
		case 'inherit':
			return '.bcal{' . $base . $vars( $tokens['inherit'] ) . '}';
		default:
			return '.bcal{' . $base . $vars( $tokens['light'] ) . '}@media (prefers-color-scheme:dark){.bcal{' . $vars( $tokens['dark'] ) . 'color-scheme:dark;}}';
	}
}
