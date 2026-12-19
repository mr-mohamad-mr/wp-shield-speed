// Behaviour tests for assets/js/admin.js in a real DOM (jsdom), run with `npm run test:js`.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

const script = readFileSync( new URL( '../../assets/js/admin.js', import.meta.url ), 'utf8' );

const FINDING = `
<div id="wpss-app" class="wrap">
  <nav class="wpss-tabs"></nav>
  <div id="wpss-live" class="screen-reader-text" role="status" aria-live="polite"></div>
  <ul>
    <li class="wpss-finding" id="check-xmlrpc" data-status="fail">
      <span class="wpss-badge" data-wpss-status>Failed</span>
      <h3 class="wpss-finding__title" id="check-xmlrpc-title">XML-RPC</h3>
      <p class="wpss-finding__message">XML-RPC is enabled.</p>
      <div class="wpss-finding__actions">
        <form data-wpss-rest="checks/xmlrpc/fix" data-wpss-kind="fix"><button type="submit" data-wpss-busy="Working…" aria-describedby="check-xmlrpc-title">Fix it</button></form>
        <form data-wpss-rest="checks/xmlrpc/revert" data-wpss-kind="revert" hidden><button type="submit" aria-describedby="check-xmlrpc-title">Undo fix</button></form>
      </div>
    </li>
  </ul>
  <form data-wpss-rest="database/clean" data-wpss-kind="clean"><input type="checkbox" name="items[]" value="revisions"><button type="submit">Clean</button></form>
</div>`;

/**
 * A page with the script loaded. `respond` decides what the fake REST API returns.
 */
function page( respond ) {
	const dom = new JSDOM( `<!doctype html><body>${ FINDING }</body>`, { runScripts: 'outside-only', pretendToBeVisual: true } );
	const { window } = dom;
	const calls = [];
	let release;
	const gate = new Promise( ( resolve ) => {
		release = resolve;
	} );
	window.wpssAdmin = {
		root: 'https://example.test/wp-json/wp-shield-speed/v1/',
		nonce: 'n0nce',
		i18n: {
			working: 'Working…',
			error: 'Something went wrong.',
			fixDone: 'Done.',
			selectItems: 'Select at least one item to clean.',
			dismiss: 'Dismiss this notice.',
			status: { pass: 'Passed', fail: 'Failed', warn: 'Warning' },
		},
	};
	window.fetch = ( url, init ) => {
		calls.push( { url, init } );
		const { status, body } = respond( url, init );
		return gate.then( () => ( {
			ok: status >= 200 && status < 300,
			status,
			json: () => Promise.resolve( body ),
		} ) );
	};
	window.eval( script );
	return { window, document: window.document, calls, release };
}

const settle = ( window ) => new Promise( ( resolve ) => window.setTimeout( resolve, 50 ) );

function submit( window, form ) {
	form.dispatchEvent( new window.Event( 'submit', { bubbles: true, cancelable: true } ) );
}

test( 'a fix goes through the REST API with the REST nonce', async () => {
	const { window, document, calls, release } = page( () => ( { status: 200, body: { result: { status: 'pass', message: 'XML-RPC is off.' } } } ) );
	submit( window, document.querySelector( '[data-wpss-kind="fix"]' ) );
	release();
	await settle( window );

	assert.equal( calls.length, 1 );
	assert.equal( calls[ 0 ].url, 'https://example.test/wp-json/wp-shield-speed/v1/checks/xmlrpc/fix' );
	assert.equal( calls[ 0 ].init.method, 'POST' );
	assert.equal( calls[ 0 ].init.headers[ 'X-WP-Nonce' ], 'n0nce' );
} );

test( 'the button reports its busy state to assistive tech while the request runs', async () => {
	const { window, document, release } = page( () => ( { status: 200, body: { result: { status: 'pass', message: 'ok' } } } ) );
	const button = document.querySelector( '[data-wpss-kind="fix"] button' );
	submit( window, button.form );

	assert.equal( button.disabled, true );
	assert.equal( button.getAttribute( 'aria-busy' ), 'true' );
	assert.equal( button.textContent, 'Working…' );

	release();
	await settle( window );
	assert.equal( button.hasAttribute( 'aria-busy' ), false );
	assert.equal( button.textContent, 'Fix it' );
} );

test( 'after a fix the row updates and keyboard focus moves to the Undo button that replaced it', async () => {
	const { window, document, release } = page( () => ( { status: 200, body: { result: { status: 'pass', message: 'XML-RPC is off.' } } } ) );
	const fixButton = document.querySelector( '[data-wpss-kind="fix"] button' );
	fixButton.focus();
	submit( window, fixButton.form );
	release();
	await settle( window );

	const row = document.getElementById( 'check-xmlrpc' );
	assert.equal( row.dataset.status, 'pass' );
	assert.equal( row.querySelector( '[data-wpss-status]' ).textContent, 'Passed' );
	assert.equal( row.querySelector( '.wpss-finding__message' ).textContent, 'XML-RPC is off.' );
	assert.equal( fixButton.form.hidden, true );
	const undo = document.querySelector( '[data-wpss-kind="revert"]' );
	assert.equal( undo.hidden, false );
	assert.equal( document.activeElement, undo.querySelector( 'button' ), 'focus is not dropped to <body>' );
} );

test( 'the result is announced through the live region', async () => {
	const { window, document, release } = page( () => ( { status: 200, body: { message: 'Fixed.', result: { status: 'pass', message: 'ok' } } } ) );
	submit( window, document.querySelector( '[data-wpss-kind="fix"]' ) );
	release();
	await settle( window );
	assert.equal( document.getElementById( 'wpss-live' ).textContent, 'Fixed.' );
} );

test( 'a notice added by the script can be dismissed with a labelled button', async () => {
	const { window, document, release } = page( () => ( { status: 200, body: { message: 'Fixed.', result: { status: 'pass', message: 'ok' } } } ) );
	submit( window, document.querySelector( '[data-wpss-kind="fix"]' ) );
	release();
	await settle( window );

	const notice = document.querySelector( '.wpss-js-notice' );
	assert.ok( notice );
	const dismiss = notice.querySelector( 'button.notice-dismiss' );
	assert.ok( dismiss, 'is-dismissible notices need the button WordPress would add' );
	assert.equal( dismiss.type, 'button' );
	assert.equal( dismiss.textContent, 'Dismiss this notice.' );

	dismiss.click();
	assert.equal( document.querySelector( '.wpss-js-notice' ), null );
} );

test( 'REST errors are shown as an error notice, as text', async () => {
	const { window, document, release } = page( () => ( { status: 403, body: { message: '<img src=x onerror=alert(1)>Sorry.' } } ) );
	submit( window, document.querySelector( '[data-wpss-kind="fix"]' ) );
	release();
	await settle( window );

	const notice = document.querySelector( '.wpss-js-notice' );
	assert.ok( notice.classList.contains( 'notice-error' ) );
	assert.equal( notice.querySelector( 'p' ).textContent, '<img src=x onerror=alert(1)>Sorry.' );
	assert.equal( notice.querySelector( 'img' ), null, 'server text is never parsed as HTML' );
	assert.equal( document.querySelector( '[data-wpss-kind="fix"] button' ).disabled, false );
} );

test( 'cleaning with nothing selected warns and sends nothing', async () => {
	const { window, document, calls } = page( () => ( { status: 200, body: {} } ) );
	submit( window, document.querySelector( '[data-wpss-kind="clean"]' ) );
	await settle( window );

	assert.equal( calls.length, 0 );
	assert.ok( document.querySelector( '.wpss-js-notice.notice-warning' ) );
} );
