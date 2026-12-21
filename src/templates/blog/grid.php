<?php
defined( 'ABSPATH' ) || exit;

$entry = new \SiteOrigin\Widgets\BlogEntry( get_post(), $settings, $instance['design'] ?? array(), $template_settings ?? array(), 'grid' );
echo $entry->standard( '25px', 15 );
