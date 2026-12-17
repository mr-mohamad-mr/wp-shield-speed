<?php
/**
 * File permission check.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks\Security;

use WPShieldSpeed\Checks\AbstractCheck;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\Severity;

/**
 * Flags world-writable core paths and a world-readable wp-config.php.
 * Advisory only: changing modes from PHP can lock a site out on some hosts.
 */
final class FilePermissionsCheck extends AbstractCheck {

	/**
	 * Constructor.
	 *
	 * @param string      $root        WordPress root (ABSPATH).
	 * @param string      $content_dir wp-content directory.
	 * @param string|null $config      Path to wp-config.php, or null to locate it.
	 */
	public function __construct( private string $root, private string $content_dir, private ?string $config = null ) {
	}

	/** {@inheritDoc} */
	public function id(): string {
		return 'file_permissions';
	}

	/** {@inheritDoc} */
	public function title(): string {
		return __( 'File permissions', 'wp-shield-speed' );
	}

	/** {@inheritDoc} */
	public function severity(): Severity {
		return Severity::HIGH;
	}

	/** {@inheritDoc} */
	public function run(): CheckResult {
		if ( '\\' === DIRECTORY_SEPARATOR ) {
			return CheckResult::skipped( __( 'Unix permissions do not apply on Windows servers.', 'wp-shield-speed' ) );
		}

		$config = $this->config ?? $this->locate_config();
		$root   = rtrim( $this->root, '/' );

		$writable = array();
		$paths    = array_filter(
			array(
				'wp-config.php' => $config,
				'.htaccess'     => $root . '/.htaccess',
				'index.php'     => $root . '/index.php',
				'wp-admin'      => $root . '/wp-admin',
				'wp-includes'   => $root . '/wp-includes',
				'wp-content'    => rtrim( $this->content_dir, '/' ),
			)
		);
		foreach ( $paths as $label => $path ) {
			$mode = self::mode( $path );
			if ( null !== $mode && ( $mode & 0002 ) ) {
				$writable[ $label ] = sprintf( '%04o', $mode );
			}
		}

		$config_mode = null !== $config ? self::mode( $config ) : null;
		$data        = array(
			'world_writable' => $writable,
			'wp_config_mode' => null !== $config_mode ? sprintf( '%04o', $config_mode ) : null,
		);

		if ( array() !== $writable ) {
			return CheckResult::fail(
				sprintf(
					/* translators: %s: comma-separated paths. */
					__( 'World-writable paths let any account on the server change your site: %s. Use 644 for files and 755 for folders.', 'wp-shield-speed' ),
					implode( ', ', array_keys( $writable ) )
				),
				$data
			);
		}

		if ( null !== $config_mode && ( $config_mode & 0004 ) ) {
			return CheckResult::warn(
				__( 'wp-config.php is readable by every account on the server; 640 or 600 keeps database credentials private.', 'wp-shield-speed' ),
				$data,
				Severity::LOW
			);
		}

		if ( null === $config ) {
			return CheckResult::pass( __( 'No world-writable core paths found (wp-config.php was not found to inspect).', 'wp-shield-speed' ), $data );
		}

		return CheckResult::pass( __( 'Core files and wp-config.php have safe permissions.', 'wp-shield-speed' ), $data );
	}

	/**
	 * Locate wp-config.php the way WordPress does (root or one level up).
	 */
	private function locate_config(): ?string {
		$root = rtrim( $this->root, '/' );
		if ( file_exists( $root . '/wp-config.php' ) ) {
			return $root . '/wp-config.php';
		}
		$parent = dirname( $root ) . '/wp-config.php';
		if ( file_exists( $parent ) && ! file_exists( dirname( $root ) . '/wp-settings.php' ) ) {
			return $parent;
		}
		return null;
	}

	/**
	 * Permission bits of a path, or null when it does not exist.
	 *
	 * @param string $path Path.
	 */
	private static function mode( string $path ): ?int {
		if ( ! file_exists( $path ) ) {
			return null;
		}
		clearstatcache( true, $path );
		$perms = fileperms( $path );
		return false === $perms ? null : ( $perms & 0777 );
	}
}
