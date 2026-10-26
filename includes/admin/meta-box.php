<?php
/**
 * Event details meta box (classic and block editor).
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'add_meta_boxes_' . BCAL_PT,
	function () {
		add_meta_box( 'bcal_details', __( 'Event details', 'bearius-calendar' ), 'bcal_render_meta_box', BCAL_PT, 'normal', 'high' );
	}
);

add_filter(
	'postbox_classes_' . BCAL_PT . '_bcal_details',
	function ( $classes ) {
		$classes[] = 'bcal-postbox';
		return $classes;
	}
);

/**
 * Human duration such as "45 min" or "1 h 30 min".
 *
 * @param int $minutes Minutes.
 * @return string
 */
function bcal_duration_label( $minutes ) {
	$minutes = (int) $minutes;
	$h       = intdiv( $minutes, 60 );
	$m       = $minutes % 60;
	$parts   = array();
	if ( $h ) {
		$parts[] = $h . ' ' . _x( 'h', 'hours, short', 'bearius-calendar' );
	}
	if ( $m || ! $h ) {
		$parts[] = $m . ' ' . _x( 'min', 'minutes, short', 'bearius-calendar' );
	}
	return implode( ' ', $parts );
}

/**
 * Weekday phrases used by the repeat options (translated as whole
 * phrases, so languages with grammatical gender read naturally).
 *
 * @return array { nth: weekday => phrase with %s, last: weekday => phrase, ordinals: n => text }
 */
function bcal_weekday_phrases() {
	return array(
		'nth'      => array(
			/* translators: %s: ordinal such as "3rd" */
			1 => __( 'on the %s Monday', 'bearius-calendar' ),
			/* translators: %s: ordinal such as "3rd" */
			2 => __( 'on the %s Tuesday', 'bearius-calendar' ),
			/* translators: %s: ordinal such as "3rd" */
			3 => __( 'on the %s Wednesday', 'bearius-calendar' ),
			/* translators: %s: ordinal such as "3rd" */
			4 => __( 'on the %s Thursday', 'bearius-calendar' ),
			/* translators: %s: ordinal such as "3rd" */
			5 => __( 'on the %s Friday', 'bearius-calendar' ),
			/* translators: %s: ordinal such as "3rd" */
			6 => __( 'on the %s Saturday', 'bearius-calendar' ),
			/* translators: %s: ordinal such as "3rd" */
			7 => __( 'on the %s Sunday', 'bearius-calendar' ),
		),
		'last'     => array(
			1 => __( 'on the last Monday', 'bearius-calendar' ),
			2 => __( 'on the last Tuesday', 'bearius-calendar' ),
			3 => __( 'on the last Wednesday', 'bearius-calendar' ),
			4 => __( 'on the last Thursday', 'bearius-calendar' ),
			5 => __( 'on the last Friday', 'bearius-calendar' ),
			6 => __( 'on the last Saturday', 'bearius-calendar' ),
			7 => __( 'on the last Sunday', 'bearius-calendar' ),
		),
		'ordinals' => array(
			1 => _x( '1st', 'ordinal of a weekday in a month', 'bearius-calendar' ),
			2 => _x( '2nd', 'ordinal of a weekday in a month', 'bearius-calendar' ),
			3 => _x( '3rd', 'ordinal of a weekday in a month', 'bearius-calendar' ),
			4 => _x( '4th', 'ordinal of a weekday in a month', 'bearius-calendar' ),
		),
	);
}

/**
 * Labels of the monthly repeat options for a start date.
 *
 * @param string $start Local start.
 * @return array
 */
function bcal_monthly_labels( $start ) {
	$ts      = $start ? bcal_ts( $start ) : time();
	$day     = (int) wp_date( 'j', $ts );
	$weekday = (int) wp_date( 'N', $ts );
	$nth     = (int) ceil( $day / 7 );
	$phrases = bcal_weekday_phrases();
	return array(
		/* translators: %d: day of the month */
		'day'     => sprintf( __( 'Day %d of the month', 'bearius-calendar' ), $day ),
		'nth'     => bcal_ucfirst( sprintf( $phrases['nth'][ $weekday ], $phrases['ordinals'][ min( 4, $nth ) ] ) ),
		'last'    => bcal_ucfirst( $phrases['last'][ $weekday ] ),
		'nth_ok'  => $nth <= 4,
		'last_ok' => $day + 7 > (int) wp_date( 't', $ts ),
	);
}

/**
 * Section header inside the box.
 *
 * @param string $icon  Icon.
 * @param string $title Title.
 * @param string $note  Optional note on the right.
 */
function bcal_ed_head( $icon, $title, $note = '' ) {
	echo wp_kses( '<header class="bcal-ed__head"><span class="bcal-ed__ico">' . bcal_admin_icon( $icon ) . '</span><h3 class="bcal-ed__title">' . esc_html( $title ) . '</h3>', bcal_kses_html() );
	if ( $note ) {
		echo '<span class="bcal-ed__note">' . esc_html( $note ) . '</span>';
	}
	echo '</header>';
}

