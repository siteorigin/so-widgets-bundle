<?php

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use SiteOrigin\Tests\SiteOriginTests;

/**
 * Unit tests for the cache plugin compatibility layer.
 *
 * compat.php ends with a call to SiteOrigin_Widgets_Bundle_Compatibility::single(),
 * whose constructor calls add_action() to hook init. tests/bootstrap.php declares
 * add_action so that call has something to run against.
 */
if ( ! class_exists( 'SiteOrigin_Widgets_Bundle_Compatibility' ) ) {
	require __DIR__ . '/../compat/compat.php';
}

class CacheCompatTest extends SiteOriginTests {
	/**
	 * Actions captured from the code under test.
	 */
	private $actions = array();

	/**
	 * An in-memory options table, and the autoload flag of each write.
	 */
	private $options = array();

	private $autoload = array();

	/**
	 * The number of option writes and deletes.
	 */
	private $writes = 0;

	/**
	 * A temporary uploads folder, so file_exists() checks a real folder.
	 */
	private $uploads;

	const RECORD = 'siteorigin_widgets_cleared_stylesheets';

	protected function setUp(): void {
		parent::setUp();
		$this->actions = array();
		$this->options = array();
		$this->autoload = array();
		$this->writes = 0;

		Functions\when( 'get_option' )->alias(
			function ( $name, $default = false ) {
				return array_key_exists( $name, $this->options ) ? $this->options[ $name ] : $default;
			}
		);
		Functions\when( 'update_option' )->alias(
			function ( $name, $value, $autoload = null ) {
				++$this->writes;
				$this->options[ $name ] = $value;
				$this->autoload[ $name ] = $autoload;

				return true;
			}
		);
		Functions\when( 'delete_option' )->alias(
			function ( $name ) {
				++$this->writes;
				unset( $this->options[ $name ] );

				return true;
			}
		);

		$this->uploads = sys_get_temp_dir() . '/sowb-compat-' . uniqid();
		mkdir( $this->uploads . '/siteorigin-widgets', 0777, true );
		Functions\when( 'wp_upload_dir' )->justReturn( array( 'basedir' => $this->uploads ) );
	}

	protected function tearDown(): void {
		foreach ( glob( $this->uploads . '/siteorigin-widgets/*' ) as $file ) {
			unlink( $file );
		}
		rmdir( $this->uploads . '/siteorigin-widgets' );
		rmdir( $this->uploads );

		parent::tearDown();
	}

	/**
	 * Declare WP Rocket's functions. rocket_clean_post() records the posts
	 * it's asked to purge in $GLOBALS['sowb_rocket_purged'], and
	 * rocket_clean_domain() returns $GLOBALS['sowb_rocket_domain'].
	 *
	 * Functions can't be removed once declared, so tests that call this run
	 * in their own process.
	 *
	 * @param array $functions The WP Rocket functions to declare.
	 */
	private function declare_wp_rocket( $functions = array( 'rocket_clean_post', 'rocket_clean_domain', 'rocket_clean_minify' ) ) {
		$GLOBALS['sowb_rocket_purged'] = array();
		$GLOBALS['sowb_rocket_domain'] = true;

		$bodies = array(
			'rocket_clean_post' => 'function rocket_clean_post( $id ) { $GLOBALS[\'sowb_rocket_purged\'][] = $id; }',
			'rocket_clean_domain' => 'function rocket_clean_domain() { return $GLOBALS[\'sowb_rocket_domain\']; }',
			'rocket_clean_minify' => 'function rocket_clean_minify() {}',
		);

		foreach ( $functions as $function ) {
			eval( $bodies[ $function ] );
		}
	}

	/**
	 * Run a cleanup that WP Rocket answers with $domain_result, deleting
	 * the given stylesheets.
	 */
	private function clear( $deleted, $domain_result = true ) {
		$GLOBALS['sowb_rocket_domain'] = $domain_result;
		$this->compat()->clear_all_cache();
		$this->compat()->record_cleared_stylesheets( $deleted );
	}

	/**
	 * Put a stylesheet in the uploads folder.
	 */
	private function put_stylesheet( $name ) {
		file_put_contents( $this->uploads . '/siteorigin-widgets/' . $name, '.a{}' );
	}

	private function only_wp_rocket() {
		$method = new ReflectionMethod( 'SiteOrigin_Widgets_Bundle_Compatibility', 'only_wp_rocket' );
		$method->setAccessible( true );

		return $method->invoke( $this->compat() );
	}

