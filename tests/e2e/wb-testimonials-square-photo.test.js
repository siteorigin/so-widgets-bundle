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
 * Measures square testimonial photos on a rendered page: a photo of any shape
 * or size is drawn as a square of the Image size setting, cropped rather than
 * stretched, and never covers the name. The photos are answered by the test,
 * so each has a known size.
 */

/**
 * The theme sets no maximum width on images.
 */
const THEME_CSS = '<!-- wp:html --><style>img { max-width: none; }</style><!-- /wp:html -->';

const IMAGE_SIZE = 60;

const PHOTOS = {
	wide: [ 600, 400 ],
	tall: [ 400, 600 ],
	small: [ 30, 24 ],
};

const LAYOUTS = [ 'side', 'text_above', 'text_below' ];

const testimonial = ( photo, url = '' ) => ( {
	name: 'Sarah Mitchell',
	location: 'Northfield Studio',
	image: 0,
	image_fallback: `https://photos.test/${ photo }.svg`,
	text: 'They answered every question before the work began.',
	url,
	new_window: false,
} );

const testimonialsBlock = ( layout ) => widgetBlock( 'sowb/siteorigin-widgets-testimonials-widget', {
	widgetClass: 'SiteOrigin_Widgets_Testimonials_Widget',
	widgetData: {
		testimonials: Object.keys( PHOTOS ).flatMap( ( photo ) => [
			testimonial( photo ),
			testimonial( photo, '#client' ),
		] ),
		settings: {
			per_line: 3,
			responsive: {
				tablet: { per_line: 2, image_size: IMAGE_SIZE, width: 800 },
				mobile: { per_line: 1, image_size: IMAGE_SIZE, width: 480 },
			},
		},
		design: {
			image: { image_shape: 'square', image_size: IMAGE_SIZE },
			layout,
		},
	},
} );

const answerPhotos = ( page ) => page.route( 'https://photos.test/**', ( route ) => {
	const [ width, height ] = PHOTOS[ route.request().url().match( /(\w+)\.svg/ )[ 1 ] ];

	return route.fulfill( {
		contentType: 'image/svg+xml',
		body: `<svg xmlns="http://www.w3.org/2000/svg" width="${ width }" height="${ height }"><rect width="100%" height="100%" fill="#456"/></svg>`,
	} );
} );

/**
 * Runs in the page: each photo's drawn size, how it fills it, and whether it covers the name.
 */
const measure = async () => {
	const photos = Array.from( document.querySelectorAll( '.sow-testimonial .sow-image-wrapper img' ) );

	await Promise.all( photos.map( ( photo ) => photo.decode() ) );

	return photos.map( ( photo ) => {
		const box = photo.getBoundingClientRect();
		const name = photo.closest( '.sow-testimonial' ).querySelector( '.sow-testimonial-name' ).getBoundingClientRect();

		return {
			photo: photo.src.match( /(\w+)\.svg/ )[ 1 ],
			linked: !! photo.closest( 'a' ),
			width: Math.round( box.width ),
			height: Math.round( box.height ),
			fit: getComputedStyle( photo ).objectFit,
			coversName: box.left < name.right && box.right > name.left && box.top < name.bottom - 1 && box.bottom - 1 > name.top,
		};
	} );
};

test.describe( 'Testimonials square photos', () => {
	const photoPage = useFeaturesPage(
		test,
		'Testimonials square photos (e2e)',
		() => [ THEME_CSS, ...LAYOUTS.map( testimonialsBlock ) ].join( '\n\n' )
	);

	for ( const theme of THEMES ) {
		for ( const width of [ 1280, 700, 390 ] ) {
			test( `a photo is a square of its size and off the name in the ${ theme.name } at ${ width }px`, async ( { browser } ) => {
				const page = await openFeaturesPage( browser, photoPage, { width, theme, beforeLoad: answerPhotos } );
				const measured = await page.evaluate( measure );

				await page.context().close();

				const perLayout = Object.keys( PHOTOS ).length * 2;
				expect( measured ).toHaveLength( LAYOUTS.length * perLayout );

				measured.forEach( ( photo, i ) => {
					const message = `${ photo.photo }${ photo.linked ? ' linked' : '' } photo, ${ LAYOUTS[ Math.floor( i / perLayout ) ] }`;

					expect.soft( photo.coversName, `${ message }: covers the name` ).toBe( false );
					expect.soft( { width: photo.width, height: photo.height }, `${ message }: size` ).toEqual( { width: IMAGE_SIZE, height: IMAGE_SIZE } );
					expect.soft( photo.fit, `${ message }: cropped` ).toBe( 'cover' );
				} );
			} );
		}
	}
} );
