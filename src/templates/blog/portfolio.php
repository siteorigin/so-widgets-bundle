<?php
defined( 'ABSPATH' ) || exit;

$entry = new \SiteOrigin\Widgets\BlogEntry( get_post(), $settings, $instance['design'] ?? array(), $template_settings ?? array(), 'portfolio' );
echo $entry->portfolio();
