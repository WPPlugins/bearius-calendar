<?php
/**
 * Plugin Name:       Bearius Calendar
 * Description:       A fast, good-looking events calendar for sites with many events. Recurring events, .ics feeds, The Events Calendar import and Event schema.
 * Version:           1.4.0
 * Requires at least: 6.7
 * Requires PHP:      7.4
 * Author:            Bearius
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bearius-calendar
 * Domain Path:       /languages
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

define( 'BCAL_VERSION', '1.4.0' );
define( 'BCAL_DB_VERSION', '3' );
define( 'BCAL_FILE', __FILE__ );
define( 'BCAL_DIR', plugin_dir_path( __FILE__ ) );
define( 'BCAL_URL', plugin_dir_url( __FILE__ ) );
define( 'BCAL_PT', 'bcal_event' );

require_once BCAL_DIR . 'includes/functions.php';
require_once BCAL_DIR . 'includes/kses.php';
require_once BCAL_DIR . 'includes/colors.php';
require_once BCAL_DIR . 'includes/recurrence.php';
require_once BCAL_DIR . 'includes/class-install.php';
require_once BCAL_DIR . 'includes/post-types.php';
require_once BCAL_DIR . 'includes/terms.php';
require_once BCAL_DIR . 'includes/class-index.php';
require_once BCAL_DIR . 'includes/class-ranges.php';
require_once BCAL_DIR . 'includes/class-query.php';
require_once BCAL_DIR . 'includes/frontend/assets.php';
require_once BCAL_DIR . 'includes/frontend/render.php';
require_once BCAL_DIR . 'includes/frontend/request.php';
require_once BCAL_DIR . 'includes/frontend/templates.php';
require_once BCAL_DIR . 'includes/frontend/shortcodes.php';
require_once BCAL_DIR . 'includes/frontend/blocks.php';
require_once BCAL_DIR . 'includes/frontend/schema.php';
require_once BCAL_DIR . 'includes/frontend/ics.php';
require_once BCAL_DIR . 'includes/frontend/feed.php';
require_once BCAL_DIR . 'includes/frontend/extras.php';
require_once BCAL_DIR . 'includes/frontend/widgets.php';
require_once BCAL_DIR . 'includes/integrations/elementor.php';
require_once BCAL_DIR . 'includes/integrations/wpallimport.php';
require_once BCAL_DIR . 'includes/import/class-import.php';
require_once BCAL_DIR . 'includes/import/ics-parser.php';
require_once BCAL_DIR . 'includes/import/images.php';
require_once BCAL_DIR . 'includes/import/scraper.php';
require_once BCAL_DIR . 'includes/import/writer.php';
require_once BCAL_DIR . 'includes/import/source-tec.php';
require_once BCAL_DIR . 'includes/import/source-ics.php';
require_once BCAL_DIR . 'includes/import/source-fields.php';
require_once BCAL_DIR . 'includes/import/feeds.php';
require_once BCAL_DIR . 'includes/import/redirects.php';
require_once BCAL_DIR . 'includes/import/seo.php';
require_once BCAL_DIR . 'includes/abilities.php';

if ( is_admin() ) {
	require_once BCAL_DIR . 'includes/admin/admin.php';
	require_once BCAL_DIR . 'includes/admin/pickers.php';
	require_once BCAL_DIR . 'includes/admin/meta-box.php';
	require_once BCAL_DIR . 'includes/admin/term-fields.php';
	require_once BCAL_DIR . 'includes/admin/columns.php';
	require_once BCAL_DIR . 'includes/admin/settings.php';
	require_once BCAL_DIR . 'includes/admin/tools.php';
	require_once BCAL_DIR . 'includes/admin/import.php';
}

register_activation_hook( __FILE__, array( 'BCal_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'BCal_Install', 'deactivate' ) );

/**
 * Loads translations. Hooked early on init so labels registered later on
 * init are already translated.
 */
function bcal_load_textdomain() {
	bcal_load_translations( 'bearius-calendar', BCAL_DIR . 'languages/' );
}
add_action( 'init', 'bcal_load_textdomain', 0 );

/**
 * Loads one text domain. Language packs from WordPress.org come first,
 * the bundled files fill any gaps. When a different language is chosen
 * for the plugin screens, that language is served through the gettext
 * filters of this domain only, so other plugins and WordPress itself keep
 * the language of the user profile. Also used by the Pro add-on.
 *
 * @param string $domain Text domain.
 * @param string $dir    Folder with the bundled .mo files, trailing slash.
 */
function bcal_load_translations( $domain, $dir ) {
	$site   = determine_locale();
	$locale = bcal_admin_locale( $site, $domain );
	$file   = $domain . '-' . $locale . '.mo';

	if ( $locale === $site ) {
		// WordPress loads language packs on its own. A bundled file (used by
		// the add-on) is added after the language pack, so newer community
		// translations win.
		if ( 'en_US' !== $locale && is_readable( $dir . $file ) ) {
			load_textdomain( $domain, WP_LANG_DIR . '/plugins/' . $file, $locale );
			load_textdomain( $domain, $dir . $file, $locale );
		}
		return;
	}

	// Bundled file first (it carries the plural rules), a newer language
	// pack from WordPress.org on top.
	$mo = null;
	if ( 'en_US' !== $locale ) {
		foreach ( array( $dir . $file, WP_LANG_DIR . '/plugins/' . $file ) as $path ) {
			$one = new MO();
			if ( ! is_readable( $path ) || ! $one->import_from_file( $path ) ) {
				continue;
			}
			if ( $mo ) {
				$mo->merge_with( $one );
			} else {
				$mo = $one;
			}
		}
	}
	bcal_override_translations( $domain, $mo ? $mo : new MO() );

	add_filter( 'gettext_' . $domain, 'bcal_override_gettext', 10, 3 );
	add_filter( 'gettext_with_context_' . $domain, 'bcal_override_gettext_context', 10, 4 );
	add_filter( 'ngettext_' . $domain, 'bcal_override_ngettext', 10, 5 );
	add_filter( 'ngettext_with_context_' . $domain, 'bcal_override_ngettext_context', 10, 6 );
}

