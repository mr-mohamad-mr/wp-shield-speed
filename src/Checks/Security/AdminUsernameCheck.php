<?php
/**
 * Default admin username check.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks\Security;

use WPShieldSpeed\Checks\AbstractCheck;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\Severity;

/**
 * An account named "admin" is the first guess of every brute-force bot.
 */
final class AdminUsernameCheck extends AbstractCheck {

	/** {@inheritDoc} */
	public function id(): string {
		return 'admin_username';
	}

	/** {@inheritDoc} */
	public function title(): string {
		return __( 'Default "admin" username', 'wp-shield-speed' );
	}

	/** {@inheritDoc} */
	public function severity(): Severity {
		return Severity::HIGH;
	}

	/** {@inheritDoc} */
	public function run(): CheckResult {
		$user_id = username_exists( 'admin' );
		if ( $user_id ) {
			return CheckResult::fail(
				__( 'A user named "admin" exists. Create a new administrator with a unique name, move the content to it and delete "admin".', 'wp-shield-speed' ),
				array( 'user_id' => (int) $user_id )
			);
		}
		return CheckResult::pass( __( 'No account uses the default "admin" username.', 'wp-shield-speed' ) );
	}
}
