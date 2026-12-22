<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Premium 1.x checked its current loop post. Ask the installed provider about
 * one document without changing the audience of a surrounding post or query.
 */
final class LegacyAccess {
	private static $checking = false;

	/** The class can stay loaded after its module is disabled. Never start it. */
	private static function provider() {
		if ( function_exists( 'siteorigin_premium_document_restricted' ) ||
			! class_exists( 'SiteOrigin_Premium_Plugin_Toggle_Visibility_Metabox', false ) ) {
			return null;
		}
		foreach ( $GLOBALS['wp_filter']['the_content']->callbacks ?? array() as $group ) {
			foreach ( $group as $listener ) {
				$callback = $listener['function'] ?? null;
				if ( is_array( $callback ) && 'content_visibility' === ( $callback[1] ?? null ) &&
					$callback[0] instanceof \SiteOrigin_Premium_Plugin_Toggle_Visibility_Metabox &&
					is_callable( array( $callback[0], 'load_meta' ) ) && is_callable( array( $callback[0], 'maybe_hide_context' ) ) ) {
					return $callback[0];
				}
			}
		}
		return null;
	}

	/**
	 * Premium 1.x reads the global post from the_content, even while core
	 * is building a different post's excerpt. Limit the workaround to an
	 * actual content gate on a widget document with that callback active.
	 */
	public static function notice( \WP_Post $host ): bool {
		if ( ! IndexPatterns::possible( $host->post_content ) || ! self::provider() || ! WidgetDocuments::withheld( $host ) ) {
			return false;
		}
		$options = get_post_meta( $host->ID, 'siteorigin_premium_meta', true );
		return 'content' === ( $options['toggle_visibility']['target'] ?? null );
	}

	/** Both ISO dates and the earlier date picker's English text are in use. */
	private static function day( $value ): int {
		if ( '' === $value ) {
			return 0;
		}
		if ( ! is_string( $value ) || strlen( $value ) > 80 || false !== strpos( $value, "\0" ) ) {
			return -1;
		}
		$parsed  = date_parse( $value );
		$offsets = $parsed['relative'] ?? array();
		// The former date control emitted the weekday name. Reject relative
		// arithmetic or an embedded clock before passing a separate time.
		unset( $offsets['weekday'] );
		if ( $parsed['error_count'] || $parsed['warning_count'] || $parsed['is_localtime'] ||
			array_filter( $offsets ) || preg_match( '/\d:\d|T\d|\b(?:noon|midnight|\d{1,2} ?[ap]m)\b/i', $value ) ||
			! checkdate( (int) $parsed['month'], (int) $parsed['day'], (int) $parsed['year'] ) ) {
			return -1;
		}
		return 10000 * $parsed['year'] + 100 * $parsed['month'] + $parsed['day'];
	}

	/** A lone boundary cannot remove a login restriction. */
	private static function schedule( $period, bool $login ): bool {
		if ( ! is_array( $period ) ) {
			return false;
		}
		$from = self::day( $period['toggle_date_from'] ?? '' );
		$to   = self::day( $period['toggle_date_to'] ?? '' );
		if ( $from < 0 || $to < 0 ) {
			return false;
		}
		foreach ( array( 'toggle_time_from', 'toggle_time_to' ) as $time ) {
			$value = $period[ $time ] ?? '';
			if ( '' !== $value && ( ! is_string( $value ) ||
				! preg_match( '/^(?:(?:[01]?\d|2[0-3]):[0-5]\d(?::[0-5]\d)?|(?:0?[1-9]|1[0-2]):[0-5]\d ?[ap]m)$/iD', $value ) ) ) {
				return false;
			}
		}
		if ( ! $from || ! $to ) {
			return $login || $from === $to;
		}
		return $from <= $to;
	}

	/** A sparse API update cannot identify the original dashboard's flat role controls. */
	private static function original( array $rule, array $advanced ): bool {
		if ( ! array_key_exists( 'siteorigin_role_policy', $rule ) ) {
			$content = $rule['content'] ?? null;
			if ( ! array_key_exists( 'user_roles', $advanced ) || ! is_array( $advanced['scheduling'] ?? null ) ||
				! is_string( $rule['redirect'] ?? null ) || ! is_array( $content ) ||
				! in_array( $content['content_type'] ?? null, array( 'text', 'builder' ), true ) ||
				! is_string( $content['message_tinymce'] ?? null ) || ! array_key_exists( 'message_builder', $content ) ) {
				return false;
			}
		} elseif ( 'original' !== $rule['siteorigin_role_policy'] ) {
			return false;
		}
		$roles = $advanced['user_roles'] ?? null;
		if ( ! is_array( $roles ) ) {
			return is_string( $roles ) || null === $roles || false === $roles;
		}
		foreach ( $roles as $key => $role ) {
			if ( ! is_int( $key ) || ! is_string( $role ) || '' === trim( $role ) ) {
				return false;
			}
		}
		return true;
	}

	private static function supported( $rule ): bool {
		if ( ! is_array( $rule ) || ! in_array( $rule['target'] ?? null, array( 'page', 'content' ), true ) ) {
			return false;
		}
		$action  = $rule['action'] ?? null;
		$login   = in_array( $action, array( 'disable_logged_in', 'disable_logged_out' ), true );
		$options = $rule['advanced'] ?? array();
		if ( ! is_array( $options ) || ! self::schedule( $options['scheduling'] ?? array(), $login ) ) {
			return false;
		}
		if ( $login ) {
			return true;
		}
		if ( 'show' === $action && empty( $options['user_roles'] ) ) {
			return ! empty( $options['scheduling']['toggle_date_from'] );
		}
		return in_array( $action, array( 'show', 'disabled' ), true ) && self::original( $rule, $options );
	}

	public static function canRead( \WP_Post $document ): bool {
		if ( self::$checking || Indexing::shared() ) {
			return false;
		}
		$active = self::provider();
		if ( ! $active ) {
			return false;
		}
		$scope          = new DocumentScope();
		$loop           = $GLOBALS['post'] ?? null;
		$had_loop       = array_key_exists( 'post', $GLOBALS );
		self::$checking = true;
		try {
			$record  = get_post_meta( $document->ID, 'siteorigin_premium_meta', true );
			$options = is_array( $record ) ? ( $record['toggle_visibility'] ?? null ) : null;
			if ( ! is_array( $options ) || ! $scope->current() ||
				! in_array( $options['target'] ?? null, array( 'page', 'content' ), true ) ||
				! is_string( $options['status'] ?? $options['action'] ?? null ) ) {
				return false;
			}
			if ( isset( $options['status'] ) ) {
				foreach ( array( 'toggle_user_roles_data', 'toggle_scheduling_data' ) as $field ) {
					if ( isset( $options[ $field ] ) && ! is_array( $options[ $field ] ) ) {
						return false;
					}
				}
			}
			$GLOBALS['post']     = $document;
			$reader              = clone $active;
			$reader->premiumMeta = array();
			$reader->load_meta();
			$rule = $reader->premiumMeta;
			return self::supported( $rule ) && $scope->current() &&
				false === $reader->maybe_hide_context( $rule['target'] ) &&
				$scope->current() && self::provider() === $active;
		} finally {
			if ( $had_loop ) {
				$GLOBALS['post'] = $loop;
			} else {
				unset( $GLOBALS['post'] );
			}
			self::$checking = false;
			$scope->restore();
		}
	}
}
