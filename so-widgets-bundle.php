<?php
/**
 * Plugin Name: SiteOrigin Widgets Bundle
 * Plugin URI: https://siteorigin.com/widgets-bundle/
 * Description: Create content with 28 SiteOrigin blocks and widgets in WordPress and Page Builder.
 * Version: 2.0.0
 * Author: SiteOrigin
 * Author URI: https://siteorigin.com/
 * Requires at least: 6.6
 * Requires PHP: 7.0
 * License: GPL-3.0-or-later
 * Text Domain: so-widgets-bundle
 */

defined( 'ABSPATH' ) || exit;

define( 'SOW_BUNDLE_VERSION', '2.0.0' );
define( 'SOW_BUNDLE_BASE_FILE', __FILE__ );
define( 'SOW_BUNDLE_DIR', __DIR__ . '/' );
defined( 'SOW_BUNDLE_JS_SUFFIX' ) || define( 'SOW_BUNDLE_JS_SUFFIX', '' );
defined( 'SITEORIGIN_WIDGETS_ICONS' ) || define( 'SITEORIGIN_WIDGETS_ICONS', true );

if ( is_multisite() && ! class_exists( SiteOrigin\Shared\NetworkSites::class, false ) ) {
	require_once __DIR__ . '/src/NetworkSites.php';
	SiteOrigin\Shared\NetworkSites::listen();
}

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'SiteOrigin\\Widgets\\';
		if ( strpos( $class, $prefix ) !== 0 ) {
			return;
		}
		$local = substr( $class, strlen( $prefix ) );
		if ( ! preg_match( '/^[A-Za-z_][A-Za-z_0-9]*(?:\\\\[A-Za-z_][A-Za-z_0-9]*)*$/D', $local ) ) {
			return;
		}
		$file = SOW_BUNDLE_DIR . 'src/' . str_replace( '\\', '/', $local ) . '.php';
		if ( is_file( $file ) ) {
			require_once $file;
		}
	}
);

require_once SOW_BUNDLE_DIR . 'src/functions.php';
require_once SOW_BUNDLE_DIR . 'src/Widget.php';
require_once SOW_BUNDLE_DIR . 'src/Fields.php';
require_once SOW_BUNDLE_DIR . 'src/ImageShapes.php';
require_once SOW_BUNDLE_DIR . 'src/FieldFactory.php';
require_once SOW_BUNDLE_DIR . 'src/MetaBox.php';
require_once SOW_BUNDLE_DIR . 'src/Video.php';
require_once SOW_BUNDLE_DIR . 'src/BuiltinWidgets.php';
require_once SOW_BUNDLE_DIR . 'src/Actions.php';
require_once SOW_BUNDLE_DIR . 'src/BundleAdmin.php';
require_once SOW_BUNDLE_DIR . 'src/Bundle.php';

require_once SOW_BUNDLE_DIR . 'src/WidgetDescriber.php';
require_once SOW_BUNDLE_DIR . 'src/Abilities.php';
require_once SOW_BUNDLE_DIR . 'src/BlockData.php';
require_once SOW_BUNDLE_DIR . 'src/BlockAbilities.php';

require_once SOW_BUNDLE_DIR . 'src/Resource.php';
require_once SOW_BUNDLE_DIR . 'src/WidgetBlock.php';
require_once SOW_BUNDLE_DIR . 'src/Compatibility.php';
require_once SOW_BUNDLE_DIR . 'src/WPBakery.php';
SiteOrigin_Widgets_Bundle_Visual_Composer::single();

SiteOrigin_Widget_Field_Class_Loader::single();
SiteOrigin_Widget_Image_Shapes::single();
add_action( 'init', 'siteorigin_widgets_load_meta_box_manager' );
SiteOrigin_Widgets_Bundle::single();
SiteOrigin_Widgets_Bundle_Actions::register();
SiteOrigin_Widgets_Rest_Routes::single();
SiteOrigin_Widgets_Bundle_Widget_Block::single();
SiteOrigin_Widgets_Bundle_Compatibility::single();
SiteOrigin\Widgets\RollbackTools::register();
SiteOrigin\Widgets\SavedCopies::register();
SiteOrigin_Widgets_Abilities::single();
SiteOrigin_Widgets_Block_Abilities::single();
SiteOrigin_Widgets_Bundle_AI_Exposure::single();

if ( ! class_exists( SiteOrigin\Shared\SidebarRecovery::class, false ) ) {
	require_once __DIR__ . '/src/SidebarRecovery.php';
}
require_once __DIR__ . '/src/SidebarProviders.php';
SiteOrigin\Widgets\SidebarProviders::register();

if ( is_admin() && ! class_exists( 'SiteOrigin_Installer' ) ) {
	require_once __DIR__ . '/src/Installer/Loader.php';
}
