<?php
/**
 * Import screen (Settings > Import) and its form handlers.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Address of the Import screen.
 *
 * @param array $args Query arguments.
 * @return string
 */
function bcal_import_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'edit.php?post_type=' . BCAL_PT . '&page=bcal-settings&tab=import' ) );
}

/**
 * Select with terms of a taxonomy.
 *
 * @param string $name     Field name.
 * @param string $taxonomy Taxonomy.
 * @param int    $selected Selected term ID.
 * @param string $none     Label of the empty option.
 * @param string $id       Element ID.
 */
function bcal_import_term_select( $name, $taxonomy, $selected, $none, $id = '' ) {
	$terms = get_terms(
		array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'number'     => 500,
			'orderby'    => 'name',
		)
	);
	echo '<select name="' . esc_attr( $name ) . '"' . ( $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '><option value="0">' . esc_html( $none ) . '</option>';
	if ( ! is_wp_error( $terms ) ) {
		foreach ( $terms as $term ) {
			echo '<option value="' . (int) $term->term_id . '"' . selected( (int) $selected, (int) $term->term_id, false ) . '>' . esc_html( $term->name ) . '</option>';
		}
	}
	echo '</select>';
}

/**
 * Switch row.
 *
 * @param string $name    Field name.
 * @param bool   $checked Checked.
 * @param string $label   Label.
 * @param string $help    Help text.
 * @param string $attrs   Extra attributes of the input.
 */
function bcal_import_switch( $name, $checked, $label, $help = '', $attrs = '' ) {
	$id = 'bcal-' . md5( $name );
	echo '<div class="bcal-field bcal-field--checkbox"><div class="bcal-field__label"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
	if ( $help ) {
		echo '<p class="bcal-field__help">' . esc_html( $help ) . '</p>';
	}
	echo wp_kses( '</div><div class="bcal-field__control"><label class="bcal-switch"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1" role="switch"' . checked( $checked, true, false ) . ' ' . $attrs . '><span class="bcal-switch__track" aria-hidden="true"></span></label></div></div>', bcal_kses_html() );
}

/**
 * Segmented choice row.
 *
 * @param string $name    Field name.
 * @param string $value   Current value.
 * @param array  $options value => label.
 * @param string $label   Label.
 * @param string $help    Help text.
 */
function bcal_import_seg( $name, $value, $options, $label, $help = '' ) {
	echo '<div class="bcal-field bcal-field--segmented"><div class="bcal-field__label"><span class="bcal-field__name">' . esc_html( $label ) . '</span>';
	if ( $help ) {
		echo '<p class="bcal-field__help">' . esc_html( $help ) . '</p>';
	}
	echo '</div><div class="bcal-field__control"><span class="bcal-seg" role="radiogroup">';
	foreach ( $options as $key => $text ) {
		echo '<label class="bcal-seg__opt"><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $key ) . '"' . checked( (string) $value, (string) $key, false ) . '><span>' . esc_html( $text ) . '</span></label>';
	}
	echo '</span></div></div>';
}

/**
 * Options shared by one-time imports and subscriptions.
 *
 * @param array  $o       Current values.
 * @param string $context once|feed.
 */
