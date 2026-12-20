/* Closes switcher dropdowns on outside click and Escape. */
( function () {
	document.addEventListener( 'click', function ( e ) {
		document.querySelectorAll( '.vb-switcher__details[open]' ).forEach( function ( d ) {
			if ( ! d.contains( e.target ) ) {
				d.removeAttribute( 'open' );
			}
		} );
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' !== e.key ) {
			return;
		}
		document.querySelectorAll( '.vb-switcher__details[open]' ).forEach( function ( d ) {
			d.removeAttribute( 'open' );
			d.querySelector( 'summary' ).focus();
		} );
	} );
} )();

/*
 * The floating switcher shares screen corners with chat bubbles, cookie
 * buttons and back-to-top links. If another fixed element covers it,
 * lift the switcher above that element.
 */
( function () {
	var floating = document.querySelector( '.vb-floating' );
	if ( ! floating || ! document.elementsFromPoint ) {
		return;
	}
	var base = parseInt( window.getComputedStyle( floating ).bottom, 10 ) || 20;

	function isFixed( el ) {
		for ( var node = el; node && node !== document.body; node = node.parentElement ) {
			var pos = window.getComputedStyle( node ).position;
			if ( 'fixed' === pos || 'sticky' === pos ) {
				return true;
			}
		}
		return false;
	}

	function place() {
		floating.style.bottom = base + 'px';
		var r = floating.getBoundingClientRect();
		var lift = 0;
		[ [ 0.2, 0.5 ], [ 0.5, 0.5 ], [ 0.8, 0.5 ] ].forEach( function ( p ) {
			var x = r.left + r.width * p[ 0 ];
			var y = r.top + r.height * p[ 1 ];
			document.elementsFromPoint( x, y ).some( function ( el ) {
				if ( floating.contains( el ) ) {
					return true; // We are on top here.
				}
				if ( isFixed( el ) ) {
					var o = el.getBoundingClientRect();
					lift = Math.max( lift, window.innerHeight - o.top + 12 );
					return true;
				}
				return false;
			} );
		} );
		if ( lift > base ) {
			floating.style.bottom = lift + 'px';
		}
	}

	place();
	// Chat widgets often inject themselves after load.
	window.addEventListener( 'load', function () {
		setTimeout( place, 600 );
		setTimeout( place, 2500 );
	} );
	window.addEventListener( 'resize', place );
} )();
