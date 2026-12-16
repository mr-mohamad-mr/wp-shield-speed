<?php
/**
 * Immutable check result.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks;

/**
 * What a check found.
 */
final class CheckResult {

	/**
	 * Constructor.
	 *
	 * @param Status               $status   Outcome.
	 * @param string               $message  Human readable explanation.
	 * @param array<string, mixed> $data     Extra structured detail.
	 * @param Severity|null        $severity Override of the check's default severity.
	 */
	public function __construct(
		public readonly Status $status,
		public readonly string $message,
		public readonly array $data = array(),
		public readonly ?Severity $severity = null
	) {
	}

	/**
	 * Passing result.
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $data    Detail.
	 */
	public static function pass( string $message, array $data = array() ): self {
		return new self( Status::PASS, $message, $data );
	}

	/**
	 * Warning result.
	 *
	 * @param string               $message  Message.
	 * @param array<string, mixed> $data     Detail.
	 * @param Severity|null        $severity Severity override.
	 */
	public static function warn( string $message, array $data = array(), ?Severity $severity = null ): self {
		return new self( Status::WARN, $message, $data, $severity );
	}

	/**
	 * Failing result.
	 *
	 * @param string               $message  Message.
	 * @param array<string, mixed> $data     Detail.
	 * @param Severity|null        $severity Severity override.
	 */
	public static function fail( string $message, array $data = array(), ?Severity $severity = null ): self {
		return new self( Status::FAIL, $message, $data, $severity );
	}

	/**
	 * Skipped result (check not applicable here).
	 *
	 * @param string $message Message.
	 */
	public static function skipped( string $message ): self {
		return new self( Status::SKIPPED, $message );
	}

	/**
	 * Error result (the check itself could not run).
	 *
	 * @param string $message Message.
	 */
	public static function error( string $message ): self {
		return new self( Status::ERROR, $message );
	}
}
