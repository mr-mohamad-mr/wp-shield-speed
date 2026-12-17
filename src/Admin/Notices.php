<?php
/**
 * One-shot admin notices that survive the admin-post redirect.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Admin;

/**
 * Stores a notice per user in a short-lived transient and prints it once.
 */
final class Notices {

	public const TYPES = array( 'success', 'error', 'warning', 'info' );

	/**
	 * Remember a notice for a user.
	 *
	 * @param int    $user_id User id.
	 * @param string $type    success, error, warning or info.
	 * @param string $message Plain text message.
	 */
	public function flash( int $user_id, string $type, string $message ): void {
		$type = in_array( $type, self::TYPES, true ) ? $type : 'info';
		set_transient( $this->key( $user_id ), array( $type, $message ), MINUTE_IN_SECONDS );
	}

	/**
	 * Take the pending notice (it is deleted).
	 *
	 * @param int $user_id User id.
	 * @return array{0: string, 1: string}|null
	 */
	public function take( int $user_id ): ?array {
		$stored = get_transient( $this->key( $user_id ) );
		if ( false === $stored ) {
			return null;
		}
		delete_transient( $this->key( $user_id ) );
		if ( ! is_array( $stored ) || 2 !== count( $stored ) || ! in_array( $stored[0] ?? '', self::TYPES, true ) ) {
			return null;
		}
		return array( (string) $stored[0], (string) $stored[1] );
	}

	/**
	 * Print a notice.
	 *
	 * @param string $type    Notice type.
	 * @param string $message Plain text message.
	 */
	public static function render( string $type, string $message ): void {
		$type = in_array( $type, self::TYPES, true ) ? $type : 'info';
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $type ),
			esc_html( $message )
		);
	}

	/**
	 * Transient key.
	 *
	 * @param int $user_id User id.
	 */
	private function key( int $user_id ): string {
		return 'wpss_notice_' . $user_id;
	}
}
