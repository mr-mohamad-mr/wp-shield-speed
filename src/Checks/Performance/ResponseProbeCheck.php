<?php
/**
 * TTFB and page-weight probe.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks\Performance;

use WPShieldSpeed\Checks\AbstractCheck;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Http\HttpProbe;

/**
 * Times a loopback request to the home page and weighs its HTML. The timing
 * includes transfer, so it is an upper bound on time to first byte.
 */
final class ResponseProbeCheck extends AbstractCheck {

	public const SLOW_SECONDS      = 0.8;
	public const VERY_SLOW_SECONDS = 2.0;
	public const HEAVY_HTML_BYTES  = 300 * 1024;

	/**
	 * Constructor.
	 *
	 * @param HttpProbe $http HTTP client.
	 */
	public function __construct( private HttpProbe $http ) {
	}

	/** {@inheritDoc} */
	public function id(): string {
		return 'response_probe';
	}

	/** {@inheritDoc} */
	public function title(): string {
		return __( 'Home page response time and weight', 'wp-shield-speed' );
	}

	/** {@inheritDoc} */
	public function category(): string {
		return self::CATEGORY_PERFORMANCE;
	}

	/** {@inheritDoc} */
	public function severity(): Severity {
		return Severity::MEDIUM;
	}

	/** {@inheritDoc} */
	public function run(): CheckResult {
		$response = $this->http->get( home_url( '/' ) );
		if ( null === $response ) {
			return CheckResult::skipped( __( 'The home page could not be requested from the server itself (loopback blocked).', 'wp-shield-speed' ) );
		}

		$data = self::measure( $response->body, $response->seconds, $response->code );
		if ( $response->code >= 500 ) {
			return CheckResult::fail(
				sprintf(
					/* translators: %d: HTTP status. */
					__( 'The home page returned HTTP %d.', 'wp-shield-speed' ),
					$response->code
				),
				$data,
				Severity::HIGH
			);
		}

		$summary = sprintf(
			/* translators: 1: milliseconds, 2: HTML size, 3: scripts, 4: stylesheets, 5: images. */
			__( 'Home page answered in %1$d ms with %2$s of HTML, %3$d scripts, %4$d stylesheets and %5$d images.', 'wp-shield-speed' ),
			$data['ms'],
			size_format( $data['html_bytes'], 1 ),
			$data['scripts'],
			$data['stylesheets'],
			$data['images']
		);

		if ( $response->seconds >= self::VERY_SLOW_SECONDS ) {
			return CheckResult::fail( $summary, $data );
		}
		if ( $response->seconds >= self::SLOW_SECONDS || $data['html_bytes'] >= self::HEAVY_HTML_BYTES ) {
			return CheckResult::warn( $summary, $data, Severity::LOW );
		}
		return CheckResult::pass( $summary, $data );
	}

	/**
	 * Metrics from one response.
	 *
	 * @param string $html    Body.
	 * @param float  $seconds Time taken.
	 * @param int    $code    HTTP status.
	 * @return array{ms: int, status: int, html_bytes: int, scripts: int, stylesheets: int, images: int}
	 */
	public static function measure( string $html, float $seconds, int $code ): array {
		return array(
			'ms'          => (int) round( $seconds * 1000 ),
			'status'      => $code,
			'html_bytes'  => strlen( $html ),
			'scripts'     => (int) preg_match_all( '/<script\b[^>]*\bsrc=/i', $html ),
			'stylesheets' => (int) preg_match_all( '/<link\b[^>]*rel=["\']?stylesheet/i', $html ),
			'images'      => (int) preg_match_all( '/<img\b/i', $html ),
		);
	}
}
