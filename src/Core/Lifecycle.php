<?php
/**
 * Activation and deactivation handlers.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Core;

use WPShieldSpeed\Plugin;
use WPShieldSpeed\Database\Migrator;
use WPShieldSpeed\Modules\Scheduler;
use WPShieldSpeed\Performance\PageCacheStore;
use WPShieldSpeed\Settings\Options;

/**
 * Static entry points for register_activation_hook / register_deactivation_hook.
 */
final class Lifecycle {

	/**
	 * Create tables and seed default settings.
	 */
	public static function activate(): void {
		$container = Plugin::instance()->container();
		$container->get( Migrator::class )->migrate();
		$container->get( Options::class )->ensure_defaults();
		$container->get( Scheduler::class )->sync();
	}

	/**
	 * Remove scheduled events and cached pages; settings and history stay until uninstall.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( Scheduler::HOOK );
		Plugin::instance()->container()->get( PageCacheStore::class )->flush();
	}
}
