<?php
/**
 * Lazy-loading check.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks\Performance;

use WPShieldSpeed\Checks\AbstractToggleCheck;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\Severity;

/**
 * Native lazy-loading of images and iframes is core behaviour that themes or
 * plugins sometimes switch off.
 */
final class LazyLoadCheck extends AbstractToggleCheck {

	/** {@inheritDoc} */
	public function id(): string {
		return 'lazy_load';
	}

	/** {@inheritDoc} */
	public function title(): string {
		return __( 'Lazy-loading images', 'wp-shield-speed' );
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
		return array( 'assets.lazy_load' => true );
	}

	/** {@inheritDoc} */
	public function run(): CheckResult {
		if ( $this->is_applied() ) {
			return CheckResult::pass( __( 'Images and iframes are lazy-loaded (enforced by WP Shield & Speed).', 'wp-shield-speed' ) );
		}
		if ( wp_lazy_loading_enabled( 'img', 'the_content' ) ) {
			return CheckResult::pass( __( 'Images are lazy-loaded by WordPress core.', 'wp-shield-speed' ) );
		}
		return CheckResult::fail( __( 'Lazy-loading is switched off, so off-screen images load up front.', 'wp-shield-speed' ) );
	}

	/** {@inheritDoc} */
	protected function fixed_message(): string {
		return __( 'Lazy-loading enforced.', 'wp-shield-speed' );
	}

	/** {@inheritDoc} */
	protected function reverted_message(): string {
		return __( 'Lazy-loading setting restored.', 'wp-shield-speed' );
	}
}
