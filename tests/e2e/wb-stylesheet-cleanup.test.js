/**
 * Deleting generated stylesheets tells cache plugins to clear.
 *
 * A widget's stylesheet is named from its settings, so one file can be linked
 * from many pages, and nothing records which. A page cache that keeps a page
 * after its stylesheet is deleted serves the widget unstyled. So whenever the
 * weekly cleanup deletes a stylesheet, it fires
 * siteorigin_widgets_stylesheet_cleared once, which the cache compatibility
 * code answers by clearing every supported cache.
 *
 * The cleanup runs on admin_init, at most once in seven days. Each test ages
 * its own entries in the stylesheet folder, lets the cleanup run by loading an
 * admin page, and reads what was deleted and which actions fired.
 *
 * The last group covers the requests that run a widget's settings through its
 * save routine and save nothing: a widget block's form and preview, the widget
 * preview action, and Page Builder opening a page. None deletes a stylesheet,
 * while saving a post still does.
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
	call,
	installFixture,
	login,
	loginPage,
	removeFixture,
	siteUrl,
} = require( './helpers/widget-block-abilities' );

test.describe.configure( { mode: 'serial' } );

const ROUTE = '/sowb-e2e/v1/stylesheets';
const OLD = 8;
const NEW = 1;

let requestUtils;
let admin;
let page;
let written = [];

const uniqueName = ( label, extension ) => `sowb-e2e-${ label }-${ Date.now() }-${ Math.floor( Math.random() * 1e6 ) }${ extension }`;

/**
 * Write entries to the stylesheet folder, forget earlier events and let the
 * cleanup run on the next admin request.
 */
const arrange = async ( entries ) => {
	written.push( ...entries.map( ( entry ) => entry.name ) );

	await requestUtils.rest( {
		method: 'POST',
		path: ROUTE,
		data: { entries },
	} );
};

const folder = () => requestUtils.rest( {
	method: 'GET',
	path: ROUTE,
} );

const loadAdminPage = () => soGoTo( page, 'wp-admin/index.php' );

const eventsNamed = ( events, event ) => events.filter( ( entry ) => entry.event === event );

test.beforeAll( async ( { browser } ) => {
	test.setTimeout( 300_000 );
	requestUtils = await setupRequestUtils();

	await installFixture( browser, requestUtils );

	admin = await login( process.env.WP_USERNAME, process.env.WP_PASSWORD );

	page = await browser.newPage();
	await loginPage( page );
} );

test.afterEach( async () => {
	if ( written.length ) {
		await requestUtils.rest( {
			method: 'DELETE',
			path: ROUTE,
			data: { names: written },
		} ).catch( () => {} );
		written = [];
	}
} );

test.afterAll( async () => {
	test.setTimeout( 300_000 );

	if ( page ) {
		await page.close();
	}

	if ( requestUtils ) {
		await removeFixture( requestUtils );
	}
} );

test( 'an old stylesheet is deleted and announced, with one full clear for the run', async () => {
	const first = uniqueName( 'old-a', '.css' );
	const second = uniqueName( 'old-b', '.css' );
	const recent = uniqueName( 'recent', '.css' );

	await arrange( [
		{ name: first, days: OLD },
		{ name: second, days: OLD },
		{ name: recent, days: NEW },
	] );
	await loadAdminPage();

	const { names, events } = await folder();

	expect( names ).not.toContain( first );
	expect( names ).not.toContain( second );
	expect( names ).toContain( recent );

	const deleted = eventsNamed( events, 'deleted' ).map( ( entry ) => entry.name );
	expect( deleted ).toEqual( expect.arrayContaining( [ first, second ] ) );
	expect( deleted ).not.toContain( recent );
	expect( eventsNamed( events, 'cleared' ) ).toHaveLength( 1 );
} );

