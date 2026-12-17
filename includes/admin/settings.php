<?php
/**
 * Settings screen.
 *
 * Field definitions keep the positional format used since 1.0
 * (type, label, help, options or min, max) so add-ons can extend tabs
 * through the "bcal_settings_schema" filter. Optional named keys:
 * "suffix", "presets", "show_if" => array( key, values ), "stack".
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings tabs, their sections and fields.
 *
 * @return array
 */
function bcal_settings_schema() {
	$views = array();
	foreach ( bcal_views() as $key => $view ) {
		$views[ $key ] = $view['label'];
	}
	$layouts = array();
	foreach ( bcal_single_layouts() as $key => $layout ) {
		$layouts[ $key ] = $layout['label'];
	}
	$palettes = array();
	foreach ( bcal_palettes() as $key => $palette ) {
		$palettes[ $key ] = $palette['label'];
	}
	$palettes['custom'] = __( 'Custom', 'bearius-calendar' );

	$theme_colors = array( '' => __( '(choose a colour)', 'bearius-calendar' ) );
	foreach ( bcal_theme_palette() as $slug => $color ) {
		$theme_colors[ $slug ] = $color['name'];
	}
	$accent_sources = array( 'custom' => __( 'My colour', 'bearius-calendar' ) );
	if ( count( $theme_colors ) > 1 ) {
		$accent_sources['theme'] = __( 'Theme palette', 'bearius-calendar' );
	}

	$light_if = array( 'color_mode', array( 'auto', 'light' ) );
	$dark_if  = array( 'color_mode', array( 'auto', 'dark' ) );

	$device_views = array_merge( array( '' => __( 'Same as on computers', 'bearius-calendar' ) ), $views );
	$languages    = bcal_admin_language_choices();

	$tabs = array(
		'general'    => array(
			'label'    => __( 'General', 'bearius-calendar' ),
			'fields'   => array(
				'admin_language'   => array( 'select', __( 'Language of the plugin screens', 'bearius-calendar' ), __( 'Only the admin screens of this plugin. Visitors always see the site language.', 'bearius-calendar' ), $languages ),
				'slug'             => array( 'slug', __( 'Events', 'bearius-calendar' ), __( 'Archive and event addresses.', 'bearius-calendar' ) ),
				'slug_single'      => array( 'slug', __( 'Single event', 'bearius-calendar' ), __( 'Leave empty to use the same base as the archive.', 'bearius-calendar' ), 'optional' => true ),
				'slug_category'    => array( 'slug', __( 'Category', 'bearius-calendar' ), '' ),
				'slug_city'        => array( 'slug', __( 'City', 'bearius-calendar' ), '' ),
				'slug_venue'       => array( 'slug', __( 'Venue', 'bearius-calendar' ), '' ),
				'slug_organizer'   => array( 'slug', __( 'Organizer', 'bearius-calendar' ), '' ),
				'archive_title'    => array( 'text', __( 'Archive title', 'bearius-calendar' ), __( 'Leave empty for "Events calendar".', 'bearius-calendar' ) ),
				'per_page'         => array( 'number', __( 'Events per page', 'bearius-calendar' ), '', 1, 200 ),
				'default_view'        => array( 'select', __( 'Default view', 'bearius-calendar' ), __( 'On computers and wide screens.', 'bearius-calendar' ), $views ),
				'default_view_tablet' => array( 'select', __( 'Default view on tablets', 'bearius-calendar' ), __( 'Screens from 641 to 1024 px.', 'bearius-calendar' ), $device_views ),
				'default_view_phone'  => array( 'select', __( 'Default view on phones', 'bearius-calendar' ), __( 'Screens up to 640 px. A view picked by the visitor always wins.', 'bearius-calendar' ), array_merge( array( '' => __( 'Same as on tablets', 'bearius-calendar' ) ), $views ) ),
				'enabled_views'    => array( 'multicheck', __( 'Views visitors can switch to', 'bearius-calendar' ), '', $views ),
				'show_switcher'    => array( 'checkbox', __( 'View switcher', 'bearius-calendar' ), __( 'Buttons for changing the view above the calendar.', 'bearius-calendar' ) ),
				'show_filters'     => array( 'checkbox', __( 'Filters', 'bearius-calendar' ), __( 'Category chips plus city and period menus.', 'bearius-calendar' ) ),
				'months_back'      => array( 'number', __( 'Past months visitors can browse', 'bearius-calendar' ), __( '0 = back to the first event. The last month with events always ends the calendar.', 'bearius-calendar' ), 0, 600, 'suffix' => __( 'months', 'bearius-calendar' ) ),
				'default_duration' => array(
					'duration',
					__( 'Default duration', 'bearius-calendar' ),
					__( 'Used when an event has no end time of its own. An end time set on the event always wins. Changing this updates existing events in the background.', 'bearius-calendar' ),
					0,
					1440,
					'suffix'  => _x( 'min', 'minutes, short', 'bearius-calendar' ),
					'presets' => array( 0, 30, 45, 60, 90, 120, 180 ),
				),
				'currency'         => array( 'text', __( 'Default currency', 'bearius-calendar' ), __( 'ISO code, e.g. PLN or EUR.', 'bearius-calendar' ), 'short' => true ),
				'window_months'    => array( 'number', __( 'Repeat events this far ahead', 'bearius-calendar' ), __( 'Later dates are added automatically as time passes.', 'bearius-calendar' ), 1, 60, 'suffix' => __( 'months', 'bearius-calendar' ) ),
				'no_cache_lists'   => array( 'checkbox', __( 'Keep lists out of page cache', 'bearius-calendar' ), __( 'Lists stay current. Turn off if your cache is cleared often anyway.', 'bearius-calendar' ) ),
			),
			'sections' => array(
				'language' => array( __( 'Language', 'bearius-calendar' ), '', array( 'admin_language' ) ),
				'events'  => array( __( 'Events', 'bearius-calendar' ), __( 'Defaults for new and imported events.', 'bearius-calendar' ), array( 'default_duration', 'currency', 'window_months' ) ),
				'lists'   => array( __( 'Lists', 'bearius-calendar' ), __( 'What visitors see on the calendar pages.', 'bearius-calendar' ), array( 'default_view', 'default_view_tablet', 'default_view_phone', 'enabled_views', 'per_page', 'months_back', 'show_switcher', 'show_filters' ) ),
				'urls'    => array( __( 'Addresses', 'bearius-calendar' ), __( 'URL bases for events and their archives.', 'bearius-calendar' ), array( 'slug', 'slug_single', 'slug_category', 'slug_city', 'slug_venue', 'slug_organizer', 'archive_title' ) ),
				'caching' => array( __( 'Caching', 'bearius-calendar' ), '', array( 'no_cache_lists' ) ),
			),
		),
		'appearance' => array(
			'label'    => __( 'Appearance', 'bearius-calendar' ),
			'fields'   => array(
				'color_mode'        => array(
					'segmented',
					__( 'Colour mode', 'bearius-calendar' ),
					__( 'Automatic follows the light or dark version of the site: the theme switch, the system setting or the real page background. Light and Dark use one colour set everywhere. Theme makes the calendar transparent and uses the theme colours.', 'bearius-calendar' ),
					array(
						'auto'    => __( 'Automatic', 'bearius-calendar' ),
						'light'   => __( 'Light', 'bearius-calendar' ),
						'dark'    => __( 'Dark', 'bearius-calendar' ),
						'inherit' => __( 'Theme', 'bearius-calendar' ),
					),
				),
				'palette'           => array( 'palette', __( 'Colour preset', 'bearius-calendar' ), __( 'Choosing a preset fills all colours below. Adjust any of them afterwards.', 'bearius-calendar' ), $palettes ),
				'accent_source'     => array( 'segmented', __( 'Accent from', 'bearius-calendar' ), '', $accent_sources ),
				'theme_color'       => array( 'select', __( 'Theme colour', 'bearius-calendar' ), __( 'Follows the theme when its palette changes. The accent below is the fallback.', 'bearius-calendar' ), $theme_colors, 'show_if' => array( 'accent_source', array( 'theme' ) ) ),
				'accent'            => array( 'color', __( 'Accent', 'bearius-calendar' ), __( 'Buttons, day numbers and active filters.', 'bearius-calendar' ) ),
				'surface'           => array( 'color', __( 'Background', 'bearius-calendar' ), '', 'show_if' => $light_if ),
				'text'              => array( 'color', __( 'Text', 'bearius-calendar' ), '', 'show_if' => $light_if ),
				'muted'             => array( 'color', __( 'Secondary text', 'bearius-calendar' ), '', 'show_if' => $light_if ),
				'border'            => array( 'color', __( 'Lines', 'bearius-calendar' ), '', 'show_if' => $light_if ),
				'dark_accent'       => array( 'color', __( 'Accent', 'bearius-calendar' ), __( 'Ignored when the accent comes from the theme palette.', 'bearius-calendar' ), 'show_if' => $dark_if ),
				'dark_surface'      => array( 'color', __( 'Background', 'bearius-calendar' ), '', 'show_if' => $dark_if ),
				'dark_text'         => array( 'color', __( 'Text', 'bearius-calendar' ), '', 'show_if' => $dark_if ),
				'dark_muted'        => array( 'color', __( 'Secondary text', 'bearius-calendar' ), '', 'show_if' => $dark_if ),
				'dark_border'       => array( 'color', __( 'Lines', 'bearius-calendar' ), '', 'show_if' => $dark_if ),
				'radius'            => array( 'range', __( 'Corner radius', 'bearius-calendar' ), '', 0, 32, 'suffix' => 'px' ),
				'show_images'       => array( 'checkbox', __( 'Event images', 'bearius-calendar' ), __( 'Uses the featured image and only sizes that already exist for each file.', 'bearius-calendar' ) ),
				'fallback_tile'     => array( 'checkbox', __( 'Coloured tile without an image', 'bearius-calendar' ), __( 'Shows the category on an accent tile when an event has no image.', 'bearius-calendar' ) ),
				'fallback_image'    => array( 'image', __( 'Fallback image', 'bearius-calendar' ), __( 'For events without their own image. Used only in data for Google (Event structured data) and in previews when a link is shared, never on the calendar pages.', 'bearius-calendar' ) ),
				'limit_image_sizes' => array( 'checkbox', __( 'Only core image sizes for events', 'bearius-calendar' ), __( 'Skips extra sizes from the theme and other plugins for images uploaded to events. Saves disk space on large imports.', 'bearius-calendar' ) ),
			),
			'sections' => array(
				'mode'   => array( __( 'Colour mode', 'bearius-calendar' ), __( 'Text outside the calendar cards, such as the event title, description and headings, always uses the theme text colour. Every colour is checked against its background and corrected when it would be hard to read (WCAG AA).', 'bearius-calendar' ), array( 'color_mode' ) ),
				'preset' => array( __( 'Colours', 'bearius-calendar' ), '', array( 'palette' ) ),
				'accent' => array( __( 'Accent', 'bearius-calendar' ), '', array( 'accent_source', 'theme_color', 'accent' ) ),
				'light'  => array( __( 'Light colours', 'bearius-calendar' ), __( 'Cards, tiles, month cells and the ticket panel.', 'bearius-calendar' ), array( 'surface', 'text', 'muted', 'border' ) ),
				'dark'   => array( __( 'Dark colours', 'bearius-calendar' ), __( 'Cards, tiles, month cells and the ticket panel in dark mode.', 'bearius-calendar' ), array( 'dark_accent', 'dark_surface', 'dark_text', 'dark_muted', 'dark_border' ) ),
				'shape'  => array( __( 'Shape and images', 'bearius-calendar' ), '', array( 'radius', 'show_images', 'fallback_tile', 'fallback_image', 'limit_image_sizes' ) ),
			),
		),
		'single'     => array(
			'label'    => __( 'Event page', 'bearius-calendar' ),
			'fields'   => array(
				'single_layout' => array( 'select', __( 'Layout', 'bearius-calendar' ), '', $layouts ),
				'show_related'  => array( 'checkbox', __( 'More events at the same venue', 'bearius-calendar' ), '' ),
				'show_ics'      => array( 'checkbox', __( '"Add to calendar" button', 'bearius-calendar' ), '' ),
				'show_share'    => array( 'checkbox', __( '"Share" button', 'bearius-calendar' ), '' ),
				'sticky_bar'    => array( 'checkbox', __( 'Sticky ticket bar on phones', 'bearius-calendar' ), '' ),
				'show_map_link' => array( 'checkbox', __( '"Get directions" link', 'bearius-calendar' ), __( 'A plain link. Nothing is loaded from a map provider until a visitor clicks it.', 'bearius-calendar' ) ),
				'map_provider'  => array(
					'select',
					__( 'Directions open in', 'bearius-calendar' ),
					__( 'With Apple Maps, other devices get Google Maps.', 'bearius-calendar' ),
					array(
						'google'    => __( 'Google Maps', 'bearius-calendar' ),
						'apple_ios' => __( 'Apple Maps (iPhone, iPad)', 'bearius-calendar' ),
						'osm'       => __( 'OpenStreetMap', 'bearius-calendar' ),
					),
					'show_if' => array( 'show_map_link', array( '1' ) ),
				),
			),
			'sections' => array(
				'page' => array( __( 'Page', 'bearius-calendar' ), '', array( 'single_layout', 'show_related', 'show_ics', 'show_share', 'sticky_bar' ) ),
				'map'  => array( __( 'Directions', 'bearius-calendar' ), '', array( 'show_map_link', 'map_provider' ) ),
			),
		),
		'notice'     => array(
			'label'    => __( 'Affiliate notice', 'bearius-calendar' ),
			'fields'   => array(
				'notice_default'     => array( 'textarea', __( 'Default text', 'bearius-calendar' ), __( 'Used when there is no text for the current language. Leave empty to show nothing.', 'bearius-calendar' ) ),
				'notice_langs'       => array( 'langs', __( 'Text per language', 'bearius-calendar' ), __( 'Languages come from Polylang or WPML when active. You can also add a language code by hand.', 'bearius-calendar' ) ),
				'notice_position'    => array(
					'segmented',
					__( 'Position', 'bearius-calendar' ),
					'',
					array(
						'after_content' => __( 'Below the description', 'bearius-calendar' ),
						'near_ticket'   => __( 'Next to the ticket button', 'bearius-calendar' ),
						'both'          => __( 'Both', 'bearius-calendar' ),
					),
				),
				'notice_only_ticket' => array( 'checkbox', __( 'Only with a ticket link', 'bearius-calendar' ), __( 'Hide the notice on events without a ticket link.', 'bearius-calendar' ) ),
				'notice_lists'       => array(
					'segmented',
					__( 'On event lists', 'bearius-calendar' ),
					__( 'Once per list in the list and tiles views, only when the list has ticket buttons.', 'bearius-calendar' ),
					array(
						'top'    => __( 'Above the list', 'bearius-calendar' ),
						'bottom' => __( 'Below the list', 'bearius-calendar' ),
						'off'    => __( 'Hidden', 'bearius-calendar' ),
					),
				),
			),
			'sections' => array(
				'text'  => array( __( 'Text', 'bearius-calendar' ), __( 'A short note for visitors that ticket links may earn you a commission.', 'bearius-calendar' ), array( 'notice_default', 'notice_langs' ) ),
				'where' => array( __( 'Placement', 'bearius-calendar' ), '', array( 'notice_position', 'notice_only_ticket', 'notice_lists' ) ),
			),
		),
		'import'     => array(
			'label'    => __( 'Import', 'bearius-calendar' ),
			'render'   => 'bcal_render_import_tab',
			'fields'   => array(
				'import_max_image_mb' => array( 'number', __( 'Largest image to download', 'bearius-calendar' ), __( 'Larger files are skipped and listed in the import summary.', 'bearius-calendar' ), 1, 20, 'suffix' => 'MB' ),
				'import_images_day'   => array( 'number', __( 'Images per feed per day', 'bearius-calendar' ), __( 'Protects the server and the source site from bulk downloads.', 'bearius-calendar' ), 10, 5000 ),
				'import_media_hosts'  => array( 'textarea', __( 'Other addresses of your media library', 'bearius-calendar' ), __( 'One host per line, e.g. a CDN or offload bucket. Images from these hosts are matched to files already in the library instead of being downloaded again.', 'bearius-calendar' ) ),
			),
			'sections' => array(
				'import_media' => array( __( 'Images from imports', 'bearius-calendar' ), __( 'Limits for downloading images. Images already in your library are always reused.', 'bearius-calendar' ), array( 'import_max_image_mb', 'import_images_day', 'import_media_hosts' ) ),
			),
		),
		'advanced'   => array(
			'label'    => __( 'Advanced', 'bearius-calendar' ),
			'fields'   => array(
				'schema'              => array( 'checkbox', __( 'Event structured data', 'bearius-calendar' ), __( 'JSON-LD for search engines. Turn off if another plugin already outputs Event markup.', 'bearius-calendar' ) ),
				'rss_fields'          => array( 'checkbox', __( 'Dates and places in the RSS feed', 'bearius-calendar' ), '' ),
				'ics'                 => array( 'checkbox', __( 'Calendar files (.ics)', 'bearius-calendar' ), __( 'Download for single events and a feed for calendar apps.', 'bearius-calendar' ) ),
				'credit_link'         => array( 'checkbox', __( 'Show a "Powered by Bearius" link in the footer', 'bearius-calendar' ), __( 'A small link that helps others find the plugin. It is marked nofollow, so it passes no ranking signals. If several Bearius plugins have this switched on, the link still appears only once.', 'bearius-calendar' ) ),
				'delete_on_uninstall' => array( 'checkbox', __( 'Clean up when deleting the plugin', 'bearius-calendar' ), __( 'Removes settings and the date index. Events themselves are never deleted.', 'bearius-calendar' ) ),
			),
			'sections' => array(
				'data'    => array( __( 'Data output', 'bearius-calendar' ), '', array( 'schema', 'rss_fields', 'ics' ) ),
				'credit'   => array( __( 'Bearius link', 'bearius-calendar' ), __( 'Optional. Off unless you switch it on.', 'bearius-calendar' ), array( 'credit_link' ) ),
				'cleanup'  => array( __( 'Uninstall', 'bearius-calendar' ), '', array( 'delete_on_uninstall' ) ),
			),
		),
	);

	// The language choice only makes sense once a translation is installed.
	if ( count( $languages ) < 3 ) {
		unset( $tabs['general']['fields']['admin_language'] );
	}

	return apply_filters( 'bcal_settings_schema', $tabs );
}

