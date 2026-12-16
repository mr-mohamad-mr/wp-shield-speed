<?php
/**
 * Finding severity.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks;

/**
 * How much a failed check matters; weight drives scoring.
 */
enum Severity: string {
	case CRITICAL = 'critical';
	case HIGH     = 'high';
	case MEDIUM   = 'medium';
	case LOW      = 'low';
	case INFO     = 'info';

	/**
	 * Score points this severity is worth.
	 */
	public function weight(): int {
		return match ( $this ) {
			self::CRITICAL => 25,
			self::HIGH     => 15,
			self::MEDIUM   => 8,
			self::LOW      => 3,
			self::INFO     => 0,
		};
	}
}