function bcal_import_option_fields( $o, $context ) {
	$o = array_merge( BCal_Import_ICS::defaults(), (array) $o );

	echo '<div class="bcal-sec__panel">';
	bcal_import_seg(
		'bcal_opt[status_new]',
		$o['status_new'],
		array(
			'publish' => __( 'Publish', 'bearius-calendar' ),
			'pending' => __( 'Pending review', 'bearius-calendar' ),
			'draft'   => __( 'Draft', 'bearius-calendar' ),
		),
		__( 'New events', 'bearius-calendar' )
	);
	if ( 'feed' === $context ) {
		bcal_import_seg(
			'bcal_opt[on_removed]',
			$o['on_removed'],
			array(
				'keep'      => __( 'Keep', 'bearius-calendar' ),
				'draft'     => __( 'Move to drafts', 'bearius-calendar' ),
				'cancelled' => __( 'Mark as cancelled', 'bearius-calendar' ),
			),
			__( 'Event disappears from the source', 'bearius-calendar' ),
			__( 'Only future events within the dates the source still covers are affected.', 'bearius-calendar' )
		);
	}

	echo '<div class="bcal-field"><div class="bcal-field__label"><label for="bcal-imp-cat">' . esc_html__( 'Default category', 'bearius-calendar' ) . '</label><p class="bcal-field__help">' . esc_html__( 'For events without a category in the source.', 'bearius-calendar' ) . '</p></div><div class="bcal-field__control">';
	bcal_import_term_select( 'bcal_opt[default_category]', 'bcal_category', (int) $o['default_category'], __( '(none)', 'bearius-calendar' ), 'bcal-imp-cat' );
	echo '</div></div>';

	echo '<div class="bcal-field"><div class="bcal-field__label"><label for="bcal-imp-city">' . esc_html__( 'Default city', 'bearius-calendar' ) . '</label><p class="bcal-field__help">' . esc_html__( 'When the city cannot be recognised from the location.', 'bearius-calendar' ) . '</p></div><div class="bcal-field__control">';
	bcal_import_term_select( 'bcal_opt[default_city]', 'bcal_city', (int) $o['default_city'], __( '(none)', 'bearius-calendar' ), 'bcal-imp-city' );
	echo '</div></div>';

	bcal_import_seg(
		'bcal_opt[cat_new]',
		$o['cat_new'],
		array(
			'create' => __( 'Add them', 'bearius-calendar' ),
			'skip'   => __( 'Skip them', 'bearius-calendar' ),
		),
		__( 'Categories that do not exist yet', 'bearius-calendar' ),
		__( 'Existing categories are matched by name and aliases first.', 'bearius-calendar' )
	);
	echo '</div>';

	// Images.
	$rights  = isset( $o['rights'] ) && is_array( $o['rights'] ) ? $o['rights'] : array();
	$granted = ! empty( $rights['time'] );
	echo '<div class="bcal-sec__panel" data-bcal-images-panel>';
	bcal_import_switch( 'bcal_opt[images]', ! empty( $o['images'] ) && $granted, __( 'Download images', 'bearius-calendar' ), __( 'Images already in your media library are always reused, without downloading.', 'bearius-calendar' ), 'data-bcal-images-toggle' );

	echo '<div class="bcal-rights" data-bcal-rights' . ( ! empty( $o['images'] ) && $granted ? '' : ' hidden' ) . ' data-confirmed="' . ( $granted ? '1' : '0' ) . '">';
	echo wp_kses( bcal_admin_icon( 'shield' ), bcal_kses_svg() );
	echo '<div class="bcal-rights__body">';
	if ( $granted ) {
		$user = get_userdata( (int) $rights['user'] );
		echo '<p class="bcal-rights__done">' . esc_html(
			sprintf(
				/* translators: 1: user name, 2: date, 3: website address */
				__( 'Rights confirmed by %1$s on %2$s for %3$s.', 'bearius-calendar' ),
				$user ? $user->display_name : '#' . (int) $rights['user'],
				wp_date( (string) get_option( 'date_format' ), (int) $rights['time'] ),
				isset( $rights['host'] ) ? $rights['host'] : ''
			)
		) . '</p>';
	} else {
		echo '<label class="bcal-rights__check"><input type="checkbox" name="bcal_opt[rights_confirm]" value="1" data-bcal-rights-check> <span>' . esc_html__( 'I confirm that I have the right to publish images from this source (my own material, a licence or the permission of the owner).', 'bearius-calendar' ) . '</span></label>';
		echo '<p class="bcal-rights__note">' . esc_html__( 'Your name, the date and the source address are saved with the confirmation. The plugin cannot check the rights itself.', 'bearius-calendar' ) . '</p>';
	}
	echo '</div></div>';

	bcal_import_switch( 'bcal_opt[credit]', ! empty( $o['credit'] ), __( 'Caption with the source', 'bearius-calendar' ), __( 'Adds "Source: domain" to each downloaded image.', 'bearius-calendar' ) );
	bcal_import_switch( 'bcal_opt[enrich]', ! empty( $o['enrich'] ), __( 'Fill in details from event pages', 'bearius-calendar' ), __( 'Reads the event page linked in the calendar: image, price, ticket link, address, organizer and status. Only empty fields are filled.', 'bearius-calendar' ) );
	bcal_import_switch( 'bcal_opt[keep_images]', ! empty( $o['keep_images'] ), __( 'Keep images inside descriptions', 'bearius-calendar' ), __( 'Off: images loaded from other servers are removed from descriptions. They can track your visitors.', 'bearius-calendar' ) );
	echo '</div>';

	// Search engines and filters.
	echo '<div class="bcal-sec__panel">';
	bcal_import_seg(
		'bcal_opt[seo]',
		$o['seo'],
		array(
			'none'      => __( 'Index normally', 'bearius-calendar' ),
			'canonical' => __( 'Canonical to the original', 'bearius-calendar' ),
			'noindex'   => __( 'Do not index', 'bearius-calendar' ),
		),
		__( 'Search engines', 'bearius-calendar' ),
		__( 'For events copied from other websites, pointing to the original avoids duplicate content.', 'bearius-calendar' )
	);
	bcal_import_switch( 'bcal_opt[show_source]', ! empty( $o['show_source'] ), __( 'Show the source on the event page', 'bearius-calendar' ), __( 'A "Source: domain" link under the dates.', 'bearius-calendar' ) );
	bcal_import_switch( 'bcal_opt[past]', ! empty( $o['past'] ), __( 'Import past events too', 'bearius-calendar' ) );

	echo '<div class="bcal-field"><div class="bcal-field__label"><label for="bcal-imp-inc">' . esc_html__( 'Only events with these words', 'bearius-calendar' ) . '</label><p class="bcal-field__help">' . esc_html__( 'Comma or new line separated. Empty imports everything.', 'bearius-calendar' ) . '</p></div><div class="bcal-field__control"><textarea id="bcal-imp-inc" name="bcal_opt[include]" rows="2" class="bcal-textarea">' . esc_textarea( (string) $o['include'] ) . '</textarea></div></div>';
	echo '<div class="bcal-field"><div class="bcal-field__label"><label for="bcal-imp-exc">' . esc_html__( 'Skip events with these words', 'bearius-calendar' ) . '</label></div><div class="bcal-field__control"><textarea id="bcal-imp-exc" name="bcal_opt[exclude]" rows="2" class="bcal-textarea">' . esc_textarea( (string) $o['exclude'] ) . '</textarea></div></div>';
	echo '</div>';
}

/**
 * Reads options posted by the forms.
 *
 * @param array $in Raw input.
 * @return array
 */
function bcal_import_read_options( $in ) {
	$in   = is_array( $in ) ? $in : array();
	$pick = function ( $key, $allowed, $default ) use ( $in ) {
		$value = isset( $in[ $key ] ) ? sanitize_key( (string) $in[ $key ] ) : '';
		return in_array( $value, $allowed, true ) ? $value : $default;
	};
	$term = function ( $key, $taxonomy ) use ( $in ) {
		$id = isset( $in[ $key ] ) ? absint( $in[ $key ] ) : 0;
		return ( $id && term_exists( $id, $taxonomy ) ) ? $id : 0;
	};

	return array(
		'status_new'       => $pick( 'status_new', array( 'publish', 'pending', 'draft' ), 'publish' ),
		'on_removed'       => $pick( 'on_removed', array( 'keep', 'draft', 'cancelled' ), 'keep' ),
		'images'           => empty( $in['images'] ) ? 0 : 1,
		'credit'           => empty( $in['credit'] ) ? 0 : 1,
		'enrich'           => empty( $in['enrich'] ) ? 0 : 1,
		'keep_images'      => empty( $in['keep_images'] ) ? 0 : 1,
		'seo'              => $pick( 'seo', array( 'none', 'canonical', 'noindex' ), 'none' ),
		'show_source'      => empty( $in['show_source'] ) ? 0 : 1,
		'past'             => empty( $in['past'] ) ? 0 : 1,
		'default_category' => $term( 'default_category', 'bcal_category' ),
		'default_city'     => $term( 'default_city', 'bcal_city' ),
		'cat_new'          => $pick( 'cat_new', array( 'create', 'skip' ), 'create' ),
		'include'          => isset( $in['include'] ) ? sanitize_textarea_field( (string) $in['include'] ) : '',
		'exclude'          => isset( $in['exclude'] ) ? sanitize_textarea_field( (string) $in['exclude'] ) : '', // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Keyword filter for imported events, not a query argument.
	);
}

/**
 * Notices after form actions.
 */
