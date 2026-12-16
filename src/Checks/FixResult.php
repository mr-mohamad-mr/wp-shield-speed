<?php
/**
 * Immutable fix result.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks;

/**
 * Outcome of applying or reverting a fix.
 */
final class FixResult {

	/**
	 * Constructor.
	 *
	 * @param bool   $success Whether it worked.
	 * @param string $message Explanation.
	 */
	public function __construct(
		public readonly bool $success,
		public readonly string $message
	) {
	}

	/**
	 * Success.
	 *
	 * @param string $message Message.
	 */
	public static function ok( string $message ): self {
		return new self( true, $message );
	}

	/**
	 * Failure.
	 *
	 * @param string $message Message.
	 */
	public static function failed( string $message ): self {
		return new self( false, $message );
	}
}