	/**
	 * Record every do_action() call so tests can assert on what was fired.
	 */
	private function capture_actions() {
		Functions\when( 'do_action' )->alias(
			function () {
				$args = func_get_args();
				$this->actions[] = array(
					'tag' => array_shift( $args ),
					'args' => $args,
				);

				return null;
			}
		);
	}

	/**
	 * Treat the given ids as real published posts, and everything else as
	 * missing.
	 *
	 * @param $existing Post ids that should be considered to exist.
	 */
	private function mock_posts( $existing = array() ) {
		Functions\when( 'get_post_status' )->alias(
			function ( $id ) use ( $existing ) {
				return in_array( (int) $id, $existing, true ) ? 'publish' : false;
			}
		);

		$this->mock_posts_table( $existing );
	}

	/**
	 * A $wpdb whose get_col() answers "SELECT ID FROM posts WHERE ID IN
	 * (...)" with the IDs in $existing, and logs each query's IDs in
	 * $GLOBALS['sowb_post_queries'].
	 *
	 * @param array|callable $existing Post ids that exist, or a callback
	 *                                 that says whether an id exists.
	 */
	private function mock_posts_table( $existing ) {
		$GLOBALS['sowb_post_queries'] = array();
		$GLOBALS['wpdb'] = new class( $existing ) {
			public $posts = 'wp_posts';

			private $existing;

			public function __construct( $existing ) {
				$this->existing = $existing;
			}

			public function get_col( $query ) {
				preg_match( '/^SELECT ID FROM wp_posts WHERE ID IN \(([\d,]+)\)$/', $query, $match );
				$ids = array_map( 'intval', explode( ',', $match[1] ) );
				$GLOBALS['sowb_post_queries'][] = $ids;

				return array_map(
					'strval',
					array_values(
						array_filter(
							$ids,
							is_callable( $this->existing ) ? $this->existing : function ( $id ) {
								return in_array( $id, $this->existing, true );
							}
						)
					)
				);
			}
		};
	}

	/**
	 * The tags of every action fired, in order.
	 */
	private function fired_tags() {
		return array_column( $this->actions, 'tag' );
	}

	/**
	 * The arguments of the first action fired with the given tag.
	 */
	private function args_for( $tag ) {
		foreach ( $this->actions as $action ) {
			if ( $action['tag'] === $tag ) {
				return $action['args'];
			}
		}

		return null;
	}

	private function compat() {
		return SiteOrigin_Widgets_Bundle_Compatibility::single();
	}

	/**
	 * Call the private id resolver directly. Isolating it from the cache
	 * plugin branches keeps the filename cases readable.
	 */
	private function resolve_id( $name ) {
		$method = new ReflectionMethod( 'SiteOrigin_Widgets_Bundle_Compatibility', 'get_cache_post_id' );
		$method->setAccessible( true );

		return $method->invoke( $this->compat(), $name );
	}

