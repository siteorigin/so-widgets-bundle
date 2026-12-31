<?php
/** Preserve complete explicit post selections across the importer and Post Loop bridge. */
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\ImportedMedia;
use SiteOrigin\Widgets\ImportedQuery;
use SiteOrigin\Widgets\Queries;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $check ) {
	$ids       = array(
		'post: 47'  => 9,
		'post: 9'   => 421,
		'post: 803' => 803,
	);
	$cases     = array(
		array( 'post__in=47,9,803&orderby=post__in', 'post__in=9,421,803&orderby=post__in' ),
		array(
			'?post_type=post&amp;post__in=47%2c+9,803&amp;meta_value=47%26a%3d9&amp;posts_per_page=9',
			'?post_type=post&amp;post__in=9%2c+421,803&amp;meta_value=47%26a%3d9&amp;posts_per_page=9',
		),
		array(
			'post__not_in[]=47&post__not_in%5B%5D=9&post__not_in%5b%5d=803&author=9&cat=47',
			'post__not_in[]=9&post__not_in%5B%5D=421&post__not_in%5b%5d=803&author=9&cat=47',
		),
		array(
			'post__in[9]=9&post__in[47]=47&post__not_in%5B3%5D=47&other[9]=47',
			'post__in[9]=421&post__in[47]=9&post__not_in%5B3%5D=9&other[9]=47',
		),
		array(
			'post__in=47,9&additional=post__not_in%3D47%2C803%26order%3DDESC%26tag_id%3D47',
			'post__in=9,421&additional=post__not_in%3D9%2C803%26order%3DDESC%26tag_id%3D47',
		),
		array(
			'additional=post__in%255B%255D%3d47%26post__in%5b%5d%3d9%26s%3Dport%252Bstarboard%252047',
			'additional=post__in%255B%255D%3d9%26post__in%5b%5d%3d421%26s%3Dport%252Bstarboard%252047',
		),
		array(
			'additional[post__in][]=47&additional[post__in][]=9&post__not_in=47',
			'additional[post__in][]=9&additional[post__in][]=421&post__not_in=9',
		),
		array(
			'{ "post__in" : [ "47", 9, 803 ], "additional" : {"post__not_in":" 9 "}, "label":"L’été 47" }',
			'{ "post__in" : [ "9", 421, 803 ], "additional" : {"post__not_in":" 421 "}, "label":"L’été 47" }',
		),
		array(
			array(
				'post__in'   => array(
					4   => '47',
					12  => 9,
					803 => '803',
				),
				'additional' => 'post__not_in=9%2C803',
			),
			array(
				'post__in'   => array(
					4   => '9',
					12  => 421,
					803 => '803',
				),
				'additional' => 'post__not_in=421%2C803',
			),
		),
		array(
			array(
				'post__in'     => " 47,\t9 , 47 ",
				'post__not_in' => 9,
				'meta_query'   => array( array( 'post__in' => 9 ) ),
			),
			array(
				'post__in'     => " 9,\t421 , 9 ",
				'post__not_in' => 421,
				'meta_query'   => array( array( 'post__in' => 9 ) ),
			),
		),
	);
	$unrelated = array(
		'other'    => 'post__in=47',
		'post__in' => '9',
	);
	foreach ( $cases as $index => $case ) {
		list( $source, $expected ) = $case;
		$check( ImportedQuery::rewrite( $source, $ids ) === $expected, 'Retain selection spelling and field types in shape ' . $index . '.' );
		$check( ImportedQuery::rewrite( $source, array( 'post: 47' => 9 ) ) === $source, 'Do not repair only part of query ' . $index . '.' );
		foreach ( array(
			'blog'          => 'posts',
			'post-carousel' => 'posts',
			'recent-posts'  => 'recent_query',
		) as $slug => $key ) {
			$class  = Catalog::all()[ $slug ][0];
			$widget = $unrelated + array( $key => $source );
			$check( ImportedMedia::instance( $class, $widget, $ids ) === $unrelated + array( $key => $expected ), 'Only the built-in selector changes in ' . $slug . ' shape ' . $index . '.' );
		}
	}
	// JSON exported by PHP usually contains Unicode escapes. JavaScript
	// generally writes the same characters literally, with different spacing.
	$localized = static function ( $first, $second, $flags ) {
		return wp_json_encode(
			array(
				'post__in'   => array( (string) $first, $second ),
				'additional' => array( 'post__not_in' => (string) $second ),
				's'          => "Café à Lübeck, 港の散歩 🚲 ４７ ٤٧ 47: \"9\". \\u00e9 \\u0047 \\47 \\\\u1234",
				'url'        => 'https://example.org/9/item?route=47',
				'tag'        => (object) array(
					'0' => '47',
					'1' => '9',
				),
				'meta_query' => array(
					'47' => array(
						'key'   => '9',
						'value' => '47',
					),
				),
			),
			$flags
		);
	};
	foreach ( array( 0, JSON_PRETTY_PRINT, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) as $format ) {
		$entry  = $localized( 47, 9, $format );
		$result = $localized( 9, 421, $format );
		$check( ImportedQuery::rewrite( $entry, $ids ) === $result, 'Retain Unicode, literal backslashes, quoted numeric keys and URL spellings in a JSON query.' );
		$check( ImportedQuery::rewrite( array( 'posts' => $entry ), $ids, null, true ) === array( 'posts' => $result ), 'The Post Loop wrapper preserves multilingual selections.' );
		$entry  = wp_json_encode(
			array(
				'post__in' => array( '47', 9 ),
				's'        => '港の散歩 🚲 ４７',
			),
			$format
		);
		$result = wp_json_encode(
			array(
				'post__in' => array( '9', 421 ),
				's'        => '港の散歩 🚲 ４７',
			),
			$format
		);
		$check( ImportedQuery::rewrite( 'additional=' . rawurlencode( $entry ), $ids ) === 'additional=' . rawurlencode( $result ), 'Retain the outer encoding of a localized JSON selector.' );
	}

	foreach ( array(
		'post__in=47,9,-803',
		'post__in=47,9&p=9',
		'post__in=47,9&additional=post_parent%3D47',
		array(
			'post__in' => '47',
			'page_id'  => 9,
		),
		array(
			'post__in'        => '47',
			'post_parent__in' => array( 9 ),
		),
		array(
			'post__in'   => '47',
			'additional' => array( 'post_parent__not_in' => '9' ),
		),
		'post__in=47&post__not_in=0',
		'post__in=47&post__in=9',
		'post..in=47&post__not_in=9',
		'post__in=47&post__not_in=a%2C9',
		'post__in=47&additional=post__in%3D123%26post__not_in%3D9',
		'post__in=47&post__not_in=%39',
		'post__in[bad][entry]=9&post__not_in=47',
		'post__in=47,047',
		'{"post__in":"47","post__not_in":"9"',
		'{"post__in":9,"post__in":"47"}',
		'{"post__in":null,"post__in":"47"}',
		'{"post__in":"47","extra":{"9":"","9":"x"}}',
		'{"post__in":47,"fields":{"name":"","n\u0061me":"title"}}',
		'{"post__in":47,"post__not_in":"９"}',
		'{"post__in":"\u0034\u0037","post__not_in":9}',
		'{"post__in":47,"name":"\ud83d"}',
		'{"post__in":47,"post__not_in":-9}',
		array( 'post__in' => array( '47', '9,803' ) ),
		array( 'post__in' => array( 47, '99999999999999999999999999999' ) ),
		array(
			'post__in'     => '47',
			'post__not_in' => null,
		),
		array(
			'post__in'     => '47',
			'post__not_in' => false,
		),
		array(
			'post__in'   => '47',
			'additional' => (object) array( 'post__not_in' => '9' ),
		),
		array(
			'post__in'   => '47',
			'additional' => array( 'post__not_in' => '999' ),
		),
		array(
			'meta_query' => array( array( 'post__in' => '47' ) ),
			's'          => 'post__in=47',
		),
	) as $index => $invalid ) {
		$check( ImportedQuery::rewrite( $invalid, $ids ) === $invalid, 'Leave unresolved or ambiguous selectors intact in control ' . $index . '.' );
	}
	$check( 'post__in=9,421&post_parent=0' === ImportedQuery::rewrite( 'post__in=47,9&post_parent=0', $ids ), 'A top-level parent filter does not identify another post.' );
	$heard  = array();
	$listen = static function ( $key, $shown ) use ( &$heard ) {
		$heard[ $key ] = $shown;
	};
	$source = $cases[0][0];
	$check( ImportedQuery::rewrite( $source, array( 47 => 9 ), $listen ) === $source && ! $heard, 'An attachment map never enrolls post selectors.' );
	$check( ImportedQuery::rewrite( $source, array( 'post: 47' => 0 ), $listen ) === $source && ! $heard, 'Unresolved peers never request a partial import.' );
	$check( ImportedQuery::rewrite( $source, array_fill_keys( array_keys( $ids ), 0 ), $listen ) === $source && $heard === array_fill_keys( array_keys( $ids ), false ), 'Probes report every member of a complete selection without triggering a late refresh.' );
	$check( ImportedQuery::rewrite( $source, array( 'post: 47' => 421 ) + $ids ) === $source, 'Never collapse two distinct choices into a single target.' );
	$wrapper = array(
		'posts'      => $cases[7][0],
		'additional' => 'post__not_in=47,9',
		'post__in'   => '47',
		'template'   => 'post-47',
	);
	$mapped  = array(
		'posts'      => $cases[7][1],
		'additional' => 'post__not_in=9,421',
		'post__in'   => '9',
		'template'   => 'post-47',
	);
	$check( $mapped === ImportedQuery::rewrite( $wrapper, $ids, null, true ), 'The Post Loop bridge uses one complete map for all selector layers.' );
	$check( $wrapper === ImportedQuery::rewrite( $wrapper, array_slice( $ids, 0, 2 ), null, true ), 'A missing inner selection keeps the entire Post Loop unchanged.' );
	$check( $cases[7][0] === ImportedQuery::rewrite( $wrapper, $ids )['posts'], 'Without that opt-in, arbitrary posts fields remain extension data.' );
	$check( array( 421 ) === Queries::args( ImportedQuery::rewrite( $cases[4][0], $ids ), false )['post__in'], 'Apply the remapped exclusion before querying WordPress.' );
	$source = array(
		'post__in'     => '47,9',
		'post__not_in' => array( '47', 9 ),
	);
	$check( array( 0 ) === Queries::args( ImportedQuery::rewrite( $source, $ids ), false )['post__in'], 'Excluding every selected post cannot make a listing unrestricted.' );
} )();
