/**
 * A Contact Form that reports an error shows the visitor's own text again.
 *
 * The post content filter runs do_shortcode() after the form renders, so these
 * tests check two things for text sent with the form: the field holds what the
 * visitor typed, and the probe shortcode did not run. Runs are counted by the
 * fixture, because a shortcode in an input's attribute runs without leaving
 * anything in the page.
 *
 * Uses the sowb-e2e-probe fixture plugin, installed and removed by this file.
 */
const {
	expect,
	test,
} = require( '@playwright/test' );

const {
	setupRequestUtils,
	soGoTo,
} = require( 'siteorigin-tests-common/playwright/common' );

const {
	FIXTURE_PLUGIN,
	PROBE_RAN,
	WIDGETS_ADMIN,
	fixture,
	installFixture,
	isCardActive,
	login,
	loginPage,
	newVisitor,
	removePlugin,
	setWidgetActive,
	siteUrl,
	widgetBlock,
} = require( './helpers/widget-block-abilities' );

// One at a time, as the tests share the probe counter, and past a failure.
test.describe.configure( { mode: 'default' } );

const WIDGET_ID = 'contact';
const PROBE = '[sowb_e2e_probe]';
const MISSING = 'PLEASE FILL THIS IN';

// Left empty by every submission, so the form always reports an error.
const EMPTY_FIELD = {
	type: 'text',
	label: 'Left Empty',
	required: { required: true, missing_message: MISSING },
};

const optional = ( type, label, extra = {} ) => ( {
	type,
	label,
	required: { required: false },
	...extra,
} );

let requestUtils;
let admin;
let fx;
let adminPage;
let visitor;
let parserPage;
let initiallyActive;
const pageIds = [];

const seedPage = async ( content ) => {
	const pageId = await fx.seed( content, { status: 'publish', type: 'page' } );
	pageIds.push( pageId );

	return pageId;
};

const seedForm = ( fields ) => seedPage(
	widgetBlock( 'sowb/widget-block', {
		widgetClass: 'SiteOrigin_Widgets_ContactForm_Widget',
		widgetData: {
			title: 'Contact',
			display_title: false,
			settings: {
				to: 'owner@example.com',
				from: 'site@example.com',
				default_subject: 'Enquiry',
				submit_text: 'Send',
			},
			fields: [ EMPTY_FIELD, ...fields ],
		},
	} )
);

/**
 * Read the form in a response the way a browser reads it, with entities
 * decoded and each control's own value rules applied.
 */
const readForm = ( html ) => parserPage.evaluate( ( source ) => {
	const doc = new DOMParser().parseFromString( source, 'text/html' );
	const form = doc.querySelector( 'form.sow-contact-form' );

	if ( ! form ) {
		return null;
	}

	return {
		action: form.getAttribute( 'action' ),
		errors: [ ...form.querySelectorAll( '.sow-error' ) ].map( ( el ) => el.textContent.trim() ),
		descriptions: [ ...form.querySelectorAll( '.sow-form-field-description' ) ].map( ( el ) => el.textContent.trim() ),
		controls: [ ...form.querySelectorAll( 'input, textarea, select' ) ].map( ( el ) => ( {
			name: el.name,
			type: el.type,
			value: el.value,
			attribute: el.getAttribute( 'value' ),
			checked: !! el.checked,
		} ) ),
	};
}, html );

const request = async ( method, path, form ) => {
	// A page requested by its ID can redirect to its permalink.
	const response = await visitor.fetch( siteUrl( path ), {
		method,
		form,
	} );
	expect( response.status(), `${ method } ${ path }` ).toBe( 200 );

	const html = await response.text();
	const read = await readForm( html );
	expect( read, `${ method } ${ path } has the form` ).not.toBeNull();

	return { ...read, html };
};

const control = ( form, name ) => form.controls.find( ( item ) => item.name === name );

/**
 * Send a form as a visitor, with the hidden fields its page printed.
 */
const submit = async ( pageId, values ) => {
	const path = `?page_id=${ pageId }`;
	const form = await request( 'GET', path );
	const hidden = form.controls.filter( ( item ) => item.type === 'hidden' );

	await fx.resetProbe();

	const result = await request( 'POST', path, {
		...Object.fromEntries( hidden.map( ( item ) => [ item.name, item.value ] ) ),
		'left-empty-1': '',
		...values,
	} );

	// The submission was read and reported, not ignored.
	expect( result.errors ).toContain( MISSING );

	return result;
};

test.beforeAll( async ( { browser } ) => {
	test.setTimeout( 300_000 );
	requestUtils = await setupRequestUtils();
	await installFixture( browser, requestUtils );

	admin = await login( process.env.WP_USERNAME, process.env.WP_PASSWORD );
	fx = fixture( admin );
	visitor = await newVisitor();
	parserPage = await browser.newPage();

	adminPage = await browser.newPage();
	await loginPage( adminPage );
	await soGoTo( adminPage, WIDGETS_ADMIN );
	initiallyActive = await isCardActive( adminPage, WIDGET_ID );
	await setWidgetActive( adminPage, WIDGET_ID, true );
} );