function bcal_import_notices() {
	$code = isset( $_GET['bcal_msg'] ) ? sanitize_key( wp_unslash( $_GET['bcal_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( '' === $code ) {
		return;
	}
	$messages = array(
		'started'      => array( 'success', __( 'Import started. It runs in the background, you can leave this page.', 'bearius-calendar' ) ),
		'tec_none'     => array( 'error', __( 'No data from The Events Calendar was found.', 'bearius-calendar' ) ),
		'file_error'   => array( 'error', __( 'The file could not be used. Choose an .ics calendar file up to 20 MB.', 'bearius-calendar' ) ),
		'url_error'    => array( 'error', __( 'Enter a valid calendar address (https:// or webcal://).', 'bearius-calendar' ) ),
		'rights'       => array( 'error', __( 'To download images, confirm that you have the right to publish them.', 'bearius-calendar' ) ),
		'feed_saved'   => array( 'success', __( 'Subscription saved.', 'bearius-calendar' ) ),
		'feed_started' => array( 'success', __( 'Subscription saved. The first import has started.', 'bearius-calendar' ) ),
		'feed_deleted' => array( 'success', __( 'Subscription removed.', 'bearius-calendar' ) ),
		'feed_busy'    => array( 'warning', __( 'This subscription is already being imported.', 'bearius-calendar' ) ),
		'control'      => array( 'success', __( 'Done.', 'bearius-calendar' ) ),
	);
	if ( isset( $messages[ $code ] ) ) {
		echo '<div class="notice notice-' . esc_attr( $messages[ $code ][0] ) . ' is-dismissible"><p>' . esc_html( $messages[ $code ][1] ) . '</p></div>';
	}
}

/**
 * Import tab.
 */
function bcal_render_import_tab() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	bcal_import_notices();

	echo '<div class="bcal-import" data-bcal-import>';

	$feed_id = isset( $_GET['feed'] ) ? sanitize_key( wp_unslash( $_GET['feed'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( '' !== $feed_id ) {
		bcal_render_feed_editor( $feed_id );
		bcal_render_import_history();
		echo '</div>';
		return;
	}

	bcal_render_import_history();
	bcal_render_import_tec();
	bcal_render_import_ics();
	bcal_render_import_feeds();
	echo '</div>';
}

/**
 * Section header.
 *
 * @param string $title Title.
 * @param string $desc  Description.
 * @param string $icon  Icon.
 */
function bcal_import_section_head( $title, $desc, $icon ) {
	echo wp_kses( '<div class="bcal-sec__intro"><h2 class="bcal-sec__title"><span class="bcal-sec__icon">' . bcal_admin_icon( $icon ) . '</span>' . esc_html( $title ) . '</h2>', bcal_kses_html() );
	if ( $desc ) {
		echo '<p class="bcal-sec__desc">' . esc_html( $desc ) . '</p>';
	}
	echo '</div>';
}

/**
 * The Events Calendar card.
 */
function bcal_render_import_tec() {
	$info = BCal_Import_TEC::detect();

	echo '<section class="bcal-sec" id="bcal-sec-tec">';
	bcal_import_section_head( __( 'From The Events Calendar', 'bearius-calendar' ), __( 'Events are converted in place: addresses, images, comments and SEO data stay. The original data is not changed, so the conversion can be undone.', 'bearius-calendar' ), 'import' );
	echo '<div class="bcal-sec__body">';

	if ( ! $info['events'] && ! $info['venues'] && ! $info['organizers'] ) {
		echo '<div class="bcal-sec__panel bcal-sec__panel--pad"><p class="bcal-empty-note">';
		echo $info['converted'] ? esc_html( sprintf( /* translators: %d: number of events */ _n( '%d event was converted from The Events Calendar.', '%d events were converted from The Events Calendar.', $info['converted'], 'bearius-calendar' ), $info['converted'] ) ) : esc_html__( 'No data from The Events Calendar was found on this site.', 'bearius-calendar' );
		echo '</p></div></div></section>';
		return;
	}

	$stats = array(
		array( $info['events'], __( 'Events', 'bearius-calendar' ) ),
		array( $info['recurring'] + $info['occurrence'], __( 'Recurring or series dates', 'bearius-calendar' ) ),
		array( $info['images'], __( 'With an image', 'bearius-calendar' ) ),
		array( $info['venues'], __( 'Venues', 'bearius-calendar' ) ),
		array( $info['organizers'], __( 'Organizers', 'bearius-calendar' ) ),
		array( $info['categories'], __( 'Categories', 'bearius-calendar' ) ),
	);
	echo '<div class="bcal-sec__panel"><div class="bcal-stats bcal-stats--six">';
	foreach ( $stats as $stat ) {
		echo '<div class="bcal-stats__item"><span class="bcal-stats__num">' . esc_html( number_format_i18n( $stat[0] ) ) . '</span><span class="bcal-stats__label">' . esc_html( $stat[1] ) . '</span></div>';
	}
	echo '</div>';

	$notes = array();
	if ( $info['active'] ) {
		$notes[] = array( 'warn', __( 'The Events Calendar is active. Deactivate it after the conversion so both plugins do not use the same addresses.', 'bearius-calendar' ) );
	}
	if ( $info['listed'] ) {
		/* translators: %d: number of events */
		$notes[] = array( 'info', sprintf( _n( '%d repeat rule is not supported: its dates will be saved as a list of dates.', '%d repeat rules are not supported: their dates will be saved as lists of dates.', $info['listed'], 'bearius-calendar' ), $info['listed'] ) );
	}
	if ( $info['occurrence'] ) {
		$notes[] = array( 'info', __( 'Older recurring series store every date as a separate post. Their dates are added to the main event; the separate posts are left untouched.', 'bearius-calendar' ) );
	}
	if ( $info['tagged'] ) {
		$notes[] = array( 'info', __( 'Tags stay in the database but are not shown for events.', 'bearius-calendar' ) );
	}
	if ( $info['converted'] ) {
		/* translators: %d: number of events */
		$notes[] = array( 'info', sprintf( _n( '%d event was already converted earlier.', '%d events were already converted earlier.', $info['converted'], 'bearius-calendar' ), $info['converted'] ) );
	}
	foreach ( $notes as $note ) {
		echo wp_kses( '<div class="bcal-callout bcal-callout--' . esc_attr( $note[0] ) . '">' . bcal_admin_icon( 'warn' === $note[0] ? 'alert' : 'check' ) . '<p>' . esc_html( $note[1] ) . '</p></div>', bcal_kses_html() );
	}
	echo '</div>';

	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="bcal-import-form" data-bcal-confirm="' . esc_attr__( 'Start the conversion? It runs in the background and can be undone afterwards.', 'bearius-calendar' ) . '">';
	echo '<input type="hidden" name="action" value="bcal_import_tec">';
	wp_nonce_field( 'bcal_import_tec' );
	echo '<div class="bcal-sec__panel">';
	bcal_import_switch( 'use_slugs', true, __( 'Keep the addresses of The Events Calendar', 'bearius-calendar' ), __( 'Sets the calendar URL bases so event links stay the same. Pages of venues, organizers, categories and calendar views redirect to their new addresses.', 'bearius-calendar' ), 'data-bcal-slugs-toggle' );
	echo '<div class="bcal-field" data-bcal-slugs><div class="bcal-field__label"><span class="bcal-field__name">' . esc_html__( 'Addresses', 'bearius-calendar' ) . '</span></div><div class="bcal-field__control bcal-slugpair">';
	$host = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
	echo '<label><span>' . esc_html__( 'Calendar', 'bearius-calendar' ) . '</span><span class="bcal-affix bcal-affix--slug"><span class="bcal-affix__txt">' . esc_html( $host ) . '/</span><input type="text" name="slug_archive" value="' . esc_attr( $info['slugs']['archive'] ) . '" spellcheck="false"><span class="bcal-affix__txt">/</span></span></label>';
	echo '<label><span>' . esc_html__( 'Single event', 'bearius-calendar' ) . '</span><span class="bcal-affix bcal-affix--slug"><span class="bcal-affix__txt">' . esc_html( $host ) . '/</span><input type="text" name="slug_single" value="' . esc_attr( $info['slugs']['single'] ) . '" spellcheck="false"><span class="bcal-affix__txt">/…</span></span></label>';
	echo '</div></div>';
	bcal_import_switch( 'website_to_ticket', true, __( 'Event website becomes the ticket link', 'bearius-calendar' ), __( 'The Events Calendar has one "Event website" field; it is usually the ticket or registration page.', 'bearius-calendar' ) );
	echo '</div>';
	echo wp_kses( '<div class="bcal-formbar"><button type="submit" class="bcal-button bcal-button--primary">' . bcal_admin_icon( 'import' ) . esc_html( sprintf( /* translators: %s: number of events */ _n( 'Convert %s event', 'Convert %s events', $info['events'], 'bearius-calendar' ), number_format_i18n( $info['events'] ) ) ) . '</button></div>', bcal_kses_html() );
	echo '</form></div></section>';
}

/**
 * One-time .ics import.
 */
function bcal_render_import_ics() {
	echo '<section class="bcal-sec" id="bcal-sec-ics">';
	bcal_import_section_head( __( 'Import an .ics calendar', 'bearius-calendar' ), __( 'A calendar file or address, imported once. Running the same calendar again updates events instead of adding them twice.', 'bearius-calendar' ), 'when' );
	echo '<div class="bcal-sec__body">';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" enctype="multipart/form-data" class="bcal-import-form" data-bcal-ics-form>';
	echo '<input type="hidden" name="action" value="bcal_import_ics">';
	wp_nonce_field( 'bcal_import_ics' );

	echo '<div class="bcal-sec__panel">';
	bcal_import_seg(
		'source',
		'url',
		array(
			'url'  => __( 'Calendar address', 'bearius-calendar' ),
			'file' => __( 'File from my computer', 'bearius-calendar' ),
		),
		__( 'Source', 'bearius-calendar' )
	);
	echo '<div class="bcal-field" data-bcal-src="url"><div class="bcal-field__label"><label for="bcal-imp-url">' . esc_html__( 'Address', 'bearius-calendar' ) . '</label></div><div class="bcal-field__control"><input type="url" id="bcal-imp-url" name="url" class="bcal-input" placeholder="https://… / webcal://…" inputmode="url"></div></div>';
	echo '<div class="bcal-field" data-bcal-src="file" hidden><div class="bcal-field__label"><label for="bcal-imp-file">' . esc_html__( 'File', 'bearius-calendar' ) . '</label><p class="bcal-field__help">' . esc_html__( '.ics file, up to 20 MB.', 'bearius-calendar' ) . '</p></div><div class="bcal-field__control"><input type="file" id="bcal-imp-file" name="bcal_file" accept=".ics,.ical,.ifb,text/calendar"></div></div>';
	echo '</div>';

	echo '<details class="bcal-more"><summary>' . esc_html__( 'Import options', 'bearius-calendar' ) . '</summary>';
	bcal_import_option_fields( BCal_Import_ICS::defaults(), 'once' );
	echo '</details>';

	echo wp_kses( '<div class="bcal-formbar"><button type="submit" class="bcal-button bcal-button--primary">' . bcal_admin_icon( 'import' ) . esc_html__( 'Import', 'bearius-calendar' ) . '</button></div>', bcal_kses_html() );
	echo '</form></div></section>';
}

/**
 * Subscriptions list.
 */
function bcal_render_import_feeds() {
	$feeds     = BCal_Import_Feeds::all();
	$intervals = BCal_Import_Feeds::intervals();

	echo '<section class="bcal-sec" id="bcal-sec-feeds">';
	bcal_import_section_head( __( 'Subscriptions', 'bearius-calendar' ), __( 'Calendars checked on a schedule: new events are added and changed ones updated. Fields you edit by hand are never overwritten.', 'bearius-calendar' ), 'feed' );
	echo '<div class="bcal-sec__body"><div class="bcal-sec__panel">';

	if ( ! $feeds ) {
		echo '<p class="bcal-empty-note bcal-empty-note--pad">' . esc_html__( 'No subscriptions yet.', 'bearius-calendar' ) . '</p>';
	} else {
		echo '<ul class="bcal-feeds" role="list">';
		foreach ( $feeds as $feed ) {
			$state = (array) $feed['state'];
			$host  = (string) wp_parse_url( $feed['url'], PHP_URL_HOST );
			$name  = '' !== $feed['name'] ? $feed['name'] : $host;
			echo '<li class="bcal-feed' . ( $feed['enabled'] ? '' : ' is-off' ) . '">';
			echo wp_kses( '<span class="bcal-feed__icon">' . bcal_admin_icon( 'feed' ) . '</span>', bcal_kses_html() );
			echo '<span class="bcal-feed__main"><a class="bcal-feed__name" href="' . esc_url( bcal_import_url( array( 'feed' => $feed['id'] ) ) ) . '">' . esc_html( $name ) . '</a>';
			echo '<span class="bcal-feed__meta">' . esc_html( $host ) . ' · ' . esc_html( isset( $intervals[ $feed['interval'] ] ) ? $intervals[ $feed['interval'] ][1] : '' ) . '</span></span>';

			echo '<span class="bcal-feed__state">';
			if ( ! $feed['enabled'] ) {
				echo '<span class="bcal-badge">' . esc_html__( 'Paused', 'bearius-calendar' ) . '</span>';
			} elseif ( ! empty( $state['error'] ) ) {
				echo '<span class="bcal-badge bcal-badge--cancelled" title="' . esc_attr( $state['error'] ) . '">' . esc_html__( 'Last check failed', 'bearius-calendar' ) . '</span>';
			} elseif ( ! empty( $state['last_ok'] ) ) {
				/* translators: %s: time ago such as "5 minutes" */
				echo wp_kses( '<span class="bcal-feed__ok">' . bcal_admin_icon( 'check' ) . esc_html( sprintf( __( 'Checked %s ago', 'bearius-calendar' ), human_time_diff( (int) $state['last_ok'] ) ) ) . '</span>', bcal_kses_html() );
			} else {
				echo '<span class="bcal-feed__meta">' . esc_html__( 'Not checked yet', 'bearius-calendar' ) . '</span>';
			}
			echo '</span>';

			echo '<span class="bcal-feed__actions">';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="bcal_feed_sync"><input type="hidden" name="id" value="' . esc_attr( $feed['id'] ) . '">';
			wp_nonce_field( 'bcal_feed_sync' );
			echo wp_kses( '<button type="submit" class="bcal-button bcal-button--small">' . bcal_admin_icon( 'repeat' ) . esc_html__( 'Check now', 'bearius-calendar' ) . '</button></form>', bcal_kses_html() );
			echo '<a class="bcal-button bcal-button--small" href="' . esc_url( bcal_import_url( array( 'feed' => $feed['id'] ) ) ) . '">' . esc_html__( 'Settings', 'bearius-calendar' ) . '</a>';
			echo '</span></li>';
		}
		echo '</ul>';
	}
	echo wp_kses( '</div><div class="bcal-formbar"><a class="bcal-button bcal-button--primary" href="' . esc_url( bcal_import_url( array( 'feed' => 'new' ) ) ) . '">' . bcal_admin_icon( 'plus' ) . esc_html__( 'Add subscription', 'bearius-calendar' ) . '</a></div>', bcal_kses_html() );
	echo '</div></section>';
}

/**
 * Subscription editor.
 *
 * @param string $feed_id Subscription ID or "new".
 */
function bcal_render_feed_editor( $feed_id ) {
	$feed      = 'new' === $feed_id ? BCal_Import_Feeds::defaults() : BCal_Import_Feeds::get( $feed_id );
	$intervals = BCal_Import_Feeds::intervals();
	if ( ! $feed ) {
		echo '<p>' . esc_html__( 'This subscription does not exist.', 'bearius-calendar' ) . '</p>';
		return;
	}

	echo '<p class="bcal-back"><a href="' . esc_url( bcal_import_url() ) . '">← ' . esc_html__( 'All import options', 'bearius-calendar' ) . '</a></p>';
	echo '<section class="bcal-sec">';
	bcal_import_section_head( 'new' === $feed_id ? __( 'New subscription', 'bearius-calendar' ) : __( 'Subscription settings', 'bearius-calendar' ), __( 'Paste the calendar address (.ics or webcal). The first import starts when you save.', 'bearius-calendar' ), 'feed' );
	echo '<div class="bcal-sec__body">';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="bcal-import-form">';
	echo '<input type="hidden" name="action" value="bcal_feed_save"><input type="hidden" name="id" value="' . esc_attr( 'new' === $feed_id ? '' : $feed_id ) . '">';
	wp_nonce_field( 'bcal_feed_save' );

	echo '<div class="bcal-sec__panel">';
	echo '<div class="bcal-field"><div class="bcal-field__label"><label for="bcal-feed-name">' . esc_html__( 'Name', 'bearius-calendar' ) . '</label><p class="bcal-field__help">' . esc_html__( 'Only for you, e.g. "Culture centre".', 'bearius-calendar' ) . '</p></div><div class="bcal-field__control"><input type="text" id="bcal-feed-name" name="name" class="bcal-input" value="' . esc_attr( $feed['name'] ) . '"></div></div>';
	echo '<div class="bcal-field"><div class="bcal-field__label"><label for="bcal-feed-url">' . esc_html__( 'Calendar address', 'bearius-calendar' ) . '</label></div><div class="bcal-field__control"><input type="url" id="bcal-feed-url" name="url" class="bcal-input" required value="' . esc_attr( $feed['url'] ) . '" placeholder="https://… / webcal://…"></div></div>';
	echo '<div class="bcal-field"><div class="bcal-field__label"><label for="bcal-feed-int">' . esc_html__( 'Check', 'bearius-calendar' ) . '</label>';
	if ( ! empty( $feed['state']['refresh'] ) ) {
		/* translators: %s: interval as written by the source, such as PT6H */
		echo '<p class="bcal-field__help">' . esc_html( sprintf( __( 'The source suggests: %s', 'bearius-calendar' ), $feed['state']['refresh'] ) ) . '</p>';
	}
	echo '</div><div class="bcal-field__control"><select id="bcal-feed-int" name="interval">';
	foreach ( $intervals as $key => $interval ) {
		echo '<option value="' . esc_attr( $key ) . '"' . selected( $feed['interval'], $key, false ) . '>' . esc_html( $interval[1] ) . '</option>';
	}
	echo '</select></div></div>';
	bcal_import_switch( 'enabled', ! empty( $feed['enabled'] ), __( 'Active', 'bearius-calendar' ), __( 'Paused subscriptions are not checked.', 'bearius-calendar' ) );
	echo '</div>';

	bcal_import_option_fields( $feed, 'feed' );

	// Category mapping.
	$seen = isset( $feed['state']['seen_cats'] ) ? (array) $feed['state']['seen_cats'] : array();
	if ( $seen ) {
		$map   = (array) $feed['cat_map'];
		$terms = get_terms(
			array(
				'taxonomy'   => 'bcal_category',
				'hide_empty' => false,
				'number'     => 500,
				'orderby'    => 'name',
			)
		);
		echo '<div class="bcal-sec__panel"><div class="bcal-field bcal-field--stack"><div class="bcal-field__label"><span class="bcal-field__name">' . esc_html__( 'Categories of this calendar', 'bearius-calendar' ) . '</span><p class="bcal-field__help">' . esc_html__( '"Automatic" matches by name and aliases, or adds the category when allowed above.', 'bearius-calendar' ) . '</p></div><div class="bcal-field__control"><div class="bcal-catmap">';
		foreach ( $seen as $name => $count ) {
			$norm   = bcal_normalize_name( $name );
			$choice = isset( $map[ $norm ] ) ? (string) $map[ $norm ] : 'auto';
			echo '<label class="bcal-catmap__row"><span class="bcal-catmap__name">' . esc_html( $name ) . ' <small>' . esc_html( number_format_i18n( (int) $count ) ) . '</small></span><select name="catmap[' . esc_attr( $norm ) . ']">';
			echo '<option value="auto"' . selected( $choice, 'auto', false ) . '>' . esc_html__( 'Automatic', 'bearius-calendar' ) . '</option>';
			echo '<option value="skip"' . selected( $choice, 'skip', false ) . '>' . esc_html__( 'Ignore this category', 'bearius-calendar' ) . '</option>';
			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					echo '<option value="' . (int) $term->term_id . '"' . selected( $choice, (string) $term->term_id, false ) . '>→ ' . esc_html( $term->name ) . '</option>';
				}
			}
			echo '</select></label>';
		}
		echo '</div></div></div></div>';
	}

	echo '<div class="bcal-formbar"><button type="submit" class="bcal-button bcal-button--primary">' . esc_html__( 'Save subscription', 'bearius-calendar' ) . '</button></div>';
	echo '</form>';

	if ( 'new' !== $feed_id ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="bcal-danger" data-bcal-confirm="' . esc_attr__( 'Remove this subscription?', 'bearius-calendar' ) . '">';
		echo '<input type="hidden" name="action" value="bcal_feed_delete"><input type="hidden" name="id" value="' . esc_attr( $feed_id ) . '">';
		wp_nonce_field( 'bcal_feed_delete' );
		echo '<label class="bcal-danger__check"><input type="checkbox" name="purge" value="1"> ' . esc_html__( 'Also delete the events imported from it', 'bearius-calendar' ) . '</label>';
		echo wp_kses( '<button type="submit" class="bcal-button bcal-button--danger">' . bcal_admin_icon( 'trash' ) . esc_html__( 'Remove subscription', 'bearius-calendar' ) . '</button></form>', bcal_kses_html() );
	}
	echo '</div></section>';
}

/**
 * Import history with progress, summaries and actions.
 */
function bcal_render_import_history() {
	// Quiet subscription checks: only the latest one per subscription is shown.
	$sessions = array();
	$quiet    = array();
	foreach ( BCal_Import::sessions( true ) as $session ) {
		if ( 'approved' === $session['status'] && in_array( $session['message'], array( 'no_changes', 'not_modified' ), true ) ) {
			if ( isset( $quiet[ $session['feed'] ] ) ) {
				continue;
			}
			$quiet[ $session['feed'] ] = true;
		}
		$sessions[] = $session;
	}
	$sessions = array_slice( $sessions, 0, 15 );
	if ( ! $sessions ) {
		return;
	}
	$counts   = BCal_Import::count_labels();
	$warnings = BCal_Import::warning_labels();
	$active   = false;

	echo '<section class="bcal-sec" id="bcal-sec-history">';
	bcal_import_section_head( __( 'Imports', 'bearius-calendar' ), __( 'Imports run in the background in small batches. Until you approve an import, everything it added or changed can be undone.', 'bearius-calendar' ), 'repeat' );
	echo '<div class="bcal-sec__body"><ul class="bcal-sessions" role="list">';

	foreach ( $sessions as $session ) {
		$state   = BCal_Import::public_state( $session );
		$running = in_array( $session['status'], array( 'queued', 'running', 'undoing', 'paused' ), true );
		$active  = $active || in_array( $session['status'], array( 'queued', 'running', 'undoing' ), true );
		$icon    = 'tec' === $session['source'] ? 'import' : ( '' !== $session['feed'] ? 'feed' : 'when' );

		echo '<li class="bcal-session is-' . esc_attr( $session['status'] ) . '" data-bcal-session="' . esc_attr( $session['id'] ) . '" data-status="' . esc_attr( $session['status'] ) . '">';
		echo wp_kses( '<div class="bcal-session__head"><span class="bcal-session__icon">' . bcal_admin_icon( $icon ) . '</span>', bcal_kses_html() );
		echo '<span class="bcal-session__title"><strong>' . esc_html( $session['label'] ) . '</strong><span>' . esc_html( wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), (int) $session['created'] ) ) . '</span></span>';
		echo '<span class="bcal-session__status" data-bcal-s-label>' . esc_html( $state['label'] ) . '</span></div>';

		if ( $running ) {
			echo '<div class="bcal-session__progress"><div class="bcal-progress"><span data-bcal-s-bar style="width:' . (int) $state['percent'] . '%"></span></div>';
			echo '<span class="bcal-session__phase"><span data-bcal-s-phase>' . esc_html( $state['phase'] ) . '</span> <span data-bcal-s-num>' . ( $state['total'] ? esc_html( number_format_i18n( $state['done'] ) . ' / ' . number_format_i18n( $state['total'] ) ) : '' ) . '</span></span></div>';
		}

		if ( 'not_modified' === $session['message'] ) {
			echo '<p class="bcal-session__msg">' . esc_html__( 'The calendar has not changed since the last check.', 'bearius-calendar' ) . '</p>';
		} elseif ( 'no_changes' === $session['message'] ) {
			echo '<p class="bcal-session__msg">' . esc_html__( 'Checked: no new or changed events.', 'bearius-calendar' ) . '</p>';
		} elseif ( 'failed' === $session['status'] && $session['message'] ) {
			echo '<p class="bcal-session__msg is-error">' . esc_html( $session['message'] ) . '</p>';
		}

		if ( 'undone' === $session['status'] ) {
			/* translators: 1: number of removed items, 2: number of kept items */
			echo '<p class="bcal-session__msg">' . esc_html( sprintf( __( 'Undone: %1$d events restored or removed, %2$d kept because they were edited.', 'bearius-calendar' ), (int) ( isset( $session['undo']['removed'] ) ? $session['undo']['removed'] : 0 ), (int) ( isset( $session['undo']['kept'] ) ? $session['undo']['kept'] : 0 ) ) ) . '</p>';
		}

		$shown = array();
		foreach ( $counts as $key => $label ) {
			if ( ! empty( $session['counts'][ $key ] ) ) {
				$shown[] = '<li><span>' . esc_html( $label ) . '</span><strong>' . esc_html( number_format_i18n( (int) $session['counts'][ $key ] ) ) . '</strong></li>';
			}
		}
		if ( $shown ) {
			echo wp_kses( '<ul class="bcal-session__counts" role="list">' . implode( '', $shown ) . '</ul>', bcal_kses_html() );
		}

		if ( $session['warnings'] ) {
			$total = 0;
			foreach ( $session['warnings'] as $warning ) {
				$total += (int) $warning['count'];
			}
			/* translators: %d: number of notes */
			echo wp_kses( '<details class="bcal-session__warnings"><summary>' . bcal_admin_icon( 'alert' ) . esc_html( sprintf( _n( '%d note', '%d notes', $total, 'bearius-calendar' ), $total ) ) . '</summary><ul role="list">', bcal_kses_html() );
			foreach ( $session['warnings'] as $code => $warning ) {
				echo '<li><span class="bcal-session__wlabel">' . esc_html( isset( $warnings[ $code ] ) ? $warnings[ $code ] : $code ) . '</span> <strong>' . esc_html( number_format_i18n( (int) $warning['count'] ) ) . '</strong>';
				if ( ! empty( $warning['samples'] ) ) {
					echo '<span class="bcal-session__samples">' . esc_html( implode( ' · ', $warning['samples'] ) ) . '</span>';
				}
				echo '</li>';
			}
			echo '</ul></details>';
		}

		// Actions.
		$actions = array();
		if ( in_array( $session['status'], array( 'queued', 'running', 'undoing' ), true ) ) {
			$actions[] = array( 'pause', __( 'Pause', 'bearius-calendar' ), 'pause', '' );
		}
		if ( 'paused' === $session['status'] ) {
			$actions[] = array( 'resume', __( 'Resume', 'bearius-calendar' ), 'play', '' );
		}
		$paused_undo = 'paused' === $session['status'] && isset( $session['undo']['paused_from'] ) && 'undoing' === $session['undo']['paused_from'];
		if ( in_array( $session['status'], array( 'queued', 'running' ), true ) || ( 'paused' === $session['status'] && ! $paused_undo ) ) {
			$actions[] = array( 'cancel', __( 'Stop', 'bearius-calendar' ), 'close', __( 'Stop this import? What was imported so far stays and can be undone.', 'bearius-calendar' ) );
		}
		if ( in_array( $session['status'], array( 'done', 'cancelled', 'failed' ), true ) ) {
			$actions[] = array( 'undo', __( 'Undo', 'bearius-calendar' ), 'undo', __( 'Undo this import? Everything it added is removed and converted events go back to where they came from.', 'bearius-calendar' ) );
			$actions[] = array( 'approve', __( 'Approve', 'bearius-calendar' ), 'check', __( 'Approve this import? It can no longer be undone afterwards.', 'bearius-calendar' ) );
		}
		if ( $actions ) {
			echo '<div class="bcal-session__actions">';
			foreach ( $actions as $action ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $action[3] ? ' data-bcal-confirm="' . esc_attr( $action[3] ) . '"' : '' ) . '>';
				echo '<input type="hidden" name="action" value="bcal_import_control"><input type="hidden" name="id" value="' . esc_attr( $session['id'] ) . '"><input type="hidden" name="do" value="' . esc_attr( $action[0] ) . '">';
				wp_nonce_field( 'bcal_import_control' );
				if ( 'undo' === $action[0] ) {
					echo '<label class="bcal-session__keep"><input type="checkbox" name="keep_edited" value="1" checked> ' . esc_html__( 'Keep events edited after the import', 'bearius-calendar' ) . '</label>';
				}
				echo wp_kses( '<button type="submit" class="bcal-button bcal-button--small' . ( 'approve' === $action[0] ? ' bcal-button--primary' : '' ) . '">' . bcal_admin_icon( $action[2] ) . esc_html( $action[1] ) . '</button></form>', bcal_kses_html() );
			}
			echo '</div>';
		}
		echo '</li>';
	}
	echo '</ul></div></section>';

	if ( $active ) {
		echo '<span hidden data-bcal-import-active></span>';
	}
}

