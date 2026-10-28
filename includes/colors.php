<?php
/**
 * Colour math: contrast checks and readable colour tokens.
 *
 * Every colour a visitor reads is checked against the surface it sits on.
 * Colours that are too weak are nudged towards black or white (keeping
 * their hue) until they pass WCAG AA. Fill colours chosen by the user are
 * never changed, only the text on them.
 *
 * Text outside calendar cards (event title, description, headings) uses the
 * theme text colour. Accent text there ("page ink") is checked against a
 * typical light or dark page here and against the real page background in
 * calendar.js.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Minimum contrast ratios.
 */
if ( ! defined( 'BCAL_CONTRAST_TEXT' ) ) {
	define( 'BCAL_CONTRAST_TEXT', 4.5 );
}
if ( ! defined( 'BCAL_CONTRAST_UI' ) ) {
	define( 'BCAL_CONTRAST_UI', 1.4 );
}
// Accent text on the page gets a margin, real page colours vary a little.
if ( ! defined( 'BCAL_CONTRAST_PAGE' ) ) {
	define( 'BCAL_CONTRAST_PAGE', 5.0 );
}
// Typical page backgrounds used before the real one is measured.
if ( ! defined( 'BCAL_PAGE_LIGHT' ) ) {
	define( 'BCAL_PAGE_LIGHT', '#FFFFFF' );
}
if ( ! defined( 'BCAL_PAGE_DARK' ) ) {
	define( 'BCAL_PAGE_DARK', '#181818' );
}

/**
 * Normalizes a hex colour to "#RRGGBB" or returns an empty string.
 *
 * @param string $hex Colour.
 * @return string
 */
