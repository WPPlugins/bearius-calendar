<?php
/**
 * Dynamic blocks (no build step, rendered on the server).
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Block attribute definition helper.
 *
 * @param string $type    Type.
 * @param mixed  $default Default.
 * @return array
 */
function bcal_block_attr( $type, $default ) {
	return array(
		'type'    => $type,
		'default' => $default,
	);
}

/**
 * Post ID from block context, the loop or the queried event.
 *
 * @param mixed $block Block instance.
 * @return int
 */
function bcal_block_post_id( $block ) {
	$post_id = ( $block instanceof WP_Block && ! empty( $block->context['postId'] ) ) ? (int) $block->context['postId'] : (int) get_the_ID();
	if ( ! $post_id && is_singular( BCAL_PT ) ) {
		$post_id = (int) get_queried_object_id();
	}
	return $post_id;
}

/**
 * Registers blocks.
 */
function bcal_register_blocks() {
	wp_register_script(
		'bcal-blocks',
		BCAL_URL . 'assets/js/blocks.js',
		array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
		BCAL_VERSION,
		true
	);

	$views = array();
	foreach ( bcal_views() as $key => $view ) {
		$views[] = array(
			'value' => $key,
			'label' => $view['label'],
		);
	}
	wp_add_inline_script( 'bcal-blocks', 'window.bcalBlocks = ' . wp_json_encode( array( 'views' => $views ) ) . ';', 'before' );
	wp_set_script_translations( 'bcal-blocks', 'bearius-calendar', BCAL_DIR . 'languages' );

	$common = array(
		'api_version'   => 3,
		'category'      => 'widgets',
		'icon'          => 'calendar-alt',
		'editor_script' => 'bcal-blocks',
		'style'         => 'bcal',
	);

	register_block_type(
		'bearius-calendar/calendar',
		array_merge(
			$common,
			array(
				'title'           => __( 'Events calendar', 'bearius-calendar' ),
				'attributes'      => array(
					'view'       => bcal_block_attr( 'string', '' ),
					'viewTablet' => bcal_block_attr( 'string', '' ),
					'viewPhone'  => bcal_block_attr( 'string', '' ),
					'count'      => bcal_block_attr( 'number', 0 ),
					'category'   => bcal_block_attr( 'string', '' ),
					'city'       => bcal_block_attr( 'string', '' ),
					'featured'   => bcal_block_attr( 'boolean', false ),
					'filters'    => bcal_block_attr( 'boolean', true ),
					'switcher'   => bcal_block_attr( 'boolean', true ),
					'title'      => bcal_block_attr( 'string', '' ),
				),
				'render_callback' => function ( $a ) {
					return bcal_render_calendar(
						array(
							'view'        => isset( $a['view'] ) ? $a['view'] : '',
							'view_tablet' => isset( $a['viewTablet'] ) ? $a['viewTablet'] : '',
							'view_phone'  => isset( $a['viewPhone'] ) ? $a['viewPhone'] : '',
							'count'       => isset( $a['count'] ) ? (int) $a['count'] : 0,
							'category'    => isset( $a['category'] ) ? $a['category'] : '',
							'city'        => isset( $a['city'] ) ? $a['city'] : '',
							'featured'    => ! empty( $a['featured'] ) ? '1' : '0',
							'filters'     => ! empty( $a['filters'] ) ? '1' : '0',
							'switcher'    => ! empty( $a['switcher'] ) ? '1' : '0',
							'title'       => isset( $a['title'] ) ? $a['title'] : '',
						)
					);
				},
			)
		)
	);

	register_block_type(
		'bearius-calendar/upcoming',
		array_merge(
			$common,
			array(
				'title'           => __( 'Upcoming events', 'bearius-calendar' ),
				'attributes'      => array(
					'count'     => bcal_block_attr( 'number', 5 ),
					'category'  => bcal_block_attr( 'string', '' ),
					'city'      => bcal_block_attr( 'string', '' ),
					'featured'  => bcal_block_attr( 'boolean', false ),
					'title'     => bcal_block_attr( 'string', '' ),
					'showPlace' => bcal_block_attr( 'boolean', true ),
					'showTime'  => bcal_block_attr( 'boolean', true ),
					'more'      => bcal_block_attr( 'boolean', true ),
				),
				'render_callback' => function ( $a ) {
					return bcal_render_upcoming(
						array(
							'count'      => isset( $a['count'] ) ? (int) $a['count'] : 5,
							'category'   => isset( $a['category'] ) ? $a['category'] : '',
							'city'       => isset( $a['city'] ) ? $a['city'] : '',
							'featured'   => ! empty( $a['featured'] ) ? '1' : '0',
							'title'      => isset( $a['title'] ) ? $a['title'] : '',
							'show_place' => ! empty( $a['showPlace'] ) ? '1' : '0',
							'show_time'  => ! empty( $a['showTime'] ) ? '1' : '0',
							'more'       => ! empty( $a['more'] ) ? '1' : '0',
						)
					);
				},
			)
		)
	);

	register_block_type(
		'bearius-calendar/featured',
		array_merge(
			$common,
			array(
				'title'           => __( 'Featured events', 'bearius-calendar' ),
				'attributes'      => array(
					'view'  => bcal_block_attr( 'string', 'tiles' ),
					'count' => bcal_block_attr( 'number', 6 ),
					'title' => bcal_block_attr( 'string', '' ),
				),
				'render_callback' => function ( $a ) {
					return bcal_render_calendar(
						array(
							'view'     => isset( $a['view'] ) ? $a['view'] : 'tiles',
							'count'    => isset( $a['count'] ) ? max( 1, (int) $a['count'] ) : 6,
							'title'    => isset( $a['title'] ) ? $a['title'] : '',
							'featured' => '1',
							'filters'  => '0',
							'switcher' => '0',
							'paginate' => '0',
						)
					);
				},
			)
		)
	);

	register_block_type(
		'bearius-calendar/event',
		array_merge(
			$common,
			array(
				'title'           => __( 'Event details', 'bearius-calendar' ),
				'uses_context'    => array( 'postId' ),
				'render_callback' => function ( $attrs, $content, $block ) {
					return '<main class="bcal-page">' . bcal_render_single( bcal_block_post_id( $block ) ) . '</main>';
				},
			)
		)
	);

	foreach ( bcal_event_parts() as $part => $label ) {
		register_block_type(
			'bearius-calendar/event-' . $part,
			array_merge(
				$common,
				array(
					/* translators: %s: part of an event, e.g. "Price". */
					'title'           => sprintf( __( 'Event: %s', 'bearius-calendar' ), $label ),
					'uses_context'    => array( 'postId' ),
					'render_callback' => function ( $attrs, $content, $block ) use ( $part ) {
						return bcal_render_event_part( $part, bcal_block_post_id( $block ) );
					},
				)
			)
		);
	}

	register_block_type(
		'bearius-calendar/archive',
		array_merge(
			$common,
			array(
				'title'           => __( 'Events archive', 'bearius-calendar' ),
				'render_callback' => function () {
					return '<main class="bcal-main">' . bcal_render_archive() . '</main>';
				},
			)
		)
	);
}
add_action( 'init', 'bcal_register_blocks', 15 );
