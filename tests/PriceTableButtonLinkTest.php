<?php

use Brain\Monkey\Functions;
use SiteOrigin\Tests\SiteOriginTests;

/**
 * Covers the link of a Price Table button. An empty href goes to the current
 * page, so a button without a URL has no href at all.
 */
class PriceTableButtonLinkTest extends SiteOriginTests {
	/**
	 * Prints the Atom template for one column.
	 */
	public function print_column( $column ) {
		$title = '';
		$before_title = '';
		$after_title = '';
		$button_attrs = array( 'target' => '_blank' );
		$equalize_row_heights = false;
		$any_column_has_image = false;
		$title_has_font = false;
		$columns = array(
			array_merge(
				array(
					'title' => 'Basic',
					'image' => '',
					'price' => '$10',
					'per' => '',
					'features' => array(),
					'button' => 'Ask first',
				),
				$column
			),
		);

		ob_start();
		include __DIR__ . '/../widgets/price-table/tpl/atom.php';

		return ob_get_clean();
	}

	public function get_column_classes() {
		return '';
	}

	public function get_column_image() {
		return '';
	}

	private function button( $column ) {
		Functions\when( 'sow_esc_url' )->returnArg();
		Functions\when( 'siteorigin_sanitize_attribute_key' )->returnArg();

		list( $html, $errors ) = $this->run_capturing_errors(
			function () use ( $column ) {
				return $this->print_column( $column );
			}
		);

		$this->assertSame( array(), $errors );
		$this->assertSame( 1, preg_match( '#<a\s.*?</a>#s', $html, $match ) );

		return $match[0];
	}

	public function test_a_button_with_a_url_links_to_it() {
		$tabs = str_repeat( "\t", 6 );

		$this->assertSame(
			"<a\n" . $tabs . "href=\"https://example.com/buy\"\n" . $tabs . 'target="_blank" ' . "\t\t\t\t\t>Ask first</a>",
			$this->button( array( 'url' => 'https://example.com/buy' ) )
		);
	}

	public function test_a_button_without_a_url_has_no_href() {
		foreach ( array( array( 'url' => '' ), array() ) as $column ) {
			$button = $this->button( $column );

			$this->assertStringNotContainsString( 'href', $button );
			$this->assertStringContainsString( 'target="_blank"', $button );
			$this->assertStringEndsWith( '>Ask first</a>', $button );
		}
	}
}
