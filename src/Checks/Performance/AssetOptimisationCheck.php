<?php
/**
 * Asset optimisation check.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks\Performance;

use WPShieldSpeed\Checks\AbstractToggleCheck;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\Severity;

/**
 * Safe front-end trims: emoji script, oEmbed discovery and ver= query strings.
 * Deferring JavaScript can break themes, so it is reported but never auto-applied.
 */
final class AssetOptimisationCheck extends AbstractToggleCheck {

	/** {@inheritDoc} */
	public function id(): string {
		return 'asset_optimisation';
	}

	/** {@inheritDoc} */
	public function title(): string {
		return __( 'Front-end asset tweaks', 'wp-shield-speed' );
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
		return array(
			'assets.disable_emojis'       => true,
			'assets.disable_embeds'       => true,
			'assets.remove_query_strings' => true,
		);
	}

	/** {@inheritDoc} */
	public function run(): CheckResult {
		$off = array();
		foreach ( array_keys( $this->target() ) as $key ) {
			if ( true !== $this->options->get( $key ) ) {
				$off[] = substr( $key, strlen( 'assets.' ) );
			}
		}
		$data = array(
			'off'      => $off,
			'defer_js' => (bool) $this->options->get( 'assets.defer_js' ),
			'async_js' => (bool) $this->options->get( 'assets.async_js' ),
		);

		if ( array() === $off ) {
			return CheckResult::pass( __( 'Emoji scripts, oEmbed discovery and version query strings are removed.', 'wp-shield-speed' ), $data );
		}
		return CheckResult::warn(
			sprintf(
				/* translators: %s: comma-separated tweak names. */
				__( 'Optional asset tweaks that are off: %s.', 'wp-shield-speed' ),
				implode( ', ', $off )
			),
			$data
		);
	}

	/** {@inheritDoc} */
	protected function fixed_message(): string {
		return __( 'Emoji scripts, oEmbed discovery and version query strings removed.', 'wp-shield-speed' );
	}

	/** {@inheritDoc} */
	protected function reverted_message(): string {
		return __( 'Asset tweaks restored to their previous state.', 'wp-shield-speed' );
	}
}
