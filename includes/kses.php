<?php
/**
 * Allowed markup for escaping the plugin's own HTML fragments with wp_kses()
 * right before output.
 *
 * @package BeariusCalendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Attributes allowed on every tag.
 *
 * @return array
 */
function bcal_kses_global_attributes() {
	return array(
		'class'            => true,
		'id'               => true,
		'style'            => true,
		'title'            => true,
		'role'             => true,
		'hidden'           => true,
		'tabindex'         => true,
		'lang'             => true,
		'dir'              => true,
		'data-*'           => true,
		'aria-atomic'      => true,
		'aria-busy'        => true,
		'aria-checked'     => true,
		'aria-controls'    => true,
		'aria-current'     => true,
		'aria-describedby' => true,
		'aria-disabled'    => true,
		'aria-expanded'    => true,
		'aria-haspopup'    => true,
		'aria-hidden'      => true,
		'aria-label'       => true,
		'aria-labelledby'  => true,
		'aria-live'        => true,
		'aria-modal'       => true,
		'aria-pressed'     => true,
		'aria-selected'    => true,
		'aria-valuemax'    => true,
		'aria-valuemin'    => true,
		'aria-valuenow'    => true,
	);
}

/**
 * Allowed markup for the plugin's inline SVG icons.
 *
 * @return array
 */
function bcal_kses_svg() {
	static $tags = null;
	if ( null !== $tags ) {
		return $tags;
	}

	$paint = array(
		'class'             => true,
		'fill'              => true,
		'fill-rule'         => true,
		'clip-rule'         => true,
		'stroke'            => true,
		'stroke-width'      => true,
		'stroke-linecap'    => true,
		'stroke-linejoin'   => true,
		'stroke-dasharray'  => true,
		'stroke-dashoffset' => true,
		'stroke-miterlimit' => true,
		'opacity'           => true,
		'transform'         => true,
		'aria-hidden'       => true,
		'focusable'         => true,
		'role'              => true,
	);

	$tags = array(
		'svg'      => $paint + array(
			'xmlns'      => true,
			'viewbox'    => true,
			'width'      => true,
			'height'     => true,
			'aria-label' => true,
		),
		'g'        => $paint,
		'title'    => array(),
		'path'     => $paint + array( 'd' => true ),
		'circle'   => $paint + array(
			'cx' => true,
			'cy' => true,
			'r'  => true,
		),
		'ellipse'  => $paint + array(
			'cx' => true,
			'cy' => true,
			'rx' => true,
			'ry' => true,
		),
		'rect'     => $paint + array(
			'x'      => true,
			'y'      => true,
			'width'  => true,
			'height' => true,
			'rx'     => true,
			'ry'     => true,
		),
		'line'     => $paint + array(
			'x1' => true,
			'y1' => true,
			'x2' => true,
			'y2' => true,
		),
		'polyline' => $paint + array( 'points' => true ),
		'polygon'  => $paint + array( 'points' => true ),
	);

	return $tags;
}

/**
 * Allowed markup for HTML fragments built by the plugin: post markup plus
 * form controls, inline SVG icons, responsive images and ARIA attributes.
 *
 * @return array
 */
function bcal_kses_html() {
	static $tags = null;
	if ( null !== $tags ) {
		return $tags;
	}

	$tags  = wp_kses_allowed_html( 'post' );
	$extra = array(
		'a'        => array(
			'href'     => true,
			'target'   => true,
			'rel'      => true,
			'download' => true,
			'hreflang' => true,
		),
		'img'      => array(
			'src'           => true,
			'srcset'        => true,
			'sizes'         => true,
			'alt'           => true,
			'width'         => true,
			'height'        => true,
			'loading'       => true,
			'decoding'      => true,
			'fetchpriority' => true,
		),
		'button'   => array(
			'type'     => true,
			'name'     => true,
			'value'    => true,
			'disabled' => true,
			'form'     => true,
		),
		'form'     => array(
			'action'  => true,
			'method'  => true,
			'enctype' => true,
			'target'  => true,
		),
		'input'    => array(
			'type'         => true,
			'name'         => true,
			'value'        => true,
			'checked'      => true,
			'disabled'     => true,
			'readonly'     => true,
			'required'     => true,
			'placeholder'  => true,
			'min'          => true,
			'max'          => true,
			'step'         => true,
			'size'         => true,
			'maxlength'    => true,
			'pattern'      => true,
			'autocomplete' => true,
			'list'         => true,
			'accept'       => true,
			'spellcheck'   => true,
			'inputmode'    => true,
		),
		'select'   => array(
			'name'     => true,
			'multiple' => true,
			'disabled' => true,
			'required' => true,
		),
		'option'   => array(
			'value'    => true,
			'selected' => true,
			'disabled' => true,
		),
		'optgroup' => array(
			'label'    => true,
			'disabled' => true,
		),
		'label'    => array( 'for' => true ),
		'textarea' => array(
			'name'        => true,
			'rows'        => true,
			'cols'        => true,
			'placeholder' => true,
			'readonly'    => true,
			'disabled'    => true,
			'spellcheck'  => true,
		),
		'fieldset' => array( 'disabled' => true ),
		'legend'   => array(),
		'details'  => array( 'open' => true ),
		'summary'  => array(),
		'time'     => array( 'datetime' => true ),
		'output'   => array( 'for' => true ),
		'datalist' => array(),
		'nav'      => array(),
		'code'     => array(),
	);

	foreach ( $extra as $tag => $attributes ) {
		$tags[ $tag ] = array_merge( isset( $tags[ $tag ] ) ? $tags[ $tag ] : array(), $attributes );
	}
	$tags = array_merge( $tags, bcal_kses_svg() );

	$global = bcal_kses_global_attributes();
	foreach ( $tags as $tag => $attributes ) {
		$tags[ $tag ] = array_merge( is_array( $attributes ) ? $attributes : array(), $global );
	}

	return $tags;
}

/**
 * Prints a template file directly (values are escaped inside the template).
 *
 * @param string $name Template name.
 * @param array  $args Data.
 */
function bcal_template( $name, $args = array() ) {
	$file = bcal_locate_template( $name );
	if ( $file ) {
		load_template( $file, false, $args );
	}
}
