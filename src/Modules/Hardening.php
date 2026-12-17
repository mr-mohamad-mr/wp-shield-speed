<?php
/**
 * Applies the hardening toggles stored in settings.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Modules;

use WPShieldSpeed\Core\Environment;
use WPShieldSpeed\Core\ModuleInterface;
use WPShieldSpeed\Settings\Options;

/**
 * Runtime side of the one-click security fixes. Every toggle is reversible
 * because it only acts while its setting is on.
 */
final class Hardening implements ModuleInterface {

	/**
	 * Constructor.
	 *
	 * @param Options     $options Settings.
	 * @param Environment $env     Environment.
	 */
	public function __construct( private Options $options, private Environment $env ) {
	}

	/** {@inheritDoc} */
	public function id(): string {
		return 'hardening';
	}

	/** {@inheritDoc} */
	public function register(): void {
		if ( $this->options->get( 'hardening.disallow_file_edit' ) ) {
			$this->env->define_once( 'DISALLOW_FILE_EDIT', true );
		}

		if ( $this->options->get( 'hardening.disable_xmlrpc' ) ) {
			add_filter( 'xmlrpc_enabled', '__return_false' );
			add_filter( 'xmlrpc_methods', array( $this, 'remove_pingback_methods' ) );
			add_filter( 'wp_headers', array( $this, 'remove_pingback_header' ) );
			remove_action( 'wp_head', 'rsd_link' );
		}

		if ( $this->options->get( 'hardening.block_user_enum' ) ) {
			add_action( 'template_redirect', array( $this, 'block_author_scan' ), 1 );
			add_filter( 'rest_endpoints', array( $this, 'restrict_user_endpoints' ) );
			add_filter( 'oembed_response_data', array( $this, 'strip_oembed_author' ) );
		}
	}

	/**
	 * Whether a request is an author-ID scan (?author=N from a visitor who cannot list users).
	 *
	 * @param array<string, mixed> $query     Query vars ($_GET).
	 * @param bool                 $can_list  Whether the current user may list users.
	 */
	public static function is_author_scan( array $query, bool $can_list ): bool {
		if ( $can_list || ! isset( $query['author'] ) ) {
			return false;
		}
		$author = is_scalar( $query['author'] ) ? (string) $query['author'] : '';
		return 1 === preg_match( '/^\s*-?\d+/', $author );
	}

	/**
	 * Send author-ID scans to the home page instead of the /author/username/ redirect.
	 */
	public function block_author_scan(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of a public query var.
		$query = wp_unslash( $_GET );
		if ( is_admin() || ! self::is_author_scan( is_array( $query ) ? $query : array(), current_user_can( 'list_users' ) ) ) {
			return;
		}
		wp_safe_redirect( home_url( '/' ), 301, 'WP Shield & Speed' );
		exit;
	}

	/**
	 * Hide the users endpoints from visitors who cannot list users.
	 *
	 * @param array<string, mixed> $endpoints REST endpoints.
	 * @return array<string, mixed>
	 */
	public function restrict_user_endpoints( array $endpoints ): array {
		if ( current_user_can( 'list_users' ) ) {
			return $endpoints;
		}
		// Only the listing and by-ID routes leak usernames; /users/me and application passwords stay.
		unset( $endpoints['/wp/v2/users'], $endpoints['/wp/v2/users/(?P<id>[\d]+)'] );
		return $endpoints;
	}

	/**
	 * Remove the author name and URL from oEmbed responses.
	 *
	 * @param array<string, mixed> $data oEmbed data.
	 * @return array<string, mixed>
	 */
	public function strip_oembed_author( array $data ): array {
		unset( $data['author_name'], $data['author_url'] );
		return $data;
	}

	/**
	 * Drop pingback methods, which stay reachable even when xmlrpc_enabled is false.
	 *
	 * @param array<string, mixed> $methods XML-RPC methods.
	 * @return array<string, mixed>
	 */
	public function remove_pingback_methods( array $methods ): array {
		unset( $methods['pingback.ping'], $methods['pingback.extensions.getPingbacks'], $methods['system.multicall'] );
		return $methods;
	}

	/**
	 * Remove the X-Pingback header.
	 *
	 * @param array<string, string> $headers Response headers.
	 * @return array<string, string>
	 */
	public function remove_pingback_header( array $headers ): array {
		unset( $headers['X-Pingback'] );
		return $headers;
	}
}
