<?php
/** Temporary media records and a real image from tests/media.php. */
use SiteOrigin\Widgets\PortableMedia;
use SiteOrigin\Widgets\UploadLookup;

defined( 'WP_CLI' ) && WP_CLI || exit;

return static function ( int $upload, callable $expect ) {
	$prefix  = 'sowb-scope-' . wp_generate_uuid4() . '/';
	$base    = trailingslashit( wp_get_upload_dir()['baseurl'] ) . $prefix;
	$ids     = array();
	$count   = 0;
	$observe = static function ( $sql ) use ( &$count ) {
		if ( false !== strpos( $sql, "meta_key = '_wp_attached_file' AND meta_value IN" ) ) {
			++$count;
		}
		return $sql;
	};
	try {
		foreach ( array( 'bay.png', 'bridge.png' ) as $name ) {
			$id = wp_insert_attachment(
				array(
					'post_title'     => 'Synthetic file index fixture',
					'post_status'    => 'inherit',
					'post_mime_type' => 'image/png',
				),
				false,
				0,
				true
			);
			$expect( ! is_wp_error( $id ) && $id, 'Create a temporary Media Library entry.' );
			$ids[] = $id;
			update_post_meta( $id, '_wp_attached_file', $prefix . $name );
		}
		list( $bay, $bridge ) = $ids;
		$file                 = $base . 'bay.png';
		$small                = $base . 'bay-24x24.png';
		$other                = $base . 'bridge.png';
		$crop                 = array(
			'file'  => $prefix . 'bay.png',
			'sizes' => array(
				'icon' => array(
					'file'   => 'bay-24x24.png',
					'width'  => 24,
					'height' => 24,
				),
			),
		);
		update_post_meta( $bay, '_wp_attachment_metadata', $crop );
		add_filter( 'query', $observe );
		$result = UploadLookup::withAttachments(
			$ids,
			static function () use ( $expect, $upload, $file, $small, $other, $bay, $bridge, $prefix, $crop, &$count ) {
				$expect( ! UploadLookup::identify( array( 'https://media.example.test/uploads/bay.png' ) ) && 0 === $count, 'A scope without local files performs no owner lookup.' );
				$expect( array( $bay ) === UploadLookup::identify( array( $file ) )[ $file ], 'The first exact upload resolves to its owner.' );
				$expect( array( $bridge ) === UploadLookup::identify( array( $other ) )[ $other ], 'The second explicit ID is already available.' );
				$expect( array( $bay ) === UploadLookup::identify( array( $small ) )[ $small ] && 1 === $count, 'One query covers originals and verified crops from multiple widgets.' );
				try {
					UploadLookup::withAttachments(
						array( $bridge, $upload ),
						static function () use ( $bridge, $other, $expect ) {
							$expect( array( $bridge ) === UploadLookup::identify( array( $other ) )[ $other ], 'Nested copies resolve their own IDs.' );
							throw new UnexpectedValueException( 'Stop child' );
						}
					);
				} catch ( UnexpectedValueException $signal ) {
					$expect( 'Stop child' === $signal->getMessage(), 'The caller receives a nested exception.' );
				}
				$expect( PortableMedia::allowsUrl( $file ) && 2 === $count, 'The outer index resumes after a nested exception.' );
				update_post_meta( $bridge, '_wp_attached_file', $prefix . 'bay.png' );
				$owners = UploadLookup::identify( array( $file ) )[ $file ];
				$expect( 2 === count( $owners ) && in_array( $bridge, $owners, true ), 'Changing ownership invalidates previous file matches.' );
				$expect( ! UploadLookup::identify( array( $other ) ), 'A moved upload no longer matches the old source.' );
				update_post_meta(
					$bridge,
					'siteorigin_premium_meta',
					array(
						'toggle_visibility' => array(
							'target' => 'content',
							'action' => 'hide',
						),
					)
				);
				$expect( PortableMedia::restricted( $bridge ) && PortableMedia::allowsUrl( $file ), 'A shared URL retains its public owner while the explicitly restricted ID stays blocked.' );
				update_post_meta( $bay, 'siteorigin_premium_meta', get_post_meta( $bridge, 'siteorigin_premium_meta', true ) );
				$expect( ! PortableMedia::allowsUrl( $file ), 'With both owners restricted the file can no longer be used.' );
				delete_post_meta( $bridge, 'siteorigin_premium_meta' );
				$expect( PortableMedia::allowsUrl( $file ), 'The owner list never caches a visibility decision.' );
				delete_post_meta( $bay, 'siteorigin_premium_meta' );
				delete_post_meta( $bay, '_wp_attachment_metadata' );
				$expect( ! UploadLookup::identify( array( $small ) ), 'Removing size metadata invalidates crop ownership.' );
				update_post_meta( $bay, '_wp_attachment_metadata', $crop );
				$expect( array( $bay ) === UploadLookup::identify( array( $small ) )[ $small ], 'Adding size metadata restores crop ownership.' );
				return 'finished';
			}
		);
		$expect( 'finished' === $result, 'The scope returns the rendered value.' );
		$prior = $count;
		$expect( PortableMedia::allowsUrl( $file ) && $count === $prior + 1, 'A later independent copy obtains a new owner list.' );
	} finally {
		remove_filter( 'query', $observe );
		foreach ( $ids as $id ) {
			delete_post_meta( $id, '_wp_attached_file' );
			delete_post_meta( $id, '_wp_attachment_metadata' );
			wp_delete_attachment( $id, true );
		}
	}
};
