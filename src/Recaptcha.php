<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Keep the site key, server credential and verification policy on the same version. */
final class Recaptcha {
	public static function version( array $settings ): string {
		$choice = $settings['use_captcha'] ?? '';
		if ( true === $choice ) {
			return 'v2';
		}
		return in_array( $choice, array( 'v2', 'v3' ), true ) ? $choice : '';
	}

	private static function secret( array $settings ): string {
		$version = self::version( $settings );
		if ( '' === $version ) {
			return '';
		}
		$suffix = 'v3' === $version ? '_v3' : '';
		$site   = trim( Values::text( $settings[ 'site_key' . $suffix ] ?? '' ) );
		if ( '' === $site ) {
			return '';
		}
		// A key store receives only the version and public key. Its return
		// value stays here, separate from the saved widget and template.
		$managed = apply_filters( 'siteorigin_widgets_contact_recaptcha_secret', null, $site, $version );
		return trim( Values::text( $managed ?? $settings[ 'secret_key' . $suffix ] ?? '' ) );
	}

	public static function enabled( array $settings ): bool {
		return '' !== self::secret( $settings );
	}

	public static function verify( array $settings, string $answer ): bool {
		if ( '' === trim( $answer ) ) {
			return false;
		}
		$secret = self::secret( $settings );
		if ( '' === $secret ) {
			return false;
		}
		$response = wp_safe_remote_post(
			'https://www.google.com/recaptcha/api/siteverify',
			array(
				'timeout'             => 6,
				'redirection'         => 0,
				'limit_response_size' => 16384,
				'body'                => array(
					'secret'   => $secret,
					'response' => $answer,
				),
			)
		);
		if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return false;
		}
		$result = Values::data( wp_remote_retrieve_body( $response ) );
		if ( true !== ( $result['success'] ?? false ) ) {
			return false;
		}
		if ( 'v3' !== self::version( $settings ) ) {
			return true;
		}
		$score = $result['score'] ?? null;
		if ( 'sowb_contact' !== ( $result['action'] ?? '' ) || ! is_numeric( $score ) ) {
			return false;
		}
		$threshold = Values::number( apply_filters( 'siteorigin_widgets_contact_recaptcha_threshold', 0.5 ), 0, 1, 0.5 );
		return $score >= $threshold && $score <= 1;
	}
}
