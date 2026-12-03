<?php

use PHPUnit\Framework\Attributes\DataProvider;
use SiteOrigin\Tests\SiteOriginTests;

require_once __DIR__ . '/../base/inc/post-selector.php';

/**
 * The post selector hands a request- or instance-built date_query and
 * meta_query to WP_Query. A 'relation' operator nested in those arrays reaches
 * the SQL WHERE clause, so siteorigin_widget_post_selector_sanitize_relations()
 * forces every relation to AND or OR before the query is used, while leaving
 * the date components, meta keys and meta values that legitimate widgets store.
 *
 * The base class already stubs wp_parse_args (parse_str + array_merge),
 * get_option, get_the_id, apply_filters (pass-through) and get_post_types, so
 * siteorigin_widget_post_selector_process_query() runs here unchanged. Every
 * query case passes $exclude_current = false, so get_the_ID() is never reached.
 */
class PostSelectorQueryRelationsTest extends SiteOriginTests {

	#[DataProvider( 'provide_helper_cases' )]
	public function test_sanitize_relations( $clauses, $type, $expected ) {
		$this->assertSame(
			$expected,
			siteorigin_widget_post_selector_sanitize_relations( $clauses, $type )
		);
	}

	public static function provide_helper_cases() {
		return array(
			// A relation at a date query level, keeping core's casing rule.
			'date relation OR kept' => array(
				array( 'relation' => 'OR', 0 => array( 'year' => 2020 ) ),
				'date',
				array( 'relation' => 'OR', 0 => array( 'year' => 2020 ) ),
			),
			'date relation lowercase or kept as OR' => array(
				array( 'relation' => 'or', 0 => array( 'year' => 2020 ) ),
				'date',
				array( 'relation' => 'OR', 0 => array( 'year' => 2020 ) ),
			),
			'date relation with leading space becomes AND' => array(
				array( 'relation' => ' OR', 0 => array( 'year' => 2020 ) ),
				'date',
				array( 'relation' => 'AND', 0 => array( 'year' => 2020 ) ),
			),
			'date relation injection becomes AND' => array(
				array( 'relation' => 'OR 1=1 OR', 0 => array( 'year' => 2020 ) ),
				'date',
				array( 'relation' => 'AND', 0 => array( 'year' => 2020 ) ),
			),
			'date non-scalar relation becomes AND' => array(
				array( 'relation' => array( 'x' ), 0 => array( 'year' => 2020 ) ),
				'date',
				array( 'relation' => 'AND', 0 => array( 'year' => 2020 ) ),
			),
			// A clause group hidden inside a time-key value is removed, along
			// with any relation the payload left beside it.
			'date time-key array is stripped of clauses and relation' => array(
				array( 'w' => array( 'relation' => 'OR 1=1 OR', 0 => array( 'month' => 1 ), 'x' => 5 ) ),
				'date',
				array( 'w' => array( 'x' => 5 ) ),
			),
			// A meta key is a data position inside a first-order clause, so its
			// own contents are left untouched.
			'meta key value left untouched in a clause' => array(
				array( 0 => array( 'key' => array( 'relation' => 'k1' ), 'compare_key' => 'IN' ) ),
				'meta',
				array( 0 => array( 'key' => array( 'relation' => 'k1' ), 'compare_key' => 'IN' ) ),
			),
			// A top-level meta value is a clause group, not data, so it recurses.
			'meta top-level value group is normalized' => array(
				array( 'key' => 'a', 'value' => array( 'relation' => 'OR 1=1 OR', 0 => array( 'key' => 'b' ) ), 'relation' => 'y' ),
				'meta',
				array( 'key' => 'a', 'value' => array( 'relation' => 'AND', 0 => array( 'key' => 'b' ) ), 'relation' => 'AND' ),
			),
			// Inside a first-order meta clause the value is data and is kept.
			'meta clause value kept, clause relation normalized' => array(
				array( 0 => array( 'relation' => 'OR 1=1 OR', 'value' => array( 'relation' => 'z', 0 => array( 'key' => 'b' ) ) ) ),
				'meta',
				array( 0 => array( 'relation' => 'AND', 'value' => array( 'relation' => 'z', 0 => array( 'key' => 'b' ) ) ) ),
			),
			// A clause whose empty value makes it a group (core drops the value
			// before classifying): the relation is normalized and the value is
			// preserved for the posts-selector filter.
			'meta empty-value clause relation normalized, value kept' => array(
				array( 0 => array( 'value' => array(), 'relation' => 'OR 1=1 OR', 0 => array( 'key' => 'b' ), 1 => array( 'key' => 'c' ) ) ),
				'meta',
				array( 0 => array( 'value' => array(), 'relation' => 'AND', 0 => array( 'key' => 'b' ), 1 => array( 'key' => 'c' ) ) ),
			),
			'non-array string returned unchanged' => array( 'string', 'date', 'string' ),
			'non-array null returned unchanged' => array( null, 'meta', null ),
		);
	}

