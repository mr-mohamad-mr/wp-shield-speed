<?php
/**
 * Scripted HTTP client.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Doubles;

use WPShieldSpeed\Http\HttpProbe;
use WPShieldSpeed\Http\ProbeResponse;

/**
 * Returns canned responses by URL prefix and records requests.
 */
final class FakeHttpProbe extends HttpProbe {

	/**
	 * Requested URLs.
	 *
	 * @var list<string>
	 */
	public array $requests = array();

	/**
	 * Constructor.
	 *
	 * @param array<string, ProbeResponse|null> $responses URL prefix => response (null = transport error).
	 * @param array<string, array|null>         $json      URL prefix => decoded JSON.
	 */
	public function __construct( public array $responses = array(), public array $json = array() ) {
	}

	public function get( string $url, array $args = array() ): ?ProbeResponse {
		$this->requests[] = $url;
		foreach ( $this->responses as $prefix => $response ) {
			if ( str_starts_with( $url, $prefix ) ) {
				return $response;
			}
		}
		return null;
	}

	public function json( string $url ): ?array {
		$this->requests[] = $url;
		foreach ( $this->json as $needle => $data ) {
			if ( str_contains( $url, $needle ) ) {
				return $data;
			}
		}
		return null;
	}
}
