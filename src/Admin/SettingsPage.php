<?php
/**
 * Settings screen built on the WordPress Settings API.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Admin;

use WPShieldSpeed\Settings\Options;

/**
 * Registers the single `wpss_settings` option, its sections and fields.
 *
 * The same option is written by the REST API, WP-CLI and one-click fixes, so
 * the sanitize callback only treats input as a submitted form (where an
 * unchecked box is simply missing) when the form marker is present.
 */
final class SettingsPage {

	public const GROUP       = 'wpss_settings_group';
	public const FORM_MARKER = '_wpss_form';

	/**
	 * Constructor.
	 *
	 * @param Options $options Settings.
	 */
	public function __construct( private Options $options ) {
	}

	/**
	 * Sections in display order: id => [title, description].
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function sections(): array {
		return array(
			'hardening' => array( __( 'Hardening', 'wp-shield-speed' ), __( 'Reversible switches that close common attack paths.', 'wp-shield-speed' ) ),
			'login'     => array( __( 'Login protection', 'wp-shield-speed' ), __( 'Slow down password guessing on wp-login.php.', 'wp-shield-speed' ) ),
			'headers'   => array( __( 'Security headers', 'wp-shield-speed' ), __( 'Sent on front-end responses.', 'wp-shield-speed' ) ),
			'scan'      => array( __( 'Scheduled scans', 'wp-shield-speed' ), __( 'Automatic scans use WP-Cron, with a fallback when cron is disabled.', 'wp-shield-speed' ) ),
			'cache'     => array( __( 'Page cache', 'wp-shield-speed' ), __( 'Static HTML for anonymous visitors. Logged-in users, carts, forms and query strings are never cached.', 'wp-shield-speed' ) ),
			'assets'    => array( __( 'Assets', 'wp-shield-speed' ), __( 'Trim what every page loads.', 'wp-shield-speed' ) ),
			'heartbeat' => array( __( 'Heartbeat', 'wp-shield-speed' ), __( 'The admin-ajax pulse used for autosave and post locking.', 'wp-shield-speed' ) ),
		);
	}

	/**
	 * Field metadata for every setting: key => [section, label, help].
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function fields(): array {
		return array(
			'hardening.disallow_file_edit' => array( 'hardening', __( 'Disable the theme and plugin file editor', 'wp-shield-speed' ), __( 'Removes the code editor from the admin, so a stolen admin session cannot edit PHP files.', 'wp-shield-speed' ) ),
			'hardening.disable_xmlrpc'     => array( 'hardening', __( 'Disable XML-RPC', 'wp-shield-speed' ), __( 'Blocks xmlrpc.php methods and pingbacks. Turn off only if an app such as the old mobile apps needs it.', 'wp-shield-speed' ) ),
			'hardening.block_user_enum'    => array( 'hardening', __( 'Block user enumeration', 'wp-shield-speed' ), __( 'Stops ?author=N redirects and hides the REST users list from visitors.', 'wp-shield-speed' ) ),
			'login.limit_attempts'         => array( 'login', __( 'Limit login attempts', 'wp-shield-speed' ), __( 'Locks an IP address out after too many failed logins.', 'wp-shield-speed' ) ),
			'login.max_attempts'           => array( 'login', __( 'Failed attempts before lockout', 'wp-shield-speed' ), '' ),
			'login.lockout_minutes'        => array( 'login', __( 'Lockout length (minutes)', 'wp-shield-speed' ), '' ),
			'headers.enabled'              => array( 'headers', __( 'Send security headers', 'wp-shield-speed' ), __( 'X-Frame-Options, X-Content-Type-Options, Referrer-Policy and Permissions-Policy.', 'wp-shield-speed' ) ),
			'headers.hsts'                 => array( 'headers', __( 'Send HSTS (HTTPS only)', 'wp-shield-speed' ), __( 'Tells browsers to use HTTPS only. Enable it only when your whole site works over HTTPS; browsers remember it for a long time.', 'wp-shield-speed' ) ),
			'scan.schedule'                => array( 'scan', __( 'Scan schedule', 'wp-shield-speed' ), '' ),
			'scan.email_notice'            => array( 'scan', __( 'Email the administrator', 'wp-shield-speed' ), __( 'Sends a message through wp_mail() after an automatic scan finds new problems or a lower grade.', 'wp-shield-speed' ) ),
			'scan.history_limit'           => array( 'scan', __( 'Scans to keep', 'wp-shield-speed' ), __( 'Older scans and their findings are deleted.', 'wp-shield-speed' ) ),
			'cache.enabled'                => array( 'cache', __( 'Enable the page cache', 'wp-shield-speed' ), '' ),
			'cache.ttl_minutes'            => array( 'cache', __( 'Cache lifetime (minutes)', 'wp-shield-speed' ), '' ),
			'cache.exclude_paths'          => array( 'cache', __( 'Never cache these paths', 'wp-shield-speed' ), __( 'One path per line. A * matches anything, for example /shop/*.', 'wp-shield-speed' ) ),
			'assets.disable_emojis'        => array( 'assets', __( 'Disable emoji scripts', 'wp-shield-speed' ), '' ),
			'assets.disable_embeds'        => array( 'assets', __( 'Disable oEmbed discovery', 'wp-shield-speed' ), '' ),
			'assets.remove_query_strings'  => array( 'assets', __( 'Remove version query strings', 'wp-shield-speed' ), __( 'Strips ?ver= from scripts and styles so more proxies cache them.', 'wp-shield-speed' ) ),
			'assets.defer_js'              => array( 'assets', __( 'Defer JavaScript', 'wp-shield-speed' ), __( 'Adds defer to front-end scripts. Test your site after enabling it.', 'wp-shield-speed' ) ),
			'assets.async_js'              => array( 'assets', __( 'Load JavaScript asynchronously', 'wp-shield-speed' ), __( 'Adds async instead. Scripts may run out of order, so use it carefully.', 'wp-shield-speed' ) ),
			'assets.js_exclude'            => array( 'assets', __( 'Script handles to leave alone', 'wp-shield-speed' ), __( 'One script handle per line.', 'wp-shield-speed' ) ),
			'assets.lazy_load'             => array( 'assets', __( 'Lazy-load images and iframes', 'wp-shield-speed' ), '' ),
			'heartbeat.mode'               => array( 'heartbeat', __( 'Heartbeat mode', 'wp-shield-speed' ), '' ),
		);
	}

	/**
	 * Labels for enum choices: key => value => label.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function choice_labels(): array {
		return array(
			'scan.schedule'  => array(
				'off'        => __( 'Off', 'wp-shield-speed' ),
				'hourly'     => __( 'Hourly', 'wp-shield-speed' ),
				'twicedaily' => __( 'Twice a day', 'wp-shield-speed' ),
				'daily'      => __( 'Daily', 'wp-shield-speed' ),
				'weekly'     => __( 'Weekly', 'wp-shield-speed' ),
			),
			'heartbeat.mode' => array(
				'default'          => __( 'WordPress default', 'wp-shield-speed' ),
				'slow'             => __( 'Slow down (once a minute)', 'wp-shield-speed' ),
				'disable_frontend' => __( 'Off on the front end, slow in the admin', 'wp-shield-speed' ),
				'disable'          => __( 'Off everywhere except the post editor', 'wp-shield-speed' ),
			),
		);
	}

	/**
	 * Hook the Settings API registration.
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_filter( 'option_page_capability_' . self::GROUP, array( Ui::class, 'capability' ) );
	}

	/**
	 * Register the setting, sections and fields.
	 */
	public function register_settings(): void {
		register_setting(
			self::GROUP,
			Options::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => Options::defaults(),
				'show_in_rest'      => false,
			)
		);

