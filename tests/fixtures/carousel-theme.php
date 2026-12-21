<?php
/**
 * Stand-in for a WordPress theme with a custom decoration around the default slides.
 */
defined( 'WP_CLI' ) && WP_CLI || exit;

$slug = $this instanceof SiteOrigin_Widget_Anything_Carousel_Widget ? 'anything-carousel' : 'post-carousel';
do_action( 'sowb_test_carousel_items', $this, $settings, $args, $instance );
echo '<section class="coast-collection">';
require SOW_BUNDLE_DIR . 'widgets/' . $slug . '/tpl/item.php';
echo '</section>';
