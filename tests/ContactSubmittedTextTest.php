<?php

use Brain\Monkey\Functions;
use SiteOrigin\Tests\SiteOriginTests;

if ( ! class_exists( 'SiteOrigin_Widgets_ContactForm_Widget' ) ) {
	require __DIR__ . '/../widgets/contact/contact.php';
}

// The plugin autoloads field classes; load the ones these fixtures render.
foreach ( array( 'base', 'text', 'name', 'subject', 'email', 'tel', 'number', 'textarea', 'select' ) as $contact_field_type ) {
	require_once __DIR__ . '/../widgets/contact/fields/' . $contact_field_type . '.class.php';
}

/**
 * A field from another plugin that prints the value inside a larger one, as a
 * map field does with its address.
 */
class SiteOrigin_Widget_ContactForm_Field_Testjson extends SiteOrigin_Widget_ContactForm_Field_Base {
	protected function render_field( $options ) {
		echo '<div data-options="' . esc_attr( json_encode( array( 'address' => $options['value'] ) ) ) . '"></div>';
	}
}

class SiteOrigin_Widget_ContactForm_Field_Testthrows extends SiteOrigin_Widget_ContactForm_Field_Base {
	protected function render_field( $options ) {
		throw new RuntimeException( 'field failed' );
	}
}

/**
 * Renders another submitted field before printing its own value.
 */
class SiteOrigin_Widget_ContactForm_Field_Testnested extends SiteOrigin_Widget_ContactForm_Field_Base {
	protected function render_field( $options ) {
		$inner = array(
			'type'  => 'text',
			'label' => 'inner',
		);
		( new SiteOrigin_Widgets_ContactForm_Widget() )->render_form_field( $inner, array(), 'above', array(), false );

		echo '<b data-outer="' . esc_attr( $options['value'] ) . '"></b>';
	}
}

/**
 * When a form is shown again after an error, the text the visitor sent is
 * printed with its square brackets encoded. The field holds what was typed.
 */
class ContactSubmittedTextTest extends SiteOriginTests {
	const TEXT = 'a [b] & <c> "d"';

	/**
	 * Callbacks registered on each filter with their priority, in order.
	 *
	 * @var array
	 */
	private $filters = array();

	protected function setUp(): void {
		parent::setUp();

		$_SERVER['SERVER_NAME'] = 'localhost';

		Functions\when( 'wp_verify_nonce' )->justReturn( true );
		Functions\when( 'stripslashes_deep' )->returnArg();
		Functions\when( 'siteorigin_sanitize_attribute_key' )->returnArg();
		Functions\when( 'selected' )->alias(
			function ( $value, $current ) {
				return $value === $current ? " selected='selected'" : '';
			}
		);

		$this->filters = array();
		Functions\when( 'add_filter' )->alias(
			function ( $hook, $callback, $priority = 10 ) {
				$this->filters[ $hook ][] = array( $callback, $priority );

				return true;
			}
		);
		// As in WordPress, a callback is removed only at the priority it has.
		Functions\when( 'remove_filter' )->alias(
			function ( $hook, $callback, $priority = 10 ) {
				$key = array_search( array( $callback, $priority ), $this->filters[ $hook ] ?? array(), true );

				if ( $key === false ) {
					return false;
				}

				unset( $this->filters[ $hook ][ $key ] );

				return true;
			}
		);

		// As in WordPress, esc_textarea() encodes an entity again, esc_attr()
		// does not, and each ends with its own filter. WordPress also rewrites
		// numeric entities in esc_attr(); the end-to-end spec covers that.
		Functions\when( 'esc_attr' )->alias(
			function ( $text ) {
				return $this->filtered( 'attribute_escape', htmlspecialchars( $text, ENT_QUOTES, 'UTF-8', false ) );
			}
		);
		Functions\when( 'esc_textarea' )->alias(
			function ( $text ) {
				return $this->filtered( 'esc_textarea', htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ) );
			}
		);

