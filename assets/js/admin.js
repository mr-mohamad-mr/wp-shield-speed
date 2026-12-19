/**
 * WP Shield & Speed admin enhancements.
 *
 * Every form works without this file (it posts to admin-post.php). When the
 * script runs it sends the same actions through the REST API instead, so scans
 * and fixes update the page without a reload. No libraries; text is only ever
 * written with textContent.
 */
( function () {
	'use strict';

	var cfg = window.wpssAdmin;
	if ( ! cfg || ! window.fetch ) {
		return;
	}

	var live = document.getElementById( 'wpss-live' );

	function announce( text ) {
		if ( live ) {
			live.textContent = '';
			// A tick later so screen readers pick up the repeated text.
			window.setTimeout( function () {
				live.textContent = text;
			}, 30 );
		}
	}

	function showNotice( type, text ) {
		var wrap = document.getElementById( 'wpss-app' );
		if ( ! wrap ) {
			return;
		}
		var old = wrap.querySelector( '.wpss-js-notice' );
		if ( old ) {
			old.remove();
		}
		var box = document.createElement( 'div' );
		box.className = 'notice notice-' + type + ' is-dismissible wpss-js-notice';
		var p = document.createElement( 'p' );
		p.textContent = text;
		box.appendChild( p );
		// WordPress only adds the dismiss button to notices present at page load.
		var dismiss = document.createElement( 'button' );
		dismiss.type = 'button';
		dismiss.className = 'notice-dismiss';
		var label = document.createElement( 'span' );
		label.className = 'screen-reader-text';
		label.textContent = cfg.i18n.dismiss || 'Dismiss this notice.';
		dismiss.appendChild( label );
		dismiss.addEventListener( 'click', function () {
			box.remove();
		} );
		box.appendChild( dismiss );
		var anchor = wrap.querySelector( '.wpss-tabs' );
		if ( anchor && anchor.nextSibling ) {
			wrap.insertBefore( box, anchor.nextSibling );
		} else {
			wrap.appendChild( box );
		}
		announce( text );
	}

	function request( path, body ) {
		return window.fetch( cfg.root + path, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce
			},
			body: JSON.stringify( body || {} )
		} ).then( function ( res ) {
			return res.json().catch( function () {
				return {};
			} ).then( function ( data ) {
				if ( ! res.ok ) {
					var err = new Error( data && data.message ? data.message : cfg.i18n.error );
					err.data = data;
					throw err;
				}
				return data;
			} );
		} );
	}

	function setBusy( button, busy ) {
		if ( ! button ) {
			return;
		}
		if ( busy ) {
			button.dataset.wpssLabel = button.textContent;
			button.textContent = button.dataset.wpssBusy || cfg.i18n.working;
			button.disabled = true;
			button.setAttribute( 'aria-busy', 'true' );
			button.classList.add( 'is-busy' );
		} else {
			if ( button.dataset.wpssLabel ) {
				button.textContent = button.dataset.wpssLabel;
			}
			button.disabled = false;
			button.removeAttribute( 'aria-busy' );
			button.classList.remove( 'is-busy' );
		}
	}

	function updateFinding( form, result ) {
		var row = form.closest( '.wpss-finding' );
		if ( ! row || ! result ) {
			return;
		}
		var problem = result.status === 'warn' || result.status === 'fail';
		row.dataset.status = result.status;

		var badge = row.querySelector( '[data-wpss-status]' );
		if ( badge ) {
			badge.className = 'wpss-badge wpss-badge--status-' + result.status;
			badge.textContent = cfg.i18n.status[ result.status ] || result.status;
		}
		var message = row.querySelector( '.wpss-finding__message' );
		if ( message ) {
			message.textContent = result.message;
		}
		var forms = row.querySelectorAll( '.wpss-finding__actions form' );
		var next = null;
		Array.prototype.forEach.call( forms, function ( f ) {
			var isFix = f.dataset.wpssKind === 'fix';
			f.hidden = isFix ? ! problem : problem;
			if ( ! f.hidden && f !== form ) {
				next = f.querySelector( 'button' );
			}
		} );
		// The pressed button was just hidden; keep keyboard users on the row instead of dropping focus to <body>.
		if ( next && form.hidden ) {
			next.focus();
		}
	}

	function collectBody( form ) {
		var kind = form.dataset.wpssKind;
		if ( kind === 'scan' ) {
			var select = form.elements.scan_type;
			return { type: select ? select.value : 'full' };
		}
		if ( kind === 'clean' ) {
			var items = [];
			Array.prototype.forEach.call( form.querySelectorAll( 'input[name="items[]"]:checked' ), function ( box ) {
				items.push( box.value );
			} );
			return { items: items };
		}
		return {};
	}

	function onSuccess( form, kind, data ) {
		if ( kind === 'scan' ) {
			showNotice( 'success', cfg.i18n.scanDone );
			window.setTimeout( function () {
				window.location.reload();
			}, 700 );
			return;
		}
		if ( kind === 'fix' || kind === 'revert' ) {
			updateFinding( form, data.result );
			showNotice( 'success', data.message || cfg.i18n.fixDone );
			return;
		}
		if ( kind === 'flush' ) {
			var files = document.querySelector( '[data-wpss-cache-files]' );
			var size = document.querySelector( '[data-wpss-cache-size]' );
			if ( files ) {
				files.textContent = '0';
			}
			if ( size ) {
				size.textContent = '0 B';
			}
			showNotice( 'success', cfg.i18n.cacheCleared );
			return;
		}
		if ( kind === 'clean' ) {
			var done = data.deleted || {};
			Object.keys( done ).forEach( function ( item ) {
				var counter = document.querySelector( '[data-wpss-count="' + item + '"]' );
				var box = form.querySelector( 'input[value="' + item + '"]' );
				if ( counter && box ) {
					var left = Math.max( 0, parseInt( counter.textContent.replace( /\D/g, '' ) || '0', 10 ) - done[ item ] );
					counter.textContent = String( left );
					box.checked = false;
					box.disabled = left === 0;
				}
			} );
			showNotice( 'success', cfg.i18n.dbCleaned );
		}
	}

	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		if ( ! form || ! form.dataset || ! form.dataset.wpssRest ) {
			return;
		}
		var kind = form.dataset.wpssKind;
		var body = collectBody( form );

		if ( kind === 'clean' ) {
			if ( ! body.items.length ) {
				event.preventDefault();
				showNotice( 'warning', cfg.i18n.selectItems );
				return;
			}
			if ( form.dataset.wpssConfirm && ! window.confirm( form.dataset.wpssConfirm ) ) {
				event.preventDefault();
				return;
			}
		}

		event.preventDefault();
		var button = form.querySelector( 'button[type="submit"]' );
		setBusy( button, true );

		request( form.dataset.wpssRest, body ).then( function ( data ) {
			setBusy( button, false );
			onSuccess( form, kind, data );
		} ).catch( function ( err ) {
			setBusy( button, false );
			showNotice( 'error', err.message || cfg.i18n.error );
		} );
	} );
}() );
