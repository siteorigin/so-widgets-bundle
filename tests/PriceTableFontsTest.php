<?php

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use SiteOrigin\Tests\SiteOriginTests;

if ( ! function_exists( 'siteorigin_widget_register' ) ) {
	function siteorigin_widget_register() {
		return true;
	}
}

if ( ! function_exists( 'plugin_dir_path' ) ) {
	function plugin_dir_path( $file ) {
		return rtrim( dirname( $file ), '/\\' ) . '/';
	}
}

if ( ! defined( 'SOW_BUNDLE_BASE_FILE' ) ) {
	define( 'SOW_BUNDLE_BASE_FILE', __DIR__ . '/../so-widgets-bundle.php' );
}

if ( ! class_exists( 'SiteOrigin_Widget_PriceTable_Widget' ) ) {
	require __DIR__ . '/../widgets/price-table/price-table.php';
}

require_once __DIR__ . '/../base/inc/widget-describer.php';

/**
 * Pins the CSS and LESS variables of the Price Table widget.
 *
 * tests/fixtures/price-table-css.json holds the output of widgets that use no
 * font setting. Those widgets keep these variables, and so their style hash
 * and CSS.
 *
 * Re-capture (only when the output is meant to change):
 *   SOW_CAPTURE_FIXTURES=1 vendor/bin/phpunit --filter PriceTableFontsTest
 */
class PriceTableFontsTest extends SiteOriginTests {
	private const FIXTURE_FILE = __DIR__ . '/fixtures/price-table-css.json';

	private const PARTS = array( 'title', 'subtitle', 'price', 'sale_price', 'original_price', 'period', 'features', 'button' );