test.afterAll( async () => {
	test.setTimeout( 300_000 );

	// Try every step, then report the ones that failed.
	const failures = [];
	const attempt = ( step, run ) => run().catch( ( error ) => {
		failures.push( `${ step }: ${ error.message }` );
	} );

	if ( adminPage ) {
		if ( initiallyActive === false ) {
			await attempt( 'deactivate the widget', async () => {
				await soGoTo( adminPage, WIDGETS_ADMIN );
				await setWidgetActive( adminPage, WIDGET_ID, false );
			} );
		}

		await attempt( 'close the admin page', () => adminPage.close() );
	}

	await attempt( 'close the parser page', async () => parserPage?.close() );
	await attempt( 'end the visitor session', async () => visitor?.dispose() );
	await attempt( 'end the admin session', async () => admin?.context.dispose() );

	if ( requestUtils ) {
		for ( const pageId of pageIds ) {
			await attempt( `delete page ${ pageId }`, () => requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/pages/${ pageId }`,
				params: { force: true },
			} ) );
		}

		await attempt( 'remove the fixture', () => removePlugin( requestUtils, FIXTURE_PLUGIN ) );
	}

	expect( failures ).toEqual( [] );
} );

test( 'a Text Area shows submitted text as typed', async () => {
	const pageId = await seedForm( [ optional( 'textarea', 'Message' ) ] );

	for ( const text of [
		PROBE,
		`${ PROBE }x[/sowb_e2e_probe]`,
		`before ${ PROBE } after`,
		'&#91;sowb_e2e_probe&#93;',
		'a [b] & <c> "d"',
		'only [ one',
	] ) {
		const form = await submit( pageId, { 'message-1': text } );

		expect.soft( await fx.probeRuns(), text ).toBe( 0 );
		expect.soft( control( form, 'message-1' ).value, text ).toBe( text );
		expect.soft( form.html, text ).not.toContain( PROBE_RAN );
	}
} );

for ( const type of [ 'name', 'subject', 'text', 'email', 'tel' ] ) {
	test( `a single-line ${ type } field shows submitted text as typed`, async () => {
		const pageId = await seedForm( [ optional( type, 'Line' ) ] );

		for ( const text of [ PROBE, 'a [b] & <c> "d"' ] ) {
			const form = await submit( pageId, { 'line-1': text } );

			expect.soft( await fx.probeRuns(), text ).toBe( 0 );
			expect.soft( control( form, 'line-1' ).value, text ).toBe( text );
		}

		// esc_attr() keeps a typed entity, so the input shows its character.
		const form = await submit( pageId, { 'line-1': '&#91;sowb_e2e_probe&#93;' } );

		expect.soft( await fx.probeRuns(), 'typed entities' ).toBe( 0 );
		expect.soft( control( form, 'line-1' ).value, 'typed entities' ).toBe( PROBE );
	} );
}

test( 'submitted text stays text in a form a shortcode prints', async () => {
	const formId = await seedForm( [ optional( 'textarea', 'Message' ), optional( 'text', 'Line' ) ] );
	const pageId = await seedPage( `[sowb_e2e_embed id="${ formId }"]` );
	const form = await submit( pageId, { 'message-1': PROBE, 'line-1': PROBE } );

	expect( await fx.probeRuns() ).toBe( 0 );
	expect( control( form, 'message-1' ).value ).toBe( PROBE );
	expect( control( form, 'line-1' ).value ).toBe( PROBE );
} );

test( 'a Number field prints submitted text as text', async () => {
	const pageId = await seedForm( [ optional( 'number', 'Amount' ) ] );
	const form = await submit( pageId, { 'amount-1': PROBE } );

	expect( await fx.probeRuns() ).toBe( 0 );

	// A browser empties a number input that does not hold a number.
	expect( control( form, 'amount-1' ).attribute ).toBe( PROBE );
} );

test( 'a chosen option with brackets stays chosen', async () => {
	const options = [ { value: 'Plain' }, { value: 'Plan [B]' } ];
	const pageId = await seedForm( [
		optional( 'select', 'Plan', { options } ),
		optional( 'radio', 'Pick', { options } ),
	] );
	const form = await submit( pageId, { 'plan-1': 'Plan [B]', 'pick-1': 'Plan [B]' } );

	expect( control( form, 'plan-1' ).value ).toBe( 'Plan [B]' );
	expect( form.controls.find( ( item ) => item.name === 'pick-1' && item.checked )?.value ).toBe( 'Plan [B]' );
} );

test( 'the form\'s own URL is printed as text', async () => {
	const pageId = await seedForm( [ optional( 'textarea', 'Message' ) ] );
	const path = `index.php//${ PROBE }?page_id=${ pageId }`;

	await fx.resetProbe();
	const form = await request( 'POST', path, { unrelated: '1' } );

	expect( await fx.probeRuns() ).toBe( 0 );

	// The URL is still the one that was requested.
	const { pathname, search } = new URL( siteUrl( path ) );
	expect( form.action ).toBe( pathname + search );
	expect( control( form, '_wp_http_referer' ).value ).toBe( pathname + search );

	// Each attribute is encoded on its own.
	const source = ( pattern ) => form.html.match( pattern )?.[ 1 ];
	expect( source( /<form\s+action="([^"]*)"/ ) ).toContain( '&#091;sowb_e2e_probe&#093;' );
	expect( source( /name="_wp_http_referer" value="([^"]*)"/ ) ).toContain( '&#091;sowb_e2e_probe&#093;' );
} );

test( 'a shortcode in a field\'s description still runs', async () => {
	const pageId = await seedForm( [ optional( 'textarea', 'Message', { description: PROBE } ) ] );
	const form = await submit( pageId, { 'message-1': PROBE } );

	expect( await fx.probeRuns(), 'the probe counts a shortcode that runs' ).toBeGreaterThan( 0 );
	expect( form.descriptions ).toContain( PROBE_RAN );
	expect( control( form, 'message-1' ).value ).toBe( PROBE );
} );
