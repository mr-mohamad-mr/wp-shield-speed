<?php
/**
 * Contract for bootable feature modules.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Core;

/**
 * A feature module registers its hooks in register().
 */
interface ModuleInterface {

	/**
	 * Stable module id.
	 */
	public function id(): string;

	/**
	 * Attach WordPress hooks.
	 */
	public function register(): void;
}
