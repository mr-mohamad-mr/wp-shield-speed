<?php
/**
 * Front-end asset tweaks.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Modules;

use WPShieldSpeed\Core\ModuleInterface;
use WPShieldSpeed\Settings\Options;

/**
 * Emoji and oEmbed removal, version query strings, defer/async for scripts
 * and lazy-loading. Each tweak only acts on the front end and only while on.
 */
final class Assets implements ModuleInterface {

	/**
	 * Constructor.
	 *
	 * @param Options $options Settings.
	 */
	public function __construct( private Options $options ) {
	}

	/** {@inheritDoc} */
	public function id(): string {
		return 'assets';
	}

	/** {@inheritDoc} */
	public function register(): void {
		if ( $this->options->get( 'assets.disable_emojis' ) ) {
			add_action( 'init', array( $this, 'disable_emojis' ) );
		}
		if ( $this->options->get( 'assets.disable_embeds' ) ) {
			add_action( 'init', array( $this, 'disable_embeds' ), 9999 );
		}
		if ( $this->options->get( 'assets.remove_query_strings' ) ) {
			add_filter( 'script_loader_src', array( $this, 'strip_version' ), 15 );
			add_filter( 'style_loader_src', array( $this, 'strip_version' ), 15 );
		}
		if ( $this->options->get( 'assets.defer_js' ) || $this->options->get( 'assets.async_js' ) ) {
			add_filter( 'script_loader_tag', array( $this, 'add_loading_attribute' ), 10, 2 );
		}
		if ( $this->options->get( 'assets.lazy_load' ) ) {
			add_filter( 'wp_lazy_loading_enabled', array( $this, 'enable_lazy_loading' ), PHP_INT_MAX, 2 );
		}
	}

	/**
	 * Remove the emoji detection script, styles and related filters.
	 */
	public function disable_emojis(): void {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_action( 'admin_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
		add_filter( 'tiny_mce_plugins', array( $this, 'remove_tinymce_emoji' ) );
		add_filter( 'emoji_svg_url', '__return_false' );
	}

	/**
	 * Drop the TinyMCE emoji plugin.
	 *
	 * @param mixed $plugins TinyMCE plugins.
	 * @return array<int, string>
	 */
	public function remove_tinymce_emoji( $plugins ): array {
		return is_array( $plugins ) ? array_values( array_diff( $plugins, array( 'wpemoji' ) ) ) : array();
	}

	/**
	 * Stop advertising and auto-discovering oEmbeds (embedding YouTube etc. by URL keeps working).
	 */
	public function disable_embeds(): void {
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_action( 'wp_head', 'wp_oembed_add_host_js' );
		add_filter( 'embed_oembed_discover', '__return_false' );
		if ( ! is_admin() ) {
			wp_deregister_script( 'wp-embed' );
		}
	}

	/**
	 * Remove the ver= query argument from a front-end asset URL.
	 *
	 * @param mixed $src Asset URL.
	 * @return mixed
	 */
	public function strip_version( $src ) {
		if ( ! is_string( $src ) || is_admin() || ! str_contains( $src, 'ver=' ) ) {
			return $src;
		}
		return self::remove_query_arg( $src, 'ver' );
	}

	/**
	 * Add defer (or async) to a front-end script tag.
	 *
	 * @param string $tag    Script HTML.
	 * @param string $handle Script handle.
	 */
	public function add_loading_attribute( string $tag, string $handle ): string {
		if ( is_admin() || in_array( $handle, (array) $this->options->get( 'assets.js_exclude' ), true ) ) {
			return $tag;
		}
		// Leave tags with inline before/after code alone: deferring would reorder them.
		if ( 1 !== substr_count( $tag, '<script' ) || ! str_contains( $tag, ' src=' ) ) {
			return $tag;
		}
		if ( 1 === preg_match( '/\s(defer|async)[\s>=]/i', $tag ) || 1 === preg_match( '/type=["\']module["\']/i', $tag ) ) {
			return $tag;
		}
		$attribute = $this->options->get( 'assets.defer_js' ) ? 'defer' : 'async';
		return (string) preg_replace( '/<script\s/i', '<script ' . $attribute . ' ', $tag, 1 );
	}

	/**
	 * Keep native lazy-loading on even if another component switched it off.
	 *
	 * @param bool   $enabled  Current value.
	 * @param string $tag_name img or iframe.
	 */
	public function enable_lazy_loading( $enabled, $tag_name = 'img' ): bool {
		unset( $enabled );
		return in_array( $tag_name, array( 'img', 'iframe' ), true );
	}

	/**
	 * Remove one query argument from a URL without touching the rest.
	 *
	 * @param string $url URL.
	 * @param string $arg Argument name.
	 */
	public static function remove_query_arg( string $url, string $arg ): string {
		$parts = explode( '?', $url, 2 );
		if ( 2 !== count( $parts ) ) {
			return $url;
		}
		$fragment = '';
		$query    = $parts[1];
		$hash     = strpos( $query, '#' );
		if ( false !== $hash ) {
			$fragment = substr( $query, $hash );
			$query    = substr( $query, 0, $hash );
		}
		$kept = array_filter(
			explode( '&', $query ),
			static fn( string $pair ) => '' !== $pair && explode( '=', $pair, 2 )[0] !== $arg
		);
		return $parts[0] . ( array() === $kept ? '' : '?' . implode( '&', $kept ) ) . $fragment;
	}
}