test( 'the cleanup does nothing more for the rest of the week', async () => {
	const first = uniqueName( 'old', '.css' );

	await arrange( [ { name: first, days: OLD } ] );
	await loadAdminPage();
	expect( eventsNamed( ( await folder() ).events, 'cleared' ) ).toHaveLength( 1 );

	// A second old stylesheet arrives after the cleanup has run. The cleanup's
	// own timer is left as it stands.
	const later = uniqueName( 'later', '.css' );
	written.push( later );
	await requestUtils.rest( {
		method: 'POST',
		path: ROUTE,
		data: { entries: [ { name: later, days: OLD } ], keep_timer: true },
	} );
	await loadAdminPage();

	const { names, events } = await folder();

	expect( names ).toContain( later );
	expect( events ).toEqual( [] );
} );

test( 'with no stylesheet old enough, nothing is deleted and nothing is cleared', async () => {
	const recent = uniqueName( 'recent', '.css' );

	await arrange( [ { name: recent, days: NEW } ] );
	await loadAdminPage();

	const { names, events } = await folder();

	expect( names ).toContain( recent );
	expect( events ).toEqual( [] );
} );

test( 'an old file that is not a stylesheet is removed without a full clear', async () => {
	const other = uniqueName( 'other', '.txt' );

	await arrange( [ { name: other, days: OLD } ] );
	await loadAdminPage();

	const { names, events } = await folder();

	expect( names ).not.toContain( other );
	expect( eventsNamed( events, 'cleared' ) ).toEqual( [] );
} );

test( 'a stylesheet that could not be deleted causes no full clear', async () => {
	// A folder holding a file: the cleanup's delete fails on it.
	const stuck = uniqueName( 'stuck', '.css' );

	await arrange( [ { name: stuck, days: OLD, folder: true } ] );
	await loadAdminPage();

	const { names, events } = await folder();

	expect( names ).toContain( stuck );
	expect( eventsNamed( events, 'cleared' ) ).toEqual( [] );
} );

test( 'an old, empty folder named like a stylesheet is removed without a full clear', async () => {
	const emptyFolder = uniqueName( 'folder', '.css' );

	await arrange( [ { name: emptyFolder, days: OLD, folder: true, empty: true } ] );
	await loadAdminPage();

	const { names, events } = await folder();

	expect( names ).not.toContain( emptyFolder );
	expect( eventsNamed( events, 'cleared' ) ).toEqual( [] );
} );