/**
 * Meta box markup.
 *
 * @param WP_Post $post Post.
 */
function bcal_render_meta_box( $post ) {
	$e      = bcal_get_event( $post->ID, true );
	$state  = bcal_rrule_editor_state( $e['rrule'], $e['start'] );
	$custom = null === $state;
	if ( $custom ) {
		$state = array(
			'freq'     => 'custom',
			'interval' => 1,
			'byday'    => array(),
			'monthly'  => 'day',
			'until'    => '',
			'count'    => 0,
		);
	}

	$split = function ( $value ) {
		return array( $value ? substr( $value, 0, 10 ) : '', $value ? substr( $value, 11, 5 ) : '' );
	};
	list( $start_date, $start_time ) = $split( $e['start'] );
	list( $end_date, $end_time )     = $split( $e['end'] );

	$freq     = $state['freq'];
	$interval = (int) $state['interval'];
	$byday    = $state['byday'];
	$monthly  = $state['monthly'];
	$until    = $state['until'];
	$count    = (int) $state['count'];
	$ends     = $until ? 'until' : ( $count ? 'count' : 'never' );
	$mlabels  = bcal_monthly_labels( $e['start'] );

	$duration  = bcal_default_duration();
	$auto_end  = $duration > 0 && '' === $e['end'] && ! $e['all_day'];
	$currency  = (string) get_post_meta( $post->ID, '_bcal_currency', true );
	$tile_ts   = $e['start'] ? bcal_ts( $e['start'] ) : time();
	$repeating = '' !== $freq && ! $custom;

	wp_nonce_field( 'bcal_save_event', 'bcal_nonce' );
	?>
	<div class="bcal-ed" data-bcal-editor>

		<section class="bcal-ed__sec">
			<?php bcal_ed_head( 'when', __( 'When', 'bearius-calendar' ) ); ?>
			<div class="bcal-ed__body bcal-ed__when">
				<div class="bcal-ed__tile<?php echo $e['start'] ? '' : ' is-empty'; ?>" aria-hidden="true" data-bcal-tile>
					<span class="bcal-ed__tile-month" data-bcal-tile-month><?php echo esc_html( wp_date( 'M', $tile_ts ) ); ?></span>
					<span class="bcal-ed__tile-day" data-bcal-tile-day><?php echo esc_html( wp_date( 'j', $tile_ts ) ); ?></span>
					<span class="bcal-ed__tile-wd" data-bcal-tile-wd><?php echo esc_html( wp_date( 'l', $tile_ts ) ); ?></span>
				</div>

				<div class="bcal-ed__stack">
					<div class="bcal-ed__row">
						<div class="bcal-ed__field">
							<span class="bcal-ed__label" id="bcal-start-label"><?php esc_html_e( 'Starts', 'bearius-calendar' ); ?></span>
							<div class="bcal-ed__pair" role="group" aria-labelledby="bcal-start-label">
								<input type="date" name="bcal[start_date]" value="<?php echo esc_attr( $start_date ); ?>" required aria-label="<?php esc_attr_e( 'Start date', 'bearius-calendar' ); ?>" data-bcal-start-date>
								<input type="time" name="bcal[start_time]" value="<?php echo esc_attr( $start_time ); ?>" class="bcal-time" aria-label="<?php esc_attr_e( 'Start time', 'bearius-calendar' ); ?>" data-bcal-start-time>
							</div>
						</div>

						<div class="bcal-ed__field" data-bcal-end>
							<span class="bcal-ed__label" id="bcal-end-label"><?php esc_html_e( 'Ends', 'bearius-calendar' ); ?></span>
							<div class="bcal-ed__pair" role="group" aria-labelledby="bcal-end-label" data-bcal-end-inputs<?php echo $auto_end ? ' hidden' : ''; ?>>
								<input type="date" name="bcal[end_date]" value="<?php echo esc_attr( $end_date ); ?>" aria-label="<?php esc_attr_e( 'End date', 'bearius-calendar' ); ?>" data-bcal-end-date>
								<input type="time" name="bcal[end_time]" value="<?php echo esc_attr( $end_time ); ?>" class="bcal-time" aria-label="<?php esc_attr_e( 'End time', 'bearius-calendar' ); ?>" data-bcal-end-time>
								<?php if ( $duration ) : ?>
									<button type="button" class="bcal-iconlink" data-bcal-end-use-auto title="<?php esc_attr_e( 'Use the default duration', 'bearius-calendar' ); ?>"><?php echo wp_kses( bcal_admin_icon( 'close' ), bcal_kses_svg() ); ?><span class="screen-reader-text"><?php esc_html_e( 'Use the default duration', 'bearius-calendar' ); ?></span></button>
								<?php endif; ?>
							</div>
							<?php if ( $duration ) : ?>
								<div class="bcal-ed__auto" data-bcal-end-auto<?php echo $auto_end ? '' : ' hidden'; ?>>
									<span class="bcal-ed__autotext" data-bcal-auto-text>
										<?php
										/* translators: %s: duration such as "45 min" */
										echo esc_html( sprintf( __( 'Ends automatically %s after the start', 'bearius-calendar' ), bcal_duration_label( $duration ) ) );
										?>
									</span>
									<button type="button" class="bcal-link" data-bcal-end-manual><?php esc_html_e( 'Set end time', 'bearius-calendar' ); ?></button>
								</div>
							<?php endif; ?>
						</div>
					</div>

					<label class="bcal-toggle">
						<input type="checkbox" name="bcal[all_day]" value="1" role="switch" <?php checked( $e['all_day'] ); ?> data-bcal-allday>
						<span class="bcal-toggle__track" aria-hidden="true"></span>
						<span class="bcal-toggle__text"><?php esc_html_e( 'All-day event', 'bearius-calendar' ); ?></span>
					</label>
				</div>
			</div>

			<div class="bcal-ed__body bcal-ed__repeat">
				<div class="bcal-ed__field">
					<span class="bcal-ed__label" id="bcal-freq-label"><?php esc_html_e( 'Repeat', 'bearius-calendar' ); ?></span>
					<div class="bcal-seg" role="radiogroup" aria-labelledby="bcal-freq-label">
						<?php
						$freqs = array(
							''        => __( 'Does not repeat', 'bearius-calendar' ),
							'daily'   => __( 'Daily', 'bearius-calendar' ),
							'weekly'  => __( 'Weekly', 'bearius-calendar' ),
							'monthly' => __( 'Monthly', 'bearius-calendar' ),
							'yearly'  => __( 'Yearly', 'bearius-calendar' ),
						);
						if ( $custom ) {
							$freqs['custom'] = __( 'Custom rule', 'bearius-calendar' );
						}
						foreach ( $freqs as $value => $label ) {
							printf(
								'<label class="bcal-seg__opt"><input type="radio" name="bcal[freq]" value="%1$s" %2$s data-bcal-freq><span>%3$s</span></label>',
								esc_attr( $value ),
								checked( $freq, $value, false ),
								esc_html( $label )
							);
						}
						?>
					</div>
				</div>

				<div class="bcal-ed__custom" data-bcal-custom<?php echo $custom ? '' : ' hidden'; ?>>
					<?php echo wp_kses( bcal_admin_icon( 'repeat' ), bcal_kses_svg() ); ?>
					<div>
						<p><?php esc_html_e( 'This event repeats by a rule from another calendar. It is kept exactly as saved:', 'bearius-calendar' ); ?></p>
						<code><?php echo esc_html( $e['rrule'] . ( $e['exrule'] ? ' / EXRULE: ' . $e['exrule'] : '' ) ); ?></code>
						<button type="button" class="bcal-link" data-bcal-custom-drop><?php esc_html_e( 'Replace with simple options', 'bearius-calendar' ); ?></button>
					</div>
					<input type="hidden" name="bcal[rrule_custom]" value="<?php echo esc_attr( $custom ? $e['rrule'] : '' ); ?>" data-bcal-custom-rule>
					<input type="hidden" name="bcal[exrule_custom]" value="<?php echo esc_attr( $custom ? $e['exrule'] : '' ); ?>" data-bcal-custom-rule>
				</div>
				<input type="hidden" name="bcal[exrule_keep]" value="<?php echo esc_attr( $custom ? '' : $e['exrule'] ); ?>">

				<div class="bcal-ed__repeatbox" data-bcal-repeat<?php echo $repeating ? '' : ' hidden'; ?>>
					<div class="bcal-ed__row">
						<div class="bcal-ed__field bcal-ed__field--narrow">
							<label class="bcal-ed__label" for="bcal-interval"><?php esc_html_e( 'Every', 'bearius-calendar' ); ?></label>
							<span class="bcal-inline">
								<input type="number" min="1" max="99" id="bcal-interval" name="bcal[interval]" value="<?php echo esc_attr( (string) $interval ); ?>" class="bcal-num" data-bcal-interval>
								<span data-bcal-unit></span>
							</span>
						</div>
						<div class="bcal-ed__field" data-bcal-monthly<?php echo 'monthly' === $freq ? '' : ' hidden'; ?>>
							<span class="bcal-ed__label" id="bcal-monthly-label"><?php esc_html_e( 'Repeats on', 'bearius-calendar' ); ?></span>
							<div class="bcal-seg" role="radiogroup" aria-labelledby="bcal-monthly-label">
								<label class="bcal-seg__opt"><input type="radio" name="bcal[monthly]" value="day" <?php checked( $monthly, 'day' ); ?> data-bcal-monthly-mode><span data-bcal-monthly-text="day"><?php echo esc_html( $mlabels['day'] ); ?></span></label>
								<label class="bcal-seg__opt" data-bcal-monthly-opt="nth"<?php echo $mlabels['nth_ok'] ? '' : ' hidden'; ?>><input type="radio" name="bcal[monthly]" value="nth" <?php checked( $monthly, 'nth' ); ?> data-bcal-monthly-mode><span data-bcal-monthly-text="nth"><?php echo esc_html( $mlabels['nth'] ); ?></span></label>
								<label class="bcal-seg__opt" data-bcal-monthly-opt="last"<?php echo $mlabels['last_ok'] ? '' : ' hidden'; ?>><input type="radio" name="bcal[monthly]" value="last" <?php checked( $monthly, 'last' ); ?> data-bcal-monthly-mode><span data-bcal-monthly-text="last"><?php echo esc_html( $mlabels['last'] ); ?></span></label>
							</div>
						</div>
						<div class="bcal-ed__field" data-bcal-weekly<?php echo 'weekly' === $freq ? '' : ' hidden'; ?>>
							<span class="bcal-ed__label" id="bcal-days-label"><?php esc_html_e( 'On days', 'bearius-calendar' ); ?></span>
							<div class="bcal-days" role="group" aria-labelledby="bcal-days-label">
								<?php
								$monday = new DateTimeImmutable( '2024-01-01 12:00:00', wp_timezone() );
								for ( $i = 1; $i <= 7; $i++ ) {
									$day_ts = $monday->modify( '+' . ( $i - 1 ) . ' days' )->getTimestamp();
									printf(
										'<label class="bcal-day" title="%4$s"><input type="checkbox" name="bcal[byday][]" value="%1$d" %2$s data-bcal-day><span>%3$s</span></label>',
										(int) $i,
										checked( in_array( $i, $byday, true ), true, false ),
										esc_html( wp_date( 'D', $day_ts ) ),
										esc_attr( wp_date( 'l', $day_ts ) )
									);
								}
								?>
							</div>
						</div>
					</div>

					<div class="bcal-ed__field">
						<span class="bcal-ed__label" id="bcal-ends-label"><?php esc_html_e( 'Ends', 'bearius-calendar' ); ?></span>
						<div class="bcal-ends" role="radiogroup" aria-labelledby="bcal-ends-label">
							<label class="bcal-radio"><input type="radio" name="bcal[ends]" value="never" <?php checked( $ends, 'never' ); ?> data-bcal-ends> <span><?php esc_html_e( 'Never', 'bearius-calendar' ); ?></span></label>
							<label class="bcal-radio"><input type="radio" name="bcal[ends]" value="until" <?php checked( $ends, 'until' ); ?> data-bcal-ends> <span><?php esc_html_e( 'On', 'bearius-calendar' ); ?></span>
								<input type="date" name="bcal[until]" value="<?php echo esc_attr( $until ); ?>" aria-label="<?php esc_attr_e( 'Last date', 'bearius-calendar' ); ?>" data-bcal-until>
							</label>
							<label class="bcal-radio"><input type="radio" name="bcal[ends]" value="count" <?php checked( $ends, 'count' ); ?> data-bcal-ends> <span><?php esc_html_e( 'After', 'bearius-calendar' ); ?></span>
								<input type="number" min="1" max="999" name="bcal[count]" value="<?php echo esc_attr( $count ? (string) $count : '' ); ?>" class="bcal-num" aria-label="<?php esc_attr_e( 'Number of dates', 'bearius-calendar' ); ?>" data-bcal-count>
								<span data-bcal-times><?php esc_html_e( 'times', 'bearius-calendar' ); ?></span>
							</label>
						</div>
					</div>

					<div class="bcal-ed__field">
						<span class="bcal-ed__label" id="bcal-skip-label"><?php esc_html_e( 'Skip dates', 'bearius-calendar' ); ?></span>
						<div class="bcal-skip" data-bcal-skip>
							<ul class="bcal-skip__list" role="list" aria-labelledby="bcal-skip-label" data-bcal-skip-list>
								<?php foreach ( $e['exdates'] as $date ) : ?>
									<li class="bcal-skip__chip" data-date="<?php echo esc_attr( $date ); ?>"><span><?php echo esc_html( bcal_date( (string) get_option( 'date_format' ), $date . ' 12:00:00' ) ); ?></span><button type="button" class="bcal-skip__x" data-bcal-skip-remove aria-label="<?php esc_attr_e( 'Remove date', 'bearius-calendar' ); ?>"><?php echo wp_kses( bcal_admin_icon( 'close' ), bcal_kses_svg() ); ?></button></li>
								<?php endforeach; ?>
							</ul>
							<span class="bcal-skip__add">
								<input type="date" aria-label="<?php esc_attr_e( 'Date to skip', 'bearius-calendar' ); ?>" data-bcal-skip-input>
								<button type="button" class="bcal-button bcal-button--small" data-bcal-skip-add><?php esc_html_e( 'Skip this date', 'bearius-calendar' ); ?></button>
							</span>
							<input type="hidden" name="bcal[exdates]" value="<?php echo esc_attr( implode( ',', $e['exdates'] ) ); ?>" data-bcal-skip-value>
						</div>
					</div>
				</div>

				<div class="bcal-ed__field bcal-ed__extra">
					<span class="bcal-ed__label" id="bcal-rdates-label"><?php esc_html_e( 'Additional dates', 'bearius-calendar' ); ?></span>
					<span class="bcal-ed__hint"><?php esc_html_e( 'Single dates outside the rule, for example an extra show. The time of the start is used.', 'bearius-calendar' ); ?></span>
					<div class="bcal-skip" data-bcal-rdates>
						<ul class="bcal-skip__list" role="list" aria-labelledby="bcal-rdates-label" data-bcal-rdates-list></ul>
						<span class="bcal-skip__add">
							<input type="date" aria-label="<?php esc_attr_e( 'Additional date', 'bearius-calendar' ); ?>" data-bcal-rdates-input>
							<button type="button" class="bcal-button bcal-button--small" data-bcal-rdates-add><?php echo wp_kses( bcal_admin_icon( 'plus' ), bcal_kses_svg() ); ?><?php esc_html_e( 'Add date', 'bearius-calendar' ); ?></button>
						</span>
						<input type="hidden" name="bcal[rdates]" value="<?php echo esc_attr( implode( ',', $e['rdates'] ) ); ?>" data-bcal-rdates-value>
					</div>
				</div>

				<p class="bcal-ed__summary" aria-live="polite" data-bcal-summary></p>
			</div>
		</section>

		<section class="bcal-ed__sec">
			<?php bcal_ed_head( 'place', __( 'Place', 'bearius-calendar' ) ); ?>
			<div class="bcal-ed__body">
				<div class="bcal-ed__grid">
					<div class="bcal-ed__span">
						<?php
						bcal_render_picker(
							$post->ID,
							'bcal_venue',
							array(
								'label'       => __( 'Venue', 'bearius-calendar' ),
								'placeholder' => __( 'Search venues or add a new one', 'bearius-calendar' ),
								'create'      => 'modal',
								'template'    => 'bcal-tpl-venue',
							)
						);
						?>
					</div>
					<?php
					bcal_render_picker(
						$post->ID,
						'bcal_city',
						array(
							'label'       => __( 'City', 'bearius-calendar' ),
							'placeholder' => __( 'Search cities', 'bearius-calendar' ),
							'create'      => 'inline',
						)
					);
					bcal_render_picker(
						$post->ID,
						'bcal_organizer',
						array(
							'label'       => __( 'Organizer', 'bearius-calendar' ),
							'placeholder' => __( 'Search organizers', 'bearius-calendar' ),
							'create'      => 'modal',
							'template'    => 'bcal-tpl-organizer',
						)
					);
					?>
				</div>
				<label class="bcal-toggle bcal-ed__online">
					<input type="checkbox" name="bcal[online]" value="1" role="switch" <?php checked( $e['online'] ); ?> data-bcal-online>
					<span class="bcal-toggle__track" aria-hidden="true"></span>
					<span class="bcal-toggle__text"><?php esc_html_e( 'Also online', 'bearius-calendar' ); ?></span>
				</label>
				<div class="bcal-ed__field" data-bcal-online-url<?php echo $e['online'] ? '' : ' hidden'; ?>>
					<label class="bcal-ed__label" for="bcal-online-url"><?php esc_html_e( 'Stream or meeting link', 'bearius-calendar' ); ?></label>
					<input type="url" id="bcal-online-url" name="bcal[online_url]" value="<?php echo esc_attr( $e['online_url'] ); ?>" class="bcal-input" placeholder="https://">
				</div>
				<input type="hidden" name="bcal[terms]" value="1">
			</div>
		</section>

		<section class="bcal-ed__sec">
			<?php bcal_ed_head( 'tickets', __( 'Tickets', 'bearius-calendar' ) ); ?>
			<div class="bcal-ed__body">
				<div class="bcal-ed__field">
					<label class="bcal-ed__label" for="bcal-ticket"><?php esc_html_e( 'Ticket link', 'bearius-calendar' ); ?></label>
					<input type="url" id="bcal-ticket" name="bcal[ticket_url]" value="<?php echo esc_attr( $e['ticket_url'] ); ?>" class="bcal-input" placeholder="https://">
				</div>
				<div class="bcal-ed__row">
					<div class="bcal-ed__field bcal-ed__field--price">
						<label class="bcal-ed__label" for="bcal-price"><?php esc_html_e( 'Price from', 'bearius-calendar' ); ?></label>
						<span class="bcal-affix">
							<input type="text" id="bcal-price" name="bcal[price]" value="<?php echo esc_attr( $e['price'] ); ?>" placeholder="60" inputmode="decimal">
							<input type="text" name="bcal[currency]" value="<?php echo esc_attr( $currency ); ?>" placeholder="<?php echo esc_attr( (string) bcal_opt( 'currency' ) ); ?>" maxlength="3" class="bcal-affix__cur" aria-label="<?php esc_attr_e( 'Currency', 'bearius-calendar' ); ?>">
						</span>
						<span class="bcal-ed__hint"><?php esc_html_e( '0 shows "Free entry".', 'bearius-calendar' ); ?></span>
					</div>
					<div class="bcal-ed__field">
						<span class="bcal-ed__label" id="bcal-status-label"><?php esc_html_e( 'Status', 'bearius-calendar' ); ?></span>
						<div class="bcal-statuses" role="radiogroup" aria-labelledby="bcal-status-label">
							<?php foreach ( bcal_status_labels() as $key => $label ) : ?>
								<label class="bcal-statuses__opt bcal-statuses__opt--<?php echo esc_attr( $key ); ?>"><input type="radio" name="bcal[status]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $e['status'], $key ); ?>><span><?php echo esc_html( $label ); ?></span></label>
							<?php endforeach; ?>
						</div>
					</div>
				</div>
				<details class="bcal-ed__more"<?php echo $e['ticket_url_2'] ? ' open' : ''; ?>>
					<summary><?php esc_html_e( 'Second seller', 'bearius-calendar' ); ?></summary>
					<div class="bcal-ed__row">
						<div class="bcal-ed__field bcal-ed__field--grow">
							<label class="bcal-ed__label" for="bcal-ticket-2"><?php esc_html_e( 'Link', 'bearius-calendar' ); ?></label>
							<input type="url" id="bcal-ticket-2" name="bcal[ticket_url_2]" value="<?php echo esc_attr( $e['ticket_url_2'] ); ?>" class="bcal-input" placeholder="https://">
						</div>
						<div class="bcal-ed__field">
							<label class="bcal-ed__label" for="bcal-ticket-2-label"><?php esc_html_e( 'Button label', 'bearius-calendar' ); ?></label>
							<input type="text" id="bcal-ticket-2-label" name="bcal[ticket_label_2]" value="<?php echo esc_attr( $e['ticket_label_2'] ); ?>" class="bcal-input" placeholder="<?php esc_attr_e( 'Buy from another seller', 'bearius-calendar' ); ?>">
						</div>
					</div>
				</details>
			</div>
		</section>

		<section class="bcal-ed__sec">
			<?php bcal_ed_head( 'options', __( 'Options', 'bearius-calendar' ) ); ?>
			<div class="bcal-ed__body bcal-ed__opts">
				<label class="bcal-toggle">
					<input type="checkbox" name="bcal[featured]" value="1" role="switch" <?php checked( $e['featured'] ); ?>>
					<span class="bcal-toggle__track" aria-hidden="true"></span>
					<span class="bcal-toggle__text"><?php esc_html_e( 'Featured event', 'bearius-calendar' ); ?>
						<small><?php esc_html_e( 'Highlighted in lists and shown by the "featured" filter.', 'bearius-calendar' ); ?></small>
					</span>
				</label>
				<div class="bcal-ed__field bcal-ed__field--source">
					<label class="bcal-ed__label" for="bcal-source"><?php esc_html_e( 'Source ID', 'bearius-calendar' ); ?></label>
					<?php if ( bcal_can_edit_source_id() ) : ?>
						<input type="text" id="bcal-source" name="bcal[source_id]" value="<?php echo esc_attr( $e['source_id'] ); ?>" class="bcal-input">
					<?php else : ?>
						<input type="text" id="bcal-source" value="<?php echo esc_attr( $e['source_id'] ); ?>" class="bcal-input" readonly>
					<?php endif; ?>
					<span class="bcal-ed__hint"><?php esc_html_e( 'Filled by imports to recognise the event on the next run.', 'bearius-calendar' ); ?></span>
				</div>
			</div>
		</section>

		<?php bcal_render_picker_templates(); ?>
	</div>
	<?php
}

