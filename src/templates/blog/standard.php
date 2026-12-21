<?php
defined( 'ABSPATH' ) || exit;

$entry = new \SiteOrigin\Widgets\BlogEntry( get_post(), $settings, $instance['design'] ?? array(), $template_settings ?? array(), 'standard' );
echo $entry->standard( '25px 30px 38px', 20 );
