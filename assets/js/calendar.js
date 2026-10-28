/* Bearius Calendar - small progressive enhancements. Everything works without JS. */
( function () {
	'use strict';

	var roots = document.querySelectorAll( '.bcal' );
	for ( var i = 0; i < roots.length; i++ ) {
		roots[ i ].classList.add( 'bcal-js' );
	}

	// Filters: submit on change, the button is only a no-JS fallback.
	document.addEventListener( 'change', function ( event ) {
		var select = event.target;
		if ( select && select.classList && select.classList.contains( 'bcal-select' ) && select.form ) {
			select.form.submit();
		}
	} );

	// Share: native sheet on phones, copy link elsewhere.
	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest ? event.target.closest( '.bcal-share' ) : null;
		if ( ! button ) {
			return;
		}
		var url = button.getAttribute( 'data-url' );
		var title = button.getAttribute( 'data-title' );
		if ( navigator.share ) {
			navigator.share( { title: title, url: url } ).catch( function () {} );
			return;
		}
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( url ).then( function () {
				var label = button.querySelector( 'span' );
				if ( label ) {
					var original = label.textContent;
					label.textContent = button.getAttribute( 'data-done' );
					setTimeout( function () {
						label.textContent = original;
					}, 2000 );
				}
			} );
		}
	} );

	/* ------------------------------------------------------------------
	   Colour mode
	   The CSS already follows known theme switches. Here the real page
	   background behind each calendar is measured, so any theme (or a
	   dark section on a light page) gets the right calendar colours, and
	   accent text outside cards is checked against that background.
	   ------------------------------------------------------------------ */
	var modes = window.bcalModes || {};
	var html = document.documentElement;
	var waitMs = 0;
	var lastMarker = null;
	var timer = 0;
	var canvasCtx = null;

	function clamp( v ) {
		return Math.max( 0, Math.min( 255, v ) );
	}

	function fromLinear( c ) {
		var v = c <= 0.0031308 ? 12.92 * c : 1.055 * Math.pow( c, 1 / 2.4 ) - 0.055;
		return clamp( Math.round( v * 255 ) );
	}

	function oklabToRgb( L, a, b ) {
		var l = Math.pow( L + 0.3963377774 * a + 0.2158037573 * b, 3 );
		var m = Math.pow( L - 0.1055613458 * a - 0.0638541728 * b, 3 );
		var s = Math.pow( L - 0.0894841775 * a - 1.2914855480 * b, 3 );
		return [
			fromLinear( 4.0767416621 * l - 3.3077115913 * m + 0.2309699292 * s ),
			fromLinear( -1.2684380046 * l + 2.6097574011 * m - 0.3413193965 * s ),
			fromLinear( -0.0041960863 * l - 0.7034186147 * m + 1.7076147010 * s )
		];
	}

	function num( part, scale ) {
		part = String( part ).trim();
		if ( '%' === part.slice( -1 ) ) {
			return parseFloat( part ) / 100 * scale;
		}
		return parseFloat( part );
	}

	// Any CSS colour to [ r, g, b, a ] (0-255, alpha 0-1), or null.
	function parse( value ) {
		var str = String( value || '' ).trim().toLowerCase();
		var m;
		if ( ! str ) {
			return null;
		}
		if ( 'transparent' === str ) {
			return [ 0, 0, 0, 0 ];
		}
		m = /^#([0-9a-f]{3,8})$/.exec( str );
		if ( m ) {
			var h = m[ 1 ];
			if ( 3 === h.length || 4 === h.length ) {
				h = h.split( '' ).map( function ( c ) {
					return c + c;
				} ).join( '' );
			}
			if ( 6 === h.length || 8 === h.length ) {
				return [ parseInt( h.substr( 0, 2 ), 16 ), parseInt( h.substr( 2, 2 ), 16 ), parseInt( h.substr( 4, 2 ), 16 ), 8 === h.length ? parseInt( h.substr( 6, 2 ), 16 ) / 255 : 1 ];
			}
		}
		m = /^(rgba?|color|oklab|oklch)\((.*)\)$/.exec( str );
		// color() is read directly only in the sRGB space.
		if ( m && 'color' === m[ 1 ] && ! /^srgb\s/.test( m[ 2 ] ) ) {
			m = null;
		}
		if ( m ) {
			var fn = m[ 1 ];
			var body = m[ 2 ].replace( /^srgb\s+/, '' );
			var alpha = 1;
			var slash = body.split( '/' );
			if ( slash.length > 1 ) {
				alpha = num( slash[ 1 ], 1 );
				body = slash[ 0 ];
			}
			var parts = body.split( /[\s,]+/ ).filter( Boolean );
			if ( 4 === parts.length && 1 === slash.length ) {
				alpha = num( parts[ 3 ], 1 );
			}
			if ( parts.length >= 3 ) {
				var out;
				if ( 'color' === fn ) {
					out = [ num( parts[ 0 ], 1 ) * 255, num( parts[ 1 ], 1 ) * 255, num( parts[ 2 ], 1 ) * 255 ];
				} else if ( 'oklab' === fn ) {
					out = oklabToRgb( num( parts[ 0 ], 1 ), num( parts[ 1 ], 0.4 ), num( parts[ 2 ], 0.4 ) );
				} else if ( 'oklch' === fn ) {
					var hue = parseFloat( parts[ 2 ] ) * Math.PI / 180;
					var chroma = num( parts[ 1 ], 0.4 );
					out = oklabToRgb( num( parts[ 0 ], 1 ), chroma * Math.cos( hue ), chroma * Math.sin( hue ) );
				} else {
					out = [ num( parts[ 0 ], 255 ), num( parts[ 1 ], 255 ), num( parts[ 2 ], 255 ) ];
				}
				if ( out.every( function ( v ) {
					return ! isNaN( v );
				} ) && ! isNaN( alpha ) ) {
					return [ clamp( out[ 0 ] ), clamp( out[ 1 ] ), clamp( out[ 2 ] ), Math.max( 0, Math.min( 1, alpha ) ) ];
				}
			}
		}
		// Other syntaxes (lab, named colours...): let the browser convert.
		try {
			if ( ! canvasCtx ) {
				var canvas = document.createElement( 'canvas' );
				canvas.width = canvas.height = 1;
				canvasCtx = canvas.getContext( '2d', { willReadFrequently: true } );
			}
			canvasCtx.clearRect( 0, 0, 1, 1 );
			canvasCtx.fillStyle = 'rgba(0,0,0,0)';
			canvasCtx.fillStyle = str;
			canvasCtx.fillRect( 0, 0, 1, 1 );
			var d = canvasCtx.getImageData( 0, 0, 1, 1 ).data;
			return [ d[ 0 ], d[ 1 ], d[ 2 ], d[ 3 ] / 255 ];
		} catch ( e ) {
			return null;
		}
	}

	function over( top, bottom ) {
		var a = top[ 3 ];
		return [ 0, 1, 2 ].map( function ( i ) {
			return top[ i ] * a + bottom[ i ] * ( 1 - a );
		} ).concat( 1 );
	}

	function lum( c ) {
		var ch = [ 0, 1, 2 ].map( function ( i ) {
			var v = c[ i ] / 255;
			return v <= 0.03928 ? v / 12.92 : Math.pow( ( v + 0.055 ) / 1.055, 2.4 );
		} );
		return 0.2126 * ch[ 0 ] + 0.7152 * ch[ 1 ] + 0.0722 * ch[ 2 ];
	}

	function contrast( a, b ) {
		var la = lum( a );
		var lb = lum( b );
		return ( Math.max( la, lb ) + 0.05 ) / ( Math.min( la, lb ) + 0.05 );
	}

	function isDark( c ) {
		return contrast( [ 255, 255, 255 ], c ) > contrast( [ 0, 0, 0 ], c );
	}

	function mix( a, b, w ) {
		return [ 0, 1, 2 ].map( function ( i ) {
			return a[ i ] + ( b[ i ] - a[ i ] ) * w;
		} ).concat( 1 );
	}

	// Moves fg towards target, then towards black or white, until it reads on bg.
	function readable( fg, target, bg, min ) {
		var step;
		if ( contrast( fg, bg ) >= min ) {
			return fg;
		}
		for ( step = 1; step <= 20; step++ ) {
			var candidate = mix( fg, target, step / 20 );
			if ( contrast( candidate, bg ) >= min ) {
				return candidate;
			}
		}
		var extreme = isDark( bg ) ? [ 255, 255, 255, 1 ] : [ 0, 0, 0, 1 ];
		for ( step = 1; step <= 20; step++ ) {
			var next = mix( target, extreme, step / 20 );
			if ( contrast( next, bg ) >= min ) {
				return next;
			}
		}
		return extreme;
	}

	function hex( c ) {
		return '#' + [ 0, 1, 2 ].map( function ( i ) {
			var v = Math.round( clamp( c[ i ] ) ).toString( 16 );
			return v.length < 2 ? '0' + v : v;
		} ).join( '' );
	}

	function seconds( list ) {
		return String( list || '0s' ).split( ',' ).map( function ( v ) {
			v = v.trim();
			return 'ms' === v.slice( -2 ) ? parseFloat( v ) : parseFloat( v ) * 1000;
		} );
	}

	function transitionTime( style ) {
		var d = seconds( style.transitionDuration );
		var l = seconds( style.transitionDelay );
		var max = 0;
		for ( var i = 0; i < d.length; i++ ) {
			max = Math.max( max, ( d[ i ] || 0 ) + ( l[ i % l.length ] || 0 ) );
		}
		return max;
	}

	// The colour the calendar sits on, with semi-transparent layers blended.
	function background( root ) {
		var layers = [];
		var image = false;
		var wait = 0;
		for ( var node = root; node && 1 === node.nodeType; node = node.parentElement ) {
			var style = getComputedStyle( node );
			var color = parse( style.backgroundColor );
			wait = Math.max( wait, transitionTime( style ) );
			if ( style.backgroundImage && 'none' !== style.backgroundImage ) {
				image = true;
			}
			if ( color && color[ 3 ] > 0.02 ) {
				layers.push( color );
				if ( color[ 3 ] >= 0.98 ) {
					break;
				}
			}
		}
		if ( ! layers.length ) {
			return { color: null, image: image, wait: wait };
		}
		var result = over( layers[ layers.length - 1 ], [ 255, 255, 255, 1 ] );
		for ( var i = layers.length - 2; i >= 0; i-- ) {
			result = over( layers[ i ], result );
		}
		return { color: result, image: image, wait: wait };
	}

	function measure( root ) {
		var text = parse( getComputedStyle( root ).color );
		var bg = background( root );
		var dark = null;
		waitMs = Math.max( waitMs, bg.wait );
		if ( text && text[ 3 ] > 0 ) {
			text = over( text, bg.color || [ 255, 255, 255, 1 ] );
		} else {
			text = null;
		}
		if ( bg.color && ! bg.image && ( ! text || contrast( bg.color, text ) >= 3 ) ) {
			dark = isDark( bg.color );
		} else if ( text ) {
			// Background unclear (an image, or nothing set): light text means a dark page.
			dark = ! isDark( text );
		} else if ( bg.color ) {
			dark = isDark( bg.color );
		}
		if ( null === dark ) {
			return null;
		}
		var page = bg.color && isDark( bg.color ) === dark ? bg.color : ( dark ? [ 24, 24, 24, 1 ] : [ 255, 255, 255, 1 ] );
		return { dark: dark, bg: page, text: text || ( dark ? [ 232, 232, 232, 1 ] : [ 26, 26, 26, 1 ] ) };
	}

	function setPage( root, dark ) {
		root.classList.toggle( 'bcal--on-dark', true === dark );
		root.classList.toggle( 'bcal--on-light', false === dark );
	}

	// Accent and secondary text outside cards: corrected only when too weak.
	function tune( root, state ) {
		root.style.removeProperty( '--bcal-page-ink' );
		root.style.removeProperty( '--bcal-page-muted' );
		if ( ! state ) {
			return;
		}
		var style = getComputedStyle( root );
		var ink = parse( style.getPropertyValue( '--bcal-page-ink' ) );
		if ( ! ink || contrast( over( ink, state.bg ), state.bg ) < 4.5 ) {
			var accent = parse( style.getPropertyValue( '--bcal-accent' ) );
			var fixed = readable( accent ? over( accent, state.bg ) : state.text, state.text, state.bg, 4.5 );
			root.style.setProperty( '--bcal-page-ink', hex( fixed ) );
		}
		var muted = over( state.text.slice( 0, 3 ).concat( 0.76 ), state.bg );
		if ( contrast( muted, state.bg ) < 4.5 ) {
			root.style.setProperty( '--bcal-page-muted', hex( readable( muted, state.text, state.bg, 4.5 ) ) );
		}
	}

	function markerMode() {
		try {
			if ( modes.dark && document.querySelector( modes.dark ) ) {
				return 'dark';
			}
			if ( modes.light && document.querySelector( modes.light ) ) {
				return 'light';
			}
		} catch ( e ) {}
		return '';
	}

	function evaluate() {
		var list = document.querySelectorAll( '.bcal' );
		waitMs = 0;
		for ( var k = 0; k < list.length; k++ ) {
			var root = list[ k ];
			if ( root.closest( '.bcal-preview' ) ) {
				continue;
			}
			var state = measure( root );
			if ( state ) {
				setPage( root, state.dark );
			}
			tune( root, state );
		}
	}

	// A theme switch changed something on <html> or <body>.
	function onChange() {
		var marker = markerMode();
		if ( marker !== lastMarker ) {
			lastMarker = marker;
			// React at once to a known switch, measure once transitions end.
			var list = document.querySelectorAll( '.bcal' );
			for ( var k = 0; k < list.length; k++ ) {
				setPage( list[ k ], marker ? 'dark' === marker : null );
				tune( list[ k ], null );
			}
		}
		clearTimeout( timer );
		timer = setTimeout( evaluate, Math.min( 1500, waitMs ) + 60 );
	}

	if ( window.getComputedStyle ) {
		lastMarker = markerMode();
		evaluate();
		window.addEventListener( 'load', evaluate );
		window.addEventListener( 'pageshow', evaluate );
		document.addEventListener( 'bcal:refresh', evaluate );
		if ( window.MutationObserver ) {
			var observer = new MutationObserver( onChange );
			observer.observe( html, { attributes: true } );
			if ( document.body ) {
				observer.observe( document.body, { attributes: true } );
			}
		}
		if ( window.matchMedia ) {
			var query = window.matchMedia( '(prefers-color-scheme: dark)' );
			if ( query.addEventListener ) {
				query.addEventListener( 'change', onChange );
			} else if ( query.addListener ) {
				query.addListener( onChange );
			}
		}
	}

	// Directions: Apple Maps on iPhone and iPad when enabled in settings.
	var isApple = /iPad|iPhone|iPod/.test( navigator.userAgent ) || ( navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1 );
	if ( isApple ) {
		var links = document.querySelectorAll( '.bcal-maplink[data-apple]' );
		for ( var j = 0; j < links.length; j++ ) {
			links[ j ].setAttribute( 'href', links[ j ].getAttribute( 'data-apple' ) );
		}
	}
} )();
