<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Editorial copy shared by the catalogue, block inserter and ability results. */
final class Description {
	public static function get( string $slug ): string {
		$copy = array(
			'accordion'            => __( 'Group answers or instructions into expandable sections.', 'so-widgets-bundle' ),
			'anything-carousel'    => __( 'Browse a collection of text and media one slide at a time.', 'so-widgets-bundle' ),
			'author-box'           => __( 'Display the current author’s profile, photo and archive link.', 'so-widgets-bundle' ),
			'blog'                 => __( 'Arrange posts in a list, grid or editorial layout.', 'so-widgets-bundle' ),
			'button'               => __( 'Add a link with custom colors, an optional icon and a clear call to action.', 'so-widgets-bundle' ),
			'button-grid'          => __( 'Organize a group of links into responsive rows.', 'so-widgets-bundle' ),
			'contact'              => __( 'Collect messages with custom fields and send them to a chosen inbox.', 'so-widgets-bundle' ),
			'cta'                  => __( 'Pair a heading and supporting text with an action button.', 'so-widgets-bundle' ),
			'editor'               => __( 'Write text with links, headings and inline formatting.', 'so-widgets-bundle' ),
			'features'             => __( 'Describe products or services in columns with icons and links.', 'so-widgets-bundle' ),
			'google-map'           => __( 'Show an address, map markers and travel directions.', 'so-widgets-bundle' ),
			'headline'             => __( 'Compose a heading, divider and subtitle.', 'so-widgets-bundle' ),
			'hero'                 => __( 'Layer text and buttons over a series of images or videos.', 'so-widgets-bundle' ),
			'icon'                 => __( 'Choose a symbol from the included icon libraries.', 'so-widgets-bundle' ),
			'image'                => __( 'Display a photo with a title, alternative text and an optional link.', 'so-widgets-bundle' ),
			'image-grid'           => __( 'Show a gallery of images and captions.', 'so-widgets-bundle' ),
			'layout-slider'        => __( 'Place a Page Builder layout inside each slide.', 'so-widgets-bundle' ),
			'lottie-player'        => __( 'Play a Lottie animation with optional playback controls.', 'so-widgets-bundle' ),
			'post-carousel'        => __( 'Browse a row of posts with thumbnails and navigation.', 'so-widgets-bundle' ),
			'price-table'          => __( 'Compare plans side by side with features, prices and links.', 'so-widgets-bundle' ),
			'recent-posts'         => __( 'List recent posts with optional dates, images and excerpts.', 'so-widgets-bundle' ),
			'simple-masonry'       => __( 'Build a gallery with images spanning different numbers of rows and columns.', 'so-widgets-bundle' ),
			'slider'               => __( 'Create a slideshow of photos and video backgrounds.', 'so-widgets-bundle' ),
			'social-media-buttons' => __( 'Link to social profiles using recognizable icons.', 'so-widgets-bundle' ),
			'tabs'                 => __( 'Organize related information into keyboard-accessible tabs.', 'so-widgets-bundle' ),
			'taxonomy'             => __( 'Show terms associated with the current post.', 'so-widgets-bundle' ),
			'testimonial'          => __( 'Publish quotes with author names, locations and portraits.', 'so-widgets-bundle' ),
			'video'                => __( 'Play a video from the media library or a supported video site.', 'so-widgets-bundle' ),
		);
		return $copy[ $slug ] ?? '';
	}
}