	private static $captured = array();

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'siteorigin_widget_get_plugin_dir_path' )->justReturn( __DIR__ . '/../widgets/price-table/' );
		Functions\when( 'apply_filters' )->returnArg( 2 );
		Functions\when( 'get_option' )->alias(
			function ( $option, $default = false ) {
				return $default;
			}
		);
		Functions\when( 'wp_parse_args' )->alias(
			function ( $args, $defaults ) {
				return array_merge( $defaults, (array) $args );
			}
		);
	}

	public static function tearDownAfterClass(): void {
		if ( getenv( 'SOW_CAPTURE_FIXTURES' ) && ! empty( self::$captured ) ) {
			ksort( self::$captured );
			file_put_contents(
				self::FIXTURE_FILE,
				json_encode( array( 'instances' => self::$captured ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n"
			);
		}

		parent::tearDownAfterClass();
	}

	private function widget() {
		return new SiteOrigin_Widget_PriceTable_Widget();
	}

	private static function default_design() {
		return array(
			'theme' => 'atom',
			'header' => array(
				'background_color' => '#65707f',
				'featured_background_color' => '#707d8d',
				'color' => '#fff',
				'featured_color' => '#fff',
			),
			'feature' => array(
				'color' => '#5f6062',
			),
			'button' => array(
				'container_color' => '#e8e8e8',
				'background_color' => '#41a9d5',
				'featured_background_color' => '#2e9fcf',
			),
		);
	}

	private static function default_fonts() {
		return array_fill_keys(
			self::PARTS,
			array(
				'font' => 'default',
				'size' => '',
			)
		);
	}

	private function css( $instance ) {
		$css = $this->widget()->get_instance_css( $instance );
		$css = preg_replace( '/\.so-widget-sow-price-table-atom-[0-9a-f]{12} /', '', $css );

		return trim( preg_replace( '/\s+/', ' ', $css ) );
	}

	public static function saved_instances() {
		$custom = self::default_design();
		$custom['header']['background_color'] = '#203040';
		$custom['feature']['color'] = '#101010';
		$custom['button']['background_color'] = '#aa3300';

		return array(
			'legacy' => array( 'legacy', array( 'title' => 'Pricing' ) ),
			'default colours' => array( 'default colours', array( 'design' => self::default_design() ) ),
			'default colours and fonts' => array(
				'default colours and fonts',
				array( 'design' => self::default_design() + array( 'fonts' => self::default_fonts() ) ),
			),
			'custom colours' => array( 'custom colours', array( 'design' => $custom ) ),
		);
	}

	#[DataProvider( 'saved_instances' )]
	public function test_saved_widget_keeps_its_variables_and_css( $key, $instance ) {
		$actual = array(
			'less_variables' => $this->widget()->get_less_variables( $instance ),
			'css' => $this->css( $instance ),
		);

		if ( getenv( 'SOW_CAPTURE_FIXTURES' ) ) {
			self::$captured[ $key ] = $actual;
			$this->assertNotEmpty( $actual['css'] );

			return;
		}

		$fixture = json_decode( file_get_contents( self::FIXTURE_FILE ), true );

		$this->assertArrayHasKey( $key, $fixture['instances'] );
		$this->assertSame( $fixture['instances'][ $key ]['less_variables'], $actual['less_variables'] );
		$this->assertSame( $fixture['instances'][ $key ]['css'], $actual['css'] );
	}

	public function test_form_has_a_closed_fonts_section_after_button() {
		$design = $this->widget()->form_options()['design']['fields'];

		$this->assertSame( 'button', array_slice( array_keys( $design ), -2, 1 )[0] );
		$this->assertSame( 'fonts', array_slice( array_keys( $design ), -1 )[0] );
		$this->assertSame( 'section', $design['fonts']['type'] );
		$this->assertTrue( $design['fonts']['hide'] );
		$this->assertSame( self::PARTS, array_keys( $design['fonts']['fields'] ) );

		foreach ( $design['fonts']['fields'] as $part => $section ) {
			$this->assertTrue( $section['hide'], "{$part} is closed" );
			$this->assertSame( array( 'font', 'size' ), array_keys( $section['fields'] ), $part );
			$this->assertSame( 'font', $section['fields']['font']['type'], $part );
			$this->assertSame( 'default', $section['fields']['font']['default'], $part );
			$this->assertSame( 'measurement', $section['fields']['size']['type'], $part );
			$this->assertArrayNotHasKey( 'default', $section['fields']['size'], $part );
		}
	}

	public function test_schema_offers_font_and_size_for_each_part() {
		$schema = SiteOrigin_Widgets_Widget_Describer::single()->get_schema( $this->widget() );
		$fonts = $schema['properties']['design']['properties']['fonts']['properties'];

		$this->assertSame( self::PARTS, array_keys( $fonts ) );

		foreach ( $fonts as $part => $section ) {
			$this->assertSame( 'string', $section['properties']['font']['type'], $part );
			$this->assertSame( 1, preg_match( '/' . $section['properties']['size']['pattern'] . '/', '24px' ), $part );
		}
	}

	/**
	 * Selector => declarations of a widget's compiled CSS.
	 */
	private function rules( $instance ) {
		preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $this->css( $instance ), $matches, PREG_SET_ORDER );

		$rules = array();

		foreach ( $matches as $match ) {
			$rules[ trim( $match[1] ) ] = trim( $match[2] );
		}

		return $rules;
	}

	/**
	 * The text shadow each part of a column ends up with.
	 */
	private function shadows( $instance, $featured ) {
		$column = '.ow-pt-columns-atom .ow-pt-column';
		$bases = $featured ? array( $column, "$column.ow-pt-featured" ) : array( $column );
		$parts = array(
			'title' => array( ' .ow-pt-title' ),
			'price' => array( ' .ow-pt-details .ow-pt-price' ),
			'sale price' => array( '.ow-pt-on-sale .ow-pt-sale-price', ' .ow-pt-details .ow-pt-sale-price' ),
			'button' => array( ' .ow-pt-button a.ow-pt-link' ),
		);
		$shadows = array();

		preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $this->css( $instance ), $matches, PREG_SET_ORDER );

		foreach ( $parts as $part => $suffixes ) {
			foreach ( $bases as $base ) {
				foreach ( $matches as $match ) {
					$selectors = array_map( 'trim', explode( ',', $match[1] ) );
					$wanted = array_map( fn( $suffix ) => $base . $suffix, $suffixes );

					if ( array_intersect( $wanted, $selectors ) && preg_match( '/text-shadow: ([^;]+)/', $match[2], $shadow ) ) {
						$shadows[ $part ] = $shadow[1] === 'none' ? 'none' : 'dark';
					}
				}
			}
		}

		return $shadows;
	}

	private static function colors( $header, $button ) {
		return array( 'design' => array( 'header' => $header, 'button' => $button ) );
	}

	/**
	 * Settings, and whether the header text and button of a normal and a
	 * featured column keep their dark shadow.
	 */
	public static function shadow_colors() {
		$light = array( 'background_color' => '#eaf6f5', 'color' => '#12395b' );
		$dark = array( 'background_color' => '#12395b', 'color' => '#ffffff' );
		$light_featured = array( 'featured_background_color' => '#f4a261', 'featured_color' => '#1d3557' );
		$dark_featured = array( 'featured_background_color' => '#2a9d8f', 'featured_color' => '#ffffff' );

		return array(
			'nothing set' => array( self::colors( array(), array() ), 'dark', 'dark', 'dark', 'dark' ),
			'all light backgrounds' => array(
				self::colors( $light + $light_featured, array( 'background_color' => '#e8f4f3', 'featured_background_color' => '#e8f4f3' ) ),
				'none', 'none', 'none', 'none',
			),
			'light, featured dark' => array(
				self::colors( $light + $dark_featured, array( 'background_color' => '#e8f4f3', 'featured_background_color' => '#0f4c5c' ) ),
				'none', 'none', 'dark', 'dark',
			),
			'dark, featured light' => array(
				self::colors( $dark + $light_featured, array( 'background_color' => '#0f4c5c', 'featured_background_color' => '#e8f4f3' ) ),
				'dark', 'dark', 'none', 'none',
			),
			'white button' => array(
				self::colors( array(), array( 'background_color' => '#ffffff' ) ),
				'dark', 'none', 'dark', 'dark',
			),
			'dark text on the default header' => array( self::colors( array( 'color' => '#111111' ), array() ), 'none', 'dark', 'dark', 'dark' ),
			'text color that is no color' => array( self::colors( array( 'color' => 'inherit', 'featured_color' => 'inherit' ), array() ), 'dark', 'dark', 'dark', 'dark' ),
		);
	}

	#[DataProvider( 'shadow_colors' )]
	public function test_text_darker_than_its_background_has_no_dark_shadow( $instance, $header, $button, $featured_header, $featured_button ) {
		$this->assertSame(
			array( 'title' => $header, 'price' => $header, 'sale price' => $header, 'button' => $button ),
			$this->shadows( $instance, false )
		);
		$this->assertSame(
			array( 'title' => $featured_header, 'price' => $featured_header, 'sale price' => $featured_header, 'button' => $featured_button ),
			$this->shadows( $instance, true )
		);
	}

	private static function with_fonts( $fonts ) {
		return array( 'design' => array( 'fonts' => $fonts ) );
	}

	/**
	 * The rule each part's settings may change, and no other.
	 */
	public static function part_rules() {
		$column = '.ow-pt-columns-atom .ow-pt-column';

		return array(
			'title' => array( 'title', array( "$column .ow-pt-title .ow-pt-title-text" ) ),
			'subtitle' => array( 'subtitle', array( "$column .ow-pt-title .ow-pt-subtitle" ) ),
			'price' => array(
				'price',
				array(
					"$column .ow-pt-details .ow-pt-price",
					"$column:not(.ow-pt-on-sale) .ow-pt-details .ow-pt-price",
				),
			),
			'sale_price' => array( 'sale_price', array( "$column.ow-pt-on-sale .ow-pt-sale-price" ) ),
			'original_price' => array( 'original_price', array( "$column.ow-pt-on-sale .ow-pt-price" ) ),
			'period' => array( 'period', array( "$column .ow-pt-details .ow-pt-per" ) ),
			'features' => array( 'features', array( "$column .ow-pt-features .ow-pt-feature p" ) ),
			'button' => array( 'button', array( "$column .ow-pt-button a.ow-pt-link" ) ),
		);
	}

	#[DataProvider( 'part_rules' )]
	public function test_a_part_changes_only_its_own_rule( $part, $expected ) {
		$before = $this->rules( array() );
		$after = $this->rules(
			self::with_fonts(
				array(
					$part => array(
						'font' => 'Open Sans:700',
						'size' => '31px',
					),
				)
			)
		);

		$changed = array_keys(
			array_filter(
				$after,
				fn( $declarations, $selector ) => ( $before[ $selector ] ?? null ) !== $declarations,
				ARRAY_FILTER_USE_BOTH
			)
		);

		sort( $changed );
		sort( $expected );

		$this->assertSame( $expected, $changed );
		$this->assertSame( array(), array_diff_key( $before, $after ), 'No rule is removed' );
	}

	public function test_each_part_sets_its_own_font_and_size() {
		$column = '.ow-pt-columns-atom .ow-pt-column';
		$rules = $this->rules(
			self::with_fonts(
				array(
					'title' => array( 'font' => 'Georgia', 'size' => '32px' ),
					'subtitle' => array( 'font' => 'Arial', 'size' => '14px' ),
					'price' => array( 'font' => 'Open Sans:700', 'size' => '40px' ),
					'sale_price' => array( 'font' => 'Lato:300italic', 'size' => '50px' ),
					'original_price' => array( 'font' => 'Roboto:500', 'size' => '20px' ),
					'period' => array( 'font' => 'Courier New', 'size' => '13px' ),
					'features' => array( 'font' => 'Helvetica Neue', 'size' => '18px' ),
					'button' => array( 'font' => 'Times New Roman', 'size' => '16px' ),
				)
			)
		);

		$expected = array(
			"$column .ow-pt-title .ow-pt-title-text" => array( 'font-family: Georgia', 'font-weight: 400', 'font-size: 32px', 'font-style: normal' ),
			"$column .ow-pt-title .ow-pt-subtitle" => array( 'font-family: Arial', 'font-weight: 400', 'font-size: 14px', 'font-style: normal' ),
			"$column .ow-pt-details .ow-pt-price" => array( 'font-size: 40px', 'font-weight: 300' ),
			"$column:not(.ow-pt-on-sale) .ow-pt-details .ow-pt-price" => array( 'font-family: Open Sans', 'font-weight: 700', 'font-style: normal' ),
			"$column.ow-pt-on-sale .ow-pt-sale-price" => array( 'font-family: Lato', 'font-weight: 300', 'font-size: 50px', 'font-style: italic' ),
			"$column.ow-pt-on-sale .ow-pt-price" => array( 'font-family: Roboto', 'font-weight: 500', 'font-size: 20px', 'font-style: normal' ),
			"$column .ow-pt-details .ow-pt-per" => array( 'font-family: Courier New', 'font-weight: 400', 'font-size: 13px', 'font-style: normal' ),
			"$column .ow-pt-features .ow-pt-feature p" => array( 'font-family: Helvetica Neue', 'font-weight: 400', 'font-size: 18px', 'font-style: normal' ),
			"$column .ow-pt-button a.ow-pt-link" => array( 'font-family: Times New Roman', 'font-weight: 400', 'font-size: 16px', 'font-style: normal' ),
		);

		foreach ( $expected as $selector => $declarations ) {
			$this->assertArrayHasKey( $selector, $rules );

			foreach ( $declarations as $declaration ) {
				$this->assertStringContainsString( $declaration, $rules[ $selector ], $selector );
			}
		}

		// The containers keep their fixed sizes, so the Subtitle and icons don't follow.
		$this->assertStringContainsString( 'font-size: 1.1em', $rules[ "$column .ow-pt-title" ] );
		$this->assertStringNotContainsString( 'font-family', $rules[ "$column .ow-pt-title" ] );
		$this->assertStringContainsString( 'font-size: 0.925em', $rules[ "$column .ow-pt-features" ] );
		$this->assertStringNotContainsString( 'font-family', $rules[ "$column .ow-pt-features" ] );
	}

	/**
	 * Selector of the rule holding a part's size, and the size each entered
	 * value compiles to. Title and Features sit inside a container with a
	 * fixed size, so a relative size is divided by it.
	 */
	public static function entered_sizes() {
		$column = '.ow-pt-columns-atom .ow-pt-column';
		$title = "$column .ow-pt-title .ow-pt-title-text";
		$features = "$column .ow-pt-features .ow-pt-feature p";

		return array(
			'title, today\'s size' => array( 'title', $title, '1.1em', '1em' ),
			'title, em' => array( 'title', $title, '2.2em', '2em' ),
			'title, %' => array( 'title', $title, '220%', '200%' ),
			'title, px' => array( 'title', $title, '32px', '32px' ),
			'title, rem' => array( 'title', $title, '1.5rem', '1.5rem' ),
			'features, today\'s size' => array( 'features', $features, '0.925em', '1em' ),
			'features, em' => array( 'features', $features, '1.85em', '2em' ),
			'features, %' => array( 'features', $features, '185%', '200%' ),
			'features, px' => array( 'features', $features, '18px', '18px' ),
			'subtitle, today\'s size' => array( 'subtitle', "$column .ow-pt-title .ow-pt-subtitle", '0.9em', '0.9em' ),
			'price, today\'s size' => array( 'price', "$column .ow-pt-details .ow-pt-price", '2.5em', '2.5em' ),
			'sale price, today\'s size' => array( 'sale_price', "$column.ow-pt-on-sale .ow-pt-sale-price", '2.5em', '2.5em' ),
			'original price, today\'s size' => array( 'original_price', "$column.ow-pt-on-sale .ow-pt-price", '1.8em', '1.8em' ),
			'button, today\'s size' => array( 'button', "$column .ow-pt-button a.ow-pt-link", '0.9em', '0.9em' ),
		);
	}

	#[DataProvider( 'entered_sizes' )]
	public function test_an_entered_size_is_relative_to_the_column( $part, $selector, $entered, $compiled ) {
		$rules = $this->rules( self::with_fonts( array( $part => array( 'size' => $entered ) ) ) );

		$this->assertMatchesRegularExpression( '/font-size: ' . preg_quote( $compiled, '/' ) . '(;|$)/', $rules[ $selector ] );
	}

	private function title_has_font( $instance ) {
		$instance += array( 'title' => '' );
		$variables = $this->widget()->get_template_variables(
			$instance,
			array(
				'before_title' => '',
				'after_title' => '',
			)
		);

		return $variables['title_has_font'];
	}

	public function test_title_wrapper_prints_only_for_a_title_setting() {
		$this->assertFalse( $this->title_has_font( array() ) );
		$this->assertFalse( $this->title_has_font( self::with_fonts( self::default_fonts() ) ) );
		$this->assertFalse( $this->title_has_font( self::with_fonts( array( 'subtitle' => array( 'font' => 'Georgia', 'size' => '14px' ) ) ) ) );
		$this->assertTrue( $this->title_has_font( self::with_fonts( array( 'title' => array( 'font' => 'Georgia', 'size' => '' ) ) ) ) );
		$this->assertTrue( $this->title_has_font( self::with_fonts( array( 'title' => array( 'font' => 'default', 'size' => '32px' ) ) ) ) );
	}
}
