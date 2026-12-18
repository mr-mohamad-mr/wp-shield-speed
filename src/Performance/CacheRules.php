<?php
/**
 * Decides whether a request may be served from or stored in the page cache.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Performance;

/**
 * Pure rules over the raw request, so they can run before WordPress loads
 * the current user and are easy to test.
 */
final class CacheRules {

	/**
	 * Cookies that mean the visitor sees personalised output.
	 */
	public const BYPASS_COOKIES = array(
		'wordpress_logged_in_',
		'wordpress_sec_',
		'wp-postpass_',
		'comment_author_',
		'woocommerce_items_in_cart',
		'woocommerce_cart_hash',
		'wp_woocommerce_session_',
		'edd_items_in_cart',
		'wpss_nocache',
	);

	/**
	 * Paths that are never cached.
	 */
	public const BYPASS_PATHS = array( '/wp-admin', '/wp-login.php', '/wp-json', '/xmlrpc.php', '/wp-cron.php', '/wp-comments-post.php', '/feed', '/wc-api' );

	/**
	 * Query args that do not change output (marketing tags).
	 */
	public const IGNORED_QUERY_ARGS = array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'fbclid', 'gclid', 'msclkid', 'mc_cid', 'mc_eid' );

	/**
	 * Why a request must bypass the cache, or null when it is cacheable.
	 *
	 * @param array<string, mixed> $server        $_SERVER.
	 * @param array<string, mixed> $cookies       $_COOKIE.
	 * @param array<string, mixed> $query         $_GET.
	 * @param string[]             $exclude_paths User exclusions (prefixes, * wildcards allowed).
	 */
	public static function bypass_reason( array $server, array $cookies, array $query, array $exclude_paths ): ?string {
		$method = strtoupper( (string) ( $server['REQUEST_METHOD'] ?? 'GET' ) );
		if ( 'GET' !== $method && 'HEAD' !== $method ) {
			return 'method';
		}

		foreach ( array_keys( $cookies ) as $name ) {
			foreach ( self::BYPASS_COOKIES as $prefix ) {
				if ( str_starts_with( (string) $name, $prefix ) ) {
					return 'cookie';
				}
			}
		}

		if ( array() !== array_diff( array_map( 'strval', array_keys( $query ) ), self::IGNORED_QUERY_ARGS ) ) {
			return 'query';
		}

		$path = self::path( $server );
		if ( null === $path ) {
			return 'path';
		}

		foreach ( self::BYPASS_PATHS as $prefix ) {
			if ( str_starts_with( $path, $prefix ) ) {
				return 'path';
			}
		}
		if ( 1 === preg_match( '#/feed/?$|\.(xml|txt|php)$#i', $path ) ) {
			return 'path';
		}

		foreach ( $exclude_paths as $pattern ) {
			$pattern = '/' . ltrim( (string) $pattern, '/' );
			if ( str_contains( $pattern, '*' ) ? fnmatch( $pattern, $path ) : str_starts_with( $path, rtrim( $pattern, '/' ) ) ) {
				return 'excluded';
			}
		}

		return null;
	}

	/**
	 * Normalised request path, or null when invalid.
	 *
	 * @param array<string, mixed> $server $_SERVER.
	 */
	public static function path( array $server ): ?string {
		$uri  = (string) ( $server['REQUEST_URI'] ?? '/' );
		$path = wp_parse_url( $uri, PHP_URL_PATH );
		if ( false === $path ) {
			return null;
		}
		if ( ! is_string( $path ) || '' === $path ) {
			return '/';
		}
		return str_contains( $path, '..' ) ? null : $path;
	}

	/**
	 * `Server-Timing` metric describing what the page cache did with this request.
	 *
	 * Lets anyone measure the cache from the outside (`curl -D -`, browser dev tools,
	 * WordPress Performance Lab tooling) without a profiler: `wpss-cache;desc="hit";dur=3.1`.
	 *
	 * @param string     $state      hit, miss or bypass (any other characters are dropped).
	 * @param float|null $elapsed_ms Milliseconds since the request started, when known.
	 */
	public static function server_timing( string $state, ?float $elapsed_ms ): string {
		$state  = strtolower( (string) preg_replace( '/[^A-Za-z-]/', '', $state ) );
		$metric = 'wpss-cache;desc="' . ( '' === $state ? 'unknown' : $state ) . '"';
		if ( null !== $elapsed_ms && is_finite( $elapsed_ms ) && $elapsed_ms >= 0 ) {
			$metric .= ';dur=' . number_format( $elapsed_ms, 1, '.', '' );
		}
		return $metric;
	}

	/**
	 * Milliseconds since the request started, from REQUEST_TIME_FLOAT.
	 *
	 * @param array<string, mixed> $server $_SERVER.
	 * @param float                $now    microtime( true ).
	 */
	public static function elapsed_ms( array $server, float $now ): ?float {
		$start = $server['REQUEST_TIME_FLOAT'] ?? null;
		if ( ! is_numeric( $start ) || (float) $start <= 0 || (float) $start > $now ) {
			return null;
		}
		return ( $now - (float) $start ) * 1000;
	}
}