/**
 * Choices for the language of the plugin screens: the profile language,
 * English and every installed translation.
 *
 * @return array locale => name
 */
function bcal_admin_language_choices() {
	$names = array(
		'cs_CZ' => 'Čeština',
		'da_DK' => 'Dansk',
		'de_DE' => 'Deutsch',
		'es_ES' => 'Español',
		'fr_FR' => 'Français',
		'it_IT' => 'Italiano',
		'hu_HU' => 'Magyar',
		'nl_NL' => 'Nederlands',
		'nb_NO' => 'Norsk bokmål',
		'pl_PL' => 'Polski',
		'pt_BR' => 'Português do Brasil',
		'pt_PT' => 'Português',
		'ro_RO' => 'Română',
		'sk_SK' => 'Slovenčina',
		'fi'    => 'Suomi',
		'sv_SE' => 'Svenska',
		'uk'    => 'Українська',
	);
	$choices = array(
		''      => __( 'Language of my profile', 'bearius-calendar' ),
		'en_US' => 'English',
	);
	foreach ( bcal_translation_locales() as $locale ) {
		$choices[ $locale ] = isset( $names[ $locale ] ) ? $names[ $locale ] : $locale;
	}
	return $choices;
}

add_action(
	'admin_menu',
	function () {
		add_submenu_page(
			'edit.php?post_type=' . BCAL_PT,
			__( 'Calendar settings', 'bearius-calendar' ),
			__( 'Settings', 'bearius-calendar' ),
			'manage_options',
			'bcal-settings',
			'bcal_render_settings_page'
		);
	}
);

