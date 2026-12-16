<?php
/**
 * Theme/plugin file editor check.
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
use WPShieldSpeed\Core\Environment;
use WPShieldSpeed\Settings\Options;

/**
 * Flags the built-in code editor, which turns any admin compromise into code execution.
 */
final class FileEditCheck extends AbstractCheck implements FixableInterface {

	private const SETTING = 'hardening.disallow_file_edit';

	/**
	 * Constructor.
	 *
	 * @param Environment $env     Environment.
	 * @param Options     $options Settings.
	 */
	public function __construct( private Environment $env, private Options $options ) {
	}

	/** {@inheritDoc} */
	public function id(): string {
		return 'file_editing';
	}

	/** {@inheritDoc} */
	public function title(): string {
		return __( 'Built-in file editor', 'wp-shield-speed' );
	}

	/** {@inheritDoc} */
	public function severity(): Severity {
		return Severity::MEDIUM;
	}

	/** {@inheritDoc} */
	public function run(): CheckResult {
		if ( $this->env->is_defined( 'DISALLOW_FILE_EDIT' ) ) {
			if ( true === (bool) $this->env->constant( 'DISALLOW_FILE_EDIT' ) ) {
				return CheckResult::pass(
					__( 'The theme and plugin file editor is disabled.', 'wp-shield-speed' ),
					array( 'source' => $this->options->get( self::SETTING ) ? 'plugin' : 'constant' )
				);
			}
			return CheckResult::fail(
				__( 'DISALLOW_FILE_EDIT is set to false in wp-config.php, so the file editor is enabled. Change it to true there.', 'wp-shield-speed' ),
				array( 'source' => 'constant' )
			);
		}

		if ( $this->options->get( self::SETTING ) ) {
			return CheckResult::pass(
				__( 'The file editor will be disabled by WP Shield & Speed on the next request.', 'wp-shield-speed' ),
				array( 'source' => 'plugin' )
			);
		}

		return CheckResult::fail(
			__( 'Administrators can edit theme and plugin PHP files from the dashboard.', 'wp-shield-speed' )
		);
	}

	/** {@inheritDoc} */
	public function fix(): FixResult {
		if ( $this->env->is_defined( 'DISALLOW_FILE_EDIT' ) && ! $this->env->constant( 'DISALLOW_FILE_EDIT' ) ) {
			return FixResult::failed(
				__( 'DISALLOW_FILE_EDIT is hard-coded to false in wp-config.php; edit it there.', 'wp-shield-speed' )
			);
		}
		$this->options->set( self::SETTING, true );
		return FixResult::ok( __( 'File editor disabled.', 'wp-shield-speed' ) );
	}

	/** {@inheritDoc} */
	public function revert(): FixResult {
		$this->options->set( self::SETTING, false );
		return FixResult::ok( __( 'File editor setting restored.', 'wp-shield-speed' ) );
	}
}
