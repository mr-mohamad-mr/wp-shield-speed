<?php
/**
 * Check contract.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks;

/**
 * A single security or performance check.
 */
interface CheckInterface {

	public const CATEGORY_SECURITY    = 'security';
	public const CATEGORY_PERFORMANCE = 'performance';

	/**
	 * Stable machine id (snake_case).
	 */
	public function id(): string;

	/**
	 * Short human title.
	 */
	public function title(): string;

	/**
	 * Category: security or performance.
	 */
	public function category(): string;

	/**
	 * Severity used when the check fails without an override.
	 */
	public function severity(): Severity;

	/**
	 * Run the check. Must not have side effects.
	 */
	public function run(): CheckResult;
}
