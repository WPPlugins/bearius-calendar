/* Bearius Calendar - editor blocks (no build step). */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var SelectControl = wp.components.SelectControl;
	var RangeControl = wp.components.RangeControl;
	var TextControl = wp.components.TextControl;
	var ToggleControl = wp.components.ToggleControl;
	var Placeholder = wp.components.Placeholder;
	var ServerSideRender = wp.serverSideRender;
	var views = ( window.bcalBlocks && window.bcalBlocks.views ) || [];

	var setter = function ( props ) {
		return function ( key ) {
			return function ( value ) {
				var patch = {};
				patch[ key ] = value;
				props.setAttributes( patch );
			};
		};
	};

	var preview = function ( name, props, panels ) {
		return el(
			'div',
			useBlockProps(),
			el( InspectorControls, null, panels ),
			el( ServerSideRender, { block: name, attributes: props.attributes } )
		);
	};

	var placeholder = function ( title, text ) {
		return function () {
			return el( 'div', useBlockProps(), el( Placeholder, { icon: 'calendar-alt', label: title, instructions: text } ) );
		};
	};

	var save = function () {
		return null;
	};

	wp.blocks.registerBlockType( 'bearius-calendar/calendar', {
		apiVersion: 3,
		title: __( 'Events calendar', 'bearius-calendar' ),
		icon: 'calendar-alt',
		category: 'widgets',
		edit: function ( props ) {
			var a = props.attributes;
			var set = setter( props );
			var base = [ { value: '', label: __( 'Default from settings', 'bearius-calendar' ) } ].concat( views );
			var same = [ { value: '', label: __( 'Same as above', 'bearius-calendar' ) } ].concat( views );
			return preview( 'bearius-calendar/calendar', props, [
				el(
					PanelBody,
					{ key: 'main', title: __( 'Calendar', 'bearius-calendar' ), initialOpen: true },
					el( TextControl, { label: __( 'Title', 'bearius-calendar' ), value: a.title, onChange: set( 'title' ) } ),
					el( RangeControl, { label: __( 'Events per page (0 = settings)', 'bearius-calendar' ), value: a.count, min: 0, max: 100, onChange: set( 'count' ) } ),
					el( TextControl, { label: __( 'Category slugs (comma separated)', 'bearius-calendar' ), value: a.category, onChange: set( 'category' ) } ),
					el( TextControl, { label: __( 'City slug', 'bearius-calendar' ), value: a.city, onChange: set( 'city' ) } ),
					el( ToggleControl, { label: __( 'Featured events only', 'bearius-calendar' ), checked: a.featured, onChange: set( 'featured' ) } ),
					el( ToggleControl, { label: __( 'Show filters', 'bearius-calendar' ), checked: a.filters, onChange: set( 'filters' ) } ),
					el( ToggleControl, { label: __( 'Show view switcher', 'bearius-calendar' ), checked: a.switcher, onChange: set( 'switcher' ) } )
				),
				el(
					PanelBody,
					{ key: 'views', title: __( 'Views per device', 'bearius-calendar' ), initialOpen: false },
					el( SelectControl, { label: __( 'Computers', 'bearius-calendar' ), value: a.view, options: base, onChange: set( 'view' ) } ),
					el( SelectControl, { label: __( 'Tablets', 'bearius-calendar' ), value: a.viewTablet, options: same, onChange: set( 'viewTablet' ) } ),
					el( SelectControl, { label: __( 'Phones', 'bearius-calendar' ), value: a.viewPhone, options: same, onChange: set( 'viewPhone' ) } )
				)
			] );
		},
		save: save
	} );

	wp.blocks.registerBlockType( 'bearius-calendar/upcoming', {
		apiVersion: 3,
		title: __( 'Upcoming events', 'bearius-calendar' ),
		icon: 'calendar-alt',
		category: 'widgets',
		edit: function ( props ) {
			var a = props.attributes;
			var set = setter( props );
			return preview( 'bearius-calendar/upcoming', props, [
				el(
					PanelBody,
					{ key: 'main', title: __( 'Upcoming events', 'bearius-calendar' ), initialOpen: true },
					el( TextControl, { label: __( 'Title', 'bearius-calendar' ), value: a.title, onChange: set( 'title' ) } ),
					el( RangeControl, { label: __( 'Number of events', 'bearius-calendar' ), value: a.count, min: 1, max: 20, onChange: set( 'count' ) } ),
					el( TextControl, { label: __( 'Category slugs (comma separated)', 'bearius-calendar' ), value: a.category, onChange: set( 'category' ) } ),
					el( TextControl, { label: __( 'City slug', 'bearius-calendar' ), value: a.city, onChange: set( 'city' ) } ),
					el( ToggleControl, { label: __( 'Featured events only', 'bearius-calendar' ), checked: a.featured, onChange: set( 'featured' ) } ),
					el( ToggleControl, { label: __( 'Show time', 'bearius-calendar' ), checked: a.showTime, onChange: set( 'showTime' ) } ),
					el( ToggleControl, { label: __( 'Show place', 'bearius-calendar' ), checked: a.showPlace, onChange: set( 'showPlace' ) } ),
					el( ToggleControl, { label: __( 'Link to all events', 'bearius-calendar' ), checked: a.more, onChange: set( 'more' ) } )
				)
			] );
		},
		save: save
	} );

	wp.blocks.registerBlockType( 'bearius-calendar/featured', {
		apiVersion: 3,
		title: __( 'Featured events', 'bearius-calendar' ),
		icon: 'calendar-alt',
		category: 'widgets',
		edit: function ( props ) {
			var a = props.attributes;
			var set = setter( props );
			return preview( 'bearius-calendar/featured', props, [
				el(
					PanelBody,
					{ key: 'main', title: __( 'Featured events', 'bearius-calendar' ), initialOpen: true },
					el( TextControl, { label: __( 'Title', 'bearius-calendar' ), value: a.title, onChange: set( 'title' ) } ),
					el( SelectControl, { label: __( 'View', 'bearius-calendar' ), value: a.view, options: views, onChange: set( 'view' ) } ),
					el( RangeControl, { label: __( 'Number of events', 'bearius-calendar' ), value: a.count, min: 1, max: 24, onChange: set( 'count' ) } )
				)
			] );
		},
		save: save
	} );

	var parts = {
		date: __( 'Date and time', 'bearius-calendar' ),
		place: __( 'Venue and address', 'bearius-calendar' ),
		tickets: __( 'Ticket buttons', 'bearius-calendar' ),
		directions: __( 'Directions link', 'bearius-calendar' ),
		price: __( 'Price', 'bearius-calendar' )
	};
	Object.keys( parts ).forEach( function ( part ) {
		var title = __( 'Event:', 'bearius-calendar' ) + ' ' + parts[ part ];
		wp.blocks.registerBlockType( 'bearius-calendar/event-' + part, {
			apiVersion: 3,
			title: title,
			icon: 'calendar-alt',
			category: 'widgets',
			usesContext: [ 'postId' ],
			edit: placeholder( title, __( 'Shows this part of the current event. Use it in the event template or in a query loop of events.', 'bearius-calendar' ) ),
			save: save
		} );
	} );

	wp.blocks.registerBlockType( 'bearius-calendar/event', {
		apiVersion: 3,
		title: __( 'Event details', 'bearius-calendar' ),
		icon: 'calendar-alt',
		category: 'widgets',
		usesContext: [ 'postId' ],
		edit: placeholder( __( 'Event details', 'bearius-calendar' ), __( 'Shows the current event with the layout chosen in the calendar settings.', 'bearius-calendar' ) ),
		save: save
	} );

	wp.blocks.registerBlockType( 'bearius-calendar/archive', {
		apiVersion: 3,
		title: __( 'Events archive', 'bearius-calendar' ),
		icon: 'calendar-alt',
		category: 'widgets',
		edit: placeholder( __( 'Events archive', 'bearius-calendar' ), __( 'Shows the archive title and the calendar, filtered by the current category, city, venue or organizer.', 'bearius-calendar' ) ),
		save: save
	} );
} )( window.wp );
