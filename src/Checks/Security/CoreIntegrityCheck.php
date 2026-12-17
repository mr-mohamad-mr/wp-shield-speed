<?php
/**
 * Core file integrity check.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks\Security;

use WPShieldSpeed\Checks\AbstractCheck;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Http\HttpProbe;

/**
 * Compares core files with the official MD5 checksums from the free
 * api.wordpress.org checksums endpoint (no API key).
 */
final class CoreIntegrityCheck extends AbstractCheck {

	public const API          = 'https://api.wordpress.org/core/checksums/1.0/';
	public const REPORT_LIMIT = 50;

	/**
	 * Constructor.
	 *
	 * @param HttpProbe $http HTTP client.
	 * @param string    $root WordPress root (ABSPATH).
	 */
	public function __construct( private HttpProbe $http, private string $root ) {
	}

	/** {@inheritDoc} */
	public function id(): string {
		return 'core_integrity';
	}

	/** {@inheritDoc} */
	public function title(): string {
		return __( 'Core file integrity', 'wp-shield-speed' );
	}

	/** {@inheritDoc} */
	public function severity(): Severity {
		return Severity::HIGH;
	}

	/** {@inheritDoc} */
	public function run(): CheckResult {
		$version   = (string) get_bloginfo( 'version' );
		$checksums = $this->checksums( $version, (string) get_locale() );

		if ( null === $checksums ) {
			return CheckResult::skipped(
				sprintf(
					/* translators: %s: WordPress version. */
					__( 'Official checksums for WordPress %s could not be downloaded.', 'wp-shield-speed' ),
					$version
				)
			);
		}

		$root     = rtrim( $this->root, '/' ) . '/';
		$modified = array();
		$missing  = array();
		$checked  = 0;

		foreach ( $checksums as $file => $md5 ) {
			$file = (string) $file;
			// wp-content holds user-editable defaults (themes, plugins, readme), not core code.
			if ( str_starts_with( $file, 'wp-content/' ) ) {
				continue;
			}
			$path = $root . $file;
			if ( ! file_exists( $path ) ) {
				$missing[] = $file;
				continue;
			}
			++$checked;
			if ( md5_file( $path ) !== $md5 ) {
				$modified[] = $file;
			}
		}

		$data = array(
			'version'  => $version,
			'checked'  => $checked,
			'modified' => array_slice( $modified, 0, self::REPORT_LIMIT ),
			'missing'  => array_slice( $missing, 0, self::REPORT_LIMIT ),
			'counts'   => array(
				'modified' => count( $modified ),
				'missing'  => count( $missing ),
			),
		);

		if ( array() !== $modified ) {
			return CheckResult::fail(
				sprintf(
					/* translators: %d: number of files. */
					_n( '%d core file differs from the official release. Reinstall WordPress from Dashboard > Updates.', '%d core files differ from the official release. Reinstall WordPress from Dashboard > Updates.', count( $modified ), 'wp-shield-speed' ),
					count( $modified )
				),
				$data,
				Severity::CRITICAL
			);
		}

		if ( array() !== $missing ) {
			return CheckResult::warn(
				sprintf(
					/* translators: %d: number of files. */
					_n( '%d core file is missing.', '%d core files are missing.', count( $missing ), 'wp-shield-speed' ),
					count( $missing )
				),
				$data,
				Severity::MEDIUM
			);
		}

		return CheckResult::pass(
			sprintf(
				/* translators: %d: number of files. */
				__( 'All %d core files match the official checksums.', 'wp-shield-speed' ),
				$checked
			),
			$data
		);
	}

	/**
	 * Checksums for a release, cached for a day; falls back to en_US.
	 *
	 * @param string $version WordPress version.
	 * @param string $locale  Site locale.
	 * @return array<string, string>|null
	 */
	private function checksums( string $version, string $locale ): ?array {
		$key    = 'wpss_core_sums_' . md5( $version . '|' . $locale );
		$cached = get_site_transient( $key );
		if ( is_array( $cached ) && array() !== $cached ) {
			return $cached;
		}

		$sums = null;
		foreach ( array_unique( array( $locale, 'en_US' ) ) as $try ) {
			$data = $this->http->json(
				add_query_arg(
					array(
						'version' => rawurlencode( $version ),
						'locale'  => rawurlencode( $try ),
					),
					self::API
				)
			);
			if ( is_array( $data ) && isset( $data['checksums'] ) && is_array( $data['checksums'] ) && array() !== $data['checksums'] ) {
				$sums = $data['checksums'];
				// Some API answers nest by version.
				if ( isset( $sums[ $version ] ) && is_array( $sums[ $version ] ) ) {
					$sums = $sums[ $version ];
				}
				break;
			}
		}

		if ( null === $sums ) {
			return null;
		}

		$sums = array_map( 'strval', $sums );
		set_site_transient( $key, $sums, DAY_IN_SECONDS );
		return $sums;
	}
}