test.describe( 'Cleaning a widget block\'s settings keeps its stylesheet', () => {
	const widget = {
		widgetClass: 'SiteOrigin_Widget_Editor_Widget',
		widgetData: { title: 'Stylesheet cleanup', text: '<p>Stylesheet cleanup</p>' },
	};

	test( 'loading a widget block\'s form deletes no stylesheet', async () => {
		await arrange( [] );

		const form = await requestUtils.rest( {
			method: 'POST',
			path: '/sowb/v1/widgets/forms',
			data: widget,
		} );

		expect( JSON.stringify( form ) ).toContain( 'siteorigin-widget-form' );
		expect( eventsNamed( ( await folder() ).events, 'deleted' ) ).toEqual( [] );
	} );

	test( 'loading a widget block\'s preview deletes no stylesheet', async () => {
		await arrange( [] );

		const preview = await requestUtils.rest( {
			method: 'POST',
			path: '/sowb/v1/widgets/previews',
			data: widget,
		} );

		expect( JSON.stringify( preview ) ).toContain( 'Stylesheet cleanup' );
		expect( eventsNamed( ( await folder() ).events, 'deleted' ) ).toEqual( [] );
	} );

	test( 'saving a post with a widget block still deletes the block\'s stylesheet', async () => {
		const button = {
			widgetClass: 'SiteOrigin_Widget_Button_Widget',
			widgetData: { text: 'Stylesheet cleanup', url: '#' },
		};
		const content = `<!-- wp:sowb/siteorigin-widget-button-widget ${ JSON.stringify( button ) } /-->`;
		const before = ( await folder() ).names;

		const post = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/posts',
			data: { title: 'Stylesheet cleanup', status: 'publish', content },
		} );

		try {
			// Viewing the post writes the block's stylesheet.
			const visitor = await page.context().browser().newContext();
			try {
				const view = await visitor.request.get( post.link );
				expect( view.status() ).toBe( 200 );
			} finally {
				await visitor.close();
			}

			const written = ( await folder() ).names.filter( ( name ) => ! before.includes( name ) && name.startsWith( 'sow-button-' ) );
			expect( written ).toHaveLength( 1 );

			await arrange( [] );
			await requestUtils.rest( {
				method: 'POST',
				path: `/wp/v2/posts/${ post.id }`,
				data: { content },
			} );

			const { names, events } = await folder();
			expect( names ).not.toContain( written[ 0 ] );
			expect( eventsNamed( events, 'deleted' ).length ).toBeGreaterThan( 0 );
		} finally {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/posts/${ post.id }`,
				params: { force: true },
			} ).catch( () => {} );
		}
	} );

	test( 'saving a stored widget through the widgets API still deletes its stylesheet', async () => {
		// WordPress runs the submitted form through the widget's update(),
		// as it does for a save on the Widgets screen. The form names the
		// widget by its number.
		const { number } = await requestUtils.rest( {
			method: 'GET',
			path: '/sowb-e2e/v1/next-widget-number',
			params: { id_base: 'sow-button' },
		} );
		// A colour no other button has, so the stylesheet's name is this
		// widget's alone.
		const color = '#' + Math.floor( Math.random() * 0xffffff ).toString( 16 ).padStart( 6, '0' );
		const save = ( method, path, text ) => requestUtils.rest( {
			method,
			path,
			data: {
				id_base: 'sow-button',
				sidebar: 'wp_inactive_widgets',
				form_data: new URLSearchParams( {
					[ `widget-sow-button[${ number }][text]` ]: text,
					[ `widget-sow-button[${ number }][url]` ]: '#',
					[ `widget-sow-button[${ number }][design][button_color]` ]: color,
				} ).toString(),
			},
		} );
		const created = await save( 'POST', '/wp/v2/widgets', 'Stylesheet cleanup' );

		try {
			expect( created.id ).toBe( `sow-button-${ number }` );

			// The test site's theme has no widget area to show the widget
			// in, so the fixture writes the stylesheet a page view would.
			const before = ( await folder() ).names;
			await requestUtils.rest( {
				method: 'POST',
				path: '/sowb-e2e/v1/widget-stylesheet',
				data: { id: created.id },
			} );
			const stylesheet = ( await folder() ).names.filter( ( name ) => ! before.includes( name ) && name.startsWith( 'sow-button-' ) );
			expect( stylesheet ).toHaveLength( 1 );

			await arrange( [] );
			await save( 'PUT', `/wp/v2/widgets/${ created.id }`, 'Stylesheet cleanup, saved again' );

			const { names, events } = await folder();
			expect( names ).not.toContain( stylesheet[ 0 ] );
			expect( eventsNamed( events, 'deleted' ).length ).toBeGreaterThan( 0 );
		} finally {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/widgets/${ created.id }`,
				params: { force: true },
			} ).catch( () => {} );
		}
	} );

	test( 'the widget preview action deletes no stylesheet', async () => {
		await arrange( [] );

		const { status, body } = await call( admin, 'GET', 'wp-json/sowb-e2e/v1/widgets-nonce' );
		expect( status ).toBe( 200 );

		const response = await admin.context.fetch( siteUrl( 'wp-admin/admin-ajax.php' ), {
			method: 'POST',
			form: {
				action: 'so_widgets_preview',
				_widgets_nonce: body.nonce,
				class: widget.widgetClass,
				data: JSON.stringify( widget.widgetData ),
			},
		} );

		expect( response.status() ).toBe( 200 );
		expect( await response.text() ).toContain( 'Stylesheet cleanup' );
		expect( eventsNamed( ( await folder() ).events, 'deleted' ) ).toEqual( [] );
	} );

	test( 'opening a Page Builder page in the editor deletes no stylesheet', async () => {
		const marker = `Stylesheet cleanup ${ Date.now() }`;
		const seeded = await call( admin, 'POST', 'wp-json/sowb-e2e/v1/panels-page', { marker, nested: 0 } );
		expect( seeded.status ).toBe( 200 );

		try {
			await arrange( [] );

			// Page Builder asks for the layout's content as the editor opens,
			// which runs every widget in it through update().
			// The reply holds the seeded widget's text, so the widget was run.
			const built = page.waitForResponse(
				async ( response ) => response.url().includes( 'admin-ajax.php' ) &&
					( response.request().postData() || '' ).includes( 'so_panels_builder_content' ) &&
					( await response.text() ).includes( marker )
			);
			await soGoTo( page, `wp-admin/post.php?post=${ seeded.body.id }&action=edit` );
			expect( ( await built ).status() ).toBe( 200 );

			expect( eventsNamed( ( await folder() ).events, 'deleted' ) ).toEqual( [] );
		} finally {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/pages/${ seeded.body.id }`,
				params: { force: true },
			} ).catch( () => {} );
		}
	} );
} );

/**
 * With WP Rocket as the only cache plugin, a stylesheet the weekly cleanup
 * or a full wipe deleted is rebuilt under the same name without purging its
 * post: WP Rocket cleared every page when it was deleted, and purging the
 * post would also clear the home page and other pages cached since. A new
 * name, or a write that fails, still purges.
 *
 * The probe stands in for WP Rocket's purge functions and logs each call.
 */
test.describe( 'A rebuilt stylesheet purges its post only when it changed', () => {
	let postId;

	const probe = ( data ) => requestUtils.rest( {
		method: 'POST',
		path: '/sowb-e2e/v1/purge-probe',
		data,
	} );

	// Shows the post's Button, as the post's first uncached view does.
	const renderButton = async ( data = {} ) => {
		const result = await requestUtils.rest( {
			method: 'POST',
			path: '/sowb-e2e/v1/post-stylesheet',
			data: { post_id: postId, ...data },
		} );
		postId = result.post_id;
	};

	const postStylesheets = async () => ( await folder() ).names.filter( ( name ) => name.endsWith( `-${ postId }.css` ) );

	// Age the post's stylesheets and let the weekly cleanup run.
	const runCleanup = async () => {
		await requestUtils.rest( {
			method: 'POST',
			path: '/sowb-e2e/v1/age-stylesheets',
			data: { post_id: postId },
		} );
		await loadAdminPage();
	};

	const purges = ( events ) => eventsNamed( events, 'purge_post' ).map( ( entry ) => entry.name );

	// Hello Dolly's status before this group, restored after it.
	let helloStatus;

	const setHello = ( status ) => requestUtils.rest( {
		method: 'POST',
		path: '/wp/v2/plugins/hello',
		data: { status },
	} );

	test.beforeAll( async () => {
		helloStatus = ( await requestUtils.rest( { path: '/wp/v2/plugins/hello' } ) ).status;
		if ( helloStatus !== 'inactive' ) {
			await setHello( 'inactive' );
		}
		await probe( { wp_rocket: true, fail_writes: false } );
	} );

	test.afterAll( async () => {
		const failures = [];
		const attempt = async ( label, step ) => {
			try {
				await step();
			} catch ( error ) {
				failures.push( `${ label }: ${ error.message }` );
			}
		};

		await attempt( 'turn the probe off', () => probe( { wp_rocket: false, fail_writes: false } ) );

		if ( postId ) {
			await attempt( 'forget the hash', () => renderButton( { hash: '' } ) );
			await attempt( 'remove the stylesheets', async () => requestUtils.rest( {
				method: 'DELETE',
				path: ROUTE,
				data: { names: await postStylesheets() },
			} ) );
			await attempt( 'delete the page', () => requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/pages/${ postId }`,
				params: { force: true },
			} ) );
		}

		if ( helloStatus ) {
			await attempt( 'restore Hello Dolly', () => setHello( helloStatus ) );
		}

		expect( failures ).toEqual( [] );
	} );

	test( 'after the weekly cleanup, the same stylesheet rebuilt purges nothing, and a renamed one purges', async () => {
		await renderButton( { hash: 'e2eaaaaaaaaa' } );
		const [ original ] = await postStylesheets();
		expect( original ).toMatch( /^sow-button-.+-e2eaaaaaaaaa-\d+\.css$/ );

		await runCleanup();
		let { events, recorded } = await folder();
		expect( await postStylesheets() ).toEqual( [] );
		expect( eventsNamed( events, 'cleared' ) ).toHaveLength( 1 );
		expect( eventsNamed( events, 'cleared' )[ 0 ].name.split( ',' ) ).toContain( original );
		expect( eventsNamed( events, 'purge_all' ) ).toHaveLength( 1 );
		expect( recorded ).toContain( original );
		const cleanupPurges = purges( events ).length;

		// The first view rebuilds it under the same name: no purge.
		await renderButton();
		( { events } = await folder() );
		expect( eventsNamed( events, 'added' ).map( ( entry ) => entry.name ) ).toEqual( [ original ] );
		expect( purges( events ) ).toHaveLength( cleanupPurges );

		// A setting change renames it: the post is purged, once.
		await renderButton( { hash: 'e2ebbbbbbbbb' } );
		( { events } = await folder() );
		expect( eventsNamed( events, 'added' ) ).toHaveLength( 2 );
		expect( purges( events ).slice( cleanupPurges ) ).toEqual( [ String( postId ) ] );
	} );

	test( 'after a plugin is activated, the same stylesheet rebuilt purges nothing', async () => {
		await renderButton( { hash: 'e2ecccccccccc' } );
		const [ original ] = ( await postStylesheets() ).filter( ( name ) => name.includes( 'e2ecccccccccc' ) );
		expect( original ).toBeTruthy();

		await probe( { reset: true } );
		expect( ( await requestUtils.rest( { path: '/wp/v2/plugins/hello' } ) ).status ).toBe( 'inactive' );
		await setHello( 'active' );
		let { events, recorded } = await folder();
		expect( await postStylesheets() ).toEqual( [] );
		expect( eventsNamed( events, 'cleared' ) ).toHaveLength( 1 );
		expect( eventsNamed( events, 'purge_all' ) ).toHaveLength( 1 );
		expect( recorded ).toContain( original );

		await probe( { reset: true } );
		await renderButton();
		( { events } = await folder() );
		expect( eventsNamed( events, 'added' ).map( ( entry ) => entry.name ) ).toEqual( [ original ] );
		expect( purges( events ) ).toEqual( [] );
	} );

	test( 'a cleared stylesheet that fails to write purges its post', async () => {
		await renderButton( { hash: 'e2edddddddddd' } );
		const [ original ] = ( await postStylesheets() ).filter( ( name ) => name.includes( 'e2edddddddddd' ) );
		expect( original ).toBeTruthy();

		const fullSize = ( await folder() ).sizes[ original ];
		expect( fullSize ).toBeGreaterThan( 0 );

		await runCleanup();
		expect( ( await folder() ).recorded ).toContain( original );

		await probe( { fail_writes: true, reset: true } );
		try {
			await renderButton();
		} finally {
			await probe( { fail_writes: false } ).catch( () => {} );
		}

		// Half the file was written and the write reported failure.
		const { events, sizes } = await folder();
		expect( sizes[ original ] ).toBeGreaterThan( 0 );
		expect( sizes[ original ] ).toBeLessThan( fullSize );
		expect( eventsNamed( events, 'added_unwritten' ).map( ( entry ) => entry.name ) ).toEqual( [ original ] );
		expect( eventsNamed( events, 'added' ) ).toEqual( [] );
		expect( purges( events ) ).toEqual( [ String( postId ) ] );
	} );
} );
