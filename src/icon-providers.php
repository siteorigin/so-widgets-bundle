<?php
/** Named callbacks retained for themes that inspect or detach a bundled family. */

use SiteOrigin\Widgets\Icons;

defined( 'ABSPATH' ) || exit;

function siteorigin_widgets_icons_fontawesome_filter( $icons ) {
	return Icons::provide( 'fontawesome', 'icons', $icons );
}

function siteorigin_widgets_icons_materialicons_filter( $icons ) {
	return Icons::provide( 'materialicons', 'icons', $icons );
}

function siteorigin_widgets_icons_genericons_filter( $icons ) {
	return Icons::provide( 'genericons', 'icons', $icons );
}

function siteorigin_widgets_icons_elegantline_filter( $icons ) {
	return Icons::provide( 'elegantline', 'icons', $icons );
}

function siteorigin_widgets_icons_typicons_filter( $icons ) {
	return Icons::provide( 'typicons', 'icons', $icons );
}

function siteorigin_widgets_icons_icomoon_filter( $icons ) {
	return Icons::provide( 'icomoon', 'icons', $icons );
}

function siteorigin_widgets_icons_ionicons_filter( $icons ) {
	return Icons::provide( 'ionicons', 'icons', $icons );
}

function siteorigin_widgets_icon_styles_fontawesome_filter( $styles ) {
	return Icons::provide( 'fontawesome', 'styles', $styles );
}

function siteorigin_widgets_icon_styles_materialicons_filter( $styles ) {
	return Icons::provide( 'materialicons', 'styles', $styles );
}
