<?php
/**
 * Page cache check.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks\Performance;

use WPShieldSpeed\Checks\AbstractToggleCheck;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Core\Environment;
use WPShieldSpeed\Settings\Options;

/**
 * Every uncached page view runs PHP and database queries from scratch.
 */
final class PageCacheCheck extends AbstractToggleCheck {

	/**
	 * Constructor.
	 *
	 * @param Options     $options     Settings.
	 * @param Environment $env         Environment.
	 * @param string      $content_dir wp-content directory.
	 */
	public function __construct( Options $options, private Environment $env, private string $content_dir ) {
		parent::__construct( $options );
	}

	/** {@inheritDoc} */
	public function id(): string {
		return 'page_cache';
	}

	/** {@inheritDoc} */
	public function title(): string {
		return __( 'Page cache', 'wp-shield-speed' );
	}

	/** {@inheritDoc} */
	public function category(): string {
		return self::CATEGORY_PERFORMANCE;
	}

	/** {@inheritDoc} */
	public function severity(): Severity {
		return Severity::MEDIUM;
	}

	/** {@inheritDoc} */
	protected function target(): array {
		return array( 'cache.enabled' => true );
	}

	/** {@inheritDoc} */
	public function run(): CheckResult {
		if ( $this->is_applied() ) {
			return CheckResult::pass( __( 'The WP Shield & Speed page cache is on.', 'wp-shield-speed' ), array( 'source' => 'plugin' ) );
		}
		if ( $this->env->constant( 'WP_CACHE', false ) && file_exists( rtrim( $this->content_dir, '/' ) . '/advanced-cache.php' ) ) {
			return CheckResult::pass( __( 'Another page cache (advanced-cache.php) is active.', 'wp-shield-speed' ), array( 'source' => 'advanced-cache' ) );
		}
		return CheckResult::fail( __( 'No page cache is active, so every visit rebuilds the page in PHP.', 'wp-shield-speed' ) );
	}

	/** {@inheritDoc} */
	protected function fixed_message(): string {
		return __( 'Page cache enabled.', 'wp-shield-speed' );
	}

	/** {@inheritDoc} */
	protected function reverted_message(): string {
		return __( 'Page cache disabled.', 'wp-shield-speed' );
	}
}
