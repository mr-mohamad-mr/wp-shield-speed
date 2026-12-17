<?php
/**
 * Plugin and theme update check.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks\Security;

use WPShieldSpeed\Checks\AbstractCheck;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\Severity;

/**
 * Reads WordPress's own update data (no external calls) for outdated plugins or themes.
 */
final class ExtensionUpdatesCheck extends AbstractCheck {

	public const PLUGINS = 'plugins';
	public const THEMES  = 'themes';

	/**
	 * Constructor.
	 *
	 * @param string $kind plugins or themes.
	 * @throws \InvalidArgumentException For an unknown kind.
	 */
	public function __construct( private string $kind ) {
		if ( self::PLUGINS !== $kind && self::THEMES !== $kind ) {
			throw new \InvalidArgumentException( 'Kind must be plugins or themes.' );
		}
	}

	/** {@inheritDoc} */
	public function id(): string {
		return self::PLUGINS === $this->kind ? 'plugin_updates' : 'theme_updates';
	}

	/** {@inheritDoc} */
	public function title(): string {
		return self::PLUGINS === $this->kind
			? __( 'Plugin updates', 'wp-shield-speed' )
			: __( 'Theme updates', 'wp-shield-speed' );
	}

	/** {@inheritDoc} */
	public function severity(): Severity {
		return Severity::HIGH;
	}

	/** {@inheritDoc} */
	public function run(): CheckResult {
		$transient = get_site_transient( self::PLUGINS === $this->kind ? 'update_plugins' : 'update_themes' );
		if ( ! is_object( $transient ) || ! isset( $transient->last_checked ) ) {
			return CheckResult::skipped( __( 'WordPress has not fetched update information yet.', 'wp-shield-speed' ) );
		}

		$outdated = array();
		$response = isset( $transient->response ) && is_array( $transient->response ) ? $transient->response : array();
		foreach ( $response as $key => $item ) {
			$item    = (array) $item;
			$version = isset( $item['new_version'] ) ? (string) $item['new_version'] : '';
			$name    = isset( $item['slug'] ) ? (string) $item['slug'] : (string) $key;
			if ( '' === $name ) {
				continue;
			}
			$outdated[] = array(
				'name'        => $name,
				'current'     => self::installed_version( (string) $key, $transient ),
				'new_version' => $version,
			);
		}

		if ( array() === $outdated ) {
			return CheckResult::pass(
				self::PLUGINS === $this->kind
					? __( 'All plugins are up to date.', 'wp-shield-speed' )
					: __( 'All themes are up to date.', 'wp-shield-speed' )
			);
		}

		$count   = count( $outdated );
		$message = self::PLUGINS === $this->kind
			/* translators: %d: number of plugins. */
			? sprintf( _n( '%d plugin has an update available.', '%d plugins have updates available.', $count, 'wp-shield-speed' ), $count )
			/* translators: %d: number of themes. */
			: sprintf( _n( '%d theme has an update available.', '%d themes have updates available.', $count, 'wp-shield-speed' ), $count );

		return CheckResult::fail(
			$message,
			array( 'items' => $outdated ),
			$count >= 3 ? Severity::HIGH : Severity::MEDIUM
		);
	}

	/**
	 * Installed version as recorded in the update transient's "checked" list.
	 *
	 * @param string $key       Plugin file or theme stylesheet.
	 * @param object $transient Update transient.
	 */
	private static function installed_version( string $key, object $transient ): string {
		$checked = isset( $transient->checked ) && is_array( $transient->checked ) ? $transient->checked : array();
		return isset( $checked[ $key ] ) ? (string) $checked[ $key ] : '';
	}
}
