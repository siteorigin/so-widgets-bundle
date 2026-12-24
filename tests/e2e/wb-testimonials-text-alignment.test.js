const {
	expect,
	test
} = require( '@playwright/test' );

const {
	THEMES,
	openFeaturesPage,
	useFeaturesPage,
} = require( './helpers/features' );
const { widgetBlock } = require( './helpers/widget-block-abilities' );

/**
 * Measures the Testimonials Text alignment setting on a rendered page: where
 * the lines of text, the photo, the name and the location are drawn inside
 * their boxes. Above the Mobile Phone resolution User position moves the
 * user, and at or below it the user follows the text.
 */

const ALIGNMENTS = [ 'left', 'center', 'right' ];
const POSITIONS = { left: 'left', middle: 'center', right: 'right' };
const LAYOUTS = [ 'side', 'text_above', 'text_below' ];
const SHORT = '<p>Thank you.</p>';
const LONG = '<p>They were kind.</p><p>They answered every question before the work began, and they kept to the date and the price they gave us at the start.</p><ul><li>Fast</li><li>Tidy</li></ul>';

const testimonial = ( text, { photo = true, url = '#client' } = {} ) => ( {
	name: 'Al',
	location: 'Rye',
	image: 0,
	image_fallback: photo ? 'https://photos.test/photo.svg' : '',
	text,
	url,
	new_window: false,
} );

const testimonials = ( {
	alignment,
	position = 'left',
	layout = 'text_above',
	shape = 'square',
	equalize = false,
	perLine = 1,
	mobileWidth = 480,
	items = [ testimonial( SHORT ), testimonial( LONG ) ],
} ) => widgetBlock( 'sowb/siteorigin-widgets-testimonials-widget', {
	widgetClass: 'SiteOrigin_Widgets_Testimonials_Widget',
	widgetData: {
		testimonials: items,
		settings: {
			per_line: perLine,
			responsive: {
				tablet: { per_line: 1, image_size: 40, width: 800 },
				mobile: { per_line: 1, image_size: 40, width: mobileWidth },
			},
		},
		design: {
			image: { image_shape: shape, image_size: 40 },
			colors: { text_background: '#f0f0f0', text_color: '#444444' },
			padding: 20,
			border_radius: 4,
			text_alignment: alignment,
			user_position: position,
			layout,
			equalize_testimonial_height: equalize,
		},
	},
} );

const answerPhotos = ( page ) => page.route( 'https://photos.test/**', ( route ) => route.fulfill( {
	contentType: 'image/svg+xml',
	body: '<svg xmlns="http://www.w3.org/2000/svg" width="300" height="200"><rect width="100%" height="100%" fill="#456"/></svg>',
} ) );

/**
 * Runs in the page: for each testimonial, the sides each part touches or is
 * centered between, inside its own box, and the side edges of the text and
 * the user.
 */
const measure = async () => {
	await Promise.all( Array.from( document.querySelectorAll( '.sow-testimonials img' ) ).map( ( photo ) => photo.decode() ) );

	const near = ( a, b ) => Math.abs( a - b ) <= 1.5;
	const inner = ( element ) => {
		const box = element.getBoundingClientRect();
		const style = getComputedStyle( element );

		return {
			left: box.left + parseFloat( style.paddingLeft ),
			right: box.right - parseFloat( style.paddingRight ),
		};
	};
	const sideOf = ( rect, box ) => {
		// A part as wide as its box has no side.
		if ( box.right - box.left - ( rect.right - rect.left ) < 6 ) {
			return 'full';
		}

		if ( near( rect.left, box.left ) ) {
			return 'left';
		}

		if ( near( rect.right, box.right ) ) {
			return 'right';
		}

		return near( rect.left + rect.right, box.left + box.right ) ? 'center' : 'none';
	};
	const linesOf = ( element ) => {
		const range = document.createRange();
		range.selectNodeContents( element );
		const lines = [];

		for ( const rect of range.getClientRects() ) {
			const line = lines.find( ( { top } ) => Math.abs( top - rect.top ) < 4 );

			if ( line ) {
				line.left = Math.min( line.left, rect.left );
				line.right = Math.max( line.right, rect.right );
			} else if ( rect.width ) {
				lines.push( { top: rect.top, left: rect.left, right: rect.right } );
			}
		}

		return lines;
	};
	const sidesOf = ( element, box ) => [ ...new Set( linesOf( element ).map( ( line ) => sideOf( line, box ) ) ) ].filter( ( side ) => side !== 'full' ).join();

	return Array.from( document.querySelectorAll( '.sow-testimonial' ) ).map( ( item ) => {
		const user = item.querySelector( '.sow-testimonial-user' );
		const text = item.querySelector( '.sow-testimonial-text' );
		const photo = user.querySelector( 'img, .sow-round-image-frame' );
		const userBox = inner( user );
		const textBox = inner( text );
		const blocks = Array.from( text.querySelectorAll( 'p, li' ) );

		return {
			text: blocks.map( ( block ) => sidesOf( block, inner( block ) ) ),
			// Paragraphs and lists are one under the other, and each reaches the end of the text's box.
			stacked: Array.from( text.children ).every( ( child ) => {
				const box = child.getBoundingClientRect();
				const above = child.previousElementSibling;

				return near( box.right, textBox.right ) && ( ! above || box.top >= above.getBoundingClientRect().bottom - 1 );
			} ),
			fillsColumn: near( item.getBoundingClientRect().width, inner( item.parentElement ).right - inner( item.parentElement ).left ),
			photo: photo ? sideOf( photo.getBoundingClientRect(), userBox ) : null,
			name: sidesOf( user.querySelector( '.sow-testimonial-name strong' ), userBox ),
			location: sidesOf( user.querySelector( '.sow-testimonial-location' ), userBox ),
			edges: [ textBox.left - userBox.left, textBox.right - userBox.right ].map( ( gap ) => Math.round( gap ) || 0 ),
			besideText: user.getBoundingClientRect().right <= text.getBoundingClientRect().left + 1 || text.getBoundingClientRect().right <= user.getBoundingClientRect().left + 1,
		};
	} );
};

