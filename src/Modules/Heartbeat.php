<?php
/**
 * Heartbeat API control.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Modules;

use WPShieldSpeed\Core\ModuleInterface;
use WPShieldSpeed\Settings\Options;

/**
 * Slows or disables the Heartbeat API, which polls admin-ajax.php every 15-60
 * seconds. The post editor always keeps it: autosave and post locks need it.
 */
final class Heartbeat implements ModuleInterface {

	public const SLOW_INTERVAL = 60;

	/**
	 * Constructor.
	 *
	 * @param Options $options Settings.
	 */
	public function __construct( private Options $options ) {
	}

	/** {@inheritDoc} */
	public function id(): string {
		return 'heartbeat';
	}

	/** {@inheritDoc} */
	public function register(): void {
		$mode = (string) $this->options->get( 'heartbeat.mode' );
		if ( 'default' === $mode ) {
			return;
		}
		add_filter( 'heartbeat_settings', array( $this, 'slow_down' ) );
		if ( 'disable_frontend' === $mode || 'disable' === $mode ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'deregister' ), 100 );
		}
		if ( 'disable' === $mode ) {
			add_action( 'admin_enqueue_scripts', array( $this, 'deregister_outside_editor' ), 100 );
		}
	}

	/**
	 * Raise the polling interval.
	 *
	 * @param mixed $settings Heartbeat settings.
	 * @return array<string, mixed>
	 */
	public function slow_down( $settings ): array {
		$settings             = is_array( $settings ) ? $settings : array();
		$settings['interval'] = max( self::SLOW_INTERVAL, (int) ( $settings['interval'] ?? 0 ) );
		return $settings;
	}

	/**
	 * Remove the heartbeat script.
	 */
	public function deregister(): void {
		wp_deregister_script( 'heartbeat' );
	}

	/**
	 * Remove the heartbeat script on admin screens other than the post editor.
	 *
	 * @param string $hook_suffix Admin page hook.
	 */
	public function deregister_outside_editor( $hook_suffix = '' ): void {
		if ( self::editor_screen( (string) $hook_suffix ) ) {
			return;
		}
		$this->deregister();
	}

	/**
	 * Whether an admin page hook is the post editor.
	 *
	 * @param string $hook_suffix Admin page hook.
	 */
	public static function editor_screen( string $hook_suffix ): bool {
		return in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true );
	}
}
