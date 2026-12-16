<?php
/**
 * XML-RPC check.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks\Security;

use WPShieldSpeed\Checks\AbstractCheck;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\FixableInterface;
use WPShieldSpeed\Checks\FixResult;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Settings\Options;

/**
 * XML-RPC enables brute-force amplification (system.multicall) and pingback abuse.
 */
final class XmlRpcCheck extends AbstractCheck implements FixableInterface {

	private const SETTING = 'hardening.disable_xmlrpc';

	/**
	 * Constructor.
	 *
	 * @param Options $options Settings.
	 */
	public function __construct( private Options $options ) {
	}

	/** {@inheritDoc} */
	public function id(): string {
		return 'xmlrpc';
	}

	/** {@inheritDoc} */
	public function title(): string {
		return __( 'XML-RPC endpoint', 'wp-shield-speed' );
	}

	/** {@inheritDoc} */
	public function severity(): Severity {
		return Severity::MEDIUM;
	}

	/** {@inheritDoc} */
	public function run(): CheckResult {
		if ( $this->options->get( self::SETTING ) ) {
			return CheckResult::pass( __( 'XML-RPC is disabled by WP Shield & Speed.', 'wp-shield-speed' ) );
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
		if ( false === apply_filters( 'xmlrpc_enabled', true ) ) {
			return CheckResult::pass( __( 'XML-RPC is disabled by another component.', 'wp-shield-speed' ) );
		}
		return CheckResult::fail(
			__( 'xmlrpc.php accepts requests, which allows multicall brute-force attempts and pingback abuse.', 'wp-shield-speed' )
		);
	}

	/** {@inheritDoc} */
	public function fix(): FixResult {
		$this->options->set( self::SETTING, true );
		return FixResult::ok( __( 'XML-RPC disabled.', 'wp-shield-speed' ) );
	}

	/** {@inheritDoc} */
	public function revert(): FixResult {
		$this->options->set( self::SETTING, false );
		return FixResult::ok( __( 'XML-RPC re-enabled.', 'wp-shield-speed' ) );
	}
}
