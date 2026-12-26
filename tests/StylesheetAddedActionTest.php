<?php

use Brain\Monkey\Functions;
use SiteOrigin\Tests\SiteOriginTests;

// The fake of wp-admin/includes/file.php, which declares the test filesystem.
require_once ABSPATH . 'wp-admin/includes/file.php';

if ( ! class_exists( 'SiteOrigin_Stylesheet_Added_Test_Widget' ) ) {
	/**
	 * A widget with fixed CSS, so save_css() runs without the LESS compiler.
	 */
	class SiteOrigin_Stylesheet_Added_Test_Widget extends SiteOrigin_Widget {
		public function __construct() {
			parent::__construct( 'so-stylesheet-added-test', 'Stylesheet Added Test', array( 'has_preview' => false ), array(), false, __DIR__ );
		}

		public function get_widget_form() {
			return array();
		}

		public function get_style_name( $instance ) {
			return 'default';
		}

		public function get_style_hash( $instance ) {
			return 'abc123';
		}

		public function get_instance_css( $instance ) {
			return '.so-test{color:red}';
		}
	}
}

if ( ! class_exists( 'SiteOrigin_Failing_Write_Filesystem' ) ) {
	/**
	 * A filesystem whose writes fail, like an uploads folder PHP can't write to.
	 */
	class SiteOrigin_Failing_Write_Filesystem extends SiteOrigin_Test_Filesystem {
		public function put_contents( $file, $contents ) {
			return false;
		}
	}
}

/**
 * siteorigin_widgets_stylesheet_added tells listeners whether the stylesheet
 * was written.
 */
class StylesheetAddedActionTest extends SiteOriginTests {
	private $actions = array();
	private $previous_filesystem;

	protected function setUp(): void {
		parent::setUp();

		WP_Filesystem();
		$this->previous_filesystem = $GLOBALS['wp_filesystem'];
		$this->actions = array();

		Functions\when( 'wp_upload_dir' )->justReturn( array( 'basedir' => '/uploads', 'baseurl' => 'https://example.test/uploads' ) );
		Functions\when( 'wp_cache_add' )->justReturn( true );
		Functions\when( 'do_action' )->alias(
			function () {
				$args = func_get_args();
				$this->actions[] = array(
					'tag' => array_shift( $args ),
					'args' => $args,
				);
			}
		);
	}

	protected function tearDown(): void {
		$GLOBALS['wp_filesystem'] = $this->previous_filesystem;
		parent::tearDown();
	}

	private function save_css() {
		$widget = new SiteOrigin_Stylesheet_Added_Test_Widget();
		$method = new ReflectionMethod( $widget, 'save_css' );
		$method->setAccessible( true );
		$method->invoke( $widget, array() );

		foreach ( $this->actions as $action ) {
			if ( $action['tag'] === 'siteorigin_widgets_stylesheet_added' ) {
				return $action['args'];
			}
		}

		$this->fail( 'save_css() fired no siteorigin_widgets_stylesheet_added.' );
	}

	public function test_a_written_stylesheet_is_announced_as_written() {
		$GLOBALS['wp_filesystem'] = new SiteOrigin_Test_Filesystem();

		$args = $this->save_css();

		$this->assertSame( 'so-stylesheet-added-test-default-abc123.css', $args[0] );
		$this->assertTrue( $args[2] );
	}

	public function test_a_failed_write_is_still_announced_but_as_not_written() {
		$GLOBALS['wp_filesystem'] = new SiteOrigin_Failing_Write_Filesystem();

		$args = $this->save_css();

		$this->assertSame( 'so-stylesheet-added-test-default-abc123.css', $args[0] );
		$this->assertFalse( $args[2] );
	}
}