const measureAt = async ( browser, fixture, options, prepare ) => {
	const page = await openFeaturesPage( browser, fixture, { beforeLoad: answerPhotos, ...options } );

	if ( prepare ) {
		await page.evaluate( prepare );
	}

	const measured = await page.evaluate( measure );
	await page.context().close();

	return measured;
};

const expectUser = ( item, side, message ) => {
	expect.soft( [ item.photo ?? side, item.name, item.location ], `${ message }: photo, name and location` ).toEqual( [ side, side, side ] );
};

const expectText = ( item, side, message ) => {
	expect.soft( [ ...new Set( item.text ) ], `${ message }: text` ).toEqual( [ side ] );
};

test.describe( 'Testimonials text alignment, every combination', () => {
	const combinations = [
		...ALIGNMENTS.flatMap( ( alignment ) => Object.keys( POSITIONS ).flatMap( ( position ) => LAYOUTS.map( ( layout ) => ( { alignment, position, layout } ) ) ) ),
		...LAYOUTS.map( ( layout ) => ( { alignment: 'default', position: 'right', layout } ) ),
	];
	const fixture = useFeaturesPage(
		test,
		'Testimonials text alignment (e2e)',
		() => combinations.map( testimonials ).join( '\n\n' )
	);

	for ( const theme of THEMES ) {
		for ( const width of [ 1280, 801, 800, 481, 480, 390 ] ) {
			test( `the text has its alignment and the user its own in the ${ theme.name } at ${ width }px`, async ( { browser } ) => {
				const measured = await measureAt( browser, fixture, { width, theme } );
				const phone = width <= 480;

				expect( measured ).toHaveLength( combinations.length * 2 );

				measured.forEach( ( item, i ) => {
					const { alignment, position, layout } = combinations[ Math.floor( i / 2 ) ];
					const message = `${ alignment } text, ${ position } user, ${ layout }, ${ i % 2 ? 'long' : 'short' }`;
					const isSet = alignment !== 'default';

					expectText( item, isSet ? alignment : 'left', message );

					if ( phone ) {
						expectUser( item, isSet ? alignment : 'center', message );
					} else {
						expectUser( item, POSITIONS[ position ], message );
					}

					expect.soft( item.besideText, `${ message }: beside the text` ).toBe( layout === 'side' && ! phone );

					if ( isSet && ( phone || layout !== 'side' ) ) {
						expect.soft( item.edges, `${ message }: the edges line up` ).toEqual( [ 0, 0 ] );
					}
				} );
			} );
		}
	}
} );