function bcal_normalize_hex( $hex ) {
	$hex = ltrim( trim( (string) $hex ), '#' );
	if ( 3 === strlen( $hex ) && ctype_xdigit( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
		return '';
	}
	return '#' . strtoupper( $hex );
}

/**
 * Hex to RGB channels (0-255).
 *
 * @param string $hex Colour.
 * @return array|null
 */
function bcal_hex_to_rgb( $hex ) {
	$hex = bcal_normalize_hex( $hex );
	if ( '' === $hex ) {
		return null;
	}
	return array(
		hexdec( substr( $hex, 1, 2 ) ),
		hexdec( substr( $hex, 3, 2 ) ),
		hexdec( substr( $hex, 5, 2 ) ),
	);
}

/**
 * RGB channels to hex.
 *
 * @param array $rgb Channels.
 * @return string
 */
function bcal_rgb_to_hex( $rgb ) {
	$out = '#';
	foreach ( $rgb as $channel ) {
		$out .= str_pad( strtoupper( dechex( (int) max( 0, min( 255, round( $channel ) ) ) ) ), 2, '0', STR_PAD_LEFT );
	}
	return $out;
}

/**
 * WCAG relative luminance.
 *
 * @param string $hex Colour.
 * @return float
 */
function bcal_luminance( $hex ) {
	$rgb = bcal_hex_to_rgb( $hex );
	if ( ! $rgb ) {
		return 0.0;
	}
	$channels = array();
	foreach ( $rgb as $value ) {
		$c          = $value / 255;
		$channels[] = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
	}
	return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
}

/**
 * WCAG contrast ratio between two colours (1 to 21).
 *
 * @param string $a Colour.
 * @param string $b Colour.
 * @return float
 */
function bcal_contrast( $a, $b ) {
	$la = bcal_luminance( $a );
	$lb = bcal_luminance( $b );
	return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
}

/**
 * Mixes two colours.
 *
 * @param string $a      Base colour.
 * @param string $b      Colour mixed in.
 * @param float  $weight Share of $b, 0 to 1.
 * @return string
 */
function bcal_mix( $a, $b, $weight ) {
	$ra = bcal_hex_to_rgb( $a );
	$rb = bcal_hex_to_rgb( $b );
	if ( ! $ra || ! $rb ) {
		return bcal_normalize_hex( $a );
	}
	$weight = max( 0.0, min( 1.0, (float) $weight ) );
	$out    = array();
	for ( $i = 0; $i < 3; $i++ ) {
		$out[] = $ra[ $i ] + ( $rb[ $i ] - $ra[ $i ] ) * $weight;
	}
	return bcal_rgb_to_hex( $out );
}

/**
 * Black or white, whichever reads better on the given background.
 *
 * @param string $bg Background.
 * @return string
 */
function bcal_extreme_for( $bg ) {
	return bcal_contrast( '#000000', $bg ) >= bcal_contrast( '#FFFFFF', $bg ) ? '#000000' : '#FFFFFF';
}

/**
 * Returns $fg, or a version of it moved towards black or white until it
 * reaches the minimum contrast against $bg. The hue is kept.
 *
 * @param string $fg  Foreground.
 * @param string $bg  Background.
 * @param float  $min Minimum ratio.
 * @return string
 */
function bcal_ensure_contrast( $fg, $bg, $min ) {
	$fg = bcal_normalize_hex( $fg );
	$bg = bcal_normalize_hex( $bg );
	if ( '' === $fg || '' === $bg ) {
		return $fg;
	}
	if ( bcal_contrast( $fg, $bg ) >= $min ) {
		return $fg;
	}
	$target = bcal_extreme_for( $bg );
	for ( $step = 1; $step <= 20; $step++ ) {
		$candidate = bcal_mix( $fg, $target, $step / 20 );
		if ( bcal_contrast( $candidate, $bg ) >= $min ) {
			return $candidate;
		}
	}
	return $target;
}

/**
 * Text colour for a filled background (buttons, active chips, tiles).
 * One of the two always passes WCAG AA, whatever the fill.
 *
 * @param string $hex Fill colour.
 * @return string
 */
function bcal_contrast_color( $hex ) {
	$hex = bcal_normalize_hex( $hex );
	if ( '' === $hex ) {
		return '#FFFFFF';
	}
	return bcal_contrast( '#FFFFFF', $hex ) >= bcal_contrast( '#111111', $hex ) ? '#FFFFFF' : '#111111';
}

/**
 * Hex value of a colour from the theme palette (theme.json).
 *
 * @param string $slug Palette slug.
 * @return string Hex or empty string when it is not a plain colour.
 */
function bcal_theme_color_hex( $slug ) {
	if ( '' === (string) $slug || ! function_exists( 'wp_get_global_settings' ) ) {
		return '';
	}
	$palette = wp_get_global_settings( array( 'color', 'palette', 'theme' ) );
	if ( ! is_array( $palette ) ) {
		return '';
	}
	foreach ( $palette as $color ) {
		if ( isset( $color['slug'], $color['color'] ) && $color['slug'] === $slug ) {
			$value = trim( (string) $color['color'] );
			$hex   = bcal_normalize_hex( $value );
			if ( $hex ) {
				return $hex;
			}
			if ( preg_match( '/^rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)/i', $value, $m ) ) {
				return bcal_rgb_to_hex( array( (int) $m[1], (int) $m[2], (int) $m[3] ) );
			}
			return '';
		}
	}
	return '';
}

/**
 * Theme palette colours for the settings screen.
 *
 * @return array slug => array( name, hex ).
 */
function bcal_theme_palette() {
	$out = array();
	if ( ! function_exists( 'wp_get_global_settings' ) ) {
		return $out;
	}
	$palette = wp_get_global_settings( array( 'color', 'palette', 'theme' ) );
	if ( ! is_array( $palette ) ) {
		return $out;
	}
	foreach ( $palette as $color ) {
		if ( isset( $color['slug'], $color['name'] ) ) {
			$out[ $color['slug'] ] = array(
				'name' => (string) $color['name'],
				'hex'  => bcal_theme_color_hex( $color['slug'] ),
			);
		}
	}
	return $out;
}

/**
 * Readable tokens for one colour mode.
 *
 * @param array $c    { accent, surface, text, muted, border } as hex.
 * @param bool  $dark Dark mode (stronger tints).
 * @param bool  $auto Contrast correction. Always on since 1.1.3, kept for add-ons.
 * @return array Token name (without "--bcal-") => value, plus "_report" and "_accent_hex".
 */
function bcal_mode_tokens( $c, $dark, $auto = true ) {
	$surface = bcal_normalize_hex( $c['surface'] );
	$surface = $surface ? $surface : ( $dark ? '#141B26' : '#FFFFFF' );
	$accent  = bcal_normalize_hex( $c['accent'] );
	$accent  = $accent ? $accent : '#2A45C4';
	$text    = bcal_normalize_hex( $c['text'] );
	$text    = $text ? $text : bcal_extreme_for( $surface );
	$muted   = bcal_normalize_hex( $c['muted'] );
	$muted   = $muted ? $muted : bcal_mix( $text, $surface, 0.35 );
	$border  = bcal_normalize_hex( $c['border'] );
	$border  = $border ? $border : bcal_mix( $surface, $text, 0.18 );

	$raw = array(
		'text'   => $text,
		'muted'  => $muted,
		'border' => $border,
		'accent' => $accent,
	);

	if ( $auto ) {
		$text   = bcal_ensure_contrast( $text, $surface, BCAL_CONTRAST_TEXT );
		$muted  = bcal_ensure_contrast( $muted, $surface, BCAL_CONTRAST_TEXT );
		$border = bcal_ensure_contrast( $border, $surface, 1.25 );
		$ink    = bcal_ensure_contrast( $accent, $surface, BCAL_CONTRAST_TEXT );
		$edge   = bcal_ensure_contrast( $accent, $surface, BCAL_CONTRAST_UI );
	} else {
		$ink  = $accent;
		$edge = $accent;
	}

	$on_accent = bcal_contrast_color( $accent );
	$hover     = bcal_mix( $accent, '#FFFFFF' === $on_accent ? '#000000' : '#FFFFFF', 0.14 );
	$soft      = bcal_mix( $surface, $accent, $dark ? 0.2 : 0.1 );
	$tint      = bcal_mix( $surface, $text, $dark ? 0.07 : 0.045 );

	return array(
		'accent'       => $accent,
		'on-accent'    => $on_accent,
		'accent-ink'   => $ink,
		'accent-hover' => $hover,
		'accent-edge'  => $edge,
		'surface'      => $surface,
		'text'         => $text,
		'muted'        => $muted,
		'border'       => $border,
		'soft'         => $soft,
		'tint'         => $tint,
		'strong'       => $text,
		'on-strong'    => $surface,
		'_accent_hex'  => $accent,
		'_report'      => array(
			'text'   => array( round( bcal_contrast( $text, $surface ), 1 ), $text !== $raw['text'] ),
			'muted'  => array( round( bcal_contrast( $muted, $surface ), 1 ), $muted !== $raw['muted'] ),
			'accent' => array( round( bcal_contrast( $ink, $surface ), 1 ), $ink !== $raw['accent'] ),
			'button' => array( round( bcal_contrast( $on_accent, $accent ), 1 ), false ),
		),
	);
}

/**
 * Tokens for the "inherit" mode: transparent surface, theme text colour.
 * The accent used as text is the page ink, checked against the page
 * background like any other text outside cards.
 *
 * @param string $accent_value CSS value of the accent (hex or theme variable).
 * @param string $accent_hex   Hex used for calculations.
 * @return array
 */
function bcal_inherit_tokens( $accent_value, $accent_hex ) {
	$on_accent = bcal_contrast_color( $accent_hex );
	return array(
		'_accent_hex'  => bcal_normalize_hex( $accent_hex ),
		'accent'       => $accent_value,
		'on-accent'    => $on_accent,
		'accent-ink'   => 'var(--bcal-page-ink)',
		'accent-hover' => bcal_mix( $accent_hex, '#FFFFFF' === $on_accent ? '#000000' : '#FFFFFF', 0.14 ),
		'accent-edge'  => 'var(--bcal-accent)',
		'surface'      => 'transparent',
		'text'         => 'currentColor',
		'muted'        => 'color-mix(in srgb, currentColor 72%, transparent)',
		'border'       => 'color-mix(in srgb, currentColor 18%, transparent)',
		'soft'         => 'color-mix(in srgb, var(--bcal-accent) 12%, transparent)',
		'tint'         => 'color-mix(in srgb, currentColor 5%, transparent)',
		'strong'       => 'var(--bcal-accent)',
		'on-strong'    => $on_accent,
	);
}

/**
 * Accent as text on a page with the given background.
 *
 * @param string $accent_hex Accent.
 * @param bool   $page_dark  Dark page.
 * @return string
 */
function bcal_page_ink( $accent_hex, $page_dark ) {
	$accent = bcal_normalize_hex( $accent_hex );
	$accent = $accent ? $accent : '#2A45C4';
	return bcal_ensure_contrast( $accent, $page_dark ? BCAL_PAGE_DARK : BCAL_PAGE_LIGHT, BCAL_CONTRAST_PAGE );
}

/**
 * Selectors on <html> or <body> that mark the dark or the light version of
 * a site. Covers common theme switches (data-theme, Bootstrap, Tailwind,
 * Twenty Twenty-One, WP Dark Mode). Anything else is caught by calendar.js,
 * which measures the real page background.
 *
 * @return array { dark: string[], light: string[] }
 */
function bcal_mode_markers() {
	$markers = array(
		'dark'  => array(
			'html[data-theme="dark"]',
			'body[data-theme="dark"]',
			'html[data-bs-theme="dark"]',
			'body[data-bs-theme="dark"]',
			'html[data-color-scheme="dark"]',
			'html[data-color-mode="dark"]',
			'html[data-mode="dark"]',
			'html.dark',
			'body.dark',
			'html.dark-mode',
			'body.dark-mode',
			'html.theme-dark',
			'body.theme-dark',
			'html.is-dark-theme',
			'body.is-dark-theme',
			'html.wp-dark-mode-active',
			'html[data-wp-dark-mode-active]',
		),
		'light' => array(
			'html[data-theme="light"]',
			'body[data-theme="light"]',
			'html[data-bs-theme="light"]',
			'body[data-bs-theme="light"]',
			'html[data-color-scheme="light"]',
			'html[data-color-mode="light"]',
			'html[data-mode="light"]',
			'html.light',
			'body.light',
			'html.light-mode',
			'body.light-mode',
			'html.theme-light',
			'body.theme-light',
		),
	);

	/**
	 * Filters the selectors that mark the dark and light version of the site.
	 *
	 * @param array $markers { dark: string[], light: string[] }
	 */
	$markers = apply_filters( 'bcal_mode_markers', $markers );

	$out = array(
		'dark'  => array(),
		'light' => array(),
	);
	foreach ( array( 'dark', 'light' ) as $mode ) {
		if ( empty( $markers[ $mode ] ) || ! is_array( $markers[ $mode ] ) ) {
			continue;
		}
		foreach ( $markers[ $mode ] as $selector ) {
			$selector = trim( (string) $selector );
			// Plain selectors only: nothing that could end the rule or the style tag.
			if ( '' !== $selector && ! preg_match( '/[{};<@\\\\]|\/\*/', $selector ) ) {
				$out[ $mode ][] = $selector;
			}
		}
		$out[ $mode ] = array_values( array_unique( $out[ $mode ] ) );
	}
	return $out;
}

/**
 * Whether the theme switches to dark by the system setting alone, without
 * a marker on <html>. Flavor Core does (no "data-theme" means "follow the
 * system"). For other themes calendar.js checks the real background.
 *
 * @return bool
 */
function bcal_theme_follows_system() {
	$follows = function_exists( 'fc_dark_mode_early_script' ) || 'flavor-core' === get_template();

	/**
	 * Filters whether the theme follows the system dark mode on its own.
	 *
	 * @param bool $follows Theme follows prefers-color-scheme.
	 */
	return (bool) apply_filters( 'bcal_theme_follows_system', $follows );
}

/**
 * Whether the site is dark when no switch says otherwise. Read from the
 * block theme styles or the classic custom background.
 *
 * @return bool
 */
function bcal_site_base_dark() {
	$hex = '';
	if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() && function_exists( 'wp_get_global_styles' ) ) {
		$bg = wp_get_global_styles( array( 'color', 'background' ) );
		if ( is_string( $bg ) && '' !== $bg ) {
			if ( preg_match( '/^var:preset\|color\|([a-z0-9_-]+)$/i', $bg, $m ) || preg_match( '/var\(\s*--wp--preset--color--([a-z0-9_-]+)/i', $bg, $m ) ) {
				$hex = bcal_theme_color_hex( $m[1] );
			} else {
				$hex = bcal_normalize_hex( $bg );
			}
		}
	} elseif ( current_theme_supports( 'custom-background' ) ) {
		$hex = bcal_normalize_hex( (string) get_background_color() );
	}

	$dark = '' !== $hex && '#FFFFFF' === bcal_extreme_for( $hex );

	/**
	 * Filters whether the site is dark by default.
	 *
	 * @param bool   $dark Site is dark without any switch.
	 * @param string $hex  Background found in the theme settings, may be empty.
	 */
	return (bool) apply_filters( 'bcal_site_base_dark', $dark, $hex );
}