/**
 * Forms for adding a venue or an organizer. JavaScript moves them into a
 * dialog outside the post form (forms cannot be nested).
 */
function bcal_render_picker_templates() {
	$cities = get_terms(
		array(
			'taxonomy'   => 'bcal_city',
			'hide_empty' => false,
			'number'     => 500,
			'orderby'    => 'name',
			'fields'     => 'names',
		)
	);
	$cities = is_wp_error( $cities ) ? array() : $cities;
	?>
	<template id="bcal-tpl-venue">
		<form class="bcal-modal__form" data-title="<?php esc_attr_e( 'New venue', 'bearius-calendar' ); ?>">
			<label class="bcal-mf"><span><?php esc_html_e( 'Name', 'bearius-calendar' ); ?></span><input type="text" name="name" required data-bcal-first></label>
			<label class="bcal-mf"><span><?php esc_html_e( 'Street address', 'bearius-calendar' ); ?></span><input type="text" name="address"></label>
			<div class="bcal-mf-row">
				<label class="bcal-mf bcal-mf--postal"><span><?php esc_html_e( 'Postal code', 'bearius-calendar' ); ?></span><input type="text" name="postal"></label>
				<label class="bcal-mf"><span><?php esc_html_e( 'City', 'bearius-calendar' ); ?></span><input type="text" name="city_new" list="bcal-city-names" autocomplete="off"></label>
			</div>
			<datalist id="bcal-city-names">
				<?php foreach ( $cities as $city_name ) : ?>
					<option value="<?php echo esc_attr( $city_name ); ?>"></option>
				<?php endforeach; ?>
			</datalist>
			<details class="bcal-mf-more">
				<summary><?php esc_html_e( 'Coordinates (optional)', 'bearius-calendar' ); ?></summary>
				<div class="bcal-mf-row">
					<label class="bcal-mf"><span><?php esc_html_e( 'Latitude', 'bearius-calendar' ); ?></span><input type="text" name="lat" inputmode="decimal"></label>
					<label class="bcal-mf"><span><?php esc_html_e( 'Longitude', 'bearius-calendar' ); ?></span><input type="text" name="lng" inputmode="decimal"></label>
				</div>
				<p class="bcal-mf-help"><?php esc_html_e( 'Makes directions links exact. Copy them from any map app.', 'bearius-calendar' ); ?></p>
			</details>
			<p class="bcal-mf-error" role="alert" hidden data-bcal-form-error></p>
			<div class="bcal-modal__foot">
				<button type="button" class="bcal-button" data-bcal-modal-close><?php esc_html_e( 'Cancel', 'bearius-calendar' ); ?></button>
				<button type="submit" class="bcal-button bcal-button--primary"><?php esc_html_e( 'Add venue', 'bearius-calendar' ); ?></button>
			</div>
		</form>
	</template>
	<template id="bcal-tpl-organizer">
		<form class="bcal-modal__form" data-title="<?php esc_attr_e( 'New organizer', 'bearius-calendar' ); ?>">
			<label class="bcal-mf"><span><?php esc_html_e( 'Name', 'bearius-calendar' ); ?></span><input type="text" name="name" required data-bcal-first></label>
			<label class="bcal-mf"><span><?php esc_html_e( 'Website', 'bearius-calendar' ); ?></span><input type="url" name="url" placeholder="https://"></label>
			<p class="bcal-mf-error" role="alert" hidden data-bcal-form-error></p>
			<div class="bcal-modal__foot">
				<button type="button" class="bcal-button" data-bcal-modal-close><?php esc_html_e( 'Cancel', 'bearius-calendar' ); ?></button>
				<button type="submit" class="bcal-button bcal-button--primary"><?php esc_html_e( 'Add organizer', 'bearius-calendar' ); ?></button>
			</div>
		</form>
	</template>
	<?php
}

