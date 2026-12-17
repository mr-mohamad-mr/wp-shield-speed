<?php
/**
 * Heartbeat check.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks\Performance;

use WPShieldSpeed\Checks\AbstractToggleCheck;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\Severity;

/**
 * Default Heartbeat polling sends admin-ajax requests every 15-60 seconds per open tab.
 */
final class HeartbeatCheck extends AbstractToggleCheck {

	/** {@inheritDoc} */
	public function id(): string {
		return 'heartbeat';
	}

	/** {@inheritDoc} */
	public function title(): string {
		return __( 'Heartbeat API', 'wp-shield-speed' );
	}

	/** {@inheritDoc} */
	public function category(): string {
		return self::CATEGORY_PERFORMANCE;
	}

	/** {@inheritDoc} */
	public function severity(): Severity {
		return Severity::LOW;
	}

	/** {@inheritDoc} */
	protected function target(): array {
		return array( 'heartbeat.mode' => 'slow' );
	}

	/** {@inheritDoc} */
	public function run(): CheckResult {
		$mode = (string) $this->options->get( 'heartbeat.mode' );
		if ( 'default' !== $mode ) {
			return CheckResult::pass(
				sprintf(
					/* translators: %s: heartbeat mode. */
					__( 'Heartbeat is controlled (mode: %s).', 'wp-shield-speed' ),
					$mode
				),
				array( 'mode' => $mode )
			);
		}
		return CheckResult::warn(
			__( 'Heartbeat runs at its default rate; slowing it to 60 seconds reduces admin-ajax load.', 'wp-shield-speed' ),
			array( 'mode' => $mode )
		);
	}

	/** {@inheritDoc} */
	protected function fixed_message(): string {
		return __( 'Heartbeat slowed to every 60 seconds.', 'wp-shield-speed' );
	}

	/** {@inheritDoc} */
	protected function reverted_message(): string {
		return __( 'Heartbeat setting restored.', 'wp-shield-speed' );
	}
}
