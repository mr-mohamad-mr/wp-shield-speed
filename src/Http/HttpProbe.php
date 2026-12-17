<?php
/**
 * Thin wrapper around the WordPress HTTP API.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Http;

/**
 * Fetches URLs and returns a plain, already-normalised response so checks
 * can be unit tested without the HTTP API.
 */
class HttpProbe {

	/**
	 * Fetch a URL.
	 *
	 * @param string               $url  Absolute URL.
	 * @param array<string, mixed> $args Extra wp_remote_request() arguments.
	 * @return ProbeResponse|null Null when the request failed at transport level.
	 */
	public function get( string $url, array $args = array() ): ?ProbeResponse {
		$args = array_merge(
			array(
				'timeout'     => 10,
				'redirection' => 3,
				// Loopback requests to self-signed local sites should still work.
				'sslverify'   => (bool) apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
				'headers'     => array( 'Cache-Control' => 'no-cache' ),
				'user-agent'  => 'WP-Shield-Speed/' . ( defined( 'WPSS_VERSION' ) ? WPSS_VERSION : 'dev' ),
			),
			$args
		);

		$start    = microtime( true );
		$response = wp_remote_get( $url, $args );
		$seconds  = microtime( true ) - $start;

		if ( is_wp_error( $response ) || ! is_array( $response ) ) {
			return null;
		}

		$headers = array();
		$raw     = wp_remote_retrieve_headers( $response );
		if ( is_object( $raw ) && method_exists( $raw, 'getAll' ) ) {
			$raw = $raw->getAll();
		}
		if ( is_iterable( $raw ) ) {
			foreach ( $raw as $name => $value ) {
				$headers[ strtolower( (string) $name ) ] = is_array( $value ) ? implode( ', ', $value ) : (string) $value;
			}
		}

		return new ProbeResponse(
			(int) wp_remote_retrieve_response_code( $response ),
			$headers,
			(string) wp_remote_retrieve_body( $response ),
			$seconds
		);
	}

	/**
	 * Fetch and decode a JSON document.
	 *
	 * @param string $url Absolute URL.
	 * @return array<mixed>|null Null on transport error, non-200 or invalid JSON.
	 */
	public function json( string $url ): ?array {
		$response = $this->get( $url, array( 'sslverify' => true ) );
		if ( null === $response || 200 !== $response->code ) {
			return null;
		}
		$data = json_decode( $response->body, true );
		return is_array( $data ) ? $data : null;
	}
}
