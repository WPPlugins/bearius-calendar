/* Bearius Calendar - admin interface (vanilla JS, no dependencies). */
( function () {
	'use strict';

	var A = window.bcalAdmin || {};
	var i18n = A.i18n || {};

	/* ======================================================================
	   Helpers
	   ====================================================================== */

	function $( sel, root ) {
		return ( root || document ).querySelector( sel );
	}

	function $$( sel, root ) {
		return Array.prototype.slice.call( ( root || document ).querySelectorAll( sel ) );
	}

	function fmt( str ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var n = 0;
		return String( str || '' ).replace( /%(?:(\d+)\$)?[sd]/g, function ( match, pos ) {
			var value = pos ? args[ parseInt( pos, 10 ) - 1 ] : args[ n++ ];
			return undefined === value ? '' : value;
		} );
	}

	var pluralRules = null;
	function plural( forms, count ) {
		if ( ! forms ) {
			return '';
		}
		if ( ! pluralRules && window.Intl && Intl.PluralRules ) {
			try {
				pluralRules = new Intl.PluralRules( A.locale || 'en' );
			} catch ( e ) {
				pluralRules = new Intl.PluralRules( 'en' );
			}
		}
		var cat = pluralRules ? pluralRules.select( count ) : ( 1 === count ? 'one' : 'other' );
		return forms[ cat ] || forms.other || forms.one || '';
	}

	function post( action, data ) {
		var body = new FormData();
		body.append( 'action', action );
		body.append( 'nonce', A.nonce || '' );
		Object.keys( data || {} ).forEach( function ( key ) {
			var value = data[ key ];
			if ( value && 'object' === typeof value ) {
				Object.keys( value ).forEach( function ( inner ) {
					body.append( key + '[' + inner + ']', value[ inner ] );
				} );
			} else {
				body.append( key, value );
			}
		} );
		return fetch( A.ajax, { method: 'POST', body: body, credentials: 'same-origin' } ).then( function ( response ) {
			return response.json();
		} );
	}

	function debounce( fn, wait ) {
		var timer;
		return function () {
			var args = arguments;
			var self = this;
			clearTimeout( timer );
			timer = setTimeout( function () {
				fn.apply( self, args );
			}, wait );
		};
	}

	// HTML escape for text and attribute values (quotes included).
	function esc( text ) {
		return ( null === text || undefined === text ? '' : String( text ) )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#39;' );
	}

	var ICONS = {
		check: '<svg class="bcal-ai" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>',
		alert: '<svg class="bcal-ai" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4l9 16H3z"/><path d="M12 10v4M12 17h.01"/></svg>',
		plus: '<svg class="bcal-ai" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>',
		close: '<svg class="bcal-ai" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>',
		repeat: '<svg class="bcal-ai" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 2l3 3-3 3"/><path d="M4 11V9a4 4 0 0 1 4-4h12"/><path d="M7 22l-3-3 3-3"/><path d="M20 13v2a4 4 0 0 1-4 4H4"/></svg>'
	};

	/* ======================================================================
	   Colour engine (mirrors includes/colors.php)
	   ====================================================================== */

	var C = {
		norm: function ( hex ) {
			var h = String( hex || '' ).trim().replace( /^#/, '' );
			if ( /^[0-9a-f]{3}$/i.test( h ) ) {
				h = h.replace( /(.)/g, '$1$1' );
			}
			return /^[0-9a-f]{6}$/i.test( h ) ? '#' + h.toUpperCase() : '';
		},
		rgb: function ( hex ) {
			var h = C.norm( hex );
			if ( ! h ) {
				return null;
			}
			return [ parseInt( h.substr( 1, 2 ), 16 ), parseInt( h.substr( 3, 2 ), 16 ), parseInt( h.substr( 5, 2 ), 16 ) ];
		},
		hex: function ( rgb ) {
			return '#' + rgb.map( function ( c ) {
				var v = Math.max( 0, Math.min( 255, Math.round( c ) ) ).toString( 16 );
				return v.length < 2 ? '0' + v : v;
			} ).join( '' ).toUpperCase();
		},
		lum: function ( hex ) {
			var rgb = C.rgb( hex );
			if ( ! rgb ) {
				return 0;
			}
			var ch = rgb.map( function ( v ) {
				var c = v / 255;
				return c <= 0.03928 ? c / 12.92 : Math.pow( ( c + 0.055 ) / 1.055, 2.4 );
			} );
			return 0.2126 * ch[ 0 ] + 0.7152 * ch[ 1 ] + 0.0722 * ch[ 2 ];
		},
		contrast: function ( a, b ) {
			var la = C.lum( a );
			var lb = C.lum( b );
			return ( Math.max( la, lb ) + 0.05 ) / ( Math.min( la, lb ) + 0.05 );
		},
		mix: function ( a, b, w ) {
			var ra = C.rgb( a );
			var rb = C.rgb( b );
			if ( ! ra || ! rb ) {
				return C.norm( a );
			}
			w = Math.max( 0, Math.min( 1, w ) );
			return C.hex( [ 0, 1, 2 ].map( function ( i ) {
				return ra[ i ] + ( rb[ i ] - ra[ i ] ) * w;
			} ) );
		},
		extreme: function ( bg ) {
			return C.contrast( '#000000', bg ) >= C.contrast( '#FFFFFF', bg ) ? '#000000' : '#FFFFFF';
		},
		ensure: function ( fg, bg, min ) {
			fg = C.norm( fg );
			bg = C.norm( bg );
			if ( ! fg || ! bg || C.contrast( fg, bg ) >= min ) {
				return fg;
			}
			var target = C.extreme( bg );
			for ( var step = 1; step <= 20; step++ ) {
				var candidate = C.mix( fg, target, step / 20 );
				if ( C.contrast( candidate, bg ) >= min ) {
					return candidate;
				}
			}
			return target;
		},
		onFill: function ( hex ) {
			hex = C.norm( hex ) || '#2A45C4';
			return C.contrast( '#FFFFFF', hex ) >= C.contrast( '#111111', hex ) ? '#FFFFFF' : '#111111';
		}
	};

	function modeTokens( c, dark, auto ) {
		var surface = C.norm( c.surface ) || ( dark ? '#141B26' : '#FFFFFF' );
		var accent = C.norm( c.accent ) || '#2A45C4';
		var text = C.norm( c.text ) || C.extreme( surface );
		var muted = C.norm( c.muted ) || C.mix( text, surface, 0.35 );
		var border = C.norm( c.border ) || C.mix( surface, text, 0.18 );
		var raw = { text: text, muted: muted, accent: accent };
		var ink = accent;
		var edge = accent;

		if ( auto ) {
			text = C.ensure( text, surface, 4.5 );
			muted = C.ensure( muted, surface, 4.5 );
			border = C.ensure( border, surface, 1.25 );
			ink = C.ensure( accent, surface, 4.5 );
			edge = C.ensure( accent, surface, 1.4 );
		}

		var onAccent = C.onFill( accent );

		return {
			accent: accent,
			'on-accent': onAccent,
			'accent-ink': ink,
			'accent-hover': C.mix( accent, '#FFFFFF' === onAccent ? '#000000' : '#FFFFFF', 0.14 ),
			'accent-edge': edge,
			surface: surface,
			text: text,
			muted: muted,
			border: border,
			soft: C.mix( surface, accent, dark ? 0.2 : 0.1 ),
			tint: C.mix( surface, text, dark ? 0.07 : 0.045 ),
			strong: text,
			'on-strong': surface,
			_report: {
				text: [ C.contrast( text, surface ), text !== raw.text ],
				muted: [ C.contrast( muted, surface ), muted !== raw.muted ],
				accent: [ C.contrast( ink, surface ), ink !== raw.accent ],
				button: [ C.contrast( onAccent, accent ), false ]
			}
		};
	}

	function inheritTokens( accent ) {
		var onAccent = C.onFill( accent );
		return {
			accent: accent,
			'on-accent': onAccent,
			'accent-ink': 'var(--bcal-page-ink)',
			'accent-hover': C.mix( accent, '#FFFFFF' === onAccent ? '#000000' : '#FFFFFF', 0.14 ),
			'accent-edge': 'var(--bcal-accent)',
			surface: 'transparent',
			text: 'currentColor',
			muted: 'color-mix(in srgb, currentColor 72%, transparent)',
			border: 'color-mix(in srgb, currentColor 18%, transparent)',
			soft: 'color-mix(in srgb, var(--bcal-accent) 12%, transparent)',
			tint: 'color-mix(in srgb, currentColor 5%, transparent)',
			strong: 'var(--bcal-accent)',
			'on-strong': onAccent
		};
	}

	/* ======================================================================
	   Settings screen
	   ====================================================================== */

	function initSettings( form ) {
		var savebar = $( '[data-bcal-savebar]', form );
		var saveState = $( '[data-bcal-savebar-state]', form );
		var dirty = false;
		var applying = false;

		function inputsFor( key ) {
			return $$( '[data-bcal-input="' + key + '"]', form );
		}

		function valueOf( key ) {
			var inputs = inputsFor( key );
			if ( ! inputs.length ) {
				return '';
			}
			var first = inputs[ 0 ];
			if ( 'radio' === first.type ) {
				var checked = inputs.filter( function ( el ) {
					return el.checked;
				} )[ 0 ];
				return checked ? checked.value : '';
			}
			if ( 'checkbox' === first.type && 1 === inputs.length ) {
				return first.checked ? '1' : '0';
			}
			return first.value;
		}

		function markDirty() {
			if ( dirty || ! savebar ) {
				return;
			}
			dirty = true;
			savebar.classList.add( 'is-dirty' );
			if ( saveState ) {
				saveState.textContent = i18n.unsaved || '';
			}
		}

		form.addEventListener( 'input', markDirty );
		form.addEventListener( 'change', markDirty );
		form.addEventListener( 'submit', function () {
			dirty = false;
		} );
		window.addEventListener( 'beforeunload', function ( event ) {
			if ( dirty ) {
				event.preventDefault();
				event.returnValue = i18n.leave || '';
			}
		} );

		// Rows shown only for some values of another field.
		function applyConditions() {
			$$( '[data-show-if]', form ).forEach( function ( row ) {
				var parts = row.getAttribute( 'data-show-if' ).split( ':' );
				var allowed = ( parts[ 1 ] || '' ).split( ',' );
				row.hidden = allowed.indexOf( valueOf( parts[ 0 ] ) ) < 0;
			} );
			$$( '.bcal-sec__panel', form ).forEach( function ( panel ) {
				var first = true;
				$$( ':scope > .bcal-field', panel ).forEach( function ( row ) {
					row.classList.remove( 'is-first-visible' );
					if ( ! row.hidden && first ) {
						row.classList.add( 'is-first-visible' );
						first = false;
					}
				} );
				// A section with no visible rows is hidden as a whole.
				var section = panel.closest( '.bcal-sec' );
				if ( section ) {
					section.hidden = first;
				}
			} );
		}
		form.addEventListener( 'change', applyConditions );
		applyConditions();

		// Colour fields: swatch plus HEX text.
		$$( '.bcal-color', form ).forEach( function ( wrap ) {
			var swatch = $( '[data-bcal-swatch]', wrap );
			var hex = $( '[data-bcal-color]', wrap );
			swatch.addEventListener( 'input', function () {
				hex.value = swatch.value.toUpperCase();
				hex.classList.remove( 'is-invalid' );
				hex.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			} );
			hex.addEventListener( 'input', function () {
				var value = C.norm( hex.value );
				hex.classList.toggle( 'is-invalid', ! value && '' !== hex.value.trim() );
				if ( value ) {
					swatch.value = value.toLowerCase();
				}
			} );
			hex.addEventListener( 'blur', function () {
				var value = C.norm( hex.value );
				if ( value ) {
					hex.value = value;
				}
			} );
		} );

		// Presets fill every colour field. Editing a colour afterwards marks "Custom".
		var presetInputs = $$( '[data-bcal-preset]', form );
		function syncPresetCards() {
			presetInputs.forEach( function ( input ) {
				input.closest( '.bcal-preset' ).classList.toggle( 'is-checked', input.checked );
			} );
		}
		presetInputs.forEach( function ( input ) {
			input.addEventListener( 'change', function () {
				syncPresetCards();
				var colors = ( A.presets || {} )[ input.value ];
				if ( ! input.checked || ! colors ) {
					return;
				}
				applying = true;
				Object.keys( colors ).forEach( function ( key ) {
					var field = $( '[data-bcal-color="' + key + '"]', form );
					if ( field && colors[ key ] ) {
						field.value = colors[ key ];
						field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
					}
				} );
				applying = false;
				refresh();
			} );
			input.addEventListener( 'focus', function () {
				input.closest( '.bcal-preset' ).classList.add( 'is-focus' );
			} );
			input.addEventListener( 'blur', function () {
				input.closest( '.bcal-preset' ).classList.remove( 'is-focus' );
			} );
		} );
		syncPresetCards();

		form.addEventListener( 'input', function ( event ) {
			if ( applying || ! event.target.hasAttribute( 'data-bcal-color' ) ) {
				return;
			}
			var custom = presetInputs.filter( function ( el ) {
				return 'custom' === el.value;
			} )[ 0 ];
			if ( custom && ! custom.checked ) {
				custom.checked = true;
				syncPresetCards();
			}
		} );

		// Duration quick choices.
		$$( '[data-bcal-duration]', form ).forEach( function ( wrap ) {
			var input = $( 'input[type="number"]', wrap );
			var buttons = $$( '.bcal-quick__btn', wrap );
			function sync() {
				buttons.forEach( function ( btn ) {
					btn.classList.toggle( 'is-active', String( parseInt( input.value || '0', 10 ) ) === btn.getAttribute( 'data-value' ) );
				} );
			}
			buttons.forEach( function ( btn ) {
				btn.addEventListener( 'click', function () {
					input.value = btn.getAttribute( 'data-value' );
					input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
					sync();
				} );
			} );
			input.addEventListener( 'input', sync );
		} );

		// Range outputs.
		$$( '.bcal-range', form ).forEach( function ( wrap ) {
			var input = $( 'input[type="range"]', wrap );
			var out = $( '[data-bcal-range-out]', wrap );
			input.addEventListener( 'input', function () {
				out.textContent = input.value;
			} );
		} );

		// Live preview and contrast report.
		var preview = $( '[data-bcal-preview]' );
		var root = preview ? $( '[data-bcal-preview-root]', preview ) : null;
		var stage = preview ? $( '[data-bcal-preview-stage]', preview ) : null;
		var modeButtons = preview ? $$( '[data-bcal-preview-mode]', preview ) : [];
		var checks = preview ? $( '[data-bcal-checks]', preview ) : null;
		var previewMode = 'light';
		// The preview stage stands in for the site: a light or a dark page.
		var PAGE = {
			light: { bg: '#F3F4F6', text: '#1D2327', assumed: '#FFFFFF' },
			dark: { bg: '#141517', text: '#E6E8EB', assumed: '#181818' }
		};

		// Accent text on the page, the same way the site does it: checked
		// against a typical page first, then against the real background.
		function pageInk( accent, page ) {
			var ink = C.ensure( accent, page.assumed, 5 );
			if ( C.contrast( ink, page.bg ) >= 4.5 ) {
				return ink;
			}
			for ( var step = 1; step <= 20; step++ ) {
				var candidate = C.mix( ink, page.text, step / 20 );
				if ( C.contrast( candidate, page.bg ) >= 4.5 ) {
					return candidate;
				}
			}
			return C.ensure( page.text, page.bg, 4.5 );
		}

		function colors( prefix ) {
			return {
				accent: valueOf( prefix + 'accent' ),
				surface: valueOf( prefix + 'surface' ),
				text: valueOf( prefix + 'text' ),
				muted: valueOf( prefix + 'muted' ),
				border: valueOf( prefix + 'border' )
			};
		}

		function accentHex() {
			var own = C.norm( valueOf( 'accent' ) ) || '#2A45C4';
			if ( 'theme' === valueOf( 'accent_source' ) ) {
				var themed = ( A.themeColors || {} )[ valueOf( 'theme_color' ) ];
				return C.norm( themed ) || own;
			}
			return own;
		}

		function note( key, report, auto ) {
			var field = $( '[data-bcal-color="' + key + '"]', form );
			var el = field ? $( '[data-bcal-color-note]', field.closest( '.bcal-color' ) ) : null;
			if ( ! el ) {
				return;
			}
			if ( auto && report[ 1 ] ) {
				el.innerHTML = ICONS.alert + esc( i18n.adjusted );
				el.hidden = false;
			} else if ( ! auto && report[ 0 ] < 4.5 ) {
				el.innerHTML = ICONS.alert + esc( i18n.tooWeak + ' ' + report[ 0 ].toFixed( 1 ) + ':1' );
				el.hidden = false;
			} else {
				el.hidden = true;
			}
		}

		function refresh() {
			var auto = true;
			var mode = valueOf( 'color_mode' ) || 'auto';
			var accent = accentHex();
			var light = modeTokens( { accent: accent, surface: valueOf( 'surface' ), text: valueOf( 'text' ), muted: valueOf( 'muted' ), border: valueOf( 'border' ) }, false, auto );
			var darkColors = colors( 'dark_' );
			if ( 'theme' === valueOf( 'accent_source' ) || ! C.norm( darkColors.accent ) ) {
				darkColors.accent = accent;
			}
			var dark = modeTokens( darkColors, true, auto );

			[ 'text', 'muted', 'accent' ].forEach( function ( key ) {
				note( key, light._report[ key ], auto );
				note( 'dark_' + key, dark._report[ key ], auto );
			} );

			// Custom preset card mirrors the current fields.
			var sample = $( '[data-bcal-custom-sample]', form );
			if ( sample ) {
				sample.style.setProperty( '--c-surface', light.surface );
				sample.style.setProperty( '--c-text', light.text );
				sample.style.setProperty( '--c-muted', light.muted );
				sample.style.setProperty( '--c-accent', accent );
				sample.style.setProperty( '--c-dsurface', dark.surface );
				sample.style.setProperty( '--c-dtext', dark.text );
				sample.style.setProperty( '--c-dmuted', dark.muted );
				sample.style.setProperty( '--c-daccent', dark.accent );
			}

			if ( ! root ) {
				return;
			}

			// The preview always offers a light and a dark page. The calendar
			// colours on it depend on the colour mode.
			modeButtons.forEach( function ( btn ) {
				var active = btn.getAttribute( 'data-bcal-preview-mode' ) === previewMode;
				btn.hidden = false;
				btn.classList.toggle( 'is-active', active );
				btn.setAttribute( 'aria-pressed', active ? 'true' : 'false' );
			} );
			var page = PAGE[ previewMode ] || PAGE.light;
			var set = 'inherit' === mode ? 'inherit' : ( 'auto' === mode ? previewMode : mode );
			var tokens = 'inherit' === set ? inheritTokens( accent ) : ( 'dark' === set ? dark : light );
			var inkBase = 'dark' === set ? dark.accent : accent;
			var ink = pageInk( inkBase, page );

			Object.keys( tokens ).forEach( function ( key ) {
				if ( '_' !== key.charAt( 0 ) ) {
					root.style.setProperty( '--bcal-' + key, tokens[ key ] );
				}
			} );
			root.style.setProperty( '--bcal-page-ink', ink );
			var radius = parseInt( valueOf( 'radius' ) || '12', 10 );
			root.style.setProperty( '--bcal-radius', radius + 'px' );
			root.style.setProperty( '--bcal-radius-sm', Math.max( 0, radius - 4 ) + 'px' );
			root.style.colorScheme = 'inherit' === set ? '' : ( 'dark' === set ? 'dark' : 'light' );
			stage.classList.toggle( 'is-dark', 'dark' === previewMode );

			if ( checks ) {
				var rows = [];
				if ( tokens._report ) {
					rows.push(
						[ i18n.checkText, tokens._report.text ],
						[ i18n.checkMuted, tokens._report.muted ],
						[ i18n.checkAccent, tokens._report.accent ],
						[ i18n.checkButton, tokens._report.button ]
					);
				} else {
					rows.push( [ i18n.checkButton, [ C.contrast( C.onFill( accent ), accent ), false ] ] );
				}
				rows.push( [ i18n.checkPage, [ C.contrast( ink, page.bg ), ink !== C.norm( inkBase ) ] ] );
				checks.innerHTML = rows.map( function ( row ) {
					var ratio = row[ 1 ][ 0 ];
					var state = row[ 1 ][ 1 ] ? 'is-fixed' : ( ratio >= 4.5 ? 'is-ok' : 'is-low' );
					var label = row[ 1 ][ 1 ] ? i18n.adjusted : ( ratio >= 4.5 ? '' : i18n.tooWeak );
					var icon = 'is-ok' === state ? ICONS.check : ICONS.alert;
					return '<li><span class="bcal-checks__name">' + esc( row[ 0 ] ) + '</span><span class="bcal-checks__ratio">' + ratio.toFixed( 1 ) + ':1</span><span class="bcal-checks__state ' + state + '">' + icon + esc( label ) + '</span></li>';
				} ).join( '' );
			}
		}

		modeButtons.forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				previewMode = btn.getAttribute( 'data-bcal-preview-mode' );
				refresh();
			} );
		} );
		if ( preview ) {
			$$( 'a', preview ).forEach( function ( link ) {
				link.addEventListener( 'click', function ( event ) {
					event.preventDefault();
				} );
			} );
		}
		form.addEventListener( 'input', refresh );
		form.addEventListener( 'change', refresh );
		refresh();
	}

	/* ======================================================================
	   Tools
	   ====================================================================== */

	function initTools() {
		$$( '[data-bcal-copy]' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				var text = button.getAttribute( 'data-bcal-copy' );
				var done = function () {
					var title = button.getAttribute( 'title' );
					button.classList.add( 'is-done' );
					button.setAttribute( 'title', i18n.copied || '' );
					setTimeout( function () {
						button.classList.remove( 'is-done' );
						button.setAttribute( 'title', title );
					}, 1600 );
				};
				if ( navigator.clipboard && navigator.clipboard.writeText ) {
					navigator.clipboard.writeText( text ).then( done );
				}
			} );
		} );

		var button = $( '[data-bcal-rebuild]' );
		if ( ! button ) {
			return;
		}
		var out = $( '[data-bcal-progress]' );
		var bar = $( '[data-bcal-progress-bar]' );
		var fill = bar ? $( 'span', bar ) : null;
		var step = function ( offset ) {
			post( 'bcal_rebuild', { offset: offset } )
				.then( function ( json ) {
					if ( ! json || ! json.success ) {
						throw new Error( 'bcal' );
					}
					var data = json.data;
					if ( fill && data.total ) {
						fill.style.width = Math.min( 100, Math.round( ( data.next / data.total ) * 100 ) ) + '%';
					}
					out.textContent = fmt( i18n.progress, data.next, data.total );
					if ( data.done ) {
						out.textContent = i18n.done;
						if ( fill ) {
							fill.style.width = '100%';
						}
						button.disabled = false;
						return;
					}
					step( data.next );
				} )
				.catch( function () {
					out.textContent = i18n.error;
					button.disabled = false;
				} );
		};
		button.addEventListener( 'click', function () {
			button.disabled = true;
			out.textContent = i18n.working;
			if ( bar ) {
				bar.hidden = false;
				fill.style.width = '0';
			}
			step( 0 );
		} );
	}

	/* ======================================================================
	   Event editor
	   ====================================================================== */

	function parseDate( value ) {
		var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec( value || '' );
		return m ? new Date( parseInt( m[ 1 ], 10 ), parseInt( m[ 2 ], 10 ) - 1, parseInt( m[ 3 ], 10 ), 12, 0, 0 ) : null;
	}

	function isoDate( date ) {
		var pad = function ( n ) {
			return n < 10 ? '0' + n : String( n );
		};
		return date.getFullYear() + '-' + pad( date.getMonth() + 1 ) + '-' + pad( date.getDate() );
	}

	function hhmm( date ) {
		var pad = function ( n ) {
			return n < 10 ? '0' + n : String( n );
		};
		return pad( date.getHours() ) + ':' + pad( date.getMinutes() );
	}

	function intl( date, options ) {
		try {
			return new Intl.DateTimeFormat( A.locale || undefined, options ).format( date );
		} catch ( e ) {
			return date.toDateString();
		}
	}

	function durationLabel( minutes ) {
		var h = Math.floor( minutes / 60 );
		var m = minutes % 60;
		var parts = [];
		if ( h ) {
			parts.push( h + ' ' + ( i18n.hours || 'h' ) );
		}
		if ( m || ! h ) {
			parts.push( m + ' ' + ( i18n.minutes || 'min' ) );
		}
		return parts.join( ' ' );
	}

	function initEditor( box ) {
		var startDate = $( '[data-bcal-start-date]', box );
		var startTime = $( '[data-bcal-start-time]', box );
		var endDate = $( '[data-bcal-end-date]', box );
		var endTime = $( '[data-bcal-end-time]', box );
		var endInputs = $( '[data-bcal-end-inputs]', box );
		var endAuto = $( '[data-bcal-end-auto]', box );
		var autoText = $( '[data-bcal-auto-text]', box );
		var allDay = $( '[data-bcal-allday]', box );
		var tile = $( '[data-bcal-tile]', box );
		var duration = parseInt( A.duration || 0, 10 );
		var autoMode = !! ( endAuto && ! endAuto.hidden );

		function startObject() {
			var date = parseDate( startDate.value );
			if ( ! date ) {
				return null;
			}
			var t = /^(\d{2}):(\d{2})$/.exec( startTime.value || '' );
			if ( ! t ) {
				return null;
			}
			date.setHours( parseInt( t[ 1 ], 10 ), parseInt( t[ 2 ], 10 ), 0, 0 );
			return date;
		}

		function updateTile() {
			var date = parseDate( startDate.value );
			tile.classList.toggle( 'is-empty', ! date );
			if ( ! date ) {
				return;
			}
			$( '[data-bcal-tile-month]', tile ).textContent = intl( date, { month: 'short' } );
			$( '[data-bcal-tile-day]', tile ).textContent = String( date.getDate() );
			$( '[data-bcal-tile-wd]', tile ).textContent = intl( date, { weekday: 'long' } );
		}

		function updateAuto() {
			if ( ! autoText || ! duration ) {
				return;
			}
			var start = startObject();
			if ( ! start ) {
				autoText.textContent = fmt( i18n.autoEndWait, durationLabel( duration ) );
				return;
			}
			var end = new Date( start.getTime() + duration * 60000 );
			autoText.textContent = fmt( i18n.autoEnd, intl( end, { hour: 'numeric', minute: '2-digit', hour12: !! A.hour12 } ), durationLabel( duration ) );
		}

		function setAuto( on ) {
			autoMode = on;
			if ( endAuto ) {
				endAuto.hidden = ! on;
			}
			endInputs.hidden = on;
			if ( on ) {
				endDate.value = '';
				endTime.value = '';
			}
		}

		function syncAllDay() {
			var on = allDay.checked;
			[ startTime, endTime ].forEach( function ( el ) {
				el.disabled = on;
			} );
			if ( ! duration ) {
				return;
			}
			if ( on ) {
				if ( endAuto ) {
					endAuto.hidden = true;
				}
				endInputs.hidden = false;
			} else if ( ! endDate.value && ! endTime.value ) {
				setAuto( true );
			}
		}

		var manual = $( '[data-bcal-end-manual]', box );
		if ( manual ) {
			manual.addEventListener( 'click', function () {
				var start = startObject();
				setAuto( false );
				if ( start ) {
					var end = new Date( start.getTime() + duration * 60000 );
					endDate.value = isoDate( end );
					endTime.value = hhmm( end );
				}
				endTime.focus();
			} );
		}
		var useAuto = $( '[data-bcal-end-use-auto]', box );
		if ( useAuto ) {
			useAuto.addEventListener( 'click', function () {
				setAuto( true );
				updateAuto();
			} );
		}

		startDate.addEventListener( 'change', function () {
			updateTile();
			updateAuto();
			updateMonthly();
			updateRepeat();
		} );
		startDate.addEventListener( 'input', updateTile );
		startTime.addEventListener( 'input', updateAuto );
		startTime.addEventListener( 'change', updateAuto );
		allDay.addEventListener( 'change', syncAllDay );
		updateTile();
		updateAuto();
		syncAllDay();
		if ( autoMode && duration && ! allDay.checked ) {
			setAuto( true );
		}

		// Repeat rules.
		var freqInputs = $$( '[data-bcal-freq]', box );
		var repeatBox = $( '[data-bcal-repeat]', box );
		var weeklyRow = $( '[data-bcal-weekly]', box );
		var interval = $( '[data-bcal-interval]', box );
		var unit = $( '[data-bcal-unit]', box );
		var times = $( '[data-bcal-times]', box );
		var count = $( '[data-bcal-count]', box );
		var until = $( '[data-bcal-until]', box );
		var dayInputs = $$( '[data-bcal-day]', box );
		var endsInputs = $$( '[data-bcal-ends]', box );
		var summary = $( '[data-bcal-summary]', box );
		var monthlyRow = $( '[data-bcal-monthly]', box );
		var monthlyInputs = $$( '[data-bcal-monthly-mode]', box );
		var customBox = $( '[data-bcal-custom]', box );
		var rdHidden = $( '[data-bcal-rdates-value]', box );

		function ucfirst( text ) {
			text = String( text || '' );
			return text ? text.charAt( 0 ).toUpperCase() + text.slice( 1 ) : text;
		}

		function monthlyInfo( date ) {
			var day = date.getDate();
			var wd = 0 === date.getDay() ? 7 : date.getDay();
			var nth = Math.ceil( day / 7 );
			var dim = new Date( date.getFullYear(), date.getMonth() + 1, 0 ).getDate();
			var ph = A.phrases || {};
			var ordinals = ph.ordinals || {};
			return {
				day: day,
				nthOk: nth <= 4,
				lastOk: day + 7 > dim,
				nth: fmt( ( ph.nth || {} )[ wd ] || '', ordinals[ Math.min( 4, nth ) ] || String( nth ) ),
				last: ( ph.last || {} )[ wd ] || ''
			};
		}

		function monthlyMode() {
			var checked = monthlyInputs.filter( function ( el ) {
				return el.checked;
			} )[ 0 ];
			return checked ? checked.value : 'day';
		}

		function updateMonthly() {
			if ( ! monthlyRow ) {
				return;
			}
			var start = parseDate( startDate.value );
			if ( ! start ) {
				return;
			}
			var info = monthlyInfo( start );
			var dayText = $( '[data-bcal-monthly-text="day"]', monthlyRow );
			var nthText = $( '[data-bcal-monthly-text="nth"]', monthlyRow );
			var lastText = $( '[data-bcal-monthly-text="last"]', monthlyRow );
			var nthOpt = $( '[data-bcal-monthly-opt="nth"]', monthlyRow );
			var lastOpt = $( '[data-bcal-monthly-opt="last"]', monthlyRow );
			if ( dayText ) {
				dayText.textContent = fmt( i18n.dayOfMonth, info.day );
			}
			if ( nthText ) {
				nthText.textContent = ucfirst( info.nth );
			}
			if ( lastText ) {
				lastText.textContent = ucfirst( info.last );
			}
			if ( nthOpt ) {
				nthOpt.hidden = ! info.nthOk;
			}
			if ( lastOpt ) {
				lastOpt.hidden = ! info.lastOk;
			}
			var selected = monthlyInputs.filter( function ( el ) {
				return el.checked;
			} )[ 0 ];
			if ( selected && selected.closest( '[hidden]' ) ) {
				monthlyInputs.forEach( function ( el ) {
					el.checked = 'day' === el.value;
				} );
			}
		}

		function extraCount() {
			return rdHidden && rdHidden.value ? rdHidden.value.split( ',' ).filter( Boolean ).length : 0;
		}

		function freq() {
			var checked = freqInputs.filter( function ( el ) {
				return el.checked;
			} )[ 0 ];
			return checked ? checked.value : '';
		}

		function ends() {
			var checked = endsInputs.filter( function ( el ) {
				return el.checked;
			} )[ 0 ];
			return checked ? checked.value : 'never';
		}

		function isoWeekday( date ) {
			var day = date.getDay();
			return 0 === day ? 7 : day;
		}

		function updateRepeat() {
			var f = freq();
			var custom = 'custom' === f;
			var n = Math.max( 1, parseInt( interval.value || '1', 10 ) );
			var units = A.units || {};
			var extra = extraCount();
			var extraText = extra ? ' ' + fmt( i18n.plusDates, extra ) : '';
			if ( customBox ) {
				customBox.hidden = ! custom;
			}
			repeatBox.hidden = ! f || custom;
			weeklyRow.hidden = 'weekly' !== f;
			if ( monthlyRow ) {
				monthlyRow.hidden = 'monthly' !== f;
			}
			if ( f && ! custom && units[ f ] ) {
				unit.textContent = plural( units[ f ], n );
			}
			if ( times ) {
				var c = parseInt( count.value || '0', 10 ) || 2;
				times.textContent = fmt( plural( units.times, c ), '' ).trim();
			}

			if ( custom ) {
				summary.innerHTML = ICONS.repeat + '<span>' + esc( i18n.customRule + extraText ) + '</span>';
				return;
			}
			if ( ! f ) {
				summary.innerHTML = extra ? ICONS.repeat + '<span>' + esc( i18n.noRepeat + extraText ) + '</span>' : '';
				return;
			}

			var start = parseDate( startDate.value );
			var every = fmt( i18n.every, 1 === n ? plural( units[ f ], 1 ) : n + ' ' + plural( units[ f ], n ) );
			var text = every;
			if ( 'weekly' === f ) {
				var days = dayInputs.filter( function ( el ) {
					return el.checked;
				} ).map( function ( el ) {
					return ( A.weekdays || {} )[ el.value ];
				} );
				if ( ! days.length && start ) {
					days = [ ( A.weekdays || {} )[ isoWeekday( start ) ] ];
				}
				if ( days.length ) {
					text = fmt( i18n.onDays, every, days.join( ', ' ) );
				}
			} else if ( 'monthly' === f && start ) {
				var mode = monthlyMode();
				var info = monthlyInfo( start );
				if ( 'nth' === mode && info.nthOk ) {
					text = fmt( i18n.onDate, every, info.nth );
				} else if ( 'last' === mode && info.lastOk ) {
					text = fmt( i18n.onDate, every, info.last );
				} else {
					text = fmt( i18n.onDay, every, start.getDate() );
				}
			} else if ( 'yearly' === f && start ) {
				text = fmt( i18n.onDate, every, intl( start, { day: 'numeric', month: 'long' } ) );
			}
			var e = ends();
			if ( 'until' === e && parseDate( until.value ) ) {
				text += ', ' + fmt( i18n.until, intl( parseDate( until.value ), { day: 'numeric', month: 'long', year: 'numeric' } ) );
			} else if ( 'count' === e && parseInt( count.value || '0', 10 ) > 0 ) {
				var total = parseInt( count.value, 10 );
				text += ', ' + fmt( plural( units.times, total ), total );
			}
			summary.innerHTML = ICONS.repeat + '<span>' + esc( text + extraText ) + '</span>';
		}

		freqInputs.forEach( function ( input ) {
			input.addEventListener( 'change', function () {
				if ( 'weekly' === freq() && ! dayInputs.some( function ( el ) {
					return el.checked;
				} ) ) {
					var start = parseDate( startDate.value );
					if ( start ) {
						var match = dayInputs.filter( function ( el ) {
							return parseInt( el.value, 10 ) === isoWeekday( start );
						} )[ 0 ];
						if ( match ) {
							match.checked = true;
						}
					}
				}
				updateRepeat();
			} );
		} );
		[ interval, count, until ].forEach( function ( el ) {
			el.addEventListener( 'input', updateRepeat );
			el.addEventListener( 'change', updateRepeat );
		} );
		dayInputs.concat( endsInputs, monthlyInputs ).forEach( function ( el ) {
			el.addEventListener( 'change', updateRepeat );
		} );
		var dropCustom = $( '[data-bcal-custom-drop]', box );
		if ( dropCustom ) {
			dropCustom.addEventListener( 'click', function () {
				freqInputs.forEach( function ( el ) {
					el.checked = '' === el.value;
					if ( 'custom' === el.value ) {
						var label = el.closest( 'label' );
						if ( label ) {
							label.hidden = true;
						}
					}
				} );
				$$( '[data-bcal-custom-rule]', box ).forEach( function ( el ) {
					el.value = '';
				} );
				updateRepeat();
			} );
		}
		until.addEventListener( 'focus', function () {
			endsInputs.forEach( function ( el ) {
				el.checked = 'until' === el.value;
			} );
			updateRepeat();
		} );
		count.addEventListener( 'focus', function () {
			endsInputs.forEach( function ( el ) {
				el.checked = 'count' === el.value;
			} );
			updateRepeat();
		} );
		updateMonthly();
		updateRepeat();

		// Additional dates as chips (a date keeps its own time when it has one).
		var extraBox = $( '[data-bcal-rdates]', box );
		if ( extraBox && rdHidden ) {
			var rdList = $( '[data-bcal-rdates-list]', extraBox );
			var rdField = $( '[data-bcal-rdates-input]', extraBox );
			var rdates = rdHidden.value ? rdHidden.value.split( ',' ).filter( Boolean ) : [];
			var rdRender = function () {
				rdates.sort();
				rdHidden.value = rdates.join( ',' );
				rdList.innerHTML = rdates.map( function ( value ) {
					var d = parseDate( value.slice( 0, 10 ) );
					var time = value.length > 10 ? value.slice( 11, 16 ) : '';
					var label = d ? intl( d, { day: 'numeric', month: 'short', year: 'numeric' } ) : value;
					if ( time && time !== ( startTime.value || '' ) && ! allDay.checked ) {
						label += ' ' + time;
					}
					return '<li class="bcal-skip__chip" data-date="' + esc( value ) + '"><span>' + esc( label ) + '</span><button type="button" class="bcal-skip__x" data-bcal-rdates-remove aria-label="' + esc( i18n.removeDate ) + '">' + ICONS.close + '</button></li>';
				} ).join( '' );
				updateRepeat();
			};
			var rdAdd = function () {
				var value = rdField.value;
				var taken = rdates.some( function ( item ) {
					return item.slice( 0, 10 ) === value;
				} );
				if ( parseDate( value ) && ! taken && value !== startDate.value ) {
					rdates.push( value );
					rdRender();
				}
				rdField.value = '';
			};
			$( '[data-bcal-rdates-add]', extraBox ).addEventListener( 'click', rdAdd );
			rdField.addEventListener( 'keydown', function ( event ) {
				if ( 'Enter' === event.key ) {
					event.preventDefault();
					rdAdd();
				}
			} );
			rdList.addEventListener( 'click', function ( event ) {
				var btn = event.target.closest( '[data-bcal-rdates-remove]' );
				if ( ! btn ) {
					return;
				}
				var value = btn.closest( '[data-date]' ).getAttribute( 'data-date' );
				rdates = rdates.filter( function ( item ) {
					return item !== value;
				} );
				rdRender();
			} );
			rdRender();
		}

		// Skipped dates as chips.
		var skip = $( '[data-bcal-skip]', box );
		if ( skip ) {
			var list = $( '[data-bcal-skip-list]', skip );
			var field = $( '[data-bcal-skip-input]', skip );
			var hidden = $( '[data-bcal-skip-value]', skip );
			var dates = hidden.value ? hidden.value.split( ',' ).filter( Boolean ) : [];
			var render = function () {
				dates.sort();
				hidden.value = dates.join( ',' );
				list.innerHTML = dates.map( function ( date ) {
					var d = parseDate( date );
					return '<li class="bcal-skip__chip" data-date="' + esc( date ) + '"><span>' + esc( d ? intl( d, { day: 'numeric', month: 'short', year: 'numeric' } ) : date ) + '</span><button type="button" class="bcal-skip__x" data-bcal-skip-remove aria-label="' + esc( i18n.removeDate ) + '">' + ICONS.close + '</button></li>';
				} ).join( '' );
			};
			var add = function () {
				if ( parseDate( field.value ) && dates.indexOf( field.value ) < 0 ) {
					dates.push( field.value );
					render();
				}
				field.value = '';
			};
			$( '[data-bcal-skip-add]', skip ).addEventListener( 'click', add );
			field.addEventListener( 'keydown', function ( event ) {
				if ( 'Enter' === event.key ) {
					event.preventDefault();
					add();
				}
			} );
			render();
			list.addEventListener( 'click', function ( event ) {
				var btn = event.target.closest( '[data-bcal-skip-remove]' );
				if ( ! btn ) {
					return;
				}
				var date = btn.closest( '[data-date]' ).getAttribute( 'data-date' );
				dates = dates.filter( function ( d ) {
					return d !== date;
				} );
				render();
			} );
		}

		// Online link.
		var online = $( '[data-bcal-online]', box );
		var onlineUrl = $( '[data-bcal-online-url]', box );
		if ( online && onlineUrl ) {
			online.addEventListener( 'change', function () {
				onlineUrl.hidden = ! online.checked;
			} );
		}

		$$( '[data-bcal-picker]', box ).forEach( initPicker );
	}

	/* ======================================================================
	   Pickers and the "add new" dialog
	   ====================================================================== */

	var dialog = null;

	function openDialog( templateId, name, onDone ) {
		var template = document.getElementById( templateId );
		if ( ! template ) {
			return;
		}
		if ( ! dialog ) {
			dialog = document.createElement( 'dialog' );
			dialog.className = 'bcal-modal';
			dialog.innerHTML = '<div class="bcal-modal__head"><h2 class="bcal-modal__title" data-bcal-modal-title></h2><button type="button" class="bcal-iconlink" data-bcal-modal-close>' + ICONS.close + '</button></div><div data-bcal-modal-body></div>';
			document.body.appendChild( dialog );
			dialog.addEventListener( 'click', function ( event ) {
				if ( event.target.closest( '[data-bcal-modal-close]' ) || event.target === dialog ) {
					dialog.close();
				}
			} );
		}

		var body = $( '[data-bcal-modal-body]', dialog );
		body.innerHTML = '';
		body.appendChild( template.content.cloneNode( true ) );
		var form = $( 'form', body );
		var error = $( '[data-bcal-form-error]', form );
		var submit = $( 'button[type="submit"]', form );
		var submitLabel = submit.textContent;
		$( '[data-bcal-modal-title]', dialog ).textContent = form.getAttribute( 'data-title' ) || '';
		var first = $( '[data-bcal-first]', form );
		first.value = name || '';

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			var data = {};
			new FormData( form ).forEach( function ( value, key ) {
				data[ key ] = value;
			} );
			if ( ! String( data.name || '' ).trim() ) {
				error.textContent = i18n.nameNeeded;
				error.hidden = false;
				first.focus();
				return;
			}
			error.hidden = true;
			submit.disabled = true;
			submit.textContent = i18n.saving;
			onDone( data, function ( message ) {
				submit.disabled = false;
				submit.textContent = submitLabel;
				if ( message ) {
					error.textContent = message;
					error.hidden = false;
				} else {
					dialog.close();
				}
			} );
		} );

		dialog.showModal();
		first.focus();
		if ( first.value ) {
			first.select();
		}
	}

	var pickers = {};

	function initPicker( wrap ) {
		var taxonomy = wrap.getAttribute( 'data-bcal-picker' );
		var createMode = wrap.getAttribute( 'data-create' );
		var templateId = wrap.getAttribute( 'data-template' );
		var readonly = wrap.hasAttribute( 'data-readonly' );
		var value = $( '[data-bcal-picker-value]', wrap );
		var chosen = $( '[data-bcal-picker-chosen]', wrap );
		var search = $( '[data-bcal-picker-search]', wrap );
		var input = $( '[data-bcal-picker-input]', wrap );
		var list = $( '[data-bcal-picker-list]', wrap );
		var nameEl = $( '[data-bcal-picker-name]', wrap );
		var summaryEl = $( '[data-bcal-picker-summary]', wrap );
		var editEl = $( '[data-bcal-picker-edit]', wrap );
		var clearEl = $( '[data-bcal-picker-clear]', wrap );
		var items = [];
		var active = -1;
		var lastQuery = null;
		var request = 0;

		function close() {
			list.hidden = true;
			input.setAttribute( 'aria-expanded', 'false' );
			input.removeAttribute( 'aria-activedescendant' );
			active = -1;
		}

		function flash( text ) {
			var el = document.createElement( 'span' );
			el.className = 'bcal-picker__flash';
			el.textContent = text;
			wrap.appendChild( el );
			setTimeout( function () {
				el.remove();
			}, 3200 );
		}

		function choose( item ) {
			value.value = String( item.id );
			nameEl.textContent = item.name;
			summaryEl.textContent = item.summary || '';
			editEl.href = item.edit || '#';
			chosen.hidden = false;
			search.hidden = true;
			input.value = '';
			close();
			lastQuery = null;
			if ( 'bcal_venue' === taxonomy && item.city && pickers.bcal_city && ! pickers.bcal_city.value() ) {
				pickers.bcal_city.choose( item.city );
			}
		}

		function clear() {
			value.value = '';
			chosen.hidden = true;
			search.hidden = false;
			input.focus();
		}

		function create( name ) {
			close();
			if ( 'modal' === createMode && templateId ) {
				openDialog( templateId, name, function ( data, done ) {
					post( 'bcal_term_create', { taxonomy: taxonomy, fields: data } ).then( function ( json ) {
						if ( ! json || ! json.success ) {
							done( ( json && json.data && json.data.message ) || i18n.error );
							return;
						}
						done();
						choose( json.data.item );
						if ( json.data.existing ) {
							flash( i18n.existing );
						}
					} ).catch( function () {
						done( i18n.error );
					} );
				} );
				return;
			}
			post( 'bcal_term_create', { taxonomy: taxonomy, fields: { name: name } } ).then( function ( json ) {
				if ( json && json.success ) {
					choose( json.data.item );
					if ( json.data.existing ) {
						flash( i18n.existing );
					}
				}
			} );
		}

		function setActive( index ) {
			var options = $$( '.bcal-picker__opt', list );
			if ( ! options.length ) {
				return;
			}
			active = ( index + options.length ) % options.length;
			options.forEach( function ( el, i ) {
				el.setAttribute( 'aria-selected', i === active ? 'true' : 'false' );
			} );
			input.setAttribute( 'aria-activedescendant', options[ active ].id );
			options[ active ].scrollIntoView( { block: 'nearest' } );
		}

		function render( query ) {
			var html = '';
			var exact = false;
			var q = query.trim();
			items.forEach( function ( item, i ) {
				if ( item.name.toLowerCase() === q.toLowerCase() ) {
					exact = true;
				}
				var countLabel = item.count ? fmt( plural( ( A.units || {} ).events, item.count ), item.count ) : '';
				html += '<li class="bcal-picker__opt" role="option" id="' + wrap.id + taxonomy + '-o' + i + '" data-index="' + i + '"><span class="bcal-picker__opt-text"><strong>' + esc( item.name ) + '</strong>' + ( item.summary ? '<span>' + esc( item.summary ) + '</span>' : '' ) + '</span>' + ( countLabel ? '<span class="bcal-picker__opt-count">' + esc( countLabel ) + '</span>' : '' ) + '</li>';
			} );
			if ( ! readonly && 'none' !== createMode && ( ( q && ! exact ) || ( ! q && 'modal' === createMode ) ) ) {
				if ( html ) {
					html += '<li class="bcal-picker__sep" role="presentation"></li>';
				}
				html += '<li class="bcal-picker__opt bcal-picker__opt--create" role="option" id="' + wrap.id + taxonomy + '-new" data-create="1">' + ICONS.plus + '<span>' + esc( q ? fmt( i18n.create, q ) : i18n.createNew ) + '</span></li>';
			}
			if ( ! html ) {
				html = '<li class="bcal-picker__note" role="presentation">' + esc( i18n.noResults ) + '</li>';
			}
			list.innerHTML = html;
			list.hidden = false;
			input.setAttribute( 'aria-expanded', 'true' );
			active = -1;
		}

		var load = function ( query ) {
			if ( query === lastQuery && ! list.hidden ) {
				return;
			}
			lastQuery = query;
			var ticket = ++request;
			list.innerHTML = '<li class="bcal-picker__note" role="presentation">' + esc( i18n.searching ) + '</li>';
			list.hidden = false;
			post( 'bcal_terms_search', { taxonomy: taxonomy, q: query } ).then( function ( json ) {
				if ( ticket !== request ) {
					return;
				}
				items = json && json.success ? json.data : [];
				render( input.value );
			} ).catch( function () {
				items = [];
				render( input.value );
			} );
		};
		var loadLater = debounce( function () {
			load( input.value.trim() );
		}, 220 );

		input.addEventListener( 'focus', function () {
			load( input.value.trim() );
		} );
		input.addEventListener( 'input', loadLater );
		input.addEventListener( 'keydown', function ( event ) {
			if ( 'ArrowDown' === event.key ) {
				event.preventDefault();
				if ( list.hidden ) {
					load( input.value.trim() );
				} else {
					setActive( active + 1 );
				}
			} else if ( 'ArrowUp' === event.key ) {
				event.preventDefault();
				setActive( active - 1 );
			} else if ( 'Enter' === event.key ) {
				// Never submit the post form from here.
				event.preventDefault();
				var options = $$( '.bcal-picker__opt', list );
				var pick = active >= 0 ? options[ active ] : null;
				if ( ! pick && input.value.trim() ) {
					pick = options.filter( function ( el ) {
						return ! el.hasAttribute( 'data-create' );
					} )[ 0 ] || options[ 0 ];
				}
				if ( pick ) {
					pick.dispatchEvent( new MouseEvent( 'mousedown', { bubbles: true } ) );
				}
			} else if ( 'Escape' === event.key ) {
				close();
			}
		} );
		input.addEventListener( 'blur', function () {
			setTimeout( close, 150 );
		} );
		list.addEventListener( 'mousedown', function ( event ) {
			var opt = event.target.closest( '.bcal-picker__opt' );
			if ( ! opt ) {
				return;
			}
			event.preventDefault();
			if ( opt.hasAttribute( 'data-create' ) ) {
				create( input.value.trim() );
			} else {
				choose( items[ parseInt( opt.getAttribute( 'data-index' ), 10 ) ] );
			}
		} );
		if ( clearEl ) {
			clearEl.addEventListener( 'click', clear );
		}
		if ( ! wrap.id ) {
			wrap.id = 'bcal-pk-' + taxonomy;
		}

		pickers[ taxonomy ] = {
			choose: choose,
			value: function () {
				return value.value;
			}
		};
	}

	/* ======================================================================
	   Import screen
	   ====================================================================== */

	function initImport( root ) {
		$$( 'form[data-bcal-confirm]', root ).forEach( function ( form ) {
			form.addEventListener( 'submit', function ( event ) {
				if ( ! event.defaultPrevented && ! window.confirm( form.getAttribute( 'data-bcal-confirm' ) ) ) {
					event.preventDefault();
				}
			} );
		} );

		$$( '[data-bcal-ics-form]', root ).forEach( function ( form ) {
			var radios = $$( 'input[name="source"]', form );
			var current = function () {
				var checked = radios.filter( function ( el ) {
					return el.checked;
				} )[ 0 ];
				return checked ? checked.value : 'url';
			};
			var sync = function () {
				var value = current();
				$$( '[data-bcal-src]', form ).forEach( function ( el ) {
					el.hidden = el.getAttribute( 'data-bcal-src' ) !== value;
				} );
			};
			radios.forEach( function ( el ) {
				el.addEventListener( 'change', sync );
			} );
			sync();
			form.addEventListener( 'submit', function ( event ) {
				var url = $( 'input[name="url"]', form );
				var file = $( 'input[type="file"]', form );
				var ok = 'url' === current() ? !! ( url && url.value.trim() ) : !! ( file && file.files && file.files.length );
				if ( ! ok ) {
					event.preventDefault();
					window.alert( i18n.sourceNeed );
				}
			} );
		} );

		$$( '.bcal-import-form', root ).forEach( function ( form ) {
			var toggle = $( '[data-bcal-images-toggle]', form );
			var rights = $( '[data-bcal-rights]', form );
			if ( toggle && rights ) {
				var syncRights = function () {
					rights.hidden = ! toggle.checked;
					rights.classList.remove( 'is-invalid' );
				};
				toggle.addEventListener( 'change', syncRights );
				syncRights();
				form.addEventListener( 'submit', function ( event ) {
					var check = $( '[data-bcal-rights-check]', rights );
					if ( toggle.checked && '1' !== rights.getAttribute( 'data-confirmed' ) && check && ! check.checked ) {
						event.preventDefault();
						var more = rights.closest( 'details' );
						if ( more ) {
							more.open = true;
						}
						rights.classList.add( 'is-invalid' );
						check.focus();
						window.alert( i18n.rightsNeed );
					}
				}, true );
			}
			var slugToggle = $( '[data-bcal-slugs-toggle]', form );
			var slugs = $( '[data-bcal-slugs]', form );
			if ( slugToggle && slugs ) {
				var syncSlugs = function () {
					slugs.hidden = ! slugToggle.checked;
				};
				slugToggle.addEventListener( 'change', syncSlugs );
				syncSlugs();
			}
		} );

		// Custom fields mapping: examples of the chosen field, dates as read.
		$$( '[data-bcal-fieldmap]', root ).forEach( function ( form ) {
			var data = {};
			try {
				data = JSON.parse( form.getAttribute( 'data-bcal-fieldmap' ) ) || {};
			} catch ( e ) {
				data = {};
			}
			var fields = data.fields || {};
			var text = data.i18n || {};
			var chip = function ( out, label, title, state ) {
				var el = document.createElement( 'span' );
				el.className = 'bcal-fieldmap__chip' + ( state ? ' is-' + state : '' );
				el.textContent = label;
				if ( title ) {
					el.title = title;
				}
				out.appendChild( el );
			};
			$$( '.bcal-fieldmap__row', form ).forEach( function ( row ) {
				var select = $( 'select', row );
				var out = $( '[data-bcal-sample]', row );
				var kind = row.getAttribute( 'data-kind' );
				if ( ! select || ! out ) {
					return;
				}
				var render = function () {
					out.textContent = '';
					row.classList.toggle( 'is-set', !! select.value );
					if ( ! select.value ) {
						return;
					}
					var field = fields[ select.value ];
					if ( ! field || ! field.s || ! field.s.length ) {
						chip( out, text.empty || '', '', 'muted' );
						return;
					}
					field.s.forEach( function ( sample, i ) {
						var value = sample;
						var bad = false;
						if ( 'date' === kind ) {
							value = ( field.d && field.d[ i ] ) || '';
							bad = ! value;
						} else if ( 'time' === kind ) {
							value = ( field.t && field.t[ i ] ) || '';
							bad = ! value;
						}
						chip( out, bad ? sample + ' · ' + ( text.invalid || '' ) : value, sample, bad ? 'bad' : '' );
					} );
				};
				select.addEventListener( 'change', render );
				render();
			} );
		} );

		if ( ! $( '[data-bcal-import-active]', root ) ) {
			return;
		}
		var finished = [ 'done', 'cancelled', 'failed', 'undone', 'approved', 'paused' ];
		var tick = function () {
			post( 'bcal_import_tick', {} ).then( function ( json ) {
				if ( ! json || ! json.success ) {
					setTimeout( tick, 8000 );
					return;
				}
				var reload = false;
				( json.data.sessions || [] ).forEach( function ( state ) {
					var row = $( '[data-bcal-session="' + state.id + '"]', root );
					if ( ! row ) {
						return;
					}
					var before = row.getAttribute( 'data-status' );
					if ( before !== state.status && finished.indexOf( state.status ) > -1 ) {
						reload = true;
					}
					row.setAttribute( 'data-status', state.status );
					var label = $( '[data-bcal-s-label]', row );
					var phase = $( '[data-bcal-s-phase]', row );
					var bar = $( '[data-bcal-s-bar]', row );
					var num = $( '[data-bcal-s-num]', row );
					if ( label ) {
						label.textContent = state.label;
					}
					if ( phase ) {
						phase.textContent = state.phase;
					}
					if ( bar ) {
						bar.style.width = state.percent + '%';
					}
					if ( num ) {
						num.textContent = state.total ? state.done.toLocaleString( A.locale ) + ' / ' + state.total.toLocaleString( A.locale ) : '';
					}
				} );
				if ( reload ) {
					window.location.reload();
				} else if ( json.data.active ) {
					setTimeout( tick, 3000 );
				}
			} ).catch( function () {
				setTimeout( tick, 8000 );
			} );
		};
		setTimeout( tick, 1500 );
	}

	/* ======================================================================
	   Boot
	   ====================================================================== */

	var settingsForm = $( '[data-bcal-settings]' );
	if ( settingsForm ) {
		initSettings( settingsForm );
	}
	initTools();
	var importScreen = $( '[data-bcal-import]' );
	if ( importScreen ) {
		initImport( importScreen );
	}
	var editor = $( '[data-bcal-editor]' );
	if ( editor ) {
		initEditor( editor );
	}
} )();