/**
 * Stores or returns the translations used for the plugin screens.
 *
 * @param string  $domain Text domain.
 * @param MO|null $mo     Translations to store.
 * @return MO|null
 */
function bcal_override_translations( $domain, $mo = null ) {
	static $store = array();
	if ( null !== $mo ) {
		$store[ $domain ] = $mo;
	}
	return isset( $store[ $domain ] ) ? $store[ $domain ] : null;
}

/**
 * Gettext filter for the plugin screen language.
 *
 * @param string $translation Translation.
 * @param string $text        Original.
 * @param string $domain      Text domain.
 * @return string
 */
function bcal_override_gettext( $translation, $text, $domain ) {
	$mo = bcal_override_translations( $domain );
	return $mo ? $mo->translate( $text ) : $translation;
}

/**
 * Gettext filter with context for the plugin screen language.
 *
 * @param string $translation Translation.
 * @param string $text        Original.
 * @param string $context     Context.
 * @param string $domain      Text domain.
 * @return string
 */
function bcal_override_gettext_context( $translation, $text, $context, $domain ) {
	$mo = bcal_override_translations( $domain );
	return $mo ? $mo->translate( $text, $context ) : $translation;
}

/**
 * Plural gettext filter for the plugin screen language.
 *
 * @param string $translation Translation.
 * @param string $single      Singular.
 * @param string $plural      Plural.
 * @param int    $number      Number.
 * @param string $domain      Text domain.
 * @return string
 */
function bcal_override_ngettext( $translation, $single, $plural, $number, $domain ) {
	$mo = bcal_override_translations( $domain );
	return $mo ? $mo->translate_plural( $single, $plural, $number ) : $translation;
}

/**
 * Plural gettext filter with context for the plugin screen language.
 *
 * @param string $translation Translation.
 * @param string $single      Singular.
 * @param string $plural      Plural.
 * @param int    $number      Number.
 * @param string $context     Context.
 * @param string $domain      Text domain.
 * @return string
 */
function bcal_override_ngettext_context( $translation, $single, $plural, $number, $context, $domain ) {
	$mo = bcal_override_translations( $domain );
	return $mo ? $mo->translate_plural( $single, $plural, $number, $context ) : $translation;
}

/**
 * Optional language for the plugin's admin screens (General tab).
 * Visitors always get the site language.
 *
 * @param string $locale Locale.
 * @param string $domain Text domain.
 * @return string
 */
function bcal_admin_locale( $locale, $domain ) {
	if ( ! in_array( $domain, array( 'bearius-calendar', 'bearius-calendar-pro' ), true ) || ! is_admin() || wp_doing_ajax() && ! empty( $_REQUEST['action'] ) && 'heartbeat' === $_REQUEST['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return $locale;
	}
	$saved = get_option( 'bcal_settings', array() );
	$lang  = is_array( $saved ) && ! empty( $saved['admin_language'] ) ? (string) $saved['admin_language'] : '';
	if ( '' === $lang ) {
		return $locale;
	}
	return ( 'en_US' === $lang || in_array( $lang, bcal_translation_locales(), true ) ) ? $lang : $locale;
}

/**
 * Locales with a translation of Bearius Calendar or its add-on on this
 * site: language packs from WordPress.org and files shipped with the
 * plugins.
 *
 * @return string[]
 */
function bcal_translation_locales() {
	static $locales = null;
	if ( null !== $locales ) {
		return $locales;
	}
	$locales = array();
	$dirs    = array( WP_LANG_DIR . '/plugins/', BCAL_DIR . 'languages/' );
	if ( defined( 'BCALP_DIR' ) ) {
		$dirs[] = BCALP_DIR . 'languages/';
	}
	foreach ( $dirs as $dir ) {
		$files = array_merge( (array) glob( $dir . 'bearius-calendar*.mo' ), (array) glob( $dir . 'bearius-calendar*.l10n.php' ) );
		foreach ( $files as $file ) {
			if ( preg_match( '/^bearius-calendar(?:-pro)?-([a-z]{2,3}(?:_[A-Z]{2})?(?:_[a-z0-9]+)?)\.(?:mo|l10n\.php)$/', wp_basename( (string) $file ), $match ) ) {
				$locales[ $match[1] ] = $match[1];
			}
		}
	}
	$locales = array_values( $locales );
	sort( $locales );
	return $locales;
}

add_action( 'plugins_loaded', array( 'BCal_Install', 'maybe_upgrade' ) );
add_action( 'init', array( 'BCal_Install', 'maybe_migrate_settings' ), 5 );
BCal_Index::init();
BCal_Ranges::init();
BCal_Import::init();
BCal_Abilities::register();
