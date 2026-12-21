<?php
/**
 * Prepare one namespaced, licensed PHP dependency. The plugin does not load
 * Composer's application-level autoloader on a shared WordPress site.
 */
if ( PHP_SAPI !== 'cli' ) {
	exit;
}
$root        = dirname( __DIR__ );
$vendor      = $root . '/vendor/erusev/parsedown/';
$destination = $root . '/runtime/parsedown/';
$digests     = array(
	'Parsedown.php' => '34075a6f176841dbb91ca6a26ac7455b5bb576e368cfadb8249edb79d67b1a06',
	'LICENSE.txt'   => 'd76b34cb4a026e7d8f9e13e2c4e56e985bff8749659c90456d13bea99713a1bc',
);
if ( ! is_dir( $destination ) && ! mkdir( $destination, 0755, true ) && ! is_dir( $destination ) ) {
	throw new RuntimeException( 'Cannot prepare the local Markdown directory.' );
}
foreach ( $digests as $file => $digest ) {
	if ( ! is_file( $vendor . $file ) || hash_file( 'sha256', $vendor . $file ) !== $digest ) {
		throw new RuntimeException( 'Install the locked Parsedown 1.8.0 package with composer install before packaging.' );
	}
	$source = file_get_contents( $vendor . $file );
	if ( $file === 'Parsedown.php' ) {
		$namespace = "<?php\nnamespace SiteOrigin\\Widgets\\Vendor;\n";
		$source    = $namespace . substr( $source, strlen( '<?php' ) );
	}
	if ( file_put_contents( $destination . $file, $source ) !== strlen( $source ) ) {
		throw new RuntimeException( 'Cannot write the local Markdown files.' );
	}
}
