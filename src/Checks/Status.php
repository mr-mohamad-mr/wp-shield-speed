<?php
/**
 * Check outcome.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks;

/**
 * Result of running one check.
 */
enum Status: string {
	case PASS    = 'pass';
	case WARN    = 'warn';
	case FAIL    = 'fail';
	case SKIPPED = 'skipped';
	case ERROR   = 'error';

	/**
	 * Whether this outcome needs attention.
	 */
	public function is_problem(): bool {
		return self::WARN === $this || self::FAIL === $this;
	}
}
