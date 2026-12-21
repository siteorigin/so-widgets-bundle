<?php
/**
 * Public include used by carousel themes that decorate the default item list.
 */
defined( 'ABSPATH' ) || exit;

echo \SiteOrigin\Widgets\CarouselTheme::builtin(
	'post-carousel',
	(array) ( $settings ?? array() ),
	(array) ( $instance ?? array() ),
	$this ?? null
);