	/**
	 * LiteSpeed detection relies on a constant, which can't be undefined once
	 * set, so these two tests run in their own processes.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_purges_all_when_litespeed_constant_is_defined() {
		define( 'LSCWP_V', '7.8.1' );
		$this->capture_actions();

		$this->compat()->clear_all_cache();

		$this->assertContains( 'litespeed_purge_all', $this->fired_tags() );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_purges_all_when_only_the_legacy_function_exists() {
		if ( ! function_exists( 'run_litespeed_cache' ) ) {
			eval( 'function run_litespeed_cache() {}' );
		}

		$this->capture_actions();

		$this->compat()->clear_all_cache();

		$this->assertContains( 'litespeed_purge_all', $this->fired_tags() );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_does_not_purge_when_litespeed_is_absent() {
		// Guards against the constant leaking in from another test and making
		// this pass for the wrong reason.
		$this->assertFalse( defined( 'LSCWP_V' ) );
		$this->assertFalse( function_exists( 'run_litespeed_cache' ) );

		$this->capture_actions();

		$this->compat()->clear_all_cache();

		$this->assertNotContains( 'litespeed_purge_all', $this->fired_tags() );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_purges_the_post_named_in_the_filename() {
		define( 'LSCWP_V', '7.8.1' );
		$this->mock_posts( array( 4821 ) );
		$this->capture_actions();

		$this->compat()->clear_page_cache( 'sow-image-default-1a2b3c4d5e6f-4821.css' );

		$this->assertSame( array( 4821 ), $this->args_for( 'litespeed_purge_post' ) );
	}

	/**
	 * Most stylesheets belong to a widget outside Page Builder, so their
	 * filename ends in a hash and there's no page to purge.
	 */
	public function test_does_not_purge_without_a_post_id() {
		$this->mock_posts( array() );
		$this->capture_actions();

		$this->compat()->clear_page_cache( 'sow-button-default-a3f9c2e81b04.css' );

		$this->assertNotContains( 'litespeed_purge_post', $this->fired_tags() );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_records_post_stylesheets_after_wp_rocket_clears_every_page() {
		$this->declare_wp_rocket();
		$this->mock_posts( array( 6 ) );

		$this->clear( array( 'sow-button-flat-aaa111-6.css', 'sow-button-flat-bbb222.css', 'sow-button-flat-ccc333-99.css' ) );

		$this->assertSame( array( 'sow-button-flat-aaa111-6.css' ), $this->options[ self::RECORD ] );
		$this->assertFalse( $this->autoload[ self::RECORD ] );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	#[DataProvider( 'unfinished_domain_clears' )]
	public function test_removes_the_record_when_wp_rocket_did_not_clear_every_page( $domain_result ) {
		$this->declare_wp_rocket();
		$this->mock_posts( array( 6 ) );
		$this->options[ self::RECORD ] = array( 'sow-button-flat-old000-6.css' );

		$this->clear( array( 'sow-button-flat-aaa111-6.css' ), $domain_result );

		$this->assertArrayNotHasKey( self::RECORD, $this->options );
	}

	public static function unfinished_domain_clears() {
		return array(
			'already cleared this request, or importing' => array( null ),
			'no URLs to clear' => array( false ),
		);
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_removes_the_record_when_no_page_cache_clear_ran_first() {
		$this->declare_wp_rocket();
		$this->mock_posts( array( 6 ) );
		$this->options[ self::RECORD ] = array( 'sow-button-flat-old000-6.css' );

		$this->compat()->record_cleared_stylesheets( array( 'sow-button-flat-aaa111-6.css' ) );

		$this->assertArrayNotHasKey( self::RECORD, $this->options );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_a_second_record_without_a_clear_does_not_reuse_the_first_result() {
		$this->declare_wp_rocket();
		$this->mock_posts( array( 6 ) );

		$this->clear( array( 'sow-button-flat-aaa111-6.css' ) );
		$this->compat()->record_cleared_stylesheets( array( 'sow-button-flat-bbb222-6.css' ) );

		$this->assertArrayNotHasKey( self::RECORD, $this->options );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_new_names_go_first_and_names_back_on_disk_are_dropped() {
		$this->declare_wp_rocket();
		$this->mock_posts( array( 6, 7 ) );
		$this->options[ self::RECORD ] = array( 'sow-a-x-111-6.css', 'sow-a-x-222-7.css' );
		$this->put_stylesheet( 'sow-a-x-222-7.css' );

		$this->clear( array( 'sow-a-x-333-6.css', 'sow-a-x-111-6.css' ) );

		$this->assertSame( array( 'sow-a-x-333-6.css', 'sow-a-x-111-6.css' ), $this->options[ self::RECORD ] );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_keeps_only_the_most_recent_names() {
		$this->declare_wp_rocket();
		$this->mock_posts( array( 6 ) );
		$this->options[ self::RECORD ] = array( 'sow-old-x-000-6.css' );

		$deleted = array();
		for ( $i = 0; $i < SiteOrigin_Widgets_Bundle_Compatibility::CLEARED_STYLESHEETS_LIMIT; $i++ ) {
			$deleted[] = 'sow-new-x-' . $i . 'a-6.css';
		}

		$this->clear( $deleted );

		$this->assertCount( SiteOrigin_Widgets_Bundle_Compatibility::CLEARED_STYLESHEETS_LIMIT, $this->options[ self::RECORD ] );
		$this->assertSame( $deleted[0], $this->options[ self::RECORD ][0] );
		$this->assertNotContains( 'sow-old-x-000-6.css', $this->options[ self::RECORD ] );
	}

	/**
	 * A wipe of a large folder looks up no more posts than the record can
	 * keep, 1,000 a query, and a post that doesn't exist costs no query of
	 * its own.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_looks_up_no_more_posts_than_the_limit_in_batches() {
		$this->declare_wp_rocket();
		$limit = SiteOrigin_Widgets_Bundle_Compatibility::CLEARED_STYLESHEETS_LIMIT;
		$lookups = 0;
		// Posts with even IDs exist.
		$this->mock_posts_table(
			function ( $id ) {
				return $id % 2 === 0;
			}
		);
		Functions\when( 'get_post_status' )->alias(
			function () use ( &$lookups ) {
				++$lookups;

				return 'publish';
			}
		);

		$deleted = array( 'sow-button-flat-a1b2c3.css' );
		for ( $i = 1; $i <= $limit + 500; $i++ ) {
			$deleted[] = 'sow-button-flat-x' . $i . 'y-' . $i . '.css';
		}

		$this->clear( $deleted );

		$batches = array_map( 'count', $GLOBALS['sowb_post_queries'] );
		$this->assertSame( $limit, array_sum( $batches ) );
		$this->assertLessThanOrEqual( 1000, max( $batches ) );
		$this->assertSame( 0, $lookups );
		$this->assertCount( $limit / 2, $this->options[ self::RECORD ] );
		$this->assertSame( 'sow-button-flat-x2y-2.css', $this->options[ self::RECORD ][0] );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_records_nothing_from_a_clear_without_names() {
		$this->declare_wp_rocket();
		$this->mock_posts( array( 6 ) );

		$this->compat()->clear_all_cache();
		$this->compat()->record_cleared_stylesheets( '' );

		$this->assertArrayNotHasKey( self::RECORD, $this->options );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_a_rebuilt_cleared_stylesheet_does_not_purge() {
		$this->declare_wp_rocket();
		$this->mock_posts( array( 6 ) );
		$this->clear( array( 'sow-button-flat-aaa111-6.css' ) );

		$this->compat()->stylesheet_added( 'sow-button-flat-aaa111-6.css', array(), true );

		$this->assertSame( array(), $GLOBALS['sowb_rocket_purged'] );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_a_rebuilt_cleared_stylesheet_does_not_purge_when_the_post_has_another_on_disk() {
		$this->declare_wp_rocket();
		$this->mock_posts( array( 6 ) );
		$this->clear( array( 'sow-button-flat-aaa111-6.css' ) );
		$this->put_stylesheet( 'sow-headline-default-bbb222-6.css' );

		$this->compat()->stylesheet_added( 'sow-button-flat-aaa111-6.css', array(), true );

		$this->assertSame( array(), $GLOBALS['sowb_rocket_purged'] );
	}

	/**
	 * Code firing the action with two arguments doesn't say whether the
	 * file was written, so the post is purged.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_a_rebuild_announced_without_the_write_result_purges_its_post() {
		$this->declare_wp_rocket();
		$this->mock_posts( array( 6 ) );
		$this->clear( array( 'sow-button-flat-aaa111-6.css' ) );

		$this->compat()->stylesheet_added( 'sow-button-flat-aaa111-6.css', array() );

		$this->assertSame( array( 6 ), $GLOBALS['sowb_rocket_purged'] );
	}

	/**
	 * A view that writes a stylesheet only reads the record.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_a_rebuild_writes_no_option() {
		$this->declare_wp_rocket();
		$this->mock_posts( array( 6 ) );
		$this->clear( array( 'sow-button-flat-aaa111-6.css' ) );
		$record = $this->options[ self::RECORD ];
		$this->writes = 0;

		$this->compat()->stylesheet_added( 'sow-button-flat-aaa111-6.css', array(), true );
		$this->compat()->stylesheet_added( 'sow-button-flat-ddd444-6.css', array(), true );
		$this->compat()->stylesheet_added( 'sow-button-flat-aaa111-6.css', array(), false );

		$this->assertSame( 0, $this->writes );
		$this->assertSame( $record, $this->options[ self::RECORD ] );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_a_new_stylesheet_purges_its_post() {
		$this->declare_wp_rocket();
		$this->mock_posts( array( 6 ) );
		$this->clear( array( 'sow-button-flat-aaa111-6.css' ) );

		$this->compat()->stylesheet_added( 'sow-button-flat-ddd444-6.css', array(), true );

		$this->assertSame( array( 6 ), $GLOBALS['sowb_rocket_purged'] );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_a_failed_write_of_a_cleared_stylesheet_purges_its_post() {
		$this->declare_wp_rocket();
		$this->mock_posts( array( 6 ) );
		$this->clear( array( 'sow-button-flat-aaa111-6.css' ) );

		$this->compat()->stylesheet_added( 'sow-button-flat-aaa111-6.css', array(), false );

		$this->assertSame( array( 6 ), $GLOBALS['sowb_rocket_purged'] );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_a_rebuilt_cleared_stylesheet_purges_when_another_cache_plugin_is_found() {
		$this->declare_wp_rocket();
		$this->mock_posts( array( 6 ) );
		$this->clear( array( 'sow-button-flat-aaa111-6.css' ) );
		// A record written before the other plugin was activated.
		$this->options[ self::RECORD ] = array( 'sow-button-flat-aaa111-6.css' );
		$GLOBALS['sowb_w3tc_purged'] = array();
		eval( 'function w3tc_flush_post( $id ) { $GLOBALS[\'sowb_w3tc_purged\'][] = $id; }' );

		$this->compat()->stylesheet_added( 'sow-button-flat-aaa111-6.css', array(), true );

		$this->assertSame( array( 6 ), $GLOBALS['sowb_rocket_purged'] );
		$this->assertSame( array( 6 ), $GLOBALS['sowb_w3tc_purged'] );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_removes_the_record_when_another_cache_plugin_is_found() {
		$this->declare_wp_rocket();
		$this->mock_posts( array( 6 ) );
		$this->options[ self::RECORD ] = array( 'sow-button-flat-old000-6.css' );
		eval( 'function w3tc_flush_all() {}' );

		$this->clear( array( 'sow-button-flat-aaa111-6.css' ) );

		$this->assertArrayNotHasKey( self::RECORD, $this->options );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_only_wp_rocket_when_its_functions_alone_are_found() {
		$this->declare_wp_rocket();

		$this->assertTrue( $this->only_wp_rocket() );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	#[DataProvider( 'wp_rocket_functions' )]
	public function test_not_only_wp_rocket_when_one_of_its_functions_is_missing( $missing ) {
		$this->declare_wp_rocket( array_diff( array( 'rocket_clean_post', 'rocket_clean_domain', 'rocket_clean_minify' ), array( $missing ) ) );

		$this->assertFalse( $this->only_wp_rocket() );
	}

	public static function wp_rocket_functions() {
		return array(
			'rocket_clean_post' => array( 'rocket_clean_post' ),
			'rocket_clean_domain' => array( 'rocket_clean_domain' ),
			'rocket_clean_minify' => array( 'rocket_clean_minify' ),
		);
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	#[DataProvider( 'other_cache_plugins' )]
	public function test_not_only_wp_rocket_when_another_cache_plugin_is_found( $declaration ) {
		$this->declare_wp_rocket();
		eval( $declaration );

		$this->assertFalse( $this->only_wp_rocket() );
	}

	public static function other_cache_plugins() {
		return array(
			'W3TC post purge' => array( 'function w3tc_flush_post() {}' ),
			'W3TC full purge' => array( 'function w3tc_flush_all() {}' ),
			'Swift Performance' => array( 'class Swift_Performance_Cache {}' ),
			'Hummingbird' => array( 'namespace Hummingbird; class WP_Hummingbird {}' ),
			'Breeze Varnish' => array( 'function breeze_varnish_purge_cache() {}' ),
			'Breeze' => array( 'class Breeze_PurgeCache {}' ),
			'LiteSpeed constant' => array( "define( 'LSCWP_V', '7.8.1' );" ),
			'LiteSpeed function' => array( 'function run_litespeed_cache() {}' ),
			'WP-Optimize' => array( 'class WP_Optimize {}' ),
		);
	}

	#[DataProvider( 'post_id_cases' )]
	public function test_resolves_the_post_id( $name, $existing, $expected ) {
		$this->mock_posts( $existing );

		$this->assertSame( $expected, $this->resolve_id( $name ) );
	}

	public static function post_id_cases() {
		return array(
			'hash only, no post id suffix' => array(
				'sow-button-default-a3f9c2e81b04.css',
				array( 4821 ),
				false,
			),
			'post id suffix for an existing post' => array(
				'sow-image-default-1a2b3c4d5e6f-4821.css',
				array( 4821 ),
				4821,
			),
			// delete_css() fires the deleted action with the name it built,
			// which has no extension.
			'name without an extension' => array(
				'sow-image-default-1a2b3c4d5e6f-4821',
				array( 4821 ),
				4821,
			),
			'all digit hash with no matching post' => array(
				'sow-editor-default-123456789012.css',
				array( 4821 ),
				false,
			),
			'trailing hyphen from a missing post id' => array(
				'sow-button-default-abc123def456-.css',
				array( 4821 ),
				false,
			),
			'directory index file' => array(
				'index.php',
				array( 4821 ),
				false,
			),
			'scientific notation is not a post id' => array(
				'sow-button-default-1e5.css',
				array( 100000 ),
				false,
			),
			'stale suffix for a deleted post' => array(
				'sow-image-default-1a2b3c4d5e6f-4821.css',
				array(),
				false,
			),
		);
	}
}
