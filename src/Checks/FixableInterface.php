<?php
/**
 * Fix contract.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks;

/**
 * A check whose problem can be fixed in one click and reverted.
 */
interface FixableInterface extends CheckInterface {

	/**
	 * Apply the fix.
	 */
	public function fix(): FixResult;

	/**
	 * Undo the fix.
	 */
	public function revert(): FixResult;
}
