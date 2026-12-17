<?php
/**
 * Login attempt limiting check.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks\Security;

use WPShieldSpeed\Checks\AbstractToggleCheck;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\Severity;

/**
 * WordPress allows unlimited password guesses unless something limits them.
 */
final class LoginLimitCheck extends AbstractToggleCheck {

	/** {@inheritDoc} */
	public function id(): string {
		return 'login_limit';
	}

	/** {@inheritDoc} */
	public function title(): string {
		return __( 'Login attempt limiting', 'wp-shield-speed' );
	}

	/** {@inheritDoc} */
	public function severity(): Severity {
		return Severity::HIGH;
	}

	/** {@inheritDoc} */
	protected function target(): array {
		return array( 'login.limit_attempts' => true );
	}

	/** {@inheritDoc} */
	public function run(): CheckResult {
		if ( $this->is_applied() ) {
			return CheckResult::pass(
				sprintf(
					/* translators: 1: attempts, 2: minutes. */
					__( 'Logins lock for %2$d minutes after %1$d failed attempts.', 'wp-shield-speed' ),
					(int) $this->options->get( 'login.max_attempts' ),
					(int) $this->options->get( 'login.lockout_minutes' )
				)
			);
		}
		return CheckResult::fail( __( 'Failed logins are not limited, so passwords can be guessed without pause.', 'wp-shield-speed' ) );
	}

	/** {@inheritDoc} */
	protected function fixed_message(): string {
		return __( 'Login attempt limiting enabled.', 'wp-shield-speed' );
	}

	/** {@inheritDoc} */
	protected function reverted_message(): string {
		return __( 'Login attempt limiting disabled.', 'wp-shield-speed' );
	}
}