add_action(
	'admin_init',
	function () {
		register_setting(
			'bcal_settings_group',
			'bcal_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => 'bcal_sanitize_settings',
				'default'           => array(),
			)
		);
	}
);

/**
 * Sanitizes one tab and merges it with the stored settings.
 *
 * @param mixed $input Submitted values.
 * @return array
 */
function bcal_sanitize_settings( $input ) {
	$current = get_option( 'bcal_settings', array() );
	$current = is_array( $current ) ? $current : array();
	$input   = is_array( $input ) ? $input : array();
	$schema  = bcal_settings_schema();
	$tab     = isset( $input['_tab'] ) ? sanitize_key( $input['_tab'] ) : '';

	$defaults = bcal_default_settings();

	if ( ! isset( $schema[ $tab ] ) ) {
		// Saved without a settings tab: updates made by the plugin itself and the
		// second pass WordPress runs when the option is first created. Every
		// known key is sanitized with the rules of its field, unknown keys are
		// dropped.
		if ( ! $input ) {
			return $current;
		}
		$fields = array();
		foreach ( $schema as $def ) {
			$fields = array_merge( $fields, $def['fields'] );
		}
		$clean = array();
		foreach ( $input as $key => $value ) {
			$key = (string) $key;
			if ( isset( $fields[ $key ] ) ) {
				$clean[ $key ] = bcal_sanitize_setting_field( $key, $fields[ $key ], $value, array(), $defaults );
			} elseif ( array_key_exists( $key, $defaults ) ) {
				$clean[ $key ] = is_array( $value ) ? map_deep( $value, 'sanitize_text_field' ) : sanitize_text_field( (string) $value );
			}
		}
		return $clean;
	}

	$before = bcal_settings();

	foreach ( $schema[ $tab ]['fields'] as $key => $field ) {
		$value           = isset( $input[ $key ] ) ? $input[ $key ] : null;
		$current[ $key ] = bcal_sanitize_setting_field( $key, $field, $value, $input, $defaults );
	}

	if ( 'general' === $tab ) {
		if ( ! in_array( $current['default_view'], (array) $current['enabled_views'], true ) ) {
			$current['enabled_views'][] = $current['default_view'];
		}
		$current['currency'] = bcal_sanitize_currency( $current['currency'] );
		foreach ( array( 'slug', 'slug_single', 'slug_category', 'slug_city', 'slug_venue', 'slug_organizer' ) as $slug_key ) {
			if ( $before[ $slug_key ] !== $current[ $slug_key ] ) {
				update_option( 'bcal_flush_rewrite', 1, false );
				break;
			}
		}
		if ( (int) $before['window_months'] !== (int) $current['window_months'] ) {
			wp_schedule_single_event( time() + 30, 'bcal_daily' );
		}
		if ( (int) $before['default_duration'] !== (int) $current['default_duration'] ) {
			BCal_Index::schedule_resync();
		}
	}

	return $current;
}

