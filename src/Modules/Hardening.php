<?php
/**
 * Applies the hardening toggles stored in settings.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Modules;

use WPShieldSpeed\Core\Environment;
use WPShieldSpeed\Core\ModuleInterface;
use WPShieldSpeed\Settings\Options;

/**
 * Runtime side of the one-click security fixes. Every toggle is reversible
 * because it only acts while its setting is on.
 */
final class Hardening implements ModuleInterface {

	/**
	 * Constructor.
	 *
	 * @param Options     $options Settings.
	 * @param Environment $env     Environment.
	 */
	public function __construct( private Options $options, private Environment $env ) {
	}

	/** {@inheritDoc} */
	public function id(): string {
		return 'hardening';
	}

	/** {@inheritDoc} */
	public function register(): void {
		if ( $this->options->get( 'hardening.disallow_file_edit' ) ) {
			$this->env->define_once( 'DISALLOW_FILE_EDIT', true );
		}

		if ( $this->options->get( 'hardening.disable_xmlrpc' ) ) {
			add_filter( 'xmlrpc_enabled', '__return_false' );
			add_filter( 'xmlrpc_methods', array( $this, 'remove_pingback_methods' ) );
			add_filter( 'wp_headers', array( $this, 'remove_pingback_header' ) );
			remove_action( 'wp_head', 'rsd_link' );
		}
	}

	/**
	 * Drop pingback methods, which stay reachable even when xmlrpc_enabled is false.
	 *
	 * @param array<string, mixed> $methods XML-RPC methods.
	 * @return array<string, mixed>
	 */
	public function remove_pingback_methods( array $methods ): array {
		unset( $methods['pingback.ping'], $methods['pingback.extensions.getPingbacks'], $methods['system.multicall'] );
		return $methods;
	}

	/**
	 * Remove the X-Pingback header.
	 *
	 * @param array<string, string> $headers Response headers.
	 * @return array<string, string>
	 */
	public function remove_pingback_header( array $headers ): array {
		unset( $headers['X-Pingback'] );
		return $headers;
	}
}
