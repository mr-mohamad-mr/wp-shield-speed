<?php
/**
 * User enumeration check.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks\Security;

use WPShieldSpeed\Checks\AbstractToggleCheck;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\Severity;

/**
 * Usernames leak through ?author=N redirects, the REST users endpoint and oEmbed data,
 * which hands attackers half of every login pair.
 */
final class UserEnumerationCheck extends AbstractToggleCheck {

	/** {@inheritDoc} */
	public function id(): string {
		return 'user_enumeration';
	}

	/** {@inheritDoc} */
	public function title(): string {
		return __( 'User enumeration', 'wp-shield-speed' );
	}

	/** {@inheritDoc} */
	public function severity(): Severity {
		return Severity::MEDIUM;
	}

	/** {@inheritDoc} */
	protected function target(): array {
		return array( 'hardening.block_user_enum' => true );
	}

	/** {@inheritDoc} */
	public function run(): CheckResult {
		if ( $this->is_applied() ) {
			return CheckResult::pass( __( 'Author-ID scans, the public REST users list and oEmbed author data are blocked.', 'wp-shield-speed' ) );
		}
		return CheckResult::fail(
			__( 'Anyone can list usernames through /?author=1 redirects and /wp-json/wp/v2/users.', 'wp-shield-speed' ),
			array( 'vectors' => array( 'author_query', 'rest_users', 'oembed_author' ) )
		);
	}

	/** {@inheritDoc} */
	protected function fixed_message(): string {
		return __( 'User enumeration is now blocked.', 'wp-shield-speed' );
	}

	/** {@inheritDoc} */
	protected function reverted_message(): string {
		return __( 'User enumeration protection removed.', 'wp-shield-speed' );
	}
}