test.describe( 'Testimonials text alignment with other settings', () => {
	const equal = ALIGNMENTS.flatMap( ( alignment ) => LAYOUTS.map( ( layout ) => ( { alignment, layout, equalize: true, perLine: 2 } ) ) );
	const photos = ALIGNMENTS.flatMap( ( alignment ) => [
		{ alignment, position: 'right', shape: 'round', items: [ testimonial( SHORT ), testimonial( SHORT, { url: '' } ) ] },
		{ alignment, position: 'right', items: [ testimonial( SHORT, { url: '' } ), testimonial( SHORT, { photo: false } ) ] },
	] );
	const equalPage = useFeaturesPage( test, 'Testimonials equal heights (e2e)', () => equal.map( testimonials ).join( '\n\n' ) );
	const photoPage = useFeaturesPage( test, 'Testimonials aligned photos (e2e)', () => photos.map( testimonials ).join( '\n\n' ) );
	const widthPage = useFeaturesPage( test, 'Testimonials phone width (e2e)', () => testimonials( { alignment: 'center', position: 'right', mobileWidth: 600 } ) );

	for ( const width of [ 1280, 390 ] ) {
		test( `paragraphs and lists stack and align with equal heights at ${ width }px`, async ( { browser } ) => {
			const measured = await measureAt( browser, equalPage, { width } );

			expect( measured ).toHaveLength( equal.length * 2 );

			measured.forEach( ( item, i ) => {
				const { alignment, layout } = equal[ Math.floor( i / 2 ) ];

				expectText( item, alignment, `${ alignment }, ${ layout }` );
				expect.soft( item.stacked, `${ alignment }, ${ layout }: stacked` ).toBe( true );
				expect.soft( item.fillsColumn, `${ alignment }, ${ layout }: fills its column` ).toBe( true );
			} );
		} );

		test( `round, square, linked and missing photos follow at ${ width }px`, async ( { browser } ) => {
			const measured = await measureAt( browser, photoPage, { width } );

			expect( measured ).toHaveLength( photos.length * 2 );
			expect( measured.filter( ( { photo } ) => photo === null ) ).toHaveLength( ALIGNMENTS.length );

			measured.forEach( ( item, i ) => {
				const { alignment, shape = 'square' } = photos[ Math.floor( i / 2 ) ];

				expectUser( item, width === 390 ? alignment : 'right', `${ alignment }, ${ shape }, ${ i % 2 }` );
			} );
		} );
	}

	test( 'the user follows the text from the Mobile Phone resolution down', async ( { browser } ) => {
		const above = await measureAt( browser, widthPage, { width: 601 } );
		const at = await measureAt( browser, widthPage, { width: 600 } );

		above.forEach( ( item ) => expectUser( item, 'right', '601px' ) );
		at.forEach( ( item ) => expectUser( item, 'center', '600px' ) );
	} );
} );

test.describe( 'Testimonials text alignment with the editor and the theme', () => {
	const THEME = '<!-- wp:html --><style>.theme-box, .theme-box div, .theme-box p, .theme-box li { text-align: right; }</style><!-- /wp:html -->';
	const HAND = '<p style="text-align: left;">Left by hand.</p><p>Not by hand.</p><div style="text-align: left;"><p>In a box.</p></div><p class="has-text-align-left">Pasted from a post.</p><div><p>In a plain box.</p></div>';
	const LIST = '<ul><li>Fast</li><li>Tidy work</li></ul>';
	const inTheme = ( blocks ) => `<!-- wp:group {"className":"theme-box"} --><div class="wp-block-group theme-box">${ blocks }</div><!-- /wp:group -->`;

	const themePage = useFeaturesPage( test, 'Testimonials theme alignment (e2e)', () => THEME + inTheme( [
		testimonials( { alignment: 'center', items: [ testimonial( LONG ), testimonial( HAND ) ] } ),
		testimonials( { alignment: 'default', items: [ testimonial( LONG ) ] } ),
	].join( '\n\n' ) ) );
	const listPage = useFeaturesPage( test, 'Testimonials aligned list (e2e)', () => [
		testimonials( { alignment: 'center', items: [ testimonial( LIST ) ] } ),
		testimonials( { alignment: 'default', items: [ testimonial( LIST.replaceAll( '<li>', '<li style="text-align: center;">' ) ) ] } ),
	].join( '\n\n' ) );
	const directionPage = useFeaturesPage( test, 'Testimonials right to left (e2e)', () => [ ...ALIGNMENTS, 'default' ].map( ( alignment ) => testimonials( { alignment } ) ).join( '\n\n' ) );

	test( 'alignment by hand comes first, then the setting, then the theme', async ( { browser } ) => {
		const [ set, byHand, unset ] = await measureAt( browser, themePage, { width: 1280 } );

		expectText( set, 'center', 'setting' );
		expect( byHand.text ).toEqual( [ 'left', 'center', 'left', 'left', 'center' ] );
		expectText( unset, 'right', 'Default' );
	} );

	test( 'a list is drawn as one aligned by hand', async ( { browser } ) => {
		const page = await openFeaturesPage( browser, listPage, { width: 1280, beforeLoad: answerPhotos } );
		const lists = page.locator( '.sow-testimonial-text ul' );

		await expect( lists ).toHaveCount( 2 );

		const [ set, byHand ] = [ await lists.nth( 0 ).screenshot(), await lists.nth( 1 ).screenshot() ];
		const [ measured ] = await page.evaluate( measure );
		await page.context().close();

		expectText( measured, 'center', 'list' );
		expect( set.equals( byHand ) ).toBe( true );
	} );

	test( 'left and right are the same sides on a right-to-left page', async ( { browser } ) => {
		const measured = await measureAt( browser, directionPage, { width: 390 }, () => {
			document.documentElement.dir = 'rtl';
			document.body.style.direction = 'rtl';
		} );

		[ ...ALIGNMENTS, 'default' ].forEach( ( alignment, i ) => {
			const isSet = alignment !== 'default';

			[ measured[ i * 2 ], measured[ i * 2 + 1 ] ].forEach( ( item ) => {
				expectText( item, isSet ? alignment : 'right', alignment );
				expectUser( item, isSet ? alignment : 'center', alignment );
			} );
		} );
	} );
} );
