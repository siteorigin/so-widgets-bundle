<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Let WordPress identify uploaded Lottie data using its normal MIME and upload checks. */
final class LottieFiles {
	private static $checking_other_providers = false;

	public static function register() {
		// Multisite and third-party restrictions still get the final choice.
		add_filter( 'upload_mimes', array( self::class, 'types' ), 8, 2 );
		add_filter( 'wp_handle_upload_prefilter', array( self::class, 'inspect' ) );
		add_filter( 'wp_handle_sideload_prefilter', array( self::class, 'inspect' ) );
	}

	public static function types( $types, $user = null ) {
		if ( self::$checking_other_providers || ! is_array( $types ) || empty( $types ) || ! self::available( $user ) ) {
			return $types;
		}
		$format = wp_check_filetype( 'motion.json', $types );
		if ( ! $format['ext'] ) {
			$types['json'] = 'application/json';
		}
		return $types;
	}

	private static function available( $user ): bool {
		$allowed = $user ? user_can( $user, 'upload_files' ) : current_user_can( 'upload_files' );
		return $allowed && ! empty( \SiteOrigin_Widgets_Bundle::single()->get_active_widgets()['lottie-player'] );
	}

	/** Other plugins may already allow JSON for unrelated uses. Do not limit their uploads. */
	private static function externalProvider(): bool {
		self::$checking_other_providers = true;
		try {
			$format = wp_check_filetype( 'motion.json' );
			return $format['ext'] === 'json';
		} finally {
			self::$checking_other_providers = false;
		}
	}

	public static function inspect( $file ) {
		if ( ! empty( $file['error'] ) || strtolower( pathinfo( Values::text( $file['name'] ?? '' ), PATHINFO_EXTENSION ) ) !== 'json' ||
			! self::available( null ) || self::externalProvider() ) {
			return $file;
		}
		$path = Values::text( $file['tmp_name'] ?? '' );
		if ( ! $path || wp_is_stream( $path ) || ! is_file( $path ) || ! is_readable( $path ) ) {
			$file['error'] = __( 'WordPress could not read the animation file.', 'so-widgets-bundle' );
			return $file;
		}
		// Bound decoding before loading the document into PHP memory.
		if ( filesize( $path ) > 8 * MB_IN_BYTES ) {
			$file['error'] = __( 'Choose a Lottie animation up to 8 MB.', 'so-widgets-bundle' );
			return $file;
		}
		$data = json_decode( file_get_contents( $path ), false, 128 );
		if ( ! self::animation( $data ) ) {
			$file['error'] = __( 'Choose a Lottie JSON file with a frame rate, dimensions and layers.', 'so-widgets-bundle' );
		}
		return $file;
	}

	private static function animation( $data ): bool {
		if ( ! is_object( $data ) || ! isset( $data->layers ) || ! is_array( $data->layers ) ) {
			return false;
		}
		foreach ( array( 'w', 'h', 'fr', 'ip', 'op' ) as $key ) {
			if ( ! isset( $data->$key ) || ! is_numeric( $data->$key ) || ! is_finite( (float) $data->$key ) ) {
				return false;
			}
		}
		return $data->w > 0 && $data->h > 0 && $data->fr > 0 && $data->op > $data->ip;
	}
}