/* --------------------------------------------------------------------------
   Handlers
   -------------------------------------------------------------------------- */

/**
 * Checks permission. Each handler verifies its own nonce right after.
 */
function bcal_import_guard() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'bearius-calendar' ), 403 );
	}
}

/**
 * Moves an uploaded calendar file into the private import folder through
 * the WordPress upload API. The file type is checked by the caller (name
 * and BEGIN:VCALENDAR header), so the MIME sniffing of the upload API is
 * skipped: many servers report calendar files as plain text.
 *
 * @param array  $file Entry from $_FILES.
 * @param string $dir  Import folder with a trailing slash.
 * @return string Full path, or an empty string on failure.
 */
function bcal_import_store_upload( $file, $dir ) {
	if ( ! function_exists( 'wp_handle_upload' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	$folder = untrailingslashit( $dir );
	$name   = 'upload-' . strtolower( wp_generate_password( 12, false, false ) ) . '.ics';
	$to_dir = static function ( $uploads ) use ( $folder ) {
		$uploads['path']   = $folder;
		$uploads['subdir'] = '';
		$uploads['url']    = '';
		$uploads['error']  = false;
		return $uploads;
	};

	add_filter( 'upload_dir', $to_dir );
	$moved = wp_handle_upload(
		$file,
		array(
			'test_form'                => false,
			'test_type'                => false,
			'unique_filename_callback' => static function () use ( $name ) {
				return $name;
			},
		)
	);
	remove_filter( 'upload_dir', $to_dir );

	if ( ! is_array( $moved ) || ! empty( $moved['error'] ) || empty( $moved['file'] ) ) {
		return '';
	}
	return (string) $moved['file'];
}

/**
 * Back to the Import screen with a message.
 *
 * @param string $message Message code.
 * @param array  $args    Extra arguments.
 */
function bcal_import_back( $message, $args = array() ) {
	wp_safe_redirect( bcal_import_url( array_merge( array( 'bcal_msg' => $message ), $args ) ) );
	exit;
}

add_action(
	'admin_post_bcal_import_tec',
	function () {
		bcal_import_guard();
		check_admin_referer( 'bcal_import_tec' );
		$info = BCal_Import_TEC::detect();
		if ( ! $info['events'] && ! $info['venues'] && ! $info['organizers'] ) {
			bcal_import_back( 'tec_none' );
		}
		BCal_Import::create(
			'tec',
			__( 'The Events Calendar', 'bearius-calendar' ),
			array(
				'use_slugs'         => empty( $_POST['use_slugs'] ) ? 0 : 1,
				'slug_archive'      => isset( $_POST['slug_archive'] ) ? sanitize_title( wp_unslash( $_POST['slug_archive'] ) ) : '',
				'slug_single'       => isset( $_POST['slug_single'] ) ? sanitize_title( wp_unslash( $_POST['slug_single'] ) ) : '',
				'website_to_ticket' => empty( $_POST['website_to_ticket'] ) ? 0 : 1,
			)
		);
		bcal_import_back( 'started' );
	}
);

add_action(
	'admin_post_bcal_import_ics',
	function () {
		bcal_import_guard();
		check_admin_referer( 'bcal_import_ics' );
		$raw     = isset( $_POST['bcal_opt'] ) && is_array( $_POST['bcal_opt'] ) ? wp_unslash( $_POST['bcal_opt'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$options = bcal_import_read_options( $raw );
		$source  = isset( $_POST['source'] ) && 'file' === $_POST['source'] ? 'file' : 'url';

		if ( 'url' === $source ) {
			$url = BCal_Import_ICS::normalize_url( isset( $_POST['url'] ) ? wp_unslash( $_POST['url'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if ( ! $url ) {
				bcal_import_back( 'url_error' );
			}
			$options['mode'] = 'url';
			$options['url']  = $url;
			$host            = (string) wp_parse_url( $url, PHP_URL_HOST );
			$label           = $host;
		} else {
			$file = isset( $_FILES['bcal_file'] ) ? $_FILES['bcal_file'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$dir  = BCal_Import::work_dir();
			$name = $file && isset( $file['name'] ) ? sanitize_file_name( (string) $file['name'] ) : '';
			$ok   = $file && $dir && isset( $file['error'], $file['tmp_name'], $file['size'] ) && UPLOAD_ERR_OK === (int) $file['error'] && (int) $file['size'] > 0 && (int) $file['size'] <= 20 * MB_IN_BYTES && is_uploaded_file( $file['tmp_name'] ) && preg_match( '/\.(ics|ical|ifb|txt)$/i', $name );
			if ( ! $ok ) {
				bcal_import_back( 'file_error' );
			}
			$head = (string) file_get_contents( $file['tmp_name'], false, null, 0, 2048 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( 0 !== stripos( preg_replace( '/^\xEF\xBB\xBF/', '', ltrim( $head ) ), 'BEGIN:VCALENDAR' ) ) {
				bcal_import_back( 'file_error' );
			}
			$target = bcal_import_store_upload( $file, $dir );
			if ( '' === $target ) {
				bcal_import_back( 'file_error' );
			}
			$options['mode'] = 'file';
			$options['file'] = wp_basename( $target );
			$host            = __( 'file', 'bearius-calendar' );
			$label           = $name;
		}

		if ( $options['images'] ) {
			if ( empty( $raw['rights_confirm'] ) ) {
				bcal_import_back( 'rights' );
			}
			$options['rights'] = array(
				'user' => get_current_user_id(),
				'time' => time(),
				'host' => $host,
			);
		}

		BCal_Import::create( 'ics', $label, $options );
		bcal_import_back( 'started' );
	}
);

add_action(
	'admin_post_bcal_feed_save',
	function () {
		bcal_import_guard();
		check_admin_referer( 'bcal_feed_save' );
		$id   = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$feed = $id ? BCal_Import_Feeds::get( $id ) : null;
		$feed = $feed ? $feed : BCal_Import_Feeds::defaults();
		$new  = empty( $feed['id'] );

		$url = BCal_Import_ICS::normalize_url( isset( $_POST['url'] ) ? wp_unslash( $_POST['url'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! $url ) {
			bcal_import_back( 'url_error', array( 'feed' => $new ? 'new' : $feed['id'] ) );
		}
		$raw  = isset( $_POST['bcal_opt'] ) && is_array( $_POST['bcal_opt'] ) ? wp_unslash( $_POST['bcal_opt'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );

		$feed = array_merge( $feed, bcal_import_read_options( $raw ) );

		$feed['name']     = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$feed['enabled']  = empty( $_POST['enabled'] ) ? 0 : 1;
		$interval         = isset( $_POST['interval'] ) ? sanitize_key( wp_unslash( $_POST['interval'] ) ) : 'daily';
		$feed['interval'] = array_key_exists( $interval, BCal_Import_Feeds::intervals() ) ? $interval : 'daily';

		// A different source address needs a new confirmation of image rights.
		if ( $feed['url'] !== $url || empty( $feed['rights']['host'] ) || $feed['rights']['host'] !== $host ) {
			$feed['rights'] = array();
		}
		$feed['url'] = $url;

		$message = $new ? 'feed_started' : 'feed_saved';
		if ( $feed['images'] && empty( $feed['rights'] ) ) {
			if ( ! empty( $raw['rights_confirm'] ) ) {
				$feed['rights'] = array(
					'user' => get_current_user_id(),
					'time' => time(),
					'host' => $host,
				);
			} else {
				$feed['images'] = 0;
				$message        = 'rights';
			}
		}

		$map = array();
		if ( isset( $_POST['catmap'] ) && is_array( $_POST['catmap'] ) ) {
			foreach ( wp_unslash( $_POST['catmap'] ) as $norm => $choice ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$norm   = bcal_normalize_name( (string) $norm );
				$choice = sanitize_key( (string) $choice );
				if ( '' !== $norm && ( in_array( $choice, array( 'auto', 'skip' ), true ) || ctype_digit( $choice ) ) ) {
					$map[ $norm ] = $choice;
				}
			}
		}
		$feed['cat_map'] = $map;
		if ( empty( $feed['owner'] ) ) {
			$feed['owner'] = get_current_user_id();
		}

		$saved = BCal_Import_Feeds::save( $feed );
		if ( $new && $feed['enabled'] ) {
			BCal_Import_Feeds::start( $saved, true );
		}
		bcal_import_back( $message, 'rights' === $message ? array( 'feed' => $saved ) : array() );
	}
);

add_action(
	'admin_post_bcal_feed_sync',
	function () {
		bcal_import_guard();
		check_admin_referer( 'bcal_feed_sync' );
		$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		bcal_import_back( BCal_Import_Feeds::start( $id, true ) ? 'started' : 'feed_busy' );
	}
);

add_action(
	'admin_post_bcal_feed_delete',
	function () {
		bcal_import_guard();
		check_admin_referer( 'bcal_feed_delete' );
		$id   = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$feed = BCal_Import_Feeds::get( $id );
		if ( $feed && ! empty( $_POST['purge'] ) ) {
			BCal_Import::create(
				'ics',
				/* translators: %s: subscription name */
				sprintf( __( 'Deleting events of %s', 'bearius-calendar' ), '' !== $feed['name'] ? $feed['name'] : (string) wp_parse_url( $feed['url'], PHP_URL_HOST ) ),
				array(
					'mode'       => 'purge',
					'purge_feed' => $id,
				)
			);
		}
		BCal_Import_Feeds::delete( $id );
		bcal_import_back( 'feed_deleted' );
	}
);

add_action(
	'admin_post_bcal_import_control',
	function () {
		bcal_import_guard();
		check_admin_referer( 'bcal_import_control' );
		$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		BCal_Import::control( $id, $do, array( 'keep_edited' => ! empty( $_POST['keep_edited'] ) ) );
		bcal_import_back( 'control' );
	}
);