/**
 * Saves the meta box.
 *
 * @param int $post_id Post ID.
 */
function bcal_save_meta_box( $post_id ) {
	if ( ! isset( $_POST['bcal_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bcal_nonce'] ) ), 'bcal_save_event' ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$in  = isset( $_POST['bcal'] ) && is_array( $_POST['bcal'] ) ? wp_unslash( $_POST['bcal'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$get = function ( $key ) use ( $in ) {
		return isset( $in[ $key ] ) && is_scalar( $in[ $key ] ) ? sanitize_text_field( (string) $in[ $key ] ) : '';
	};

	$url = function ( $key ) use ( $in ) {
		return isset( $in[ $key ] ) && is_scalar( $in[ $key ] ) ? esc_url_raw( trim( (string) $in[ $key ] ) ) : '';
	};

	$all_day = '1' === $get( 'all_day' );
	$date_ok = function ( $value ) {
		return (bool) preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value );
	};
	$time_ok = function ( $value ) {
		return (bool) preg_match( '/^\d{2}:\d{2}$/', $value );
	};

	$start = '';
	if ( $date_ok( $get( 'start_date' ) ) ) {
		$start = $get( 'start_date' ) . ' ' . ( ( ! $all_day && $time_ok( $get( 'start_time' ) ) ) ? $get( 'start_time' ) : '00:00' ) . ':00';
	}

	// An empty end is stored as empty: the default duration then applies at
	// display time. An end typed in here is saved as is and always wins.
	$end = '';
	if ( $date_ok( $get( 'end_date' ) ) ) {
		$end = $get( 'end_date' ) . ' ' . ( ( ! $all_day && $time_ok( $get( 'end_time' ) ) ) ? $get( 'end_time' ) : ( $all_day ? '23:59' : '00:00' ) ) . ':00';
	} elseif ( $start && ! $all_day && $time_ok( $get( 'end_time' ) ) ) {
		$end = substr( $start, 0, 10 ) . ' ' . $get( 'end_time' ) . ':00';
		// An end time earlier than the start means the event runs past midnight.
		if ( $end < $start ) {
			$next = date_create_immutable( $end, wp_timezone() );
			$end  = $next ? $next->modify( '+1 day' )->format( 'Y-m-d H:i:s' ) : '';
		}
	}
	if ( $end && $start && $end < $start ) {
		$end = '';
	}

	$byday = array();
	if ( isset( $in['byday'] ) && is_array( $in['byday'] ) ) {
		$byday = array_map( 'intval', $in['byday'] );
	}
	$ends     = $get( 'ends' );
	$freq     = $get( 'freq' );
	$raw_rule = function ( $key ) use ( $get ) {
		$rule = strtoupper( preg_replace( '/[^A-Za-z0-9=;,:+\-]/', '', $get( $key ) ) );
		return ( '' !== $rule && bcal_parse_rrule( $rule ) ) ? $rule : '';
	};

	if ( 'custom' === $freq ) {
		// A rule from another calendar, kept exactly as it was.
		$rrule  = $raw_rule( 'rrule_custom' );
		$exrule = $rrule ? $raw_rule( 'exrule_custom' ) : '';
	} else {
		$monthly_byday = '';
		if ( 'monthly' === $freq && $start && in_array( $get( 'monthly' ), array( 'nth', 'last' ), true ) ) {
			$ts            = bcal_ts( $start );
			$codes         = bcal_weekday_codes();
			$weekday       = $codes[ (int) wp_date( 'N', $ts ) ];
			$monthly_byday = 'nth' === $get( 'monthly' ) ? min( 4, (int) ceil( (int) wp_date( 'j', $ts ) / 7 ) ) . $weekday : '-1' . $weekday;
		}
		$rrule  = bcal_build_rrule(
			$freq,
			(int) $get( 'interval' ),
			$byday,
			( 'until' === $ends && $date_ok( $get( 'until' ) ) ) ? $get( 'until' ) : '',
			'count' === $ends ? (int) $get( 'count' ) : 0,
			$monthly_byday
		);
		$exrule = $rrule ? $raw_rule( 'exrule_keep' ) : '';
	}

	$rdates = array();
	if ( $start && isset( $in['rdates'] ) && is_scalar( $in['rdates'] ) ) {
		$rdates = bcal_normalize_rdates( sanitize_text_field( (string) $in['rdates'] ), substr( $start, 11 ) );
		$rdates = array_values( array_diff( $rdates, array( $start ) ) );
	}

	$exdates = array();
	if ( isset( $in['exdates'] ) && is_scalar( $in['exdates'] ) ) {
		foreach ( preg_split( '/[\s,]+/', (string) $in['exdates'] ) as $date ) {
			if ( $date_ok( $date ) ) {
				$exdates[] = $date;
			}
		}
	}
	sort( $exdates );

	$status = sanitize_key( $get( 'status' ) );
	if ( ! array_key_exists( $status, bcal_status_labels() ) ) {
		$status = 'scheduled';
	}

	$values = array(
		'start'          => $start,
		'end'            => $end,
		'all_day'        => $all_day ? 1 : '',
		'rrule'          => $rrule,
		'exrule'         => $exrule,
		'rdates'         => implode( ',', $rdates ),
		'exdates'        => ( $rrule || $rdates ) ? implode( ',', array_unique( $exdates ) ) : '',
		'ticket_url'     => $url( 'ticket_url' ),
		'ticket_url_2'   => $url( 'ticket_url_2' ),
		'ticket_label_2' => $get( 'ticket_label_2' ),
		'price'          => $get( 'price' ),
		'currency'       => bcal_sanitize_currency( $get( 'currency' ) ),
		'status'         => $status,
		'online'         => '1' === $get( 'online' ) ? 1 : '',
		'online_url'     => $url( 'online_url' ),
		'featured'       => '1' === $get( 'featured' ) ? 1 : '',
	);
	// Imports find their events by this key, so only administrators change it.
	if ( bcal_can_edit_source_id() ) {
		$values['source_id'] = $get( 'source_id' );
	}

	foreach ( $values as $key => $value ) {
		if ( '' === $value || null === $value ) {
			delete_post_meta( $post_id, '_bcal_' . $key );
		} else {
			update_post_meta( $post_id, '_bcal_' . $key, $value );
		}
	}

	bcal_save_picker_terms( $post_id, $in );
}
add_action( 'save_post_' . BCAL_PT, 'bcal_save_meta_box', 10 );
