/**
 * Vernabridge admin app.
 *
 * Dependency-free UI on top of WordPress' wp.apiFetch (nonce + REST root)
 * and wp.i18n. Every view renders into #vernabridge-app.
 */
( function ( wp, boot ) {
	'use strict';

	var __ = wp.i18n.__;
	var _n = wp.i18n._n;
	var sprintf = wp.i18n.sprintf;
	var api = function ( opts ) {
		return wp.apiFetch( opts );
	};
	var root = document.getElementById( 'vernabridge-app' );
	if ( ! root ) {
		return;
	}

	var catalog = boot.catalog;
	var state = { targets: boot.targets.slice(), defaultLang: boot.defaultLang, ai: null };

	/* ------------------------------------------------------------------ *
	 * DOM helpers
	 * ------------------------------------------------------------------ */

	function h( tag, props ) {
		var el = document.createElement( tag );
		props = props || {};
		Object.keys( props ).forEach( function ( key ) {
			var val = props[ key ];
			if ( null == val || false === val ) {
				return;
			}
			if ( 'class' === key ) {
				el.className = val;
			} else if ( 'text' === key ) {
				el.textContent = val;
			} else if ( 'svg' === key ) {
				el.innerHTML = val; // Static, trusted icon markup only.
			} else if ( 0 === key.indexOf( 'on' ) && 'function' === typeof val ) {
				el.addEventListener( key.slice( 2 ).toLowerCase(), val );
			} else if ( 'value' === key ) {
				if ( 'INPUT' === el.tagName || 'TEXTAREA' === el.tagName ) {
					el.defaultValue = val;
				}
				el.value = val;
			} else if ( 'checked' === key || 'disabled' === key || 'selected' === key ) {
				el[ key ] = !! val;
			} else if ( 'style' === key && 'object' === typeof val ) {
				Object.assign( el.style, val );
			} else {
				el.setAttribute( key, true === val ? '' : val );
			}
		} );
		for ( var i = 2; i < arguments.length; i++ ) {
			append( el, arguments[ i ] );
		}
		return el;
	}

	function append( el, child ) {
		if ( null == child || false === child ) {
			return;
		}
		if ( Array.isArray( child ) ) {
			child.forEach( function ( c ) {
				append( el, c );
			} );
			return;
		}
		el.appendChild( child instanceof Node ? child : document.createTextNode( String( child ) ) );
	}

	function mount( el, content ) {
		el.textContent = '';
		append( el, content );
	}

	var ICONS = {
		globe: '<path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm0 0c2.5 2.7 3.8 6.2 3.8 10S14.5 19.3 12 22m0-20C9.5 4.7 8.2 8.2 8.2 12s1.3 7.3 3.8 10M2.5 9h19M2.5 15h19"/>',
		file: '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/>',
		languages: '<path d="m5 8 6 6M4 14l6-6 2-3M2 5h12M7 2h1M22 22l-5-10-5 10M14 18h6"/>',
		bolt: '<path d="M13 2 4 14h7l-1 8 9-12h-7z"/>',
		memory: '<path d="M4 7c0-1.7 3.6-3 8-3s8 1.3 8 3-3.6 3-8 3-8-1.3-8-3Z"/><path d="M4 7v5c0 1.7 3.6 3 8 3s8-1.3 8-3V7M4 12v5c0 1.7 3.6 3 8 3s8-1.3 8-3v-5"/>',
		check: '<path d="M20 6 9 17l-5-5"/>',
		alert: '<path d="M12 9v4M12 17h.01"/><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/>',
		x: '<path d="M18 6 6 18M6 6l12 12"/>',
		search: '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
		plus: '<path d="M12 5v14M5 12h14"/>',
		sparkles: '<path d="M12 3l1.8 4.7L18.5 9.5l-4.7 1.8L12 16l-1.8-4.7L5.5 9.5l4.7-1.8z"/><path d="M19 15l.8 2.2 2.2.8-2.2.8L19 21l-.8-2.2-2.2-.8 2.2-.8z"/>',
		refresh: '<path d="M21 12a9 9 0 1 1-2.6-6.4L21 8"/><path d="M21 3v5h-5"/>',
		edit: '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
		ext: '<path d="M15 3h6v6M10 14 21 3M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
		trash: '<path d="M3 6h18M8 6V4h8v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>',
		plug: '<path d="M9 2v6M15 2v6M6 8h12v4a6 6 0 0 1-12 0zM12 18v4"/>',
		clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
		inbox: '<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.5 5.1 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.5-6.9A2 2 0 0 0 16.8 4H7.2a2 2 0 0 0-1.7 1.1Z"/>',
		info: '<circle cx="12" cy="12" r="9"/><path d="M12 16v-4M12 8h.01"/>',
	};

	function icon( name, size ) {
		size = size || 16;
		return h( 'span', {
			'aria-hidden': 'true',
			style: { display: 'inline-flex' },
			svg: '<svg width="' + size + '" height="' + size + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + ( ICONS[ name ] || '' ) + '</svg>',
		} );
	}

	function btn( label, opts ) {
		opts = opts || {};
		var cls = 'vb-btn' + ( opts.variant ? ' vb-btn--' + opts.variant : '' ) + ( opts.size ? ' vb-btn--' + opts.size : '' );
		return h(
			opts.href ? 'a' : 'button',
			{
				class: cls,
				type: opts.href ? null : 'button',
				href: opts.href || null,
				onClick: opts.onClick,
				disabled: opts.disabled,
				'aria-label': opts.aria || null,
				title: opts.title || null,
				target: opts.target || null,
			},
			opts.icon ? icon( opts.icon, 15 ) : null,
			label
		);
	}

	/** Runs an async action with a busy button. */
	function busy( button, promise ) {
		button.classList.add( 'is-busy' );
		button.disabled = true;
		return promise.finally( function () {
			button.classList.remove( 'is-busy' );
			button.disabled = false;
		} );
	}

	function langInfo( code ) {
		return catalog[ code ] || { name: code, native: code, flag: '' };
	}

	function flag( code ) {
		return h( 'span', { class: 'vb-flag', 'aria-hidden': 'true', text: langInfo( code ).flag } );
	}

	function fmt( n ) {
		return Number( n || 0 ).toLocaleString();
	}

	function ago( iso ) {
		if ( ! iso ) {
			return '';
		}
		var s = Math.max( 0, ( Date.now() - new Date( iso ).getTime() ) / 1000 );
		if ( s < 45 ) {
			return __( 'just now', 'vernabridge' );
		}
		var rtf = window.Intl && Intl.RelativeTimeFormat ? new Intl.RelativeTimeFormat( document.documentElement.lang || undefined, { numeric: 'auto' } ) : null;
		var unit = 'minute';
		var value = Math.round( s / 60 );
		if ( s >= 86400 ) {
			unit = 'day';
			value = Math.round( s / 86400 );
		} else if ( s >= 3600 ) {
			unit = 'hour';
			value = Math.round( s / 3600 );
		}
		return rtf ? rtf.format( -value, unit ) : value + ' ' + unit + 's ago';
	}

	var STATUS_LABEL = {
		translated: __( 'Translated', 'vernabridge' ),
		outdated: __( 'Outdated', 'vernabridge' ),
		missing: __( 'Not translated', 'vernabridge' ),
		queued: __( 'Queued', 'vernabridge' ),
		processing: __( 'Translating', 'vernabridge' ),
		failed: __( 'Failed', 'vernabridge' ),
		pending: __( 'Pending', 'vernabridge' ),
	};

	function badge( status, label ) {
		return h( 'span', { class: 'vb-badge vb-badge--' + status, text: label || STATUS_LABEL[ status ] || status } );
	}

	/* ------------------------------------------------------------------ *
	 * Toasts
	 * ------------------------------------------------------------------ */

	var toastRoot = h( 'div', { class: 'vb-toasts', role: 'status', 'aria-live': 'polite' } );
	document.body.appendChild( toastRoot );

	function toast( message, type ) {
		var t = h( 'div', { class: 'vb-toast' + ( 'error' === type ? ' vb-toast--error' : '' ) }, icon( 'error' === type ? 'alert' : 'check', 16 ), message );
		toastRoot.appendChild( t );
		setTimeout( function () {
			t.classList.add( 'is-leaving' );
			setTimeout( function () {
				t.remove();
			}, 220 );
		}, 'error' === type ? 6000 : 3200 );
	}

	function fail( err ) {
		toast( ( err && err.message ) || __( 'Something went wrong. Please try again.', 'vernabridge' ), 'error' );
	}

	/* ------------------------------------------------------------------ *
	 * Shell: top bar + navigation
	 * ------------------------------------------------------------------ */

	var NAV = [
		[ 'dashboard', __( 'Dashboard', 'vernabridge' ), true ],
		[ 'content', __( 'Content', 'vernabridge' ) ],
		[ 'strings', __( 'Strings', 'vernabridge' ), true ],
		[ 'languages', __( 'Languages', 'vernabridge' ), true ],
		[ 'settings', __( 'Settings', 'vernabridge' ), true ],
		[ 'activity', __( 'Activity', 'vernabridge' ), true ],
	];

	var aiPill = h( 'a', { class: 'vb-ai-pill', href: boot.connectorsUrl }, h( 'span', { class: 'vb-dot' } ), __( 'Checking AI…', 'vernabridge' ) );

	function renderAiPill( status ) {
		state.ai = status;
		aiPill.className = 'vb-ai-pill ' + ( status.ready ? 'is-ready' : 'is-off' );
		aiPill.title = status.message;
		mount( aiPill, [ h( 'span', { class: 'vb-dot' } ), status.ready ? __( 'AI connected', 'vernabridge' ) : __( 'AI not connected', 'vernabridge' ) ] );
	}

	function shell( view ) {
		var nav = h( 'nav', { class: 'vb-nav', 'aria-label': __( 'Vernabridge sections', 'vernabridge' ) } );
		NAV.forEach( function ( item ) {
			if ( item[ 2 ] && ! boot.canManage ) {
				return;
			}
			nav.appendChild( h( 'a', { href: boot.pages[ item[ 0 ] ], 'aria-current': item[ 0 ] === view ? 'page' : null, text: item[ 1 ] } ) );
		} );
		var page = h( 'div', { class: 'vb-page' } );
		mount( root, [
			h(
				'header',
				{ class: 'vb-topbar' },
				h( 'div', { class: 'vb-brand' }, h( 'span', { class: 'vb-brand__mark' }, icon( 'globe', 16 ) ), h( 'span', { text: 'Vernabridge' } ) ),
				nav,
				h( 'div', { class: 'vb-topbar__end' }, aiPill )
			),
			page,
		] );
		return page;
	}

	function header( title, subtitle, actions ) {
		return h( 'div', { class: 'vb-header' }, h( 'div', null, h( 'h2', { text: title } ), subtitle ? h( 'p', { text: subtitle } ) : null ), actions ? h( 'div', { class: 'vb-header__actions' }, actions ) : null );
	}

	function card( title, subtitle, body, opts ) {
		opts = opts || {};
		return h(
			'section',
			{ class: 'vb-card' + ( opts.flush ? ' vb-card--flush' : '' ) },
			title ? h( 'div', { class: 'vb-card__head' }, h( 'div', null, h( 'h3', { text: title } ), subtitle ? h( 'p', { text: subtitle } ) : null ), opts.action || null ) : null,
			h( 'div', { class: 'vb-card__body' }, body ),
			opts.foot ? h( 'div', { class: 'vb-card__foot' }, opts.foot ) : null
		);
	}

	function emptyState( iconName, title, text, action ) {
		return h( 'div', { class: 'vb-empty' }, h( 'div', { class: 'vb-empty__art' }, icon( iconName, 24 ) ), h( 'h3', { text: title } ), h( 'p', { text: text } ), action || null );
	}

	function skeletonRows( n, cols ) {
		var rows = [];
		for ( var i = 0; i < n; i++ ) {
			var tds = [];
			for ( var j = 0; j < cols; j++ ) {
				tds.push( h( 'td', null, h( 'span', { class: 'vb-skel', style: { width: 30 + ( ( i * 37 + j * 23 ) % 60 ) + '%' } } ) ) );
			}
			rows.push( h( 'tr', null, tds ) );
		}
		return rows;
	}

	function aiBanner() {
		if ( ! state.ai || state.ai.ready ) {
			return null;
		}
		var check = btn( __( 'Check again', 'vernabridge' ), {
			variant: 'ghost',
			onClick: function () {
				busy( check, api( { path: '/vernabridge/v1/ai/status', method: 'POST' } ).then( function ( s ) {
					renderAiPill( s );
					if ( s.ready ) {
						toast( __( 'AI provider connected.', 'vernabridge' ) );
						router();
					} else {
						toast( s.message, 'error' );
					}
				} ) );
			},
		} );
		return h(
			'div',
			{ class: 'vb-banner vb-banner--warning', role: 'alert' },
			h( 'div', { class: 'vb-banner__icon' }, icon( 'plug', 18 ) ),
			h( 'div', { class: 'vb-banner__text' }, h( 'b', { text: __( 'Connect an AI provider to start translating', 'vernabridge' ) } ), h( 'span', { text: state.ai.message + ' ' + __( 'Vernabridge uses the AI provider configured in WordPress — no extra API keys here.', 'vernabridge' ) } ) ),
			check,
			btn( __( 'Open Connectors', 'vernabridge' ), { variant: 'primary', href: boot.connectorsUrl } )
		);
	}

	/* ------------------------------------------------------------------ *
	 * Queue poller — keeps background work moving while the UI is open,
	 * even on hosts where WP-Cron is unreliable.
	 * ------------------------------------------------------------------ */

	var poller = { timer: null, listeners: [] };

	function startQueue( onTick ) {
		if ( onTick ) {
			poller.listeners.push( onTick );
		}
		if ( poller.timer ) {
			return;
		}
		var tick = function () {
			api( { path: '/vernabridge/v1/queue/run', method: 'POST' } )
				.then( function ( res ) {
					poller.listeners.forEach( function ( fn ) {
						fn( res );
					} );
					if ( res.error || ( ! res.queue.queued && ! res.queue.processing ) ) {
						poller.timer = null;
						return;
					}
					poller.timer = setTimeout( tick, res.locked ? 4000 : 800 );
				} )
				.catch( function () {
					poller.timer = setTimeout( tick, 8000 );
				} );
		};
		poller.timer = setTimeout( tick, 300 );
	}

	/* ------------------------------------------------------------------ *
	 * Translation editor drawer
	 * ------------------------------------------------------------------ */

	function openEditor( kind, id, lang, onClose ) {
		var targets = state.targets;
		if ( ! targets.length ) {
			toast( __( 'Add a language first.', 'vernabridge' ), 'error' );
			return;
		}
		lang = targets.indexOf( lang ) > -1 ? lang : targets[ 0 ];
		var prevFocus = document.activeElement;
		var dirty = false;
		var data = null;

		var overlay = h( 'div', { class: 'vb-overlay' } );
		var titleEl = h( 'h2', { id: 'vb-drawer-title', text: __( 'Loading…', 'vernabridge' ) } );
		var tabs = h( 'div', { class: 'vb-drawer__tabs', role: 'tablist' } );
		var body = h( 'div', { class: 'vb-drawer__body' } );
		var hint = h( 'span', { class: 'vb-help' } );
		var viewLink = btn( __( 'View', 'vernabridge' ), { variant: 'ghost', icon: 'ext', href: '#', target: '_blank' } );
		var saveBtn = btn( __( 'Save translation', 'vernabridge' ), { variant: 'primary', onClick: save } );
		var aiBtn = btn( __( 'Re-translate with AI', 'vernabridge' ), { icon: 'sparkles', onClick: retranslate } );
		var resetBtn = btn( __( 'Remove', 'vernabridge' ), { variant: 'ghost', icon: 'trash', onClick: reset } );

		var drawer = h(
			'div',
			{ class: 'vb-drawer', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'vb-drawer-title' },
			h(
				'div',
				{ class: 'vb-drawer__head' },
				h(
					'div',
					{ class: 'vb-drawer__top' },
					h( 'div', { class: 'vb-drawer__title' }, h( 'small', { text: __( 'Translation editor', 'vernabridge' ) } ), titleEl ),
					viewLink,
					btn( '', { variant: 'ghost', size: 'icon', icon: 'x', aria: __( 'Close', 'vernabridge' ), onClick: close } )
				),
				tabs
			),
			body,
			h( 'div', { class: 'vb-drawer__foot' }, hint, resetBtn, aiBtn, saveBtn )
		);

		overlay.addEventListener( 'click', close );
		document.body.appendChild( overlay );
		document.body.appendChild( drawer );
		document.addEventListener( 'keydown', onKey );

		function onKey( e ) {
			if ( 'Escape' === e.key ) {
				close();
			}
			if ( ( e.metaKey || e.ctrlKey ) && 's' === e.key ) {
				e.preventDefault();
				save();
			}
			if ( 'Tab' === e.key ) {
				var f = drawer.querySelectorAll( 'button:not([disabled]),a[href],textarea,input' );
				if ( ! f.length ) {
					return;
				}
				if ( e.shiftKey && document.activeElement === f[ 0 ] ) {
					e.preventDefault();
					f[ f.length - 1 ].focus();
				} else if ( ! e.shiftKey && document.activeElement === f[ f.length - 1 ] ) {
					e.preventDefault();
					f[ 0 ].focus();
				}
			}
		}

		function close() {
			if ( dirty && ! window.confirm( __( 'Discard unsaved changes?', 'vernabridge' ) ) ) {
				return;
			}
			document.removeEventListener( 'keydown', onKey );
			overlay.remove();
			drawer.remove();
			if ( prevFocus && prevFocus.focus ) {
				prevFocus.focus();
			}
			if ( onClose ) {
				onClose();
			}
		}

		function renderTabs() {
			mount(
				tabs,
				targets.map( function ( code ) {
					return h(
						'button',
						{
							type: 'button',
							role: 'tab',
							'aria-selected': code === lang ? 'true' : 'false',
							onClick: function () {
								if ( code === lang ) {
									return;
								}
								if ( dirty && ! window.confirm( __( 'Discard unsaved changes?', 'vernabridge' ) ) ) {
									return;
								}
								lang = code;
								load();
							},
						},
						h( 'span', { 'aria-hidden': 'true', text: langInfo( code ).flag } ),
						langInfo( code ).name
					);
				} )
			);
		}

		function load() {
			dirty = false;
			renderTabs();
			mount( body, h( 'div', { class: 'vb-boot' }, h( 'span', { class: 'vb-spinner' } ), __( 'Loading translation…', 'vernabridge' ) ) );
			api( { path: '/vernabridge/v1/item/' + kind + '/' + id + '?language=' + lang } )
				.then( render )
				.catch( function ( err ) {
					mount( body, emptyState( 'alert', __( 'Could not load this item', 'vernabridge' ), err.message || '' ) );
				} );
		}

		function render( res ) {
			data = res;
			titleEl.textContent = res.title || __( '(no title)', 'vernabridge' );
			viewLink.href = res.view;
			var missing = res.fields.filter( function ( f ) {
				return 'missing' === f.status;
			} ).length;
			hint.textContent = missing === res.fields.length ? __( 'Not translated yet — translate with AI or type your own.', 'vernabridge' ) : __( 'Manual edits are protected from automatic re-translation.', 'vernabridge' );

			mount(
				body,
				res.fields.map( function ( f ) {
					var input = f.multiline
						? h( 'textarea', { class: 'vb-textarea' + ( 'content' === f.field ? ' vb-mono' : '' ), rows: 'content' === f.field ? 16 : 4, value: f.translated || '', dir: res.rtl ? 'rtl' : null, lang: lang, 'data-field': f.field, 'aria-label': f.label + ' (' + langInfo( lang ).name + ')', placeholder: __( 'Translation…', 'vernabridge' ) } )
						: h( 'input', { class: 'vb-input', type: 'text', value: f.translated || '', dir: res.rtl ? 'rtl' : null, lang: lang, 'data-field': f.field, 'aria-label': f.label + ' (' + langInfo( lang ).name + ')', placeholder: __( 'Translation…', 'vernabridge' ) } );
					input.addEventListener( 'input', function () {
						dirty = true;
					} );
					return h(
						'div',
						{ class: 'vb-tfield' + ( 'content' === f.field ? ' vb-tfield--long' : '' ) },
						h( 'div', { class: 'vb-tfield__head' }, h( 'span', { class: 'vb-label', text: f.label } ), f.manual ? h( 'span', { class: 'vb-badge vb-badge--plain', text: __( 'Edited', 'vernabridge' ) } ) : null, badge( f.status ) ),
						h(
							'div',
							{ class: 'vb-tfield__cols' },
							h( 'div', null, h( 'span', { class: 'vb-cap', text: langInfo( state.defaultLang ).name } ), h( 'div', { class: 'vb-tfield__src' + ( 'content' === f.field ? ' vb-mono' : '' ), text: f.source } ) ),
							h( 'div', null, h( 'span', { class: 'vb-cap', text: langInfo( lang ).name } ), h( 'div', { class: 'vb-tfield__dst' }, input ) )
						)
					);
				} )
			);
			var first = body.querySelector( 'input,textarea' );
			if ( first ) {
				first.focus();
			}
		}

		function collect() {
			var fields = {};
			body.querySelectorAll( '[data-field]' ).forEach( function ( el ) {
				// Only changed fields: saving marks a field as manually edited.
				if ( el.value !== el.defaultValue ) {
					fields[ el.getAttribute( 'data-field' ) ] = el.value;
				}
			} );
			return fields;
		}

		function save() {
			if ( ! data ) {
				return;
			}
			var changed = collect();
			if ( ! Object.keys( changed ).length ) {
				toast( __( 'No changes to save.', 'vernabridge' ) );
				return;
			}
			busy(
				saveBtn,
				api( { path: '/vernabridge/v1/item/' + kind + '/' + id + '?language=' + lang, method: 'POST', data: { fields: changed } } )
					.then( function ( res ) {
						dirty = false;
						render( res );
						toast( sprintf( __( '%s translation saved.', 'vernabridge' ), langInfo( lang ).name ) );
					} )
					.catch( fail )
			).catch( function () {} );
		}

		function retranslate() {
			if ( state.ai && ! state.ai.ready ) {
				toast( __( 'Connect an AI provider first.', 'vernabridge' ), 'error' );
				return;
			}
			if ( dirty && ! window.confirm( __( 'Replace your unsaved edits with a fresh AI translation?', 'vernabridge' ) ) ) {
				return;
			}
			hint.textContent = __( 'Translating with AI…', 'vernabridge' );
			busy(
				aiBtn,
				api( { path: '/vernabridge/v1/translate', method: 'POST', data: { items: [ { kind: kind, id: id } ], languages: [ lang ], force: true, now: true } } )
					.then( function () {
						load();
						toast( __( 'Fresh translation ready.', 'vernabridge' ) );
					} )
					.catch( fail )
			).catch( function () {} );
		}

		function reset() {
			if ( ! window.confirm( sprintf( __( 'Remove the %s translation? Visitors will see the original until it is translated again.', 'vernabridge' ), langInfo( lang ).name ) ) ) {
				return;
			}
			busy(
				resetBtn,
				api( { path: '/vernabridge/v1/item/' + kind + '/' + id + '?language=' + lang, method: 'DELETE' } )
					.then( function () {
						load();
						toast( __( 'Translation removed.', 'vernabridge' ) );
					} )
					.catch( fail )
			).catch( function () {} );
		}

		load();
	}

	/* ------------------------------------------------------------------ *
	 * View: Dashboard
	 * ------------------------------------------------------------------ */

	function viewDashboard( page ) {
		var data = null;

		function stat( iconName, label, value, hint ) {
			return h( 'div', { class: 'vb-card vb-stat' }, h( 'div', { class: 'vb-stat__label' }, h( 'span', { class: 'vb-stat__icon' }, icon( iconName, 14 ) ), label ), h( 'div', { class: 'vb-stat__value', text: value } ), hint ? h( 'div', { class: 'vb-stat__hint', text: hint } ) : null );
		}

		var translateAllBtn = btn( __( 'Translate entire site', 'vernabridge' ), { variant: 'primary', icon: 'sparkles', onClick: translateAll } );

		function translateAll() {
			if ( ! state.targets.length ) {
				window.location = boot.pages.languages;
				return;
			}
			if ( state.ai && ! state.ai.ready ) {
				toast( __( 'Connect an AI provider first.', 'vernabridge' ), 'error' );
				return;
			}
			busy(
				translateAllBtn,
				api( { path: '/vernabridge/v1/translate-all', method: 'POST', data: {} } ).then( function ( res ) {
					toast( res.queued ? sprintf( _n( '%s job queued — translating in the background.', '%s jobs queued — translating in the background.', res.queued, 'vernabridge' ), fmt( res.queued ) ) : __( 'Everything is already queued or translated.', 'vernabridge' ) );
					load();
					startQueue( onQueue );
				} )
			).catch( fail );
		}

		function onQueue( res ) {
			if ( data ) {
				data.queue = res.queue;
				renderQueue();
			}
			if ( ! res.queue.queued && ! res.queue.processing ) {
				load();
			}
		}

		var queueSlot = h( 'div' );

		function renderQueue() {
			var q = data.queue;
			var active = q.queued + q.processing;
			mount(
				queueSlot,
				card(
					__( 'Translation queue', 'vernabridge' ),
					active ? null : __( 'Jobs run in the background — you can close this page.', 'vernabridge' ),
					h( 'div', { class: 'vb-queue' }, [
						h( 'div', null, h( 'b', { text: fmt( q.queued ) } ), h( 'span', { text: __( 'Waiting', 'vernabridge' ) } ) ),
						h( 'div', null, h( 'b', { text: fmt( q.processing ) } ), h( 'span', { text: __( 'Running', 'vernabridge' ) } ) ),
						h( 'div', null, h( 'b', { text: fmt( q.completed ) } ), h( 'span', { text: __( 'Done (7 days)', 'vernabridge' ) } ) ),
						h( 'div', null, h( 'b', { text: fmt( q.failed ), style: q.failed ? { color: 'var(--vb-danger)' } : null } ), h( 'span', { text: __( 'Failed', 'vernabridge' ) } ) ),
					] ),
					{
						action: active ? h( 'span', { class: 'vb-live', text: __( 'Translating…', 'vernabridge' ) } ) : null,
						foot: q.failed
							? [
									h( 'span', { class: 'vb-help', text: __( 'Failed jobs were retried automatically before giving up.', 'vernabridge' ) } ),
									btn( __( 'Retry failed', 'vernabridge' ), { size: 'sm', icon: 'refresh', onClick: retry } ),
							  ]
							: null,
					}
				)
			);
		}

		function retry( e ) {
			busy(
				e.currentTarget,
				api( { path: '/vernabridge/v1/queue/retry', method: 'POST' } ).then( function ( res ) {
					toast( sprintf( _n( '%s job re-queued.', '%s jobs re-queued.', res.retried, 'vernabridge' ), fmt( res.retried ) ) );
					data.queue = res.queue;
					renderQueue();
					startQueue( onQueue );
				} )
			).catch( fail );
		}

		function coverageCard() {
			if ( ! data.coverage.length ) {
				return card(
					__( 'Language coverage', 'vernabridge' ),
					null,
					emptyState( 'languages', __( 'No languages yet', 'vernabridge' ), __( 'Pick the languages you want to offer. Vernabridge handles the rest.', 'vernabridge' ), btn( __( 'Add languages', 'vernabridge' ), { variant: 'primary', icon: 'plus', href: boot.pages.languages } ) )
				);
			}
			return card(
				__( 'Language coverage', 'vernabridge' ),
				sprintf( __( 'Published content translated into each language (%s items).', 'vernabridge' ), fmt( data.stats.content ) ),
				h(
					'div',
					{ class: 'vb-coverage' },
					data.coverage.map( function ( c ) {
						var l = langInfo( c.code );
						var fresh = Math.max( 0, c.translated - c.outdated );
						var pctFresh = c.total ? ( fresh / c.total ) * 100 : 0;
						var pctOld = c.total ? ( c.outdated / c.total ) * 100 : 0;
						return h(
							'div',
							{ class: 'vb-coverage__row' },
							h( 'div', { class: 'vb-lang' }, flag( c.code ), h( 'div', { style: { minWidth: 0 } }, h( 'div', { class: 'vb-lang__name', text: l.name } ), h( 'div', { class: 'vb-lang__sub', text: l.native } ) ) ),
							h(
								'div',
								null,
								h(
									'div',
									{ class: 'vb-progress', role: 'progressbar', 'aria-valuenow': Math.round( pctFresh ), 'aria-valuemin': 0, 'aria-valuemax': 100, 'aria-label': sprintf( __( '%s coverage', 'vernabridge' ), l.name ) },
									h( 'div', { class: 'vb-progress__bar', style: { width: pctFresh + '%' } } ),
									c.outdated ? h( 'div', { class: 'vb-progress__bar vb-progress__bar--warn', style: { width: pctOld + '%' } } ) : null
								),
								h( 'div', { class: 'vb-coverage__meta' }, h( 'span', { text: sprintf( __( '%1$s of %2$s', 'vernabridge' ), fmt( c.translated ), fmt( c.total ) ) } ), c.outdated ? h( 'span', { style: { color: 'var(--vb-warning-text)' }, text: sprintf( __( '%s outdated', 'vernabridge' ), fmt( c.outdated ) ) } ) : null )
							),
							h( 'div', { class: 'vb-coverage__pct', text: c.percent + '%' } )
						);
					} )
				),
				{ action: btn( __( 'Manage', 'vernabridge' ), { variant: 'ghost', size: 'sm', href: boot.pages.languages } ) }
			);
		}

		function tasksCard() {
			var actions = {
				connectors: function () {
					return btn( __( 'Connect', 'vernabridge' ), { size: 'sm', href: boot.connectorsUrl } );
				},
				languages: function () {
					return btn( __( 'Add', 'vernabridge' ), { size: 'sm', href: boot.pages.languages } );
				},
				retry: function () {
					return btn( __( 'Retry', 'vernabridge' ), { size: 'sm', onClick: retry } );
				},
				'content-outdated': function () {
					return btn( __( 'Review', 'vernabridge' ), { size: 'sm', href: boot.pages.content + '&status=outdated' } );
				},
				'translate-all': function () {
					return btn( __( 'Translate', 'vernabridge' ), { size: 'sm', onClick: translateAll } );
				},
			};
			var iconFor = { critical: 'alert', warning: 'alert', info: 'info' };
			var body = data.tasks.length
				? h(
						'div',
						{ class: 'vb-tasks' },
						data.tasks.map( function ( t ) {
							return h(
								'div',
								{ class: 'vb-task vb-task--' + t.severity },
								h( 'div', { class: 'vb-task__icon' }, icon( iconFor[ t.severity ], 15 ) ),
								h( 'div', { class: 'vb-task__text' }, h( 'div', { class: 'vb-task__title', text: t.title } ), h( 'div', { class: 'vb-task__desc', text: t.text } ) ),
								actions[ t.action ] && ( 'languages' !== t.action || boot.canManage ) ? actions[ t.action ]() : null
							);
						} )
				  )
				: h( 'div', { class: 'vb-allgood' }, h( 'div', { class: 'vb-task__icon' }, icon( 'check', 15 ) ), h( 'div', null, h( 'div', { class: 'vb-task__title', text: __( 'You’re all caught up', 'vernabridge' ) } ), h( 'div', { class: 'vb-task__desc', text: __( 'Every published page is translated and up to date.', 'vernabridge' ) } ) ) );
			return h( 'section', { class: 'vb-card vb-card--flush' }, h( 'div', { class: 'vb-card__head', style: { paddingBottom: '12px', borderBottom: '1px solid var(--vb-border)' } }, h( 'h3', { text: __( 'Outstanding tasks', 'vernabridge' ) } ) ), body );
		}

		function activityCard() {
			return h(
				'section',
				{ class: 'vb-card vb-card--flush' },
				h( 'div', { class: 'vb-card__head', style: { paddingBottom: '12px', borderBottom: '1px solid var(--vb-border)' } }, h( 'h3', { text: __( 'Recent activity', 'vernabridge' ) } ), btn( __( 'View all', 'vernabridge' ), { variant: 'ghost', size: 'sm', href: boot.pages.activity } ) ),
				data.activity.length ? feed( data.activity ) : h( 'p', { class: 'vb-muted', style: { padding: '20px' }, text: __( 'Translations will appear here as they happen.', 'vernabridge' ) } )
			);
		}

		function hero() {
			var steps = [
				[ state.ai && state.ai.ready, __( 'Connect AI', 'vernabridge' ) ],
				[ state.targets.length > 0, __( 'Choose languages', 'vernabridge' ) ],
				[ data.stats.strings > 0, __( 'Translate your site', 'vernabridge' ) ],
			];
			if ( steps[ 0 ][ 0 ] && steps[ 1 ][ 0 ] && steps[ 2 ][ 0 ] ) {
				return null;
			}
			var next = ! steps[ 0 ][ 0 ] ? btn( __( 'Connect an AI provider', 'vernabridge' ), { href: boot.connectorsUrl } ) : ! steps[ 1 ][ 0 ] ? btn( __( 'Choose languages', 'vernabridge' ), { href: boot.pages.languages } ) : btn( __( 'Translate entire site', 'vernabridge' ), { icon: 'sparkles', onClick: translateAll } );
			return h(
				'div',
				{ class: 'vb-hero' },
				h( 'h2', { text: __( 'Speak every visitor’s language', 'vernabridge' ) } ),
				h( 'p', { text: __( 'Vernabridge translates your pages, products, menus and SEO metadata with the AI provider connected to WordPress — and keeps them in sync as you edit.', 'vernabridge' ) } ),
				h(
					'div',
					{ class: 'vb-hero__steps' },
					steps.map( function ( s, i ) {
						return h( 'div', { class: 'vb-hero__step' + ( s[ 0 ] ? ' is-done' : '' ) }, h( 'em', { text: s[ 0 ] ? '✓' : String( i + 1 ) } ), s[ 1 ] );
					} )
				),
				next
			);
		}

		function render() {
			var s = data.stats;
			mount( page, [
				header( __( 'Dashboard', 'vernabridge' ), sprintf( __( 'Your site in %1$s languages, translated from %2$s.', 'vernabridge' ), fmt( s.languages + 1 ), langInfo( state.defaultLang ).name ), data.coverage.length ? translateAllBtn : null ),
				hero() || aiBanner(),
				h( 'div', { class: 'vb-grid vb-grid--stats', style: { marginBottom: '20px' } }, [
					stat( 'file', __( 'Content items', 'vernabridge' ), fmt( s.content ), Object.keys( s.by_type ).map( function ( k ) {
						return fmt( s.by_type[ k ] ) + ' ' + k;
					} ).join( ' · ' ) ),
					stat( 'languages', __( 'Languages', 'vernabridge' ), fmt( s.languages ), __( 'plus the original', 'vernabridge' ) ),
					stat( 'bolt', __( 'Translated fields', 'vernabridge' ), fmt( s.strings ), __( 'titles, content, SEO & strings', 'vernabridge' ) ),
					stat( 'memory', __( 'Memory reuses', 'vernabridge' ), fmt( s.memory_hits ), sprintf( __( '%s segments remembered', 'vernabridge' ), fmt( s.memory ) ) ),
				] ),
				h( 'div', { class: 'vb-grid vb-grid--main' }, h( 'div', { class: 'vb-stack' }, coverageCard(), queueSlot ), h( 'div', { class: 'vb-stack' }, tasksCard(), activityCard() ) ),
			] );
			renderQueue();
		}

		function load() {
			return api( { path: '/vernabridge/v1/overview' } )
				.then( function ( res ) {
					data = res;
					renderAiPill( res.ai );
					state.targets = res.settings.languages;
					render();
					if ( res.queue.queued + res.queue.processing > 0 && res.ai.ready ) {
						startQueue( onQueue );
					}
				} )
				.catch( function ( err ) {
					mount( page, emptyState( 'alert', __( 'Could not load the dashboard', 'vernabridge' ), err.message || '' ) );
				} );
		}

		mount( page, [ header( __( 'Dashboard', 'vernabridge' ), __( 'Loading your translation overview…', 'vernabridge' ) ), h( 'div', { class: 'vb-grid vb-grid--stats' }, [ 1, 2, 3, 4 ].map( function () {
			return h( 'div', { class: 'vb-card vb-stat' }, h( 'span', { class: 'vb-skel', style: { width: '50%' } } ), h( 'span', { class: 'vb-skel', style: { width: '35%', height: '26px', marginTop: '14px' } } ) );
		} ) ) ] );
		load();
	}

	function feed( items ) {
		var icons = { translated: 'check', edited: 'edit', failed: 'alert', reset: 'trash', bulk: 'sparkles', language_added: 'plus', language_removed: 'x' };
		return h(
			'ul',
			{ class: 'vb-feed' },
			items.map( function ( a ) {
				var lang = a.language && catalog[ a.language ] ? catalog[ a.language ] : null;
				var title = a.object && a.object.label ? ( a.object.link ? h( 'a', { href: a.object.link, text: a.object.label } ) : h( 'b', { text: a.object.label } ) ) : null;
				return h(
					'li',
					null,
					h( 'span', { class: 'vb-feed__icon vb-feed__icon--' + a.level }, icon( icons[ a.action ] || 'info', 13 ) ),
					h(
						'div',
						{ class: 'vb-feed__main' },
						h( 'div', { class: 'vb-feed__title' }, title, title ? ' — ' : null, h( 'span', { class: 'error' === a.level ? 'vb-feed__msg--error' : '', text: a.message } ) ),
						h( 'div', { class: 'vb-feed__meta' }, lang ? h( 'span', { text: lang.flag + ' ' + lang.name } ) : null, lang ? h( 'span', { class: 'vb-sep' } ) : null, h( 'time', { datetime: a.created_at, title: new Date( a.created_at ).toLocaleString(), text: ago( a.created_at ) } ) )
					)
				);
			} )
		);
	}

	/* ------------------------------------------------------------------ *
	 * View: Content
	 * ------------------------------------------------------------------ */

	function viewContent( page ) {
		var params = new URLSearchParams( window.location.search );
		var q = { kind: 'post', type: '', search: '', status: params.get( 'status' ) || '', language: '', page: 1 };
		var selected = {};
		var result = { items: [], total: 0, pages: 0 };
		var settings = null;

		var tbody = h( 'tbody' );
		var pager = h( 'div', { class: 'vb-pager' } );
		var bulkSlot = h( 'div' );
		var typeSelect = h( 'select', { class: 'vb-select', 'aria-label': __( 'Content type', 'vernabridge' ), onChange: function ( e ) {
			q.type = e.target.value;
			q.page = 1;
			load();
		} } );
		var headCheck = h( 'input', { type: 'checkbox', 'aria-label': __( 'Select all', 'vernabridge' ), onChange: function ( e ) {
			result.items.forEach( function ( it ) {
				if ( e.target.checked ) {
					selected[ it.kind + ':' + it.id ] = it;
				} else {
					delete selected[ it.kind + ':' + it.id ];
				}
			} );
			renderRows();
		} } );

		var searchTimer;
		var searchInput = h( 'input', { class: 'vb-input', type: 'search', placeholder: __( 'Search content…', 'vernabridge' ), 'aria-label': __( 'Search content', 'vernabridge' ), onInput: function ( e ) {
			clearTimeout( searchTimer );
			searchTimer = setTimeout( function () {
				q.search = e.target.value;
				q.page = 1;
				load();
			}, 280 );
		} } );

		var statusSeg = h( 'div', { class: 'vb-seg', role: 'group', 'aria-label': __( 'Filter by status', 'vernabridge' ) } );
		function renderStatusSeg() {
			mount(
				statusSeg,
				[ [ '', __( 'All', 'vernabridge' ) ], [ 'missing', __( 'Not translated', 'vernabridge' ) ], [ 'outdated', __( 'Outdated', 'vernabridge' ) ], [ 'translated', __( 'Translated', 'vernabridge' ) ] ].map( function ( o ) {
					return h( 'button', { type: 'button', 'aria-pressed': q.status === o[ 0 ] ? 'true' : 'false', text: o[ 1 ], onClick: function () {
						q.status = o[ 0 ];
						q.page = 1;
						renderStatusSeg();
						load();
					} } );
				} )
			);
		}

		var langSelect = h( 'select', { class: 'vb-select', 'aria-label': __( 'Language', 'vernabridge' ), onChange: function ( e ) {
			q.language = e.target.value;
			q.page = 1;
			load();
		} }, h( 'option', { value: '', text: __( 'All languages', 'vernabridge' ) } ), state.targets.map( function ( c ) {
			return h( 'option', { value: c, text: langInfo( c ).name } );
		} ) );

		var kindSeg = h( 'div', { class: 'vb-seg' } );
		function renderKindSeg() {
			mount(
				kindSeg,
				[ [ 'post', __( 'Posts & pages', 'vernabridge' ) ], [ 'term', __( 'Categories & tags', 'vernabridge' ) ] ].map( function ( o ) {
					return h( 'button', { type: 'button', 'aria-pressed': q.kind === o[ 0 ] ? 'true' : 'false', text: o[ 1 ], onClick: function () {
						q.kind = o[ 0 ];
						q.type = '';
						q.page = 1;
						q.status = 'term' === q.kind ? '' : q.status;
						selected = {};
						renderKindSeg();
						renderTypeSelect();
						statusSeg.style.display = 'term' === q.kind ? 'none' : '';
						load();
					} } );
				} )
			);
		}

		function renderTypeSelect() {
			if ( ! settings ) {
				return;
			}
			var opts = 'post' === q.kind ? settings.choices.post_types.filter( function ( p ) {
				return settings.settings.post_types.indexOf( p.value ) > -1;
			} ) : settings.choices.taxonomies.filter( function ( t ) {
				return settings.settings.taxonomies.indexOf( t.value ) > -1;
			} );
			mount( typeSelect, [ h( 'option', { value: '', text: __( 'All types', 'vernabridge' ) } ) ].concat( opts.map( function ( o ) {
				return h( 'option', { value: o.value, text: o.label } );
			} ) ) );
		}

		function translateItems( items, force, button ) {
			if ( state.ai && ! state.ai.ready ) {
				toast( __( 'Connect an AI provider first.', 'vernabridge' ), 'error' );
				return Promise.resolve();
			}
			var p = api( { path: '/vernabridge/v1/translate', method: 'POST', data: { items: items.map( function ( i ) {
				return { kind: i.kind, id: i.id };
			} ), force: !! force } } ).then( function ( res ) {
				toast( res.queued ? sprintf( _n( '%s translation queued.', '%s translations queued.', res.queued, 'vernabridge' ), fmt( res.queued ) ) : __( 'Already up to date.', 'vernabridge' ) );
				selected = {};
				load( true );
				startQueue( function ( r ) {
					void r;
					load( true );
				} );
			} );
			return button ? busy( button, p ).catch( fail ) : p.catch( fail );
		}

		function renderRows() {
			var items = result.items;
			if ( ! items.length ) {
				var empty = q.search || q.status || q.type
					? emptyState( 'search', __( 'No matching content', 'vernabridge' ), __( 'Try a different search or clear the filters.', 'vernabridge' ) )
					: emptyState( 'inbox', __( 'Nothing to translate yet', 'vernabridge' ), __( 'Content of the types selected in Settings will show up here.', 'vernabridge' ), boot.canManage ? btn( __( 'Choose content types', 'vernabridge' ), { href: boot.pages.settings } ) : null );
				mount( tbody, h( 'tr', null, h( 'td', { colspan: 4 }, empty ) ) );
			} else {
				mount(
					tbody,
					items.map( function ( it ) {
						var key = it.kind + ':' + it.id;
						var checked = !! selected[ key ];
						return h(
							'tr',
							{ class: checked ? 'is-selected' : '' },
							h( 'td', { class: 'vb-check' }, h( 'input', { type: 'checkbox', checked: checked, 'aria-label': sprintf( __( 'Select %s', 'vernabridge' ), it.title ), onChange: function ( e ) {
								if ( e.target.checked ) {
									selected[ key ] = it;
								} else {
									delete selected[ key ];
								}
								renderRows();
							} } ) ),
							h(
								'td',
								null,
								h( 'a', { class: 'vb-table__title', href: '#', text: it.title || __( '(no title)', 'vernabridge' ), onClick: function ( e ) {
									e.preventDefault();
									openEditor( it.kind, it.id, q.language || state.targets[ 0 ], function () {
										load( true );
									} );
								} } ),
								h( 'div', { class: 'vb-table__sub' }, h( 'span', { text: it.typeLabel } ), 'publish' !== it.status ? [ h( 'span', { class: 'vb-sep' } ), h( 'span', { text: it.status } ) ] : null, h( 'span', { class: 'vb-sep' } ), h( 'span', { text: sprintf( _n( '%s word', '%s words', it.words, 'vernabridge' ), fmt( it.words ) ) } ), it.modified ? [ h( 'span', { class: 'vb-sep' } ), h( 'span', { text: sprintf( __( 'edited %s', 'vernabridge' ), ago( it.modified ) ) } ) ] : null )
							),
							h(
								'td',
								null,
								h(
									'div',
									{ class: 'vb-lchips' },
									Object.keys( it.languages ).map( function ( code ) {
										var s = it.languages[ code ];
										return h(
											'button',
											{
												type: 'button',
												class: 'vb-lchip vb-lchip--' + s.state,
												title: langInfo( code ).name + ' — ' + ( STATUS_LABEL[ s.state ] || s.state ) + ( s.manual ? ' · ' + __( 'edited', 'vernabridge' ) : '' ) + ( s.error ? '\n' + s.error : '' ),
												'aria-label': sprintf( __( 'Edit %1$s translation (%2$s)', 'vernabridge' ), langInfo( code ).name, STATUS_LABEL[ s.state ] || s.state ),
												onClick: function () {
													openEditor( it.kind, it.id, code, function () {
														load( true );
													} );
												},
											},
											h( 'i' ),
											code.toUpperCase()
										);
									} )
								)
							),
							h(
								'td',
								{ class: 'vb-table__actions' },
								btn( __( 'Translate', 'vernabridge' ), { size: 'sm', icon: 'sparkles', onClick: function ( e ) {
									translateItems( [ it ], false, e.currentTarget );
								} } ),
								' ',
								btn( '', { size: 'sm', variant: 'ghost', icon: 'edit', aria: __( 'Edit translations', 'vernabridge' ), onClick: function () {
									openEditor( it.kind, it.id, q.language || state.targets[ 0 ], function () {
										load( true );
									} );
								} } )
							)
						);
					} )
				);
			}
			var count = Object.keys( selected ).length;
			headCheck.checked = items.length > 0 && items.every( function ( it ) {
				return selected[ it.kind + ':' + it.id ];
			} );
			headCheck.indeterminate = count > 0 && ! headCheck.checked;
			mount(
				bulkSlot,
				count
					? h(
							'div',
							{ class: 'vb-bulkbar', role: 'region', 'aria-label': __( 'Bulk actions', 'vernabridge' ) },
							h( 'span', { text: sprintf( _n( '%s selected', '%s selected', count, 'vernabridge' ), fmt( count ) ) } ),
							btn( __( 'Translate', 'vernabridge' ), { variant: 'primary', size: 'sm', icon: 'sparkles', onClick: function ( e ) {
								translateItems( Object.values( selected ), false, e.currentTarget );
							} } ),
							btn( __( 'Re-translate all fields', 'vernabridge' ), { size: 'sm', icon: 'refresh', title: __( 'Overwrites existing translations, including manual edits.', 'vernabridge' ), onClick: function ( e ) {
								if ( window.confirm( __( 'Re-translate everything for the selected items? Manual edits will be overwritten.', 'vernabridge' ) ) ) {
									translateItems( Object.values( selected ), true, e.currentTarget );
								}
							} } ),
							btn( __( 'Clear', 'vernabridge' ), { size: 'sm', variant: 'ghost', onClick: function () {
								selected = {};
								renderRows();
							} } )
					  )
					: null
			);
			mount(
				pager,
				result.total
					? [
							h( 'span', { text: sprintf( _n( '%s item', '%s items', result.total, 'vernabridge' ), fmt( result.total ) ) } ),
							result.pages > 1
								? h(
										'div',
										{ class: 'vb-pager__btns' },
										h( 'span', { style: { alignSelf: 'center', marginRight: '8px' }, text: sprintf( __( 'Page %1$s of %2$s', 'vernabridge' ), q.page, result.pages ) } ),
										btn( __( 'Previous', 'vernabridge' ), { size: 'sm', disabled: q.page <= 1, onClick: function () {
											q.page--;
											load();
										} } ),
										btn( __( 'Next', 'vernabridge' ), { size: 'sm', disabled: q.page >= result.pages, onClick: function () {
											q.page++;
											load();
										} } )
								  )
								: null,
					  ]
					: null
			);
		}

		var reqId = 0;
		function load( quiet ) {
			var id = ++reqId;
			if ( ! quiet ) {
				mount( tbody, skeletonRows( 6, 4 ) );
			}
			var qs = new URLSearchParams( { kind: q.kind, type: q.type, search: q.search, status: q.status, language: q.language, page: q.page, per_page: 20 } );
			return api( { path: '/vernabridge/v1/content?' + qs.toString() } )
				.then( function ( res ) {
					if ( id !== reqId ) {
						return;
					}
					result = res;
					renderRows();
				} )
				.catch( function ( err ) {
					mount( tbody, h( 'tr', null, h( 'td', { colspan: 4 }, emptyState( 'alert', __( 'Could not load content', 'vernabridge' ), err.message || '' ) ) ) );
				} );
		}

		mount( page, [
			header( __( 'Content', 'vernabridge' ), __( 'Every translatable item and its status in each language. Click a language to review or edit its translation.', 'vernabridge' ) ),
			! state.targets.length
				? card( null, null, emptyState( 'languages', __( 'Add a language to start', 'vernabridge' ), __( 'Once you add languages, all your content shows up here with its translation status.', 'vernabridge' ), boot.canManage ? btn( __( 'Add languages', 'vernabridge' ), { variant: 'primary', icon: 'plus', href: boot.pages.languages } ) : null ) )
				: [
						aiBanner(),
						h( 'div', { class: 'vb-tabs' }, kindSeg ),
						h(
							'section',
							{ class: 'vb-card' },
							h( 'div', { class: 'vb-toolbar' }, h( 'div', { class: 'vb-search' }, icon( 'search', 15 ), searchInput ), typeSelect, langSelect, h( 'div', { class: 'vb-toolbar__spacer' } ), statusSeg ),
							h( 'div', { style: { overflowX: 'auto' } }, h( 'table', { class: 'vb-table' }, h( 'thead', null, h( 'tr', null, h( 'th', { class: 'vb-check' }, headCheck ), h( 'th', { text: __( 'Title', 'vernabridge' ) } ), h( 'th', { text: __( 'Languages', 'vernabridge' ) } ), h( 'th', null, h( 'span', { class: 'vb-sr', text: __( 'Actions', 'vernabridge' ) } ) ) ) ), tbody ) ),
							pager
						),
						bulkSlot,
				  ],
		] );

		if ( ! state.targets.length ) {
			return;
		}
		renderKindSeg();
		renderStatusSeg();
		load();
		if ( boot.canManage ) {
			api( { path: '/vernabridge/v1/settings' } ).then( function ( s ) {
				settings = s;
				renderTypeSelect();
			} );
		} else {
			typeSelect.style.display = 'none';
		}
		api( { path: '/vernabridge/v1/ai/status', method: 'POST' } ).then( renderAiPill );

		// Deep link from the post editor: ?edit=post:123&lang=es.
		var edit = params.get( 'edit' );
		if ( edit && /^(post|term):\d+$/.test( edit ) ) {
			var parts = edit.split( ':' );
			openEditor( parts[ 0 ], parseInt( parts[ 1 ], 10 ), params.get( 'lang' ), function () {
				load( true );
			} );
		}
	}

	/* ------------------------------------------------------------------ *
	 * View: Strings
	 * ------------------------------------------------------------------ */

	function viewStrings( page ) {
		var lang = state.targets[ 0 ];
		var search = '';
		var pg = 1;
		var tbody = h( 'tbody' );
		var pager = h( 'div', { class: 'vb-pager' } );

		function load() {
			mount( tbody, skeletonRows( 6, 3 ) );
			api( { path: '/vernabridge/v1/strings?' + new URLSearchParams( { language: lang, search: search, page: pg } ).toString() } )
				.then( function ( res ) {
					if ( ! res.items.length ) {
						mount( tbody, h( 'tr', null, h( 'td', { colspan: 3 }, search ? emptyState( 'search', __( 'No matching strings', 'vernabridge' ), __( 'Try another search term.', 'vernabridge' ) ) : emptyState( 'inbox', __( 'No interface strings yet', 'vernabridge' ), __( 'Menu labels, widget text and your site title are collected automatically the first time someone views a translated page.', 'vernabridge' ), btn( __( 'Open your site', 'vernabridge' ), { href: boot.homeUrl, target: '_blank', icon: 'ext' } ) ) ) ) );
						mount( pager, null );
						return;
					}
					mount(
						tbody,
						res.items.map( function ( s ) {
							var input = h( 'textarea', { class: 'vb-textarea', rows: Math.min( 6, Math.max( 1, Math.ceil( ( s.source || '' ).length / 60 ) ) ), value: s.translated || '', lang: lang, dir: langInfo( lang ).rtl ? 'rtl' : null, placeholder: __( 'Waiting for translation…', 'vernabridge' ), 'aria-label': __( 'Translation', 'vernabridge' ), style: { minHeight: '38px' } } );
							var saveBtn = btn( __( 'Save', 'vernabridge' ), { size: 'sm', onClick: function () {
								busy( saveBtn, api( { path: '/vernabridge/v1/strings', method: 'POST', data: { language: lang, hash: s.hash, translated: input.value } } ).then( function () {
									toast( __( 'String saved.', 'vernabridge' ) );
								} ) ).catch( fail );
							} } );
							return h( 'tr', null, h( 'td', { style: { width: '42%', color: 'var(--vb-text-2)', whiteSpace: 'pre-wrap', wordBreak: 'break-word' }, text: s.source } ), h( 'td', null, input ), h( 'td', { style: { width: '120px', textAlign: 'right' } }, s.manual ? h( 'span', { class: 'vb-badge vb-badge--plain', style: { marginRight: '6px' }, text: __( 'Edited', 'vernabridge' ) } ) : 'pending' === s.status ? badge( 'queued', __( 'Pending', 'vernabridge' ) ) : null, ' ', saveBtn ) );
						} )
					);
					mount( pager, [ h( 'span', { text: sprintf( _n( '%s string', '%s strings', res.total, 'vernabridge' ), fmt( res.total ) ) } ), res.pages > 1 ? h( 'div', { class: 'vb-pager__btns' }, btn( __( 'Previous', 'vernabridge' ), { size: 'sm', disabled: pg <= 1, onClick: function () {
						pg--;
						load();
					} } ), btn( __( 'Next', 'vernabridge' ), { size: 'sm', disabled: pg >= res.pages, onClick: function () {
						pg++;
						load();
					} } ) ) : null ] );
				} )
				.catch( function ( err ) {
					mount( tbody, h( 'tr', null, h( 'td', { colspan: 3 }, emptyState( 'alert', __( 'Could not load strings', 'vernabridge' ), err.message ) ) ) );
				} );
		}

		if ( ! state.targets.length ) {
			mount( page, [ header( __( 'Strings', 'vernabridge' ) ), card( null, null, emptyState( 'languages', __( 'Add a language first', 'vernabridge' ), __( 'Interface strings are collected per language.', 'vernabridge' ), btn( __( 'Add languages', 'vernabridge' ), { variant: 'primary', href: boot.pages.languages } ) ) ) ] );
			return;
		}
		var t;
		mount( page, [
			header( __( 'Strings', 'vernabridge' ), __( 'Menu labels, widgets, site title and other short texts that live outside your posts. Each unique text is translated once and reused everywhere.', 'vernabridge' ) ),
			h(
				'section',
				{ class: 'vb-card' },
				h(
					'div',
					{ class: 'vb-toolbar' },
					h( 'div', { class: 'vb-search' }, icon( 'search', 15 ), h( 'input', { class: 'vb-input', type: 'search', placeholder: __( 'Search strings…', 'vernabridge' ), 'aria-label': __( 'Search strings', 'vernabridge' ), onInput: function ( e ) {
						clearTimeout( t );
						t = setTimeout( function () {
							search = e.target.value;
							pg = 1;
							load();
						}, 280 );
					} } ) ),
					h( 'select', { class: 'vb-select', 'aria-label': __( 'Language', 'vernabridge' ), onChange: function ( e ) {
						lang = e.target.value;
						pg = 1;
						load();
					} }, state.targets.map( function ( c ) {
						return h( 'option', { value: c, text: langInfo( c ).name } );
					} ) )
				),
				h( 'table', { class: 'vb-table' }, h( 'thead', null, h( 'tr', null, h( 'th', { text: langInfo( state.defaultLang ).name } ), h( 'th', { text: __( 'Translation', 'vernabridge' ) } ), h( 'th' ) ) ), tbody ),
				pager
			),
		] );
		load();
	}

	/* ------------------------------------------------------------------ *
	 * Settings model shared by Languages + Settings views
	 * ------------------------------------------------------------------ */

	function settingsModel( onReady ) {
		var model = { data: null, draft: null, choices: null };
		api( { path: '/vernabridge/v1/settings' } )
			.then( function ( res ) {
				model.data = res.settings;
				model.draft = JSON.parse( JSON.stringify( res.settings ) );
				model.choices = res.choices;
				onReady( model );
			} )
			.catch( function ( err ) {
				fail( err );
			} );
		model.dirty = function () {
			return JSON.stringify( model.data ) !== JSON.stringify( model.draft );
		};
		model.save = function () {
			return api( { path: '/vernabridge/v1/settings', method: 'POST', data: model.draft } ).then( function ( res ) {
				model.data = res.settings;
				model.draft = JSON.parse( JSON.stringify( res.settings ) );
				state.targets = res.settings.languages.slice();
				state.defaultLang = res.settings.default_language;
				return res;
			} );
		};
		model.reset = function () {
			model.draft = JSON.parse( JSON.stringify( model.data ) );
		};
		return model;
	}

	function saveBar( model, onSaved, rerender ) {
		if ( ! model.dirty() ) {
			return null;
		}
		var saveBtn = btn( __( 'Save changes', 'vernabridge' ), { variant: 'primary', onClick: function () {
			busy( saveBtn, model.save().then( function () {
				toast( __( 'Settings saved.', 'vernabridge' ) );
				onSaved();
			} ) ).catch( fail );
		} } );
		return h( 'div', { class: 'vb-savebar', role: 'region', 'aria-label': __( 'Unsaved changes', 'vernabridge' ) }, h( 'span', { text: __( 'You have unsaved changes', 'vernabridge' ) } ), btn( __( 'Discard', 'vernabridge' ), { variant: 'ghost', onClick: function () {
			model.reset();
			rerender();
		} } ), saveBtn );
	}

	window.addEventListener( 'beforeunload', function ( e ) {
		if ( window.vbDirty && window.vbDirty() ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );

	/* ------------------------------------------------------------------ *
	 * View: Languages
	 * ------------------------------------------------------------------ */

	function viewLanguages( page ) {
		mount( page, [ header( __( 'Languages', 'vernabridge' ), __( 'Loading…', 'vernabridge' ) ) ] );
		settingsModel( function ( model ) {
			window.vbDirty = model.dirty;
			var coverage = {};
			api( { path: '/vernabridge/v1/overview' } ).then( function ( o ) {
				o.coverage.forEach( function ( c ) {
					coverage[ c.code ] = c;
				} );
				renderAiPill( o.ai );
				render();
			} );

			function picker() {
				var chosen = {};
				var term = '';
				var grid = h( 'div', { class: 'vb-langgrid', role: 'group' } );
				var addBtn = btn( __( 'Add languages', 'vernabridge' ), { variant: 'primary', disabled: true, onClick: function () {
					Object.keys( chosen ).forEach( function ( c ) {
						if ( model.draft.languages.indexOf( c ) < 0 ) {
							model.draft.languages.push( c );
						}
					} );
					closeModal();
					render();
				} } );
				function renderGrid() {
					var t = term.toLowerCase();
					mount(
						grid,
						Object.keys( catalog )
							.filter( function ( c ) {
								var l = catalog[ c ];
								return ! t || ( l.name + ' ' + l.native + ' ' + c ).toLowerCase().indexOf( t ) > -1;
							} )
							.map( function ( c ) {
								var l = catalog[ c ];
								var taken = c === model.draft.default_language || model.draft.languages.indexOf( c ) > -1;
								return h( 'button', { type: 'button', class: 'vb-langopt', disabled: taken, 'aria-pressed': chosen[ c ] ? 'true' : 'false', onClick: function () {
									if ( chosen[ c ] ) {
										delete chosen[ c ];
									} else {
										chosen[ c ] = true;
									}
									var n = Object.keys( chosen ).length;
									addBtn.disabled = ! n;
									addBtn.lastChild.textContent = n ? sprintf( _n( 'Add %s language', 'Add %s languages', n, 'vernabridge' ), n ) : __( 'Add languages', 'vernabridge' );
									renderGrid();
								} }, h( 'span', { class: 'vb-flag', 'aria-hidden': 'true', text: l.flag } ), h( 'span', null, h( 'b', { text: l.name } ), h( 'small', { text: taken ? __( 'Already added', 'vernabridge' ) : l.native } ) ) );
							} )
					);
				}
				var search = h( 'input', { class: 'vb-input', type: 'search', placeholder: __( 'Search 40+ languages…', 'vernabridge' ), 'aria-label': __( 'Search languages', 'vernabridge' ), onInput: function ( e ) {
					term = e.target.value;
					renderGrid();
				} } );
				var overlay = h( 'div', { class: 'vb-overlay', onClick: closeModal } );
				var modal = h( 'div', { class: 'vb-modal', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'vb-modal-title' }, h( 'div', { class: 'vb-modal__head' }, h( 'h2', { id: 'vb-modal-title', text: __( 'Add languages', 'vernabridge' ) } ), search ), h( 'div', { class: 'vb-modal__body' }, grid ), h( 'div', { class: 'vb-modal__foot' }, btn( __( 'Cancel', 'vernabridge' ), { variant: 'ghost', onClick: closeModal } ), addBtn ) );
				function onKey( e ) {
					if ( 'Escape' === e.key ) {
						closeModal();
					}
				}
				function closeModal() {
					overlay.remove();
					modal.remove();
					document.removeEventListener( 'keydown', onKey );
				}
				document.addEventListener( 'keydown', onKey );
				document.body.appendChild( overlay );
				document.body.appendChild( modal );
				renderGrid();
				search.focus();
			}

			function render() {
				var d = model.draft;
				var def = langInfo( d.default_language );
				var defaultSelect = h( 'select', { class: 'vb-select', 'aria-label': __( 'Original language', 'vernabridge' ), onChange: function ( e ) {
					d.default_language = e.target.value;
					d.languages = d.languages.filter( function ( c ) {
						return c !== e.target.value;
					} );
					render();
				} }, Object.keys( catalog ).map( function ( c ) {
					return h( 'option', { value: c, selected: c === d.default_language, text: catalog[ c ].name } );
				} ) );

				mount( page, [
					header( __( 'Languages', 'vernabridge' ), __( 'The original language of your content and the languages visitors can switch to.', 'vernabridge' ) ),
					h(
						'div',
						{ class: 'vb-stack' },
						card(
							__( 'Original language', 'vernabridge' ),
							__( 'The language your content is written in. It is never modified.', 'vernabridge' ),
							h( 'div', { class: 'vb-langcard vb-langcard--default' }, h( 'span', { class: 'vb-flag', 'aria-hidden': 'true', text: def.flag } ), h( 'div', { class: 'vb-langcard__text' }, h( 'b', { text: def.name } ), h( 'span', { text: def.native + ' · ' + __( 'served at your normal URLs', 'vernabridge' ) } ) ), defaultSelect )
						),
						card(
							__( 'Translation languages', 'vernabridge' ),
							d.languages.length ? sprintf( _n( '%s language active. Removing one hides it from visitors but keeps its translations.', '%s languages active. Removing one hides it from visitors but keeps its translations.', d.languages.length, 'vernabridge' ), d.languages.length ) : __( 'Add the languages you want to offer.', 'vernabridge' ),
							h(
								'div',
								{ class: 'vb-langcards' },
								d.languages.map( function ( c ) {
									var l = langInfo( c );
									var cov = coverage[ c ];
									var isNew = model.data.languages.indexOf( c ) < 0;
									return h(
										'div',
										{ class: 'vb-langcard' },
										h( 'span', { class: 'vb-flag', 'aria-hidden': 'true', text: l.flag } ),
										h( 'div', { class: 'vb-langcard__text' }, h( 'b', { text: l.name } ), h( 'span', { text: isNew ? __( 'Not saved yet', 'vernabridge' ) : cov ? sprintf( __( '%1$s%% translated · /%2$s/', 'vernabridge' ), cov.percent, c ) : '/' + c + '/' } ) ),
										btn( '', { variant: 'ghost', size: 'icon', icon: 'x', aria: sprintf( __( 'Remove %s', 'vernabridge' ), l.name ), onClick: function () {
											d.languages = d.languages.filter( function ( x ) {
												return x !== c;
											} );
											render();
										} } )
									);
								} ).concat( [ h( 'button', { type: 'button', class: 'vb-langcard vb-langcard--add', onClick: picker }, icon( 'plus', 16 ), ' ', __( 'Add language', 'vernabridge' ) ) ] )
							)
						)
					),
					saveBar( model, function () {
						var added = model.data.languages.filter( function ( c ) {
							return ! coverage[ c ];
						} );
						render();
						if ( added.length && model.data.auto_translate && state.ai && state.ai.ready ) {
							api( { path: '/vernabridge/v1/translate-all', method: 'POST', data: { languages: added } } ).then( function ( r ) {
								toast( sprintf( __( 'Translating your site into %1$s (%2$s jobs).', 'vernabridge' ), added.map( function ( c ) {
									return langInfo( c ).name;
								} ).join( ', ' ), fmt( r.queued ) ) );
								startQueue();
							} );
						}
					}, render ),
				] );
			}
			render();
		} );
	}

	/* ------------------------------------------------------------------ *
	 * View: Settings
	 * ------------------------------------------------------------------ */

	function viewSettings( page ) {
		mount( page, [ header( __( 'Settings', 'vernabridge' ), __( 'Loading…', 'vernabridge' ) ) ] );
		api( { path: '/vernabridge/v1/ai/status', method: 'POST' } ).then( renderAiPill );

		settingsModel( function ( model ) {
			window.vbDirty = model.dirty;
			var d;

			function toggle( key, label, help ) {
				var id = 'vb-' + key;
				return h(
					'div',
					{ class: 'vb-row' },
					h( 'div', { class: 'vb-row__text' }, h( 'label', { class: 'vb-label', for: id, text: label } ), help ? h( 'span', { class: 'vb-help', text: help } ) : null ),
					h( 'div', { class: 'vb-row__control' }, h( 'span', { class: 'vb-toggle' }, h( 'input', { id: id, type: 'checkbox', role: 'switch', checked: !! d[ key ], onChange: function ( e ) {
						d[ key ] = e.target.checked;
						render();
					} } ), h( 'span', { class: 'vb-toggle__track' } ) ) )
				);
			}

			function seg( key, options, label ) {
				return h(
					'div',
					{ class: 'vb-seg', role: 'group', 'aria-label': label },
					options.map( function ( o ) {
						return h( 'button', { type: 'button', 'aria-pressed': d[ key ] === o[ 0 ] ? 'true' : 'false', text: o[ 1 ], onClick: function () {
							d[ key ] = o[ 0 ];
							render();
						} } );
					} )
				);
			}

			function row( label, help, control, stack ) {
				return h( 'div', { class: 'vb-row' + ( stack ? ' vb-row--stack' : '' ) }, h( 'div', { class: 'vb-row__text' }, h( 'span', { class: 'vb-label', text: label } ), help ? h( 'span', { class: 'vb-help', text: help } ) : null ), h( 'div', { class: 'vb-row__control' }, control ) );
			}

			function chips( key, options ) {
				return h(
					'div',
					{ class: 'vb-chips' },
					options.map( function ( o ) {
						return h( 'label', { class: 'vb-chip' }, h( 'input', { type: 'checkbox', checked: d[ key ].indexOf( o.value ) > -1, onChange: function ( e ) {
							if ( e.target.checked ) {
								d[ key ].push( o.value );
							} else {
								d[ key ] = d[ key ].filter( function ( v ) {
									return v !== o.value;
								} );
							}
							render();
						} } ), o.label );
					} )
				);
			}

			function preview() {
				var langs = [ d.default_language ].concat( d.languages.length ? d.languages : [ 'es', 'fr' ] ).slice( 0, 4 );
				var label = function ( c ) {
					var l = langInfo( c );
					var name = { native: l.native, english: l.name, code: c.toUpperCase(), none: '' }[ d.switcher_names ];
					return ( d.switcher_flags ? l.flag + ' ' : '' ) + name;
				};
				var inner = 'dropdown' === d.switcher_style
					? h( 'div', { class: 'vb-pv vb-pv--dropdown' }, label( langs[ 0 ] ), ' ▾' )
					: h( 'div', { class: 'vb-pv vb-pv--' + d.switcher_style }, langs.map( function ( c, i ) {
						return h( 'span', { class: 0 === i ? 'is-current' : '', text: label( c ) } );
					} ) );
				return h( 'div', { class: 'vb-preview' }, h( 'span', { class: 'vb-preview__label', text: __( 'Preview', 'vernabridge' ) } ), inner );
			}

			function testBox() {
				var out = h( 'div', { class: 'vb-test', style: { display: 'none' } } );
				var input = h( 'input', { class: 'vb-input', type: 'text', style: { flex: 1 }, placeholder: __( 'Welcome to our website. We are glad you are here.', 'vernabridge' ), 'aria-label': __( 'Sample text', 'vernabridge' ) } );
				var go = btn( __( 'Test translation', 'vernabridge' ), { icon: 'sparkles', onClick: function () {
					out.style.display = '';
					mount( out, h( 'div', { class: 'vb-test__meta', text: __( 'Translating… this may take a moment if the provider is busy.', 'vernabridge' ) } ) );
					busy( go, api( { path: '/vernabridge/v1/ai/test', method: 'POST', data: { text: input.value, language: d.languages[ 0 ] || '' } } ).then( function ( r ) {
						out.style.display = '';
						mount( out, [ h( 'div', { class: 'vb-test__out', text: langInfo( r.language ).flag + '  ' + r.translation } ), h( 'div', { class: 'vb-test__meta', text: sprintf( __( '%1$s · %2$s ms · uses your saved tone & glossary', 'vernabridge' ), langInfo( r.language ).name, fmt( r.ms ) ) } ) ] );
					} ) ).catch( function ( err ) {
						mount( out, h( 'div', { class: 'vb-test__meta', style: { color: 'var(--vb-danger-text)' }, text: ( err && err.message ) || __( 'The test failed.', 'vernabridge' ) } ) );
					} );
				} } );
				return h( 'div', { style: { width: '100%' } }, h( 'div', { style: { display: 'flex', gap: '8px' } }, input, go ), out );
			}

			function render() {
				d = model.draft;
				var c = model.choices;
				var clearBtn = btn( __( 'Clear memory', 'vernabridge' ), { size: 'sm', variant: 'danger', onClick: function () {
					if ( window.confirm( __( 'Clear the translation memory? Existing translations stay; future identical texts will be translated again.', 'vernabridge' ) ) ) {
						busy( clearBtn, api( { path: '/vernabridge/v1/cache/clear', method: 'POST' } ).then( function () {
							toast( __( 'Translation memory cleared.', 'vernabridge' ) );
						} ) ).catch( fail );
					}
				} } );

				mount( page, [
					header( __( 'Settings', 'vernabridge' ), __( 'Control what gets translated, how it sounds, and how visitors switch languages.', 'vernabridge' ) ),
					h(
						'div',
						{ class: 'vb-stack vb-page--narrow', style: { margin: 0, padding: 0, maxWidth: '920px' } },
						card( __( 'Automation', 'vernabridge' ), null, [
							toggle( 'enabled', __( 'Serve translations', 'vernabridge' ), __( 'Turn off to hide all translated URLs and the switcher while keeping your data.', 'vernabridge' ) ),
							toggle( 'auto_translate', __( 'Translate automatically', 'vernabridge' ), __( 'New and updated content is translated in the background when published.', 'vernabridge' ) ),
							toggle( 'translate_on_visit', __( 'Fill gaps on first visit', 'vernabridge' ), __( 'If a visitor opens a page that isn’t translated yet, they see the original and the translation is queued right away.', 'vernabridge' ) ),
						] ),
						card( __( 'Content', 'vernabridge' ), null, [
							row( __( 'Content types', 'vernabridge' ), __( 'Includes custom post types such as WooCommerce products.', 'vernabridge' ), chips( 'post_types', c.post_types ), true ),
							row( __( 'Taxonomies', 'vernabridge' ), __( 'Category, tag and attribute names and descriptions.', 'vernabridge' ), chips( 'taxonomies', c.taxonomies ), true ),
							toggle( 'translate_menus', __( 'Navigation menus', 'vernabridge' ), __( 'Classic menus and navigation blocks.', 'vernabridge' ) ),
							toggle( 'translate_widgets', __( 'Widgets', 'vernabridge' ), __( 'Widget titles, text and block widgets.', 'vernabridge' ) ),
							toggle( 'translate_seo', __( 'SEO metadata', 'vernabridge' ), __( 'Titles and descriptions from Yoast SEO, Rank Math and SEOPress.', 'vernabridge' ) ),
							row(
								__( 'Custom fields', 'vernabridge' ),
								__( 'Meta keys whose text should be translated, separated by commas. Example: subtitle, hero_text', 'vernabridge' ),
								h( 'input', { class: 'vb-input vb-mono', type: 'text', style: { width: '100%' }, value: d.meta_keys.join( ', ' ), 'aria-label': __( 'Custom field keys', 'vernabridge' ), onChange: function ( e ) {
									d.meta_keys = e.target.value.split( /[\s,]+/ ).filter( Boolean );
									render();
								} } ),
								true
							),
						] ),
						card( __( 'Translation style', 'vernabridge' ), __( 'Shapes every AI translation. Uses the provider connected in Settings → Connectors.', 'vernabridge' ), [
							row(
								__( 'AI model', 'vernabridge' ),
								c.model_used ? sprintf( __( 'Automatic uses the first model that responds and falls back if one is retired or busy. Currently using %s.', 'vernabridge' ), c.model_used ) : __( 'Automatic uses the first model that responds and falls back if one is retired or busy.', 'vernabridge' ),
								h( 'select', { class: 'vb-select', 'aria-label': __( 'AI model', 'vernabridge' ), onChange: function ( e ) {
									d.model = e.target.value;
									render();
								} }, [ h( 'option', { value: '', text: __( 'Automatic (recommended)', 'vernabridge' ) } ) ].concat( ( c.models || [] ).map( function ( m ) {
									return h( 'option', { value: m.id, selected: d.model === m.id, text: m.id + ' · ' + m.provider } );
								} ) ) )
							),
							row( __( 'Tone', 'vernabridge' ), null, seg( 'tone', [ [ 'natural', __( 'Natural', 'vernabridge' ) ], [ 'formal', __( 'Formal', 'vernabridge' ) ], [ 'informal', __( 'Friendly', 'vernabridge' ) ], [ 'literal', __( 'Literal', 'vernabridge' ) ] ], __( 'Tone', 'vernabridge' ) ) ),
							row( __( 'Glossary', 'vernabridge' ), __( 'One rule per line. “Acme Cloud =” keeps a term untranslated; “checkout => caja” forces a translation.', 'vernabridge' ), h( 'textarea', { class: 'vb-textarea vb-mono', rows: 4, value: d.glossary, 'aria-label': __( 'Glossary', 'vernabridge' ), onChange: function ( e ) {
								d.glossary = e.target.value;
								render();
							} } ), true ),
							row( __( 'About your website', 'vernabridge' ), __( 'A sentence or two of context helps the AI choose the right words.', 'vernabridge' ), h( 'textarea', { class: 'vb-textarea', rows: 2, value: d.context, placeholder: __( 'e.g. An online store for handmade ceramics, aimed at design-savvy home owners.', 'vernabridge' ), 'aria-label': __( 'Website context', 'vernabridge' ), onChange: function ( e ) {
								d.context = e.target.value;
								render();
							} } ), true ),
							row( __( 'Try it', 'vernabridge' ), __( 'Runs a real translation with your saved settings.', 'vernabridge' ), testBox(), true ),
						] ),
						card( __( 'Language switcher', 'vernabridge' ), __( 'Also available as a block, a shortcode [vernabridge_switcher] and in menus.', 'vernabridge' ), [
							row( __( 'Preview', 'vernabridge' ), null, preview(), true ),
							row( __( 'Style', 'vernabridge' ), null, seg( 'switcher_style', [ [ 'dropdown', __( 'Dropdown', 'vernabridge' ) ], [ 'list', __( 'Inline list', 'vernabridge' ) ], [ 'pills', __( 'Pills', 'vernabridge' ) ] ], __( 'Style', 'vernabridge' ) ) ),
							row( __( 'Language names', 'vernabridge' ), null, seg( 'switcher_names', [ [ 'native', __( 'Native', 'vernabridge' ) ], [ 'english', __( 'English', 'vernabridge' ) ], [ 'code', __( 'Code', 'vernabridge' ) ], [ 'none', __( 'Hidden', 'vernabridge' ) ] ], __( 'Language names', 'vernabridge' ) ) ),
							toggle( 'switcher_flags', __( 'Show flags', 'vernabridge' ) ),
							toggle( 'switcher_floating', __( 'Floating switcher', 'vernabridge' ), __( 'A small switcher pinned to the corner of every page.', 'vernabridge' ) ),
							d.switcher_floating ? row( __( 'Position', 'vernabridge' ), null, seg( 'switcher_position', [ [ 'bottom-left', __( 'Bottom left', 'vernabridge' ) ], [ 'bottom-right', __( 'Bottom right', 'vernabridge' ) ] ], __( 'Position', 'vernabridge' ) ) ) : null,
							row(
								__( 'Add to menu', 'vernabridge' ),
								__( 'Appends a dropdown to a classic menu location.', 'vernabridge' ),
								h( 'select', { class: 'vb-select', 'aria-label': __( 'Menu location', 'vernabridge' ), onChange: function ( e ) {
									d.switcher_in_menu = e.target.value;
									render();
								} }, [ h( 'option', { value: '', text: __( 'Don’t add', 'vernabridge' ) } ) ].concat( c.menus.map( function ( m ) {
									return h( 'option', { value: m.value, selected: d.switcher_in_menu === m.value, text: m.label } );
								} ) ) )
							),
						] ),
						card( __( 'URLs & SEO', 'vernabridge' ), null, [
							row( __( 'URL format', 'vernabridge' ), 'directory' === d.url_mode ? boot.homeUrl + 'es/about/' : boot.homeUrl + 'about/?lang=es', seg( 'url_mode', [ [ 'directory', __( 'Subdirectory', 'vernabridge' ) ], [ 'query', __( 'Query parameter', 'vernabridge' ) ] ], __( 'URL format', 'vernabridge' ) ) ),
							toggle( 'hreflang', __( 'hreflang tags', 'vernabridge' ), __( 'Tell search engines about each language version of a page.', 'vernabridge' ) ),
						] ),
						card( __( 'Performance', 'vernabridge' ), null, [
							row( __( 'Jobs per run', 'vernabridge' ), __( 'How many items each background run translates. Lower it on slow hosts.', 'vernabridge' ), h( 'input', { class: 'vb-input', type: 'number', min: 1, max: 25, style: { width: '90px' }, value: d.batch_size, 'aria-label': __( 'Jobs per run', 'vernabridge' ), onChange: function ( e ) {
								d.batch_size = parseInt( e.target.value, 10 ) || 5;
								render();
							} } ) ),
							row( __( 'Retry attempts', 'vernabridge' ), __( 'Failed requests are retried with increasing delays.', 'vernabridge' ), h( 'input', { class: 'vb-input', type: 'number', min: 1, max: 10, style: { width: '90px' }, value: d.max_attempts, 'aria-label': __( 'Retry attempts', 'vernabridge' ), onChange: function ( e ) {
								d.max_attempts = parseInt( e.target.value, 10 ) || 3;
								render();
							} } ) ),
							row( __( 'Translation memory', 'vernabridge' ), __( 'Identical texts are translated once and reused, saving time and AI usage.', 'vernabridge' ), clearBtn ),
						] )
					),
					saveBar( model, render, render ),
				] );
			}
			render();
		} );
	}

	/* ------------------------------------------------------------------ *
	 * View: Activity
	 * ------------------------------------------------------------------ */

	function viewActivity( page ) {
		var level = '';
		var pg = 1;
		var list = h( 'div' );
		var failedSlot = h( 'div' );
		var segEl = h( 'div', { class: 'vb-seg' } );

		function renderSeg() {
			mount(
				segEl,
				[ [ '', __( 'All', 'vernabridge' ) ], [ 'success', __( 'Translations', 'vernabridge' ) ], [ 'error', __( 'Errors', 'vernabridge' ) ], [ 'info', __( 'Changes', 'vernabridge' ) ] ].map( function ( o ) {
					return h( 'button', { type: 'button', 'aria-pressed': level === o[ 0 ] ? 'true' : 'false', text: o[ 1 ], onClick: function () {
						level = o[ 0 ];
						pg = 1;
						renderSeg();
						load();
					} } );
				} )
			);
		}

		function load() {
			mount( list, h( 'div', { style: { padding: '20px' } }, [ 1, 2, 3, 4 ].map( function () {
				return h( 'span', { class: 'vb-skel', style: { margin: '14px 0', width: '70%' } } );
			} ) ) );
			api( { path: '/vernabridge/v1/activity?' + new URLSearchParams( { level: level, page: pg, per_page: 30 } ).toString() } ).then( function ( res ) {
				var pages = Math.ceil( res.total / 30 );
				mount( list, [
					res.items.length ? feed( res.items ) : emptyState( 'clock', __( 'No activity yet', 'vernabridge' ), __( 'Translations, edits and errors will be recorded here.', 'vernabridge' ) ),
					pages > 1
						? h( 'div', { class: 'vb-pager' }, h( 'span', { text: sprintf( __( 'Page %1$s of %2$s', 'vernabridge' ), pg, pages ) } ), h( 'div', { class: 'vb-pager__btns' }, btn( __( 'Newer', 'vernabridge' ), { size: 'sm', disabled: pg <= 1, onClick: function () {
							pg--;
							load();
						} } ), btn( __( 'Older', 'vernabridge' ), { size: 'sm', disabled: pg >= pages, onClick: function () {
							pg++;
							load();
						} } ) ) )
						: null,
				] );
			} );
			api( { path: '/vernabridge/v1/overview' } ).then( function ( o ) {
				renderAiPill( o.ai );
				if ( ! o.failed.length ) {
					mount( failedSlot, null );
					return;
				}
				var retryBtn = btn( __( 'Retry all', 'vernabridge' ), { size: 'sm', icon: 'refresh', onClick: function () {
					busy( retryBtn, api( { path: '/vernabridge/v1/queue/retry', method: 'POST' } ).then( function ( r ) {
						toast( sprintf( _n( '%s job re-queued.', '%s jobs re-queued.', r.retried, 'vernabridge' ), fmt( r.retried ) ) );
						startQueue( function ( res ) {
							if ( ! res.queue.queued ) {
								load();
							}
						} );
						load();
					} ) ).catch( fail );
				} } );
				var clearBtn = btn( __( 'Dismiss', 'vernabridge' ), { size: 'sm', variant: 'ghost', onClick: function () {
					busy( clearBtn, api( { path: '/vernabridge/v1/queue/clear', method: 'POST' } ).then( load ) ).catch( fail );
				} } );
				mount(
					failedSlot,
					h(
						'section',
						{ class: 'vb-card vb-card--flush', style: { marginBottom: '20px' } },
						h( 'div', { class: 'vb-card__head', style: { paddingBottom: '12px', borderBottom: '1px solid var(--vb-border)' } }, h( 'div', null, h( 'h3', { text: __( 'Needs attention', 'vernabridge' ) } ), h( 'p', { text: __( 'These translations failed after automatic retries.', 'vernabridge' ) } ) ), h( 'div', { style: { display: 'flex', gap: '6px' } }, clearBtn, retryBtn ) ),
						h(
							'ul',
							{ class: 'vb-feed' },
							o.failed.map( function ( f ) {
								return h( 'li', null, h( 'span', { class: 'vb-feed__icon vb-feed__icon--error' }, icon( 'alert', 13 ) ), h( 'div', { class: 'vb-feed__main' }, h( 'div', { class: 'vb-feed__title' }, f.object.link ? h( 'a', { href: f.object.link, text: f.object.label || '#' } ) : h( 'b', { text: f.object.label || f.object.type } ), ' — ', h( 'span', { class: 'vb-feed__msg--error', text: f.error } ) ), h( 'div', { class: 'vb-feed__meta' }, h( 'span', { text: langInfo( f.language ).flag + ' ' + langInfo( f.language ).name } ), h( 'span', { class: 'vb-sep' } ), h( 'span', { text: sprintf( _n( '%s attempt', '%s attempts', f.attempts, 'vernabridge' ), f.attempts ) } ), h( 'span', { class: 'vb-sep' } ), h( 'span', { text: ago( f.updated ) } ) ) ) );
							} )
						)
					)
				);
			} );
		}

		mount( page, [ header( __( 'Activity', 'vernabridge' ), __( 'A complete history of translations, manual edits and errors from the last 90 days.', 'vernabridge' ) ), failedSlot, h( 'section', { class: 'vb-card vb-card--flush' }, h( 'div', { class: 'vb-toolbar' }, segEl ), list ) ] );
		renderSeg();
		load();
	}

	/* ------------------------------------------------------------------ *
	 * Router
	 * ------------------------------------------------------------------ */

	var VIEWS = { dashboard: viewDashboard, content: viewContent, strings: viewStrings, languages: viewLanguages, settings: viewSettings, activity: viewActivity };

	function router() {
		var fallback = boot.canManage ? 'dashboard' : 'content';
		var view = VIEWS[ boot.view ] && ( boot.canManage || 'content' === boot.view ) ? boot.view : fallback;
		window.vbDirty = null;
		VIEWS[ view ]( shell( view ) );
	}

	router();
} )( window.wp, window.vernabridgeAdmin );