/**
 * Sanitizes one setting with the rules of its field type.
 *
 * @param string $key      Setting key.
 * @param array  $field    Field definition from the schema.
 * @param mixed  $value    Submitted value.
 * @param array  $input    All submitted values (for helper inputs).
 * @param array  $defaults Default settings.
 * @return mixed
 */
function bcal_sanitize_setting_field( $key, $field, $value, $input, $defaults ) {
	$type = $field[0];
	switch ( $type ) {
		case 'checkbox':
			return $value ? 1 : 0;
		case 'number':
		case 'range':
		case 'duration':
			$min = isset( $field[3] ) ? (int) $field[3] : 0;
			$max = isset( $field[4] ) ? (int) $field[4] : 9999;
			return max( $min, min( $max, (int) $value ) );
		case 'color':
			$color = bcal_normalize_hex( (string) $value );
			return $color ? $color : ( isset( $defaults[ $key ] ) ? $defaults[ $key ] : '' );
		case 'slug':
			$slug = sanitize_title( (string) $value );
			return ( '' !== $slug || ! empty( $field['optional'] ) ) ? $slug : $defaults[ $key ];
		case 'select':
		case 'segmented':
		case 'palette':
			$options = isset( $field[3] ) ? (array) $field[3] : array();
			$value = (string) $value;
			return array_key_exists( $value, $options ) ? $value : ( isset( $defaults[ $key ] ) ? $defaults[ $key ] : '' );
		case 'multicheck':
			$options = isset( $field[3] ) ? (array) $field[3] : array();
			return array_values( array_intersect( array_map( 'sanitize_key', (array) $value ), array_keys( $options ) ) );
		case 'textarea':
			return sanitize_textarea_field( (string) $value );
		case 'image':
			$image = absint( $value );
			return ( $image && wp_attachment_is_image( $image ) ) ? $image : 0;
		case 'langs':
			$langs = array();
			if ( is_array( $value ) ) {
				foreach ( $value as $lang => $text ) {
					$lang = sanitize_key( $lang );
					$text = sanitize_textarea_field( (string) $text );
					if ( '' !== $lang && '' !== $text ) {
						$langs[ $lang ] = $text;
					}
				}
			}
			$new_lang = isset( $input['_new_lang'] ) ? sanitize_key( $input['_new_lang'] ) : '';
			$new_text = isset( $input['_new_text'] ) ? sanitize_textarea_field( (string) $input['_new_text'] ) : '';
			if ( '' !== $new_lang && '' !== $new_text ) {
				$langs[ $new_lang ] = $new_text;
			}
			return $langs;
		default:
			return sanitize_text_field( (string) $value );
	}
}

/**
 * "show_if" attribute for a field row.
 *
 * @param array $field Field definition.
 * @return string
 */
