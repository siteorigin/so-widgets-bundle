<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Stop a reviewed operation when a callback leaves the requesting site or account. */
final class DocumentScope {
	private $site;
	private $account;
	private $stack;
	private $prefix;

	public function __construct() {
		global $wpdb;
		$this->site    = (int) get_current_blog_id();
		$this->account = get_current_user_id();
		$this->stack   = self::stack();
		$this->prefix  = $wpdb->prefix;
	}

	public function site(): int {
		return $this->site;
	}

	public function account(): int {
		return $this->account;
	}

	private static function stack(): array {
		return array_values( (array) ( $GLOBALS['_wp_switched_stack'] ?? array() ) );
	}

	public function sameSite(): bool {
		global $wpdb;
		return $this->site === (int) get_current_blog_id() && $this->prefix === $wpdb->prefix && $this->stack === self::stack();
	}

	public function current(): bool {
		return $this->account === get_current_user_id() && $this->sameSite();
	}

	public function check() {
		if ( ! $this->current() ) {
			throw new DocumentDrift();
		}
	}

	/** Unwind only new switches from this exact site. Never impersonate an earlier account. */
	public function restore(): bool {
		$before = count( $this->stack );
		$stack  = self::stack();
		while ( count( $stack ) > $before && $this->stack === array_slice( $stack, 0, $before ) && $this->site === (int) $stack[ $before ] ) {
			$depth = count( $stack );
			if ( ! restore_current_blog() ) {
				break;
			}
			$stack = self::stack();
			if ( count( $stack ) !== $depth - 1 ) {
				break;
			}
		}
		return $this->sameSite();
	}

	/** A read-only review may return only records for its initiating account and site. */
	public static function review( callable $reader, $unavailable ) {
		$scope = new self();
		try {
			$result = $reader( $scope );
			return $scope->current() ? $result : $unavailable;
		} finally {
			$scope->restore();
		}
	}

	/** A single CLI command can process several selected posts and pages. */
	public function continueBatch() {
		if ( ! $this->current() ) {
			$this->restore();
			\WP_CLI::error( 'The active site or account changed. Review the remaining documents again.' );
		}
	}

	/** Check the context again after extension callbacks, immediately before a WordPress write. */
	public function store( $hook, callable $matches, callable $write, bool $cleanup = false, $permitted = null ) {
		global $wpdb;
		$update = in_array( $hook, array( 'pre_post_update', 'update_post_meta' ), true );
		$table  = in_array( $hook, array( 'pre_post_update', 'wp_insert_post_data' ), true ) ? 'posts' : ( in_array( $hook, array( 'add_post_meta', 'update_post_meta' ), true ) ? 'postmeta' : 'options' );
		$origin = $wpdb->$table;
		$drift  = false;
		$base   = $GLOBALS['wp_current_filter'] ?? array();
		$frame  = array_merge( $base, array( $hook ) );
		$query  = array_merge( $base, array( 'query' ) );
		$guard  = function ( $first, ...$rest ) use ( $matches, $cleanup, $frame, $permitted, &$drift ) {
			// Nested extension saves have their own hook stack and site.
			if ( $frame === $GLOBALS['wp_current_filter'] && $matches( $first, ...$rest ) ) {
				if ( $permitted && ( ! $this->current() || ! $permitted() ) ) {
					$drift = true;
				}
				$drift = $drift || ! ( $cleanup ? $this->sameSite() : $this->current() );
			}
			return $first;
		};
		// Throwing inside a WordPress hook leaves its global and per-hook
		// recursion stacks open. Signal the failure to the core write first,
		// then report it once control has returned from the WordPress API.
		$operation = $update ? 'UPDATE' : ( 'delete_option' === $hook ? 'DELETE\s+FROM' : 'INSERT\s+INTO' );
		$reject    = static function ( $sql ) use ( &$drift, $operation, $table, $origin, $query ) {
			global $wpdb;
			if ( ! $drift || $query !== $GLOBALS['wp_current_filter'] ) {
				return $sql;
			}
			$tables = preg_quote( $origin, '~' ) . '|' . preg_quote( $wpdb->$table, '~' );
			return preg_match( '~^\s*' . $operation . '\s+`?(?:' . $tables . ')\b~i', $sql ) ? '' : $sql;
		};
		add_filter( $hook, $guard, PHP_INT_MAX, 4 );
		add_filter( 'query', $reject, PHP_INT_MAX );
		try {
			$result = $write();
		} finally {
			remove_filter( 'query', $reject, PHP_INT_MAX );
			remove_filter( $hook, $guard, PHP_INT_MAX );
		}
		if ( $drift ) {
			throw new DocumentDrift();
		}
		return $result;
	}
}

final class DocumentDrift extends \RuntimeException {}
