<?php
/**
 * Tools tab: index status, rebuild, usage reference.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Code snippet with a copy button.
 *
 * @param string $code Code.
 * @return string
 */
function bcal_copy_snippet( $code ) {
	return '<div class="bcal-snippet"><code>' . esc_html( $code ) . '</code><button type="button" class="bcal-iconlink" data-bcal-copy="' . esc_attr( $code ) . '" title="' . esc_attr__( 'Copy', 'bearius-calendar' ) . '">' . bcal_admin_icon( 'copy' ) . '<span class="screen-reader-text">' . esc_html__( 'Copy', 'bearius-calendar' ) . '</span></button></div>';
}

/**
 * Tools tab markup.
 */
function bcal_render_tools_tab() {
	$stats  = BCal_Index::stats();
	$resync = BCal_Index::resync_status();
	?>
	<section class="bcal-sec">
		<div class="bcal-sec__intro">
			<h2 class="bcal-sec__title"><?php esc_html_e( 'Date index', 'bearius-calendar' ); ?></h2>
			<p class="bcal-sec__desc"><?php esc_html_e( 'Lists and the month view read from a compact date table instead of post meta. It updates itself when events change. Rebuild it after a database import or if something looks out of date.', 'bearius-calendar' ); ?></p>
		</div>
		<div class="bcal-sec__panel">
			<div class="bcal-stats">
				<div class="bcal-stats__item"><span class="bcal-stats__num"><?php echo esc_html( number_format_i18n( $stats['events'] ) ); ?></span><span class="bcal-stats__label"><?php esc_html_e( 'Events in the index', 'bearius-calendar' ); ?></span></div>
				<div class="bcal-stats__item"><span class="bcal-stats__num"><?php echo esc_html( number_format_i18n( $stats['rows'] ) ); ?></span><span class="bcal-stats__label"><?php esc_html_e( 'Dates in the index', 'bearius-calendar' ); ?></span></div>
				<div class="bcal-stats__item"><span class="bcal-stats__num"><?php echo esc_html( number_format_i18n( $stats['upcoming'] ) ); ?></span><span class="bcal-stats__label"><?php esc_html_e( 'Upcoming dates', 'bearius-calendar' ); ?></span></div>
			</div>
			<?php if ( $resync ) : ?>
				<div class="bcal-callout">
					<?php echo wp_kses( bcal_admin_icon( 'repeat' ), bcal_kses_svg() ); ?>
					<p>
						<?php
						/* translators: 1: updated events, 2: all events to update */
						echo esc_html( sprintf( __( 'Updating end times after a change of the default duration: %1$d of %2$d events. This runs in the background.', 'bearius-calendar' ), $resync['done'], $resync['total'] ) );
						?>
					</p>
				</div>
			<?php endif; ?>
			<div class="bcal-rebuild">
				<button type="button" class="bcal-button bcal-button--primary" data-bcal-rebuild><?php esc_html_e( 'Rebuild index', 'bearius-calendar' ); ?></button>
				<div class="bcal-rebuild__status">
					<div class="bcal-progress" hidden data-bcal-progress-bar><span></span></div>
					<span class="bcal-rebuild__text" data-bcal-progress aria-live="polite"></span>
				</div>
			</div>
		</div>
	</section>

	<section class="bcal-sec">
		<div class="bcal-sec__intro">
			<h2 class="bcal-sec__title"><?php esc_html_e( 'Using the calendar', 'bearius-calendar' ); ?></h2>
			<p class="bcal-sec__desc"><?php esc_html_e( 'The archive works automatically. To place the calendar elsewhere use the "Events calendar" block or a shortcode (works in any page builder).', 'bearius-calendar' ); ?></p>
		</div>
		<div class="bcal-sec__panel bcal-sec__panel--pad">
			<h3 class="bcal-sub"><?php esc_html_e( 'Calendar', 'bearius-calendar' ); ?></h3>
			<?php echo wp_kses( bcal_copy_snippet( '[bearius_calendar view="list" count="20" category="concerts" city="poznan" featured="0" filters="1" switcher="1" title=""]' ), bcal_kses_html() ); ?>
			<h3 class="bcal-sub"><?php esc_html_e( 'Single event', 'bearius-calendar' ); ?></h3>
			<?php echo wp_kses( bcal_copy_snippet( '[bearius_event id="123"]' ), bcal_kses_html() ); ?>
			<?php echo wp_kses( bcal_copy_snippet( '[bearius_calendar view="list" view_tablet="tiles" view_phone="list"]' ), bcal_kses_html() ); ?>
			<?php echo wp_kses( bcal_copy_snippet( '[bearius_upcoming count="5" title=""]' ), bcal_kses_html() ); ?>
			<?php echo wp_kses( bcal_copy_snippet( '[bearius_event_part part="date"]' ), bcal_kses_html() ); ?>
			<h3 class="bcal-sub"><?php esc_html_e( 'Calendar feed for apps', 'bearius-calendar' ); ?></h3>
			<?php echo wp_kses( bcal_copy_snippet( add_query_arg( 'bcal_ics', 'feed', home_url( '/' ) ) ), bcal_kses_html() ); ?>
			<p class="bcal-field__help"><?php esc_html_e( 'Templates can be overridden by copying files from the plugin "templates" folder to "your-theme/bearius-calendar/". Colours can be changed from a theme through the --bcal-* CSS custom properties.', 'bearius-calendar' ); ?></p>
		</div>
	</section>
	<?php
	do_action( 'bcal_tools_tab' );
}

add_action(
	'wp_ajax_bcal_rebuild',
	function () {
		check_ajax_referer( 'bcal_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$offset = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
		wp_send_json_success( BCal_Index::rebuild_batch( $offset, 200 ) );
	}
);
