<?php
defined( 'ABSPATH' ) || exit;

// Legacy AJAX consumers can call this template independently of the Blog loop.
if ( ! \SiteOrigin\Widgets\Queries::visible( get_post() ) ) {
	return;
}
$entry = new \SiteOrigin\Widgets\BlogEntry( get_post(), $settings, $instance['design'] ?? array(), $template_settings ?? array(), 'masonry' );
echo $entry->standard( '25px', 15, true );
