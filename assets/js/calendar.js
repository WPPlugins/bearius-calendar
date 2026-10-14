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

	// Directions: Apple Maps on iPhone and iPad when enabled in settings.
	var isApple = /iPad|iPhone|iPod/.test( navigator.userAgent ) || ( navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1 );
	if ( isApple ) {
		var links = document.querySelectorAll( '.bcal-maplink[data-apple]' );
		for ( var j = 0; j < links.length; j++ ) {
			links[ j ].setAttribute( 'href', links[ j ].getAttribute( 'data-apple' ) );
		}
	}
} )();
