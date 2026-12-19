<?php
/**
 * Admin menu, assets and notices.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Admin;

use WPShieldSpeed\Admin\Pages\FindingsPage;
use WPShieldSpeed\Admin\Pages\HistoryPage;
use WPShieldSpeed\Admin\Pages\OverviewPage;
use WPShieldSpeed\Admin\Pages\ToolsPage;
use WPShieldSpeed\Core\ModuleInterface;

/**
 * Registers the top-level "Shield & Speed" menu and loads CSS/JS only on its screens.
 */
final class AdminModule implements ModuleInterface {

	public const STYLE  = 'wpss-admin';
	public const SCRIPT = 'wpss-admin';

	/**
	 * Hook suffixes returned by the menu functions.
	 *
	 * @var string[]
	 */
	private array $hooks = array();

	/**
	 * Constructor.
	 *
	 * @param OverviewPage $overview Overview screen.
	 * @param FindingsPage $findings Findings screen.
	 * @param HistoryPage  $history  History screen.
	 * @param ToolsPage    $tools    Tools screen.
	 * @param SettingsPage $settings Settings screen.
	 * @param Notices      $notices  Flash notices.
	 */
	public function __construct(
		private OverviewPage $overview,
		private FindingsPage $findings,
		private HistoryPage $history,
		private ToolsPage $tools,
		private SettingsPage $settings,
		private Notices $notices
	) {
	}

	/** {@inheritDoc} */
	public function id(): string {
		return 'admin';
	}

	/** {@inheritDoc} */
	public function register(): void {
		if ( ! is_admin() ) {
			return;
		}
		$this->settings->register();
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_notices', array( $this, 'show_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( WPSS_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Add the menu and its sub-pages.
	 */
	public function add_menu(): void {
		$capability = Ui::capability();
		$screens    = Ui::screens();
		$callbacks  = array(
			Ui::SLUG_OVERVIEW => array( $this->overview, 'render' ),
			Ui::SLUG_FINDINGS => array( $this->findings, 'render' ),
			Ui::SLUG_HISTORY  => array( $this->history, 'render' ),
			Ui::SLUG_TOOLS    => array( $this->tools, 'render' ),
			Ui::SLUG_SETTINGS => array( $this->settings, 'render' ),
		);

		$hook = add_menu_page(
			__( 'WP Shield & Speed', 'wp-shield-speed' ),
			__( 'Shield & Speed', 'wp-shield-speed' ),
			$capability,
			Ui::SLUG_OVERVIEW,
			$callbacks[ Ui::SLUG_OVERVIEW ],
			'dashicons-shield-alt',
			80
		);
		if ( is_string( $hook ) ) {
			$this->hooks[] = $hook;
		}

		foreach ( $screens as $slug => $label ) {
			$hook = add_submenu_page(
				Ui::SLUG_OVERVIEW,
				/* translators: %s: screen name. */
				sprintf( __( 'WP Shield & Speed: %s', 'wp-shield-speed' ), $label ),
				$label,
				$capability,
				$slug,
				$callbacks[ $slug ]
			);
			if ( is_string( $hook ) && ! in_array( $hook, $this->hooks, true ) ) {
				$this->hooks[] = $hook;
			}
		}
	}

	/**
	 * Whether a hook suffix belongs to one of our screens.
	 *
	 * @param string $hook_suffix Hook suffix.
	 */
	public function is_our_screen( string $hook_suffix ): bool {
		return in_array( $hook_suffix, $this->hooks, true );
	}

	/**
	 * Enqueue the stylesheet and script on our screens only.
	 *
	 * @param string $hook_suffix Hook suffix.
	 */
	public function enqueue( $hook_suffix ): void {
		if ( ! is_string( $hook_suffix ) || ! $this->is_our_screen( $hook_suffix ) ) {
			return;
		}

		$base = plugin_dir_url( WPSS_FILE ) . 'assets/';
		wp_enqueue_style( self::STYLE, $base . 'css/admin.css', array(), WPSS_VERSION );
		wp_enqueue_script( self::SCRIPT, $base . 'js/admin.js', array(), WPSS_VERSION, array( 'in_footer' => true ) );
		wp_add_inline_script(
			self::SCRIPT,
			'window.wpssAdmin = ' . wp_json_encode( self::script_data() ) . ';',
			'before'
		);
	}

	/**
	 * Data handed to the script.
	 *
	 * @return array<string, mixed>
	 */
	public static function script_data(): array {
		return array(
			'root'  => esc_url_raw( rest_url( 'wp-shield-speed/v1/' ) ),
			'nonce' => wp_create_nonce( 'wp_rest' ),
			'i18n'  => array(
				'working'      => __( 'Working…', 'wp-shield-speed' ),
				'error'        => __( 'Something went wrong. Please try again.', 'wp-shield-speed' ),
				'scanDone'     => __( 'Scan finished. Reloading the results…', 'wp-shield-speed' ),
				'fixDone'      => __( 'Done. Run a new scan to update your score.', 'wp-shield-speed' ),
				'cacheCleared' => __( 'Page cache cleared.', 'wp-shield-speed' ),
				'dbCleaned'    => __( 'Database cleaned.', 'wp-shield-speed' ),
				'selectItems'  => __( 'Select at least one item to clean.', 'wp-shield-speed' ),
				'dismiss'      => __( 'Dismiss this notice.', 'wp-shield-speed' ),
				'status'       => array(
					'pass'    => __( 'Passed', 'wp-shield-speed' ),
					'warn'    => __( 'Warning', 'wp-shield-speed' ),
					'fail'    => __( 'Failed', 'wp-shield-speed' ),
					'skipped' => __( 'Skipped', 'wp-shield-speed' ),
					'error'   => __( 'Error', 'wp-shield-speed' ),
				),
			),
		);
	}

	/**
	 * Print the pending one-shot notice on our screens.
	 */
	public function show_notice(): void {
		if ( '' === Ui::current_slug() ) {
			return;
		}
		$notice = $this->notices->take( get_current_user_id() );
		if ( null !== $notice ) {
			Notices::render( $notice[0], $notice[1] );
		}
	}

	/**
	 * Links under the plugin name on the Plugins screen.
	 *
	 * @param mixed $links Existing links.
	 * @return string[]
	 */
	public function action_links( $links ): array {
		$links = is_array( $links ) ? $links : array();
		array_unshift(
			$links,
			'<a href="' . esc_url( Ui::url( Ui::SLUG_SETTINGS ) ) . '">' . esc_html__( 'Settings', 'wp-shield-speed' ) . '</a>',
			'<a href="' . esc_url( Ui::url( Ui::SLUG_OVERVIEW ) ) . '">' . esc_html__( 'Dashboard', 'wp-shield-speed' ) . '</a>'
		);
		return $links;
	}
}