		$GLOBALS['field_ids'] = array();
	}

	protected function tearDown(): void {
		$_POST = array();
		unset( $GLOBALS['field_ids'] );

		parent::tearDown();
	}

	private function filtered( $hook, $text ) {
		foreach ( $this->filters[ $hook ] ?? array() as $filter ) {
			$text = $filter[0]( $text );
		}

		return $text;
	}

	/**
	 * Renders one field labelled `field`, with the given text submitted for it.
	 */
	private function render( $field, $submitted = null ) {
		if ( $submitted !== null ) {
			$_POST = array(
				'_wpnonce' => 'nonce',
				'field-1'  => $submitted,
				'inner-1'  => self::TEXT,
			);
		}

		$widget = new SiteOrigin_Widgets_ContactForm_Widget();

		$level = ob_get_level();
		ob_start();

		try {
			$widget->render_form_field( $field + array( 'label' => 'field' ), array(), 'above', array(), false );

			return ob_get_contents();
		} finally {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
		}
	}

	private function assert_no_filters_left() {
		foreach ( array( 'attribute_escape', 'esc_textarea' ) as $hook ) {
			$this->assertCount( 0, $this->filters[ $hook ] ?? array(), $hook );
		}
	}

	private static function attribute( $name, $html ) {
		return preg_match( '/\s' . $name . '="([^"]*)"/', $html, $matches ) ? $matches[1] : null;
	}

	private static function decode( $html ) {
		return html_entity_decode( $html, ENT_QUOTES, 'UTF-8' );
	}

	public function test_brackets_use_the_form_core_leaves_alone() {
		$widget = new SiteOrigin_Widgets_ContactForm_Widget();

		// WordPress turns &#91; and &#93; back into brackets.
		$this->assertSame( '&#091;b&#093; &#091;', $widget->encode_brackets( '[b] [' ) );
	}

	public function test_textarea_shows_submitted_text_as_typed() {
		foreach ( array( self::TEXT, '&#91;b&#93;' ) as $text ) {
			$GLOBALS['field_ids'] = array();
			$html = $this->render( array( 'type' => 'textarea' ), $text );

			$this->assertSame( 1, preg_match( '#<textarea[^>]*>(.*)</textarea>#s', $html, $matches ) );
			$this->assertStringNotContainsString( '[', $matches[1] );
			$this->assertStringNotContainsString( ']', $matches[1] );
			$this->assertSame( $text, self::decode( $matches[1] ) );
			$this->assert_no_filters_left();
		}
	}

	/**
	 * `unknown` has no field class, so the form prints its own text input.
	 */
	public function test_inputs_show_submitted_text_as_typed() {
		foreach ( array( 'text', 'name', 'subject', 'email', 'tel', 'number', 'unknown' ) as $type ) {
			$GLOBALS['field_ids'] = array();
			$value = self::attribute( 'value', $this->render( array( 'type' => $type ), self::TEXT ) );

			$this->assertIsString( $value, $type );
			$this->assertStringNotContainsString( '[', $value, $type );
			$this->assertStringNotContainsString( ']', $value, $type );
			$this->assertSame( self::TEXT, self::decode( $value ), $type );
			$this->assert_no_filters_left();
		}
	}

	public function test_a_value_inside_a_larger_attribute_is_covered() {
		$options = self::attribute( 'data-options', $this->render( array( 'type' => 'testjson' ), self::TEXT ) );

		$this->assertStringNotContainsString( '[', $options );
		$this->assertSame( array( 'address' => self::TEXT ), json_decode( self::decode( $options ), true ) );
	}

	public function test_a_chosen_option_with_brackets_stays_chosen() {
		$html = $this->render(
			array(
				'type'     => 'select',
				'required' => array( 'required' => false ),
				'options'  => array( array( 'value' => 'A' ), array( 'value' => 'Plan [B]' ) ),
			),
			'Plan [B]'
		);

		$this->assertSame( 1, substr_count( $html, "selected='selected'" ) );
		$this->assertMatchesRegularExpression( "/value=\"Plan &#091;B&#093;\" selected='selected'/", $html );
	}

	/**
	 * Attributes another plugin adds to a field that is shown again are
	 * printed the same way as the value.
	 */
	public function test_added_attributes_of_a_submitted_field_are_encoded() {
		Functions\when( 'apply_filters' )->alias(
			function ( $hook, $value ) {
				return $hook === 'siteorigin_widgets_contact_field_attr' ? array( 'title' => '[tip]' ) : $value;
			}
		);

		$this->assertSame( '&#091;tip&#093;', self::attribute( 'title', $this->render( array( 'type' => 'textarea' ), 'x' ) ) );
	}

	public function test_text_the_site_owner_wrote_is_unchanged() {
		$html = $this->render(
			array(
				'type'        => 'textarea',
				'label'       => 'field',
				'description' => 'See [terms]',
			),
			self::TEXT
		);

		$this->assertStringContainsString( 'See [terms]', $html );
	}

	public function test_a_field_that_was_not_submitted_is_unchanged() {
		$html = $this->render(
			array(
				'type'  => 'textarea',
				'value' => 'Stored [default]',
			)
		);

		$this->assertStringContainsString( '>Stored [default]</textarea>', $html );
		$this->assert_no_filters_left();
	}

	public function test_a_field_rendered_inside_another_leaves_the_outer_value_covered() {
		$html = $this->render( array( 'type' => 'testnested' ), self::TEXT );

		$this->assertSame( self::TEXT, self::decode( self::attribute( 'value', $html ) ) );
		$this->assertStringNotContainsString( '[', self::attribute( 'data-outer', $html ) );
		$this->assert_no_filters_left();
	}

	public function test_a_field_that_throws_leaves_no_filter_behind() {
		try {
			$this->render( array( 'type' => 'testthrows' ), self::TEXT );
			$this->fail( 'The field did not throw.' );
		} catch ( RuntimeException $exception ) {
			$this->assertSame( 'field failed', $exception->getMessage() );
		}

		$this->assert_no_filters_left();
	}
}
