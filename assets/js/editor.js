/* Vernabridge — "Translations" box in the post editor. */
( function ( wp, data ) {
	var __ = wp.i18n.__;

	var LABELS = {
		translated: __( 'Translated', 'vernabridge' ),
		outdated: __( 'Outdated', 'vernabridge' ),
		missing: __( 'Not translated', 'vernabridge' ),
		queued: __( 'Queued', 'vernabridge' ),
		processing: __( 'Translating…', 'vernabridge' ),
		failed: __( 'Failed', 'vernabridge' ),
	};

	function setBadges( box, states ) {
		box.querySelectorAll( '.vb-mb__badge' ).forEach( function ( badge ) {
			var s = states[ badge.dataset.lang ];
			if ( ! s ) {
				return;
			}
			badge.className = 'vb-mb__badge vb-mb__badge--' + s.state;
			badge.textContent = LABELS[ s.state ] || s.state;
			badge.title = s.error || '';
		} );
	}


	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '.vb-mb__translate' );
		if ( ! btn ) {
			return;
		}
		var box = btn.closest( '.vb-mb' );
		var msg = box.querySelector( '.vb-mb__msg' );
		if ( ! data.aiReady ) {
			msg.textContent = __( 'Connect an AI provider in Settings → Connectors first.', 'vernabridge' );
			return;
		}
		btn.disabled = true;
		btn.classList.add( 'is-busy' );
		msg.textContent = __( 'Translating… this can take a moment.', 'vernabridge' );
		box.querySelectorAll( '.vb-mb__badge' ).forEach( function ( b ) {
			b.className = 'vb-mb__badge vb-mb__badge--processing';
			b.textContent = LABELS.processing;
		} );

		wp.apiFetch( {
			path: '/vernabridge/v1/translate',
			method: 'POST',
			data: { items: [ { kind: 'post', id: parseInt( box.dataset.post, 10 ) } ], now: true },
		} )
			.then( function () {
				return wp.apiFetch( { path: '/vernabridge/v1/content?kind=post&per_page=1&include=' + box.dataset.post } );
			} )
			.then( function ( res ) {
				var item = ( res.items || [] ).find( function ( i ) {
					return String( i.id ) === box.dataset.post;
				} );
				if ( item ) {
					setBadges( box, item.languages );
				}
				msg.textContent = __( 'Done. Remaining languages continue in the background.', 'vernabridge' );
			} )
			.catch( function ( err ) {
				msg.textContent = ( err && err.message ) || __( 'Something went wrong.', 'vernabridge' );
			} )
			.finally( function () {
				btn.disabled = false;
				btn.classList.remove( 'is-busy' );
			} );
	} );

} )( window.wp, window.vernabridgeEditor || {} );