/* Image field (fallback image) using the media library. */
( function () {
	'use strict';

	document.querySelectorAll( '[data-bcal-image]' ).forEach( function ( box ) {
		var input = box.querySelector( 'input[type="hidden"]' );
		var preview = box.querySelector( '.bcal-imagefield__preview' );
		var img = preview ? preview.querySelector( 'img' ) : null;
		var pick = box.querySelector( '[data-bcal-image-pick]' );
		var clear = box.querySelector( '[data-bcal-image-clear]' );
		var frame = null;

		var changed = function () {
			input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		};

		if ( pick ) {
			pick.addEventListener( 'click', function () {
				if ( ! window.wp || ! window.wp.media ) {
					return;
				}
				if ( ! frame ) {
					frame = window.wp.media( {
						title: pick.getAttribute( 'data-title' ),
						button: { text: pick.getAttribute( 'data-button' ) },
						library: { type: 'image' },
						multiple: false
					} );
					frame.on( 'select', function () {
						var file = frame.state().get( 'selection' ).first().toJSON();
						var url = file.sizes && file.sizes.medium ? file.sizes.medium.url : file.url;
						input.value = file.id;
						if ( img ) {
							img.src = url;
						}
						if ( preview ) {
							preview.hidden = false;
						}
						if ( clear ) {
							clear.hidden = false;
						}
						changed();
					} );
				}
				frame.open();
			} );
		}

		if ( clear ) {
			clear.addEventListener( 'click', function () {
				input.value = '';
				if ( preview ) {
					preview.hidden = true;
				}
				clear.hidden = true;
				changed();
			} );
		}
	} );
} )();
