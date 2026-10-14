<?php
/**
 * Elementor widget classes. Required only from the Elementor hook, when
 * the base classes exist.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;

/**
 * Shared controls and helpers.
 */
abstract class BCal_Elementor_Base extends Widget_Base {

	/**
	 * Category.
	 *
	 * @return array
	 */
	public function get_categories() {
		return array( 'bearius-calendar' );
	}

	/**
	 * Icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-calendar';
	}

	/**
	 * Keywords.
	 *
	 * @return array
	 */
	public function get_keywords() {
		return array( 'events', 'calendar', 'bearius' );
	}

	/**
	 * View options.
	 *
	 * @param string $empty Label of the empty option.
	 * @return array
	 */
	protected function view_options( $empty ) {
		$options = array( '' => $empty );
		foreach ( bcal_views() as $key => $view ) {
			$options[ $key ] = $view['label'];
		}
		return $options;
	}

	/**
	 * Style tab: accent colour and corner radius for this widget only.
	 */
	protected function style_controls() {
		$this->start_controls_section(
			'bcal_style',
			array(
				'label' => __( 'Calendar style', 'bearius-calendar' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'accent',
			array(
				'label'       => __( 'Accent', 'bearius-calendar' ),
				'type'        => Controls_Manager::COLOR,
				'description' => __( 'Leave empty to use the calendar settings.', 'bearius-calendar' ),
				'selectors'   => array(
					'{{WRAPPER}} .bcal' => '--bcal-accent: {{VALUE}}; --bcal-accent-ink: {{VALUE}}; --bcal-accent-edge: {{VALUE}}; --bcal-soft: color-mix(in srgb, {{VALUE}} 12%, var(--bcal-surface));',
				),
			)
		);
		$this->add_control(
			'radius',
			array(
				'label'      => __( 'Corner radius', 'bearius-calendar' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 32,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .bcal' => '--bcal-radius: {{SIZE}}px; --bcal-radius-sm: max(0px, calc({{SIZE}}px - 4px));',
				),
			)
		);
		$this->end_controls_section();
	}

	/**
	 * Text control.
	 *
	 * @param string $id    ID.
	 * @param string $label Label.
	 */
	protected function text( $id, $label ) {
		$this->add_control(
			$id,
			array(
				'label' => $label,
				'type'  => Controls_Manager::TEXT,
			)
		);
	}

	/**
	 * Switcher control.
	 *
	 * @param string $id      ID.
	 * @param string $label   Label.
	 * @param string $default yes|''.
	 */
	protected function switch_control( $id, $label, $default ) {
		$this->add_control(
			$id,
			array(
				'label'        => $label,
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => $default,
			)
		);
	}

	/**
	 * "yes" to "1".
	 *
	 * @param array  $s   Settings.
	 * @param string $key Key.
	 * @return string
	 */
	protected function flag( $s, $key ) {
		return ( isset( $s[ $key ] ) && 'yes' === $s[ $key ] ) ? '1' : '0';
	}
}

/**
 * Events calendar.
 */
class BCal_Elementor_Calendar extends BCal_Elementor_Base {

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'bcal_calendar';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Events calendar', 'bearius-calendar' );
	}

	/**
	 * Controls.
	 */
	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => __( 'Calendar', 'bearius-calendar' ) ) );
		$this->text( 'title', __( 'Title', 'bearius-calendar' ) );
		$this->add_control(
			'view',
			array(
				'label'   => __( 'View on computers', 'bearius-calendar' ),
				'type'    => Controls_Manager::SELECT,
				'options' => $this->view_options( __( 'Default from settings', 'bearius-calendar' ) ),
				'default' => '',
			)
		);
		$this->add_control(
			'view_tablet',
			array(
				'label'   => __( 'View on tablets', 'bearius-calendar' ),
				'type'    => Controls_Manager::SELECT,
				'options' => $this->view_options( __( 'Same as on computers', 'bearius-calendar' ) ),
				'default' => '',
			)
		);
		$this->add_control(
			'view_phone',
			array(
				'label'   => __( 'View on phones', 'bearius-calendar' ),
				'type'    => Controls_Manager::SELECT,
				'options' => $this->view_options( __( 'Same as on tablets', 'bearius-calendar' ) ),
				'default' => '',
			)
		);
		$this->add_control(
			'count',
			array(
				'label'   => __( 'Events per page (0 = settings)', 'bearius-calendar' ),
				'type'    => Controls_Manager::NUMBER,
				'min'     => 0,
				'max'     => 100,
				'default' => 0,
			)
		);
		$this->text( 'category', __( 'Category slugs (comma separated)', 'bearius-calendar' ) );
		$this->text( 'city', __( 'City slug', 'bearius-calendar' ) );
		$this->switch_control( 'featured', __( 'Featured events only', 'bearius-calendar' ), '' );
		$this->switch_control( 'filters', __( 'Show filters', 'bearius-calendar' ), 'yes' );
		$this->switch_control( 'switcher', __( 'Show view switcher', 'bearius-calendar' ), 'yes' );
		$this->end_controls_section();
		$this->style_controls();
	}

	/**
	 * Output.
	 */
	protected function render() {
		$s = $this->get_settings_for_display();
		echo bcal_render_calendar( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Full calendar markup from the plugin templates, which escape every value.
			array(
				'title'       => isset( $s['title'] ) ? $s['title'] : '',
				'view'        => isset( $s['view'] ) ? $s['view'] : '',
				'view_tablet' => isset( $s['view_tablet'] ) ? $s['view_tablet'] : '',
				'view_phone'  => isset( $s['view_phone'] ) ? $s['view_phone'] : '',
				'count'       => isset( $s['count'] ) ? (int) $s['count'] : 0,
				'category'    => isset( $s['category'] ) ? $s['category'] : '',
				'city'        => isset( $s['city'] ) ? $s['city'] : '',
				'featured'    => $this->flag( $s, 'featured' ),
				'filters'     => $this->flag( $s, 'filters' ),
				'switcher'    => $this->flag( $s, 'switcher' ),
			)
		);
	}
}