		foreach ( self::sections() as $id => $section ) {
			add_settings_section(
				'wpss_' . $id,
				$section[0],
				static function () use ( $section ): void {
					echo '<p class="wpss-muted">' . esc_html( $section[1] ) . '</p>';
				},
				Ui::SLUG_SETTINGS
			);
		}
		foreach ( self::fields() as $key => $field ) {
			add_settings_field(
				'wpss_' . str_replace( '.', '_', $key ),
				$field[1],
				array( $this, 'render_field' ),
				Ui::SLUG_SETTINGS,
				'wpss_' . $field[0],
				array(
					'key'       => $key,
					'help'      => $field[2],
					'label_for' => self::field_id( $key ),
				)
			);
		}
	}

	/**
	 * Sanitise submitted settings.
	 *
	 * @param mixed $input Raw option value.
	 * @return array<string, mixed>
	 */
	public function sanitize( $input ): array {
		if ( ! is_array( $input ) ) {
			return $this->options->all();
		}
		$is_form = isset( $input[ self::FORM_MARKER ] );
		unset( $input[ self::FORM_MARKER ] );

		if ( $is_form ) {
			foreach ( Options::keys() as $key ) {
				$definition = Options::definition( $key );
				if ( null !== $definition && 'bool' === $definition['type'] ) {
					// An unchecked checkbox is not submitted at all.
					$input[ $key ] = isset( $input[ $key ] ) && '1' === (string) $input[ $key ];
				}
			}
		}
		return $this->options->sanitize( $input );
	}

	/**
	 * DOM id of a field.
	 *
	 * @param string $key Setting key.
	 */
	public static function field_id( string $key ): string {
		return 'wpss_' . str_replace( '.', '_', $key );
	}

	/**
	 * Print one field.
	 *
	 * @param array{key: string, help: string} $args Field arguments.
	 */
	public function render_field( array $args ): void {
		$key        = $args['key'];
		$definition = Options::definition( $key );
		if ( null === $definition ) {
			return;
		}
		$value = $this->options->get( $key );
		$id    = self::field_id( $key );
		$name  = Options::OPTION_NAME . '[' . $key . ']';

		switch ( $definition['type'] ) {
			case 'bool':
				printf(
					'<label><input type="checkbox" id="%1$s" name="%2$s" value="1"%3$s> %4$s</label>',
					esc_attr( $id ),
					esc_attr( $name ),
					checked( (bool) $value, true, false ),
					esc_html__( 'Enabled', 'wp-shield-speed' )
				);
				break;

			case 'int':
				printf(
					'<input type="number" class="small-text" id="%1$s" name="%2$s" value="%3$s" min="%4$s" max="%5$s" step="1">',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value ),
					esc_attr( (string) $definition['min'] ),
					esc_attr( (string) $definition['max'] )
				);
				break;

			case 'enum':
				$labels = self::choice_labels()[ $key ] ?? array();
				printf( '<select id="%1$s" name="%2$s">', esc_attr( $id ), esc_attr( $name ) );
				foreach ( $definition['choices'] as $choice ) {
					printf(
						'<option value="%1$s"%2$s>%3$s</option>',
						esc_attr( $choice ),
						selected( $value, $choice, false ),
						esc_html( $labels[ $choice ] ?? $choice )
					);
				}
				echo '</select>';
				break;

			case 'string_list':
				printf(
					'<textarea id="%1$s" name="%2$s" rows="4" cols="40" class="large-text code">%3$s</textarea>',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_textarea( implode( "\n", (array) $value ) )
				);
				break;
		}

		if ( '' !== $args['help'] ) {
			echo '<p class="description">' . esc_html( $args['help'] ) . '</p>';
		}
	}

	/**
	 * Print the screen.
	 */
	public function render(): void {
		Ui::open( __( 'Settings', 'wp-shield-speed' ), Ui::SLUG_SETTINGS );
		settings_errors();
		echo '<form method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '" class="wpss-settings">';
		settings_fields( self::GROUP );
		echo '<input type="hidden" name="' . esc_attr( Options::OPTION_NAME . '[' . self::FORM_MARKER . ']' ) . '" value="1">';
		do_settings_sections( Ui::SLUG_SETTINGS );
		submit_button();
		echo '</form>';
		Ui::close();
	}
}