	#[DataProvider( 'provide_query_cases' )]
	public function test_process_query( $query, $key, $expected ) {
		$result = siteorigin_widget_post_selector_process_query( $query, false );
		$this->assertSame( $expected, $result[ $key ] );
	}

	public static function provide_query_cases() {
		$enc = function ( $pairs ) {
			return rawurlencode( $pairs );
		};

		return array(
			// The reporter's date_query shape: the clause group under the time
			// key 'w' is removed, so no relation survives into WP_Query.
			'reporter date_query sleep payload' => array(
				'post_type=post&date_query=' . json_encode( array( '0' => 'x', 'w' => array( 'relation' => 'OR SLEEP(0.3) OR', '0' => array( 'month' => 13 ), '1' => array( 'month' => 13 ) ) ) ),
				'date_query',
				array( 0 => 'x', 'w' => array(), 'inclusive' => true ),
			),
			// Relations nested three levels deep are all forced to AND.
			'date_query nested relations' => array(
				'date_query=' . json_encode( array( '0' => array( 'relation' => 'OR 1=1 OR', '0' => array( 'relation' => 'x', '0' => array( 'year' => 2020 ), '1' => array( 'year' => 2021 ) ), '1' => array( 'year' => 2022 ) ) ) ),
				'date_query',
				array(
					0 => array(
						'relation' => 'AND',
						0 => array( 'relation' => 'AND', 0 => array( 'year' => 2020 ), 1 => array( 'year' => 2021 ) ),
						1 => array( 'year' => 2022 ),
					),
					'inclusive' => true,
				),
			),
			// Same payload arriving through the Additional query string.
			'additional date_query payload' => array(
				'post_type=post&additional=' . $enc( 'date_query[w][relation]=OR 1=1 OR&date_query[w][0][month]=13&date_query[w][1][month]=13' ),
				'date_query',
				array( 'w' => array() ),
			),
			// An Additional meta_query clause relation is normalized; nested
			// key-only clauses are kept.
			'additional meta_query clause relation' => array(
				'post_type=post&additional=' . $enc( 'meta_query[0][key]=a&meta_query[0][relation]=OR 1=1 OR&meta_query[0][0][key]=b&meta_query[0][1][key]=c' ),
				'meta_query',
				array( 0 => array( 'key' => 'a', 'relation' => 'AND', 0 => array( 'key' => 'b' ), 1 => array( 'key' => 'c' ) ) ),
			),
			// A meta value that legitimately uses the array key "relation".
			'additional meta_query value keeps relation key' => array(
				'post_type=post&additional=' . $enc( 'meta_query[0][key]=color&meta_query[0][compare]=IN&meta_query[0][value][relation]=red&meta_query[0][value][0]=blue' ),
				'meta_query',
				array( 0 => array( 'key' => 'color', 'compare' => 'IN', 'value' => array( 'relation' => 'red', 0 => 'blue' ) ) ),
			),
			// tax_query is left to WordPress core, which already sanitizes its
			// relation at every level: the plugin must not alter it.
			'tax_query from the UI is untouched' => array(
				'post_type=post&tax_query=category:news,category:sport&tax_query_relation=AND',
				'tax_query',
				array(
					'relation' => 'AND',
					array( 'taxonomy' => 'category', 'field' => 'slug', 'terms' => 'news' ),
					array( 'taxonomy' => 'category', 'field' => 'slug', 'terms' => 'sport' ),
				),
			),
			'tax_query from Additional is untouched' => array(
				'post_type=post&additional=' . $enc( 'tax_query[relation]=or&tax_query[0][taxonomy]=category&tax_query[0][terms]=a' ),
				'tax_query',
				array( 'relation' => 'or', 0 => array( 'taxonomy' => 'category', 'terms' => 'a' ) ),
			),
			// The UI's specific range is unchanged apart from the inclusive flag.
			'UI specific range unchanged' => array(
				'date_query=' . json_encode( array( 'after' => '2024-01-01', 'before' => '2024-02-01' ) ),
				'date_query',
				array( 'after' => '2024-01-01', 'before' => '2024-02-01', 'inclusive' => true ),
			),
			// A before/after component array of scalars is preserved.
			'additional date component array unchanged' => array(
				'post_type=post&additional=' . $enc( 'date_query[0][after][year]=2020&date_query[0][after][month]=1&date_query[0][after][day]=1' ),
				'date_query',
				array( 0 => array( 'after' => array( 'year' => '2020', 'month' => '1', 'day' => '1' ) ) ),
			),
			// A year list with compare=IN is preserved.
			'additional date year list unchanged' => array(
				'post_type=post&additional=' . $enc( 'date_query[0][year][0]=2020&date_query[0][year][1]=2021&date_query[0][compare]=IN' ),
				'date_query',
				array( 0 => array( 'year' => array( '2020', '2021' ), 'compare' => 'IN' ) ),
			),
			// A non-JSON date_query string is left for core, which ignores it.
			'non-json date_query string left alone' => array(
				'post_type=post&additional=' . $enc( 'date_query=not-json' ),
				'date_query',
				'not-json',
			),
			// Array input (the shortcode / Page Builder route): the clause
			// relation is normalized. The empty meta value is left in place for
			// the posts-selector filter; WordPress core drops it later.
			'array additional meta_query with empty value' => array(
				array( 'post_type' => 'post', 'additional' => array( 'meta_query' => array( array( 'key' => 'a', 'value' => array(), 'relation' => 'OR 1=1 OR', array( 'key' => 'b' ), array( 'key' => 'c' ) ) ) ) ),
				'meta_query',
				array( 0 => array( 'key' => 'a', 'value' => array(), 'relation' => 'AND', 0 => array( 'key' => 'b' ), 1 => array( 'key' => 'c' ) ) ),
			),
			// Array input date_query: the clause group under 'w' is removed.
			'array additional date_query payload' => array(
				array( 'post_type' => 'post', 'additional' => array( 'date_query' => array( 'w' => array( 'relation' => 'OR 1=1 OR', array( 'month' => 13 ) ) ) ) ),
				'date_query',
				array( 'w' => array() ),
			),
		);
	}

	/**
	 * The relative-date range builds an 'after' bound and keeps working.
	 */
	public function test_process_query_relative_range() {
		// Capture the date either side of the call so a midnight crossing
		// between the production DateTime and the expectation cannot flake.
		$before = ( new DateTime( '2 years ago' ) )->format( 'Y-m-d' );
		$result = siteorigin_widget_post_selector_process_query(
			'date_type=relative&date_query_relative=' . json_encode( array( 'from' => array( 'value' => 2, 'unit' => 'years' ) ) ),
			false
		);
		$after = ( new DateTime( '2 years ago' ) )->format( 'Y-m-d' );

		$this->assertTrue( $result['date_query']['inclusive'] );
		$this->assertContains( $result['date_query']['after'], array( $before, $after ) );
		$this->assertSame( array( 'after', 'inclusive' ), array_keys( $result['date_query'] ) );
	}
}