/**
 * Upcoming events.
 */
class BCal_Elementor_Upcoming extends BCal_Elementor_Base {

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'bcal_upcoming';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Upcoming events', 'bearius-calendar' );
	}

	/**
	 * Controls.
	 */
	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => __( 'Upcoming events', 'bearius-calendar' ) ) );
		$this->text( 'title', __( 'Title', 'bearius-calendar' ) );
		$this->add_control(
			'count',
			array(
				'label'   => __( 'Number of events', 'bearius-calendar' ),
				'type'    => Controls_Manager::NUMBER,
				'min'     => 1,
				'max'     => 20,
				'default' => 5,
			)
		);
		$this->text( 'category', __( 'Category slugs (comma separated)', 'bearius-calendar' ) );
		$this->text( 'city', __( 'City slug', 'bearius-calendar' ) );
		$this->switch_control( 'featured', __( 'Featured events only', 'bearius-calendar' ), '' );
		$this->switch_control( 'show_time', __( 'Show time', 'bearius-calendar' ), 'yes' );
		$this->switch_control( 'show_place', __( 'Show place', 'bearius-calendar' ), 'yes' );
		$this->switch_control( 'more', __( 'Link to all events', 'bearius-calendar' ), 'yes' );
		$this->end_controls_section();
		$this->style_controls();
	}

	/**
	 * Output.
	 */
	protected function render() {
		$s = $this->get_settings_for_display();
		echo bcal_render_upcoming( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- List markup from the plugin templates, which escape every value.
			array(
				'title'      => isset( $s['title'] ) ? $s['title'] : '',
				'count'      => isset( $s['count'] ) ? (int) $s['count'] : 5,
				'category'   => isset( $s['category'] ) ? $s['category'] : '',
				'city'       => isset( $s['city'] ) ? $s['city'] : '',
				'featured'   => $this->flag( $s, 'featured' ),
				'show_time'  => $this->flag( $s, 'show_time' ),
				'show_place' => $this->flag( $s, 'show_place' ),
				'more'       => $this->flag( $s, 'more' ),
			)
		);
	}
}

/**
 * One part of the current event (for single event templates).
 */
class BCal_Elementor_Event_Part extends BCal_Elementor_Base {

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'bcal_event_part';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Event details part', 'bearius-calendar' );
	}

	/**
	 * Controls.
	 */
	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => __( 'Event details part', 'bearius-calendar' ) ) );
		$this->add_control(
			'part',
			array(
				'label'   => __( 'Show', 'bearius-calendar' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array_merge( array( 'full' => __( 'Whole event page', 'bearius-calendar' ) ), bcal_event_parts() ),
				'default' => 'date',
			)
		);
		$this->end_controls_section();
		$this->style_controls();
	}

	/**
	 * Output.
	 */
	protected function render() {
		$s    = $this->get_settings_for_display();
		$part = isset( $s['part'] ) ? sanitize_key( $s['part'] ) : 'date';
		$id   = (int) get_the_ID();
		if ( 'full' === $part ) {
			echo bcal_render_single( $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Full event markup from the plugin templates, which escape every value; includes the event content after the_content filters, like the_content().
			return;
		}
		$html = bcal_render_event_part( $part, $id );
		if ( '' === $html && is_admin() ) {
			$html = '<p class="bcal-part__hint">' . esc_html__( 'Shows this part of the current event. Use it in the event template or in a query loop of events.', 'bearius-calendar' ) . '</p>';
		}
		echo wp_kses( $html, bcal_kses_html() );
	}
}