function bcal_field_show_if( $field ) {
	if ( empty( $field['show_if'] ) || ! is_array( $field['show_if'] ) ) {
		return '';
	}
	list( $key, $values ) = $field['show_if'];
	return ' data-show-if="' . esc_attr( $key . ':' . implode( ',', (array) $values ) ) . '"';
}

/**
 * Whether a row starts hidden because of its "show_if" condition.
 *
 * @param array $field    Field definition.
 * @param array $settings Settings.
 * @return bool
 */
function bcal_field_hidden( $field, $settings ) {
	if ( empty( $field['show_if'] ) || ! is_array( $field['show_if'] ) ) {
		return false;
	}
	list( $key, $values ) = $field['show_if'];
	$current              = isset( $settings[ $key ] ) ? (string) $settings[ $key ] : '';
	return ! in_array( $current, array_map( 'strval', (array) $values ), true );
}

/**
 * Control markup for one field.
 *
 * @param string $key   Key.
 * @param array  $field Field definition.
 * @param mixed  $value Current value.
 */
function bcal_render_setting_field( $key, $field, $value ) {
	$name = 'bcal_settings[' . $key . ']';
	$id   = 'bcal-' . $key;

	switch ( $field[0] ) {
		case 'checkbox':
			printf(
				'<label class="bcal-switch"><input type="checkbox" id="%1$s" name="%2$s" value="1" role="switch" %3$s data-bcal-input="%4$s"><span class="bcal-switch__track" aria-hidden="true"></span><span class="screen-reader-text">%5$s</span></label>',
				esc_attr( $id ),
				esc_attr( $name ),
				checked( (bool) $value, true, false ),
				esc_attr( $key ),
				esc_html( $field[1] )
			);
			break;

		case 'number':
			echo '<span class="bcal-affix bcal-affix--num">';
			printf( '<input type="number" id="%1$s" name="%2$s" value="%3$s" min="%4$d" max="%5$d" data-bcal-input="%6$s">', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ), isset( $field[3] ) ? (int) $field[3] : 0, isset( $field[4] ) ? (int) $field[4] : 9999, esc_attr( $key ) );
			if ( ! empty( $field['suffix'] ) ) {
				echo '<span class="bcal-affix__txt">' . esc_html( $field['suffix'] ) . '</span>';
			}
			echo '</span>';
			break;

		case 'duration':
			echo '<div class="bcal-duration" data-bcal-duration>';
			echo '<span class="bcal-affix bcal-affix--num">';
			printf( '<input type="number" id="%1$s" name="%2$s" value="%3$s" min="%4$d" max="%5$d" step="5" data-bcal-input="%6$s">', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ), (int) $field[3], (int) $field[4], esc_attr( $key ) );
			echo '<span class="bcal-affix__txt">' . esc_html( $field['suffix'] ) . '</span></span>';
			echo '<span class="bcal-quick" role="group" aria-label="' . esc_attr__( 'Quick choice', 'bearius-calendar' ) . '">';
			foreach ( (array) $field['presets'] as $preset ) {
				$label = $preset ? bcal_duration_label( $preset ) : __( 'Off', 'bearius-calendar' );
				printf( '<button type="button" class="bcal-quick__btn%1$s" data-value="%2$d">%3$s</button>', (int) $value === (int) $preset ? ' is-active' : '', (int) $preset, esc_html( $label ) );
			}
			echo '</span></div>';
			break;

		case 'range':
			printf(
				'<span class="bcal-range"><input type="range" id="%1$s" name="%2$s" value="%3$s" min="%4$d" max="%5$d" data-bcal-input="%6$s"><output for="%1$s" data-bcal-range-out>%3$s</output><span class="bcal-range__suffix">%7$s</span></span>',
				esc_attr( $id ),
				esc_attr( $name ),
				esc_attr( (string) $value ),
				(int) $field[3],
				(int) $field[4],
				esc_attr( $key ),
				esc_html( isset( $field['suffix'] ) ? $field['suffix'] : '' )
			);
			break;

		case 'color':
			$hex = bcal_normalize_hex( (string) $value );
			printf(
				'<span class="bcal-color"><input type="color" class="bcal-color__swatch" value="%1$s" aria-label="%2$s" tabindex="-1" data-bcal-swatch><input type="text" id="%3$s" name="%4$s" value="%5$s" class="bcal-color__hex" maxlength="7" spellcheck="false" autocomplete="off" data-bcal-color="%6$s" data-bcal-input="%6$s"><span class="bcal-color__note" data-bcal-color-note hidden></span></span>',
				esc_attr( strtolower( $hex ? $hex : '#000000' ) ),
				/* translators: %s: field label */
				esc_attr( sprintf( __( 'Pick %s', 'bearius-calendar' ), $field[1] ) ),
				esc_attr( $id ),
				esc_attr( $name ),
				esc_attr( $hex ),
				esc_attr( $key )
			);
			break;

		case 'palette':
			$presets = bcal_palettes();
			echo '<div class="bcal-presets" role="radiogroup" aria-label="' . esc_attr( $field[1] ) . '">';
			foreach ( (array) $field[3] as $option => $label ) {
				$colors = isset( $presets[ $option ] ) ? $presets[ $option ] : null;
				echo '<label class="bcal-preset' . ( $colors ? '' : ' bcal-preset--custom' ) . '">';
				printf( '<input type="radio" name="%1$s" value="%2$s" %3$s data-bcal-preset="%2$s" data-bcal-input="%4$s">', esc_attr( $name ), esc_attr( $option ), checked( (string) $value, (string) $option, false ), esc_attr( $key ) );
				if ( $colors ) {
					printf(
						'<span class="bcal-preset__sample" aria-hidden="true"><span class="bcal-preset__half" style="background:%1$s;color:%2$s"><b style="color:%3$s">28</b><i style="background:%2$s"></i><i style="background:%4$s"></i><em style="background:%3$s"></em></span><span class="bcal-preset__half" style="background:%5$s;color:%6$s"><b style="color:%7$s">28</b><i style="background:%6$s"></i><i style="background:%8$s"></i><em style="background:%7$s"></em></span></span>',
						esc_attr( $colors['surface'] ),
						esc_attr( $colors['text'] ),
						esc_attr( $colors['accent'] ),
						esc_attr( $colors['muted'] ),
						esc_attr( $colors['dark_surface'] ),
						esc_attr( $colors['dark_text'] ),
						esc_attr( $colors['dark_accent'] ),
						esc_attr( $colors['dark_muted'] )
					);
				} else {
					echo '<span class="bcal-preset__sample bcal-preset__sample--custom" aria-hidden="true" data-bcal-custom-sample><span class="bcal-preset__half"><b>28</b><i></i><i></i><em></em></span><span class="bcal-preset__half"><b>28</b><i></i><i></i><em></em></span></span>';
				}
				echo '<span class="bcal-preset__name">' . esc_html( $label ) . '</span></label>';
			}
			echo '</div>';
			break;

		case 'image':
			$image_id  = absint( $value );
			$image_src = $image_id ? wp_get_attachment_image_url( $image_id, 'medium' ) : '';
			echo '<div class="bcal-imagefield" data-bcal-image>';
			printf( '<input type="hidden" id="%1$s" name="%2$s" value="%3$s" data-bcal-input="%4$s">', esc_attr( $id ), esc_attr( $name ), esc_attr( $image_id ? (string) $image_id : '' ), esc_attr( $key ) );
			echo '<span class="bcal-imagefield__preview"' . ( $image_src ? '' : ' hidden' ) . '><img src="' . esc_url( (string) $image_src ) . '" alt=""></span>';
			echo '<span class="bcal-imagefield__actions">';
			echo '<button type="button" class="button" data-bcal-image-pick data-title="' . esc_attr__( 'Fallback image', 'bearius-calendar' ) . '" data-button="' . esc_attr__( 'Use this image', 'bearius-calendar' ) . '">' . esc_html__( 'Choose image', 'bearius-calendar' ) . '</button> ';
			echo '<button type="button" class="button-link button-link-delete" data-bcal-image-clear' . ( $image_id ? '' : ' hidden' ) . '>' . esc_html__( 'Remove', 'bearius-calendar' ) . '</button>';
			echo '</span></div>';
			break;

		case 'select':
			echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" class="bcal-select" data-bcal-input="' . esc_attr( $key ) . '">';
			foreach ( (array) $field[3] as $option => $label ) {
				echo '<option value="' . esc_attr( $option ) . '"' . selected( (string) $value, (string) $option, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select>';
			break;

		case 'segmented':
			echo '<span class="bcal-seg" role="radiogroup" aria-label="' . esc_attr( $field[1] ) . '">';
			foreach ( (array) $field[3] as $option => $label ) {
				printf(
					'<label class="bcal-seg__opt"><input type="radio" name="%1$s" value="%2$s" %3$s data-bcal-input="%4$s"><span>%5$s</span></label>',
					esc_attr( $name ),
					esc_attr( $option ),
					checked( (string) $value, (string) $option, false ),
					esc_attr( $key ),
					esc_html( $label )
				);
			}
			echo '</span>';
			break;

		case 'multicheck':
			echo '<span class="bcal-chipset">';
			foreach ( (array) $field[3] as $option => $label ) {
				printf(
					'<label class="bcal-chipset__opt"><input type="checkbox" name="%1$s[]" value="%2$s" %3$s data-bcal-input="%4$s"><span>%5$s</span></label>',
					esc_attr( $name ),
					esc_attr( $option ),
					checked( in_array( $option, (array) $value, true ), true, false ),
					esc_attr( $key ),
					esc_html( $label )
				);
			}
			echo '</span>';
			break;

		case 'slug':
			$host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
			printf(
				'<span class="bcal-affix bcal-affix--slug"><span class="bcal-affix__txt">%1$s/</span><input type="text" id="%2$s" name="%3$s" value="%4$s" spellcheck="false" data-bcal-input="%5$s"><span class="bcal-affix__txt">/</span></span>',
				esc_html( (string) $host ),
				esc_attr( $id ),
				esc_attr( $name ),
				esc_attr( (string) $value ),
				esc_attr( $key )
			);
			break;

		case 'textarea':
			printf( '<textarea id="%1$s" name="%2$s" rows="3" class="bcal-textarea" data-bcal-input="%4$s">%3$s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( (string) $value ), esc_attr( $key ) );
			break;

		case 'langs':
			$value = (array) $value;
			echo '<div class="bcal-langs">';
			foreach ( bcal_site_languages() as $lang ) {
				printf(
					'<div class="bcal-langs__row"><label class="bcal-langs__code" for="%1$s">%2$s</label><textarea id="%1$s" name="%3$s[%2$s]" rows="2" class="bcal-textarea" data-bcal-input="%5$s">%4$s</textarea></div>',
					esc_attr( $id . '-' . $lang ),
					esc_html( $lang ),
					esc_attr( $name ),
					esc_textarea( isset( $value[ $lang ] ) ? (string) $value[ $lang ] : '' ),
					esc_attr( $key )
				);
			}
			printf(
				'<div class="bcal-langs__row bcal-langs__row--new"><input type="text" name="bcal_settings[_new_lang]" placeholder="%1$s" class="bcal-langs__code bcal-input" aria-label="%2$s" data-bcal-input="%4$s"><textarea name="bcal_settings[_new_text]" rows="2" class="bcal-textarea" aria-label="%3$s" data-bcal-input="%4$s"></textarea></div>',
				esc_attr__( 'e.g. de', 'bearius-calendar' ),
				esc_attr__( 'New language code', 'bearius-calendar' ),
				esc_attr__( 'Text for the new language', 'bearius-calendar' ),
				esc_attr( $key )
			);
			echo '</div>';
			break;

		default:
			printf(
				'<input type="text" id="%1$s" name="%2$s" value="%3$s" class="bcal-input%4$s" data-bcal-input="%5$s">',
				esc_attr( $id ),
				esc_attr( $name ),
				esc_attr( (string) $value ),
				! empty( $field['short'] ) ? ' bcal-input--short' : '',
				esc_attr( $key )
			);
	}
}

/**
 * One settings row.
 *
 * @param string $key      Key.
 * @param array  $field    Field definition.
 * @param array  $settings Settings.
 */
function bcal_render_setting_row( $key, $field, $settings ) {
	$value   = isset( $settings[ $key ] ) ? $settings[ $key ] : '';
	$type    = $field[0];
	$stack   = in_array( $type, array( 'palette', 'langs', 'textarea' ), true ) || ! empty( $field['stack'] );
	$labeled = in_array( $type, array( 'text', 'number', 'duration', 'range', 'color', 'select', 'slug', 'textarea' ), true );
	$classes = 'bcal-field bcal-field--' . $type . ( $stack ? ' bcal-field--stack' : '' );

	echo wp_kses( '<div class="' . esc_attr( $classes ) . '"' . bcal_field_show_if( $field ) . ( bcal_field_hidden( $field, $settings ) ? ' hidden' : '' ) . '>', bcal_kses_html() );
	echo '<div class="bcal-field__label">';
	if ( $labeled ) {
		echo '<label for="bcal-' . esc_attr( $key ) . '">' . esc_html( $field[1] ) . '</label>';
	} elseif ( 'checkbox' === $type ) {
		echo '<label for="bcal-' . esc_attr( $key ) . '" aria-hidden="true">' . esc_html( $field[1] ) . '</label>';
	} else {
		echo '<span class="bcal-field__name">' . esc_html( $field[1] ) . '</span>';
	}
	if ( ! empty( $field[2] ) ) {
		echo '<p class="bcal-field__help">' . esc_html( $field[2] ) . '</p>';
	}
	echo '</div><div class="bcal-field__control">';
	bcal_render_setting_field( $key, $field, $value );
	echo '</div></div>';
}

/**
 * Groups the fields of a tab into sections. Fields that no section lists
 * (for example added by an add-on) end up in a final "More" section.
 *
 * @param array $def Tab definition.
 * @return array key => array( title, description, fields )
 */
function bcal_settings_sections( $def ) {
	$sections = array();
	$used     = array();
	if ( ! empty( $def['sections'] ) ) {
		foreach ( $def['sections'] as $key => $section ) {
			$fields = array();
			foreach ( (array) $section[2] as $field_key ) {
				if ( isset( $def['fields'][ $field_key ] ) ) {
					$fields[]           = $field_key;
					$used[ $field_key ] = true;
				}
			}
			if ( $fields ) {
				$sections[ $key ] = array( $section[0], $section[1], $fields );
			}
		}
	}
	$rest = array_diff( array_keys( $def['fields'] ), array_keys( $used ) );
	if ( $rest ) {
		$sections['more'] = array( __( 'More options', 'bearius-calendar' ), '', array_values( $rest ) );
	}
	return $sections;
}

/**
 * Live preview for the appearance tab. Uses the real front-end classes.
 */
function bcal_render_preview() {
	$ts = time();
	?>
	<aside class="bcal-preview" data-bcal-preview aria-label="<?php esc_attr_e( 'Preview', 'bearius-calendar' ); ?>">
		<div class="bcal-preview__head">
			<h2 class="bcal-preview__title"><?php esc_html_e( 'Preview', 'bearius-calendar' ); ?></h2>
			<span class="bcal-mini-seg" role="group" aria-label="<?php esc_attr_e( 'Preview mode', 'bearius-calendar' ); ?>" data-bcal-preview-modes>
				<button type="button" class="is-active" data-bcal-preview-mode="light" aria-pressed="true"><?php echo wp_kses( bcal_admin_icon( 'sun' ), bcal_kses_svg() ); ?><span><?php esc_html_e( 'Light page', 'bearius-calendar' ); ?></span></button>
				<button type="button" data-bcal-preview-mode="dark" aria-pressed="false"><?php echo wp_kses( bcal_admin_icon( 'moon' ), bcal_kses_svg() ); ?><span><?php esc_html_e( 'Dark page', 'bearius-calendar' ); ?></span></button>
			</span>
		</div>
		<div class="bcal-preview__stage" data-bcal-preview-stage>
			<div class="bcal bcal-preview__root" data-bcal-preview-root>
				<div class="bcal-preview__page">
					<h3 class="bcal-preview__page-title"><?php esc_html_e( 'Evening jazz concert', 'bearius-calendar' ); ?></h3>
					<p class="bcal-s__meta"><span class="bcal-meta"><?php echo wp_kses( bcal_icon( 'pin' ), bcal_kses_svg() ); ?><?php esc_html_e( 'Main Hall', 'bearius-calendar' ); ?></span><span class="bcal-meta"><?php echo wp_kses( bcal_icon( 'clock' ), bcal_kses_svg() ); ?><?php echo esc_html( wp_date( (string) get_option( 'time_format' ), strtotime( 'today 19:30' ) ) ); ?></span></p>
					<div class="bcal-s__content"><p><?php esc_html_e( 'Text on the page uses the theme colours.', 'bearius-calendar' ); ?> <a href="#" tabindex="-1"><?php esc_html_e( 'Link in the description', 'bearius-calendar' ); ?></a></p></div>
				</div>
				<div class="bcal-toolbar">
					<nav class="bcal-switcher" aria-hidden="true">
						<a class="bcal-switcher__item is-active" href="#" tabindex="-1"><?php esc_html_e( 'List', 'bearius-calendar' ); ?></a>
						<a class="bcal-switcher__item" href="#" tabindex="-1"><?php esc_html_e( 'Month', 'bearius-calendar' ); ?></a>
						<a class="bcal-switcher__item" href="#" tabindex="-1"><?php esc_html_e( 'Tiles', 'bearius-calendar' ); ?></a>
					</nav>
				</div>
				<div class="bcal-filters">
					<nav class="bcal-chips" aria-hidden="true">
						<a class="bcal-chip is-active" href="#" tabindex="-1"><?php esc_html_e( 'All', 'bearius-calendar' ); ?></a>
						<a class="bcal-chip" href="#" tabindex="-1"><?php esc_html_e( 'Concerts', 'bearius-calendar' ); ?></a>
						<a class="bcal-chip" href="#" tabindex="-1"><?php esc_html_e( 'Theatre', 'bearius-calendar' ); ?></a>
					</nav>
				</div>
				<div class="bcal-list bcal-preview__list">
					<div class="bcal-day__head">
						<span class="bcal-day__num"><?php echo esc_html( wp_date( 'j', $ts ) ); ?></span>
						<span class="bcal-day__label">
							<span class="bcal-day__weekday"><?php echo esc_html( bcal_ucfirst( wp_date( 'l', $ts ) ) ); ?></span>
							<span class="bcal-day__month"><?php echo esc_html( bcal_month_after_day( $ts ) ); ?></span>
						</span>
					</div>
					<div class="bcal-preview__row">
						<div class="bcal-preview__time"><?php echo esc_html( wp_date( (string) get_option( 'time_format' ), strtotime( 'today 19:30' ) ) ); ?></div>
						<div class="bcal-preview__body">
							<h3 class="bcal-row__title"><a href="#" tabindex="-1"><?php esc_html_e( 'Evening jazz concert', 'bearius-calendar' ); ?></a></h3>
							<p class="bcal-row__meta"><span class="bcal-meta"><?php echo wp_kses( bcal_icon( 'pin' ), bcal_kses_svg() ); ?><?php esc_html_e( 'Main Hall', 'bearius-calendar' ); ?></span><span class="bcal-tag"><?php esc_html_e( 'Concerts', 'bearius-calendar' ); ?></span></p>
						</div>
						<div class="bcal-preview__side">
							<span class="bcal-price"><?php echo esc_html( bcal_price_label( '60', (string) bcal_opt( 'currency' ) ) ); ?></span>
							<a class="bcal-btn bcal-btn--primary" href="#" tabindex="-1"><?php esc_html_e( 'Buy tickets', 'bearius-calendar' ); ?></a>
							<a class="bcal-btn bcal-btn--outline" href="#" tabindex="-1"><?php esc_html_e( 'Details', 'bearius-calendar' ); ?></a>
						</div>
					</div>
				</div>
				<div class="bcal-dates bcal-preview__dates">
					<ul class="bcal-dates__grid" role="list">
						<?php for ( $i = 0; $i < 4; $i++ ) : ?>
							<?php $day = $ts + $i * DAY_IN_SECONDS; ?>
							<li><a class="bcal-date<?php echo 0 === $i ? ' is-current' : ''; ?>" href="#" tabindex="-1">
								<span class="bcal-date__wd"><?php echo esc_html( wp_date( 'D', $day ) ); ?></span>
								<span class="bcal-date__day"><?php echo esc_html( wp_date( 'j', $day ) ); ?> <small><?php echo esc_html( wp_date( 'M', $day ) ); ?></small></span>
								<span class="bcal-date__time"><?php echo esc_html( wp_date( (string) get_option( 'time_format' ), strtotime( 'today 19:30' ) ) ); ?></span>
							</a></li>
						<?php endfor; ?>
					</ul>
				</div>
			</div>
		</div>
		<ul class="bcal-checks" data-bcal-checks aria-live="polite"></ul>
	</aside>
	<?php
}

/**
 * Settings page.
 */
function bcal_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$schema   = bcal_settings_schema();
	$tabs     = array_keys( $schema );
	$tabs[]   = 'tools';
	$tab      = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$tab      = in_array( $tab, $tabs, true ) ? $tab : 'general';
	$settings = bcal_settings( true );
	$base     = admin_url( 'edit.php?post_type=' . BCAL_PT . '&page=bcal-settings' );
	$icons    = array(
		'general'    => 'general',
		'appearance' => 'appearance',
		'single'     => 'single',
		'notice'     => 'notice',
		'import'     => 'import',
		'advanced'   => 'advanced',
	);

	echo '<div class="wrap bcal-admin bcal-admin--' . esc_attr( $tab ) . '">';
	echo wp_kses( '<header class="bcal-admin__head">' . bcal_admin_mark(), bcal_kses_html() );
	echo '<div class="bcal-admin__titles"><h1 class="bcal-admin__title">Bearius Calendar</h1><p class="bcal-admin__sub">' . esc_html__( 'Calendar settings', 'bearius-calendar' ) . '</p></div>';
	echo '<span class="bcal-admin__ver">' . esc_html( BCAL_VERSION ) . '</span></header>';
	echo '<hr class="wp-header-end">';
	settings_errors();

	echo '<div class="bcal-admin__layout"><nav class="bcal-nav" aria-label="' . esc_attr__( 'Settings sections', 'bearius-calendar' ) . '">';
	foreach ( $schema as $key => $def ) {
		$icon = isset( $icons[ $key ] ) ? $icons[ $key ] : 'options';
		echo wp_kses( '<a class="bcal-nav__item' . ( $key === $tab ? ' is-active' : '' ) . '" href="' . esc_url( add_query_arg( 'tab', $key, $base ) ) . '"' . ( $key === $tab ? ' aria-current="page"' : '' ) . '>' . bcal_admin_icon( $icon ) . '<span>' . esc_html( $def['label'] ) . '</span></a>', bcal_kses_html() );
	}
	echo wp_kses( '<a class="bcal-nav__item' . ( 'tools' === $tab ? ' is-active' : '' ) . '" href="' . esc_url( add_query_arg( 'tab', 'tools', $base ) ) . '"' . ( 'tools' === $tab ? ' aria-current="page"' : '' ) . '>' . bcal_admin_icon( 'tools' ) . '<span>' . esc_html__( 'Tools', 'bearius-calendar' ) . '</span></a>', bcal_kses_html() );
	echo '</nav><div class="bcal-admin__main">';

	if ( 'tools' === $tab ) {
		bcal_render_tools_tab();
		echo '</div></div></div>';
		return;
	}

	if ( ! empty( $schema[ $tab ]['render'] ) && is_callable( $schema[ $tab ]['render'] ) ) {
		call_user_func( $schema[ $tab ]['render'] );
	}

	echo '<form method="post" action="options.php" class="bcal-form" data-bcal-settings>';
	settings_fields( 'bcal_settings_group' );
	echo '<input type="hidden" name="bcal_settings[_tab]" value="' . esc_attr( $tab ) . '">';

	if ( 'appearance' === $tab ) {
		echo '<div class="bcal-appearance"><div class="bcal-appearance__fields">';
	}

	foreach ( bcal_settings_sections( $schema[ $tab ] ) as $section_key => $section ) {
		// A section whose rows are all hidden by their conditions starts hidden too.
		$all_hidden = true;
		foreach ( $section[2] as $key ) {
			if ( ! bcal_field_hidden( $schema[ $tab ]['fields'][ $key ], $settings ) ) {
				$all_hidden = false;
				break;
			}
		}
		echo '<section class="bcal-sec" id="bcal-sec-' . esc_attr( $section_key ) . '"' . ( $all_hidden ? ' hidden' : '' ) . '>';
		echo '<div class="bcal-sec__intro"><h2 class="bcal-sec__title">' . esc_html( $section[0] ) . '</h2>';
		if ( $section[1] ) {
			echo '<p class="bcal-sec__desc">' . esc_html( $section[1] ) . '</p>';
		}
		echo '</div><div class="bcal-sec__panel">';
		foreach ( $section[2] as $key ) {
			bcal_render_setting_row( $key, $schema[ $tab ]['fields'][ $key ], $settings );
		}
		echo '</div></section>';
	}

	if ( 'appearance' === $tab ) {
		echo '</div>';
		bcal_render_preview();
		echo '</div>';
	}

	echo '<div class="bcal-savebar" data-bcal-savebar><span class="bcal-savebar__state" data-bcal-savebar-state>' . esc_html__( 'Changes apply to the whole site.', 'bearius-calendar' ) . '</span>';
	echo '<button type="submit" class="bcal-button bcal-button--primary">' . esc_html__( 'Save changes', 'bearius-calendar' ) . '</button></div>';
	echo '</form></div></div></div>';
}
