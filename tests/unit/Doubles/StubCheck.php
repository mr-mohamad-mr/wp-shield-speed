<?php
/**
 * Configurable check for engine tests.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Doubles;

use WPShieldSpeed\Checks\CheckInterface;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\Severity;

/**
 * Returns whatever result it is given.
 */
final class StubCheck implements CheckInterface {

	public function __construct(
		private string $id,
		public CheckResult $result,
		private string $category = self::CATEGORY_SECURITY,
		private Severity $severity = Severity::MEDIUM
	) {
	}

	public function id(): string {
		return $this->id;
	}

	public function title(): string {
		return ucfirst( str_replace( '_', ' ', $this->id ) );
	}

	public function category(): string {
		return $this->category;
	}

	public function severity(): Severity {
		return $this->severity;
	}

	public function run(): CheckResult {
		return $this->result;
	}
}
