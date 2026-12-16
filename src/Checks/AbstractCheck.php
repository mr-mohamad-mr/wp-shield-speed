<?php
/**
 * Base class for checks.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks;

/**
 * Shared defaults for checks.
 */
abstract class AbstractCheck implements CheckInterface {

	/**
	 * Default category.
	 */
	public function category(): string {
		return self::CATEGORY_SECURITY;
	}
}
