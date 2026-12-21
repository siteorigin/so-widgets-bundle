<?php
/** Keep imported media references within the IDs WordPress can address. */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Html;
use SiteOrigin\Widgets\Media;
use SiteOrigin\Widgets\MediaBatch;
use SiteOrigin\Widgets\PortableMedia;
use SiteOrigin\Widgets\UploadLookup;
use SiteOrigin\Widgets\Values;

defined( 'WP_CLI' ) && WP_CLI || exit;

return static function ( array $ids, callable $make, callable $expect ) {
	$big  = '123456789123456789123456';
	$max  = (string) PHP_INT_MAX;
	$next = substr( $max, 0, -1 ) . '8';
	$expect( PHP_INT_MAX === Values::id( $max ), 'The largest representable ID remains valid.' );
	$expect( $ids[0] === Values::id( '000' . $ids[0] ), 'Leading zeroes do not change a selection.' );
	foreach ( array( $next, $big, '000' . $big, 0, -3, 1.8, '34.5', '3e15', '+23', true, array( 'id' => 1 ), null ) as $invalid ) {
		$expect( 0 === Values::id( $invalid ), 'Only positive, representable whole attachment IDs can be selected.' );
	}
	$sql      = array();
	$watch    = static function ( $query ) use ( &$sql, $big, $max ) {
		if ( false !== strpos( $query, $max ) || false !== strpos( $query, $big ) ) {
			$sql[] = $query;
		}
		return $query;
	};
	$warnings = array();
	set_error_handler(
		static function ( $level, $message ) use ( &$warnings ) {
			if ( false !== strpos( $message, 'representable as an int' ) || false !== strpos( $message, 'loses precision' ) ) {
				$warnings[] = $message;
				return true;
			}
			return false;
		}
	);
	add_filter( 'query', $watch );
	try {
		$source = 'https://image.example.test/coast.jpg';
		$data   = array(
			'image'          => $big,
			'image_fallback' => $source,
			'alt'            => 'River delta',
		);
		$image  = Catalog::widget( 'image' );
		$clean  = $image->update_without_saving( $data );
		$expect( empty( $clean['image'] ) && $source === $clean['image_fallback'], 'An imported ID cannot be rewritten as an unrelated record.' );
		$expect( ! PortableMedia::restricted( $big ) && '' === Html::url( 'post: ' . $big ), 'Unknown IDs do not identify a real attachment or post link.' );
		$expect( '' === Media::source( $big ) && $source === Media::source( $big, $source ), 'An oversized value is never used as a URL.' );
		$expect( $source === siteorigin_widgets_get_attachment_image_src( $big, 'medium', $source )[0], 'The historical image source helper keeps the actual fallback.' );
		$expect( $source === $image->get_template_variables( $data, array() )['attributes']['src'], 'The template receives the actual fallback source.' );
		$expect( false !== strpos( PortableMedia::markup( '<img class="wp-image-' . $big . '" src="' . $source . '">' ), $source ), 'Rich text retains an external file whose attachment ID cannot be resolved.' );
		$sample = array(
			'image'          => $data,
			'image-grid'     => array( 'images' => array( $data ) ),
			'simple-masonry' => array( 'items' => array( $data ) ),
			'slider'         => array(
				'frames' => array(
					array(
						'background_image'          => $big,
						'background_image_fallback' => $source,
					),
				),
			),
		);
		foreach ( $sample as $slug => $input ) {
			$html = Catalog::widget( $slug )->html( $input );
			$expect( false !== strpos( $html, 'coast.jpg' ) && false === strpos( $html, $max ), $slug . ' displays the supplied fallback.' );
		}
		$blocks = $make( 'image', $data ) . $make( 'image', array( 'image' => '000' . $ids[0] ) );
		$expect( array( $ids[0] ) === array_values( MediaBatch::document( $blocks ) ), 'Only exact IDs enter the batch.' );
		$expect( false !== strpos( Blocks::rewrite( $blocks ), 'coast.jpg' ), 'A portable image copy can keep an explicit public URL.' );
		$run = static function () {
			return 'Copy';
		};
		$expect( 'Copy' === MediaBatch::copy( array( $big, $ids[0] ), $run ), 'An invalid second ID cannot cause a batch lookup.' );
		$expect( 'Copy' === UploadLookup::withAttachments( array( $ids[0], $big ), $run ), 'Scoped lookups accept the same IDs.' );
	} finally {
		restore_error_handler();
		remove_filter( 'query', $watch );
	}
	$expect( ! $sql, 'Imported media never queries a truncated identifier.' );
	$expect( ! $warnings, 'PHP performs no out-of-range integer cast.' );
};
