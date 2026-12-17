<?php
/**
 * Normalised HTTP response.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Http;

/**
 * Status, lower-cased headers, body and wall-clock time of one request.
 */
final class ProbeResponse {

	/**
	 * Constructor.
	 *
	 * @param int                   $code    HTTP status.
	 * @param array<string, string> $headers Headers keyed by lower-case name.
	 * @param string                $body    Body.
	 * @param float                 $seconds Time taken.
	 */
	public function __construct(
		public readonly int $code,
		public readonly array $headers,
		public readonly string $body,
		public readonly float $seconds
	) {
	}

	/**
	 * Header value or null.
	 *
	 * @param string $name Header name (any case).
	 */
	public function header( string $name ): ?string {
		return $this->headers[ strtolower( $name ) ] ?? null;
	}
}
