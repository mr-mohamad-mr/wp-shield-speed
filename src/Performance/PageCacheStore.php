<?php
/**
 * Disk storage for cached pages.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Performance;

/**
 * Stores one HTML file per host + path under wp-content/cache/wpss/.
 *
 * Plain PHP file functions are used on purpose: WP_Filesystem is not loaded on
 * front-end requests, and the files live in a folder this plugin owns.
 *
 * phpcs:disable WordPress.WP.AlternativeFunctions
 */
class PageCacheStore {

	/**
	 * Constructor.
	 *
	 * @param string $base_dir Cache root, e.g. WP_CONTENT_DIR . '/cache/wpss'.
	 */
	public function __construct( private string $base_dir ) {
		$this->base_dir = rtrim( $base_dir, '/\\' );
	}

	/**
	 * Cache root.
	 */
	public function base_dir(): string {
		return $this->base_dir;
	}

	/**
	 * File path for a page.
	 *
	 * @param string $host Host name.
	 * @param string $path Request path.
	 */
	public function file( string $host, string $path ): string {
		$host = preg_replace( '/[^a-z0-9.\-]/', '', strtolower( $host ) );
		$host = '' === $host ? 'default' : $host;
		return $this->base_dir . '/' . $host . '/' . md5( $path ) . '.html';
	}

	/**
	 * Cached HTML when present and younger than the TTL.
	 *
	 * @param string $host Host.
	 * @param string $path Path.
	 * @param int    $ttl  Max age in seconds.
	 * @param int    $now  Current time.
	 */
	public function get( string $host, string $path, int $ttl, int $now ): ?string {
		$file = $this->file( $host, $path );
		if ( ! is_file( $file ) ) {
			return null;
		}
		$mtime = filemtime( $file );
		if ( false === $mtime || $now - $mtime > $ttl ) {
			return null;
		}
		$html = file_get_contents( $file );
		return false === $html || '' === $html ? null : $html;
	}

	/**
	 * Store HTML atomically (write to a temp file, then rename).
	 *
	 * @param string $host Host.
	 * @param string $path Path.
	 * @param string $html Page HTML.
	 */
	public function put( string $host, string $path, string $html ): bool {
		$file = $this->file( $host, $path );
		$dir  = dirname( $file );
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		$this->protect( $this->base_dir );
		$tmp = $file . '.' . uniqid( '', true ) . '.tmp';
		if ( false === file_put_contents( $tmp, $html, LOCK_EX ) ) {
			return false;
		}
		if ( ! rename( $tmp, $file ) ) {
			wp_delete_file( $tmp );
			return false;
		}
		return true;
	}

	/**
	 * Delete every cached page. Returns the number of files removed.
	 */
	public function flush(): int {
		$deleted = 0;
		foreach ( $this->files() as $file ) {
			if ( unlink( $file ) ) {
				++$deleted;
			}
		}
		return $deleted;
	}

	/**
	 * Cached page count and size.
	 *
	 * @return array{files: int, bytes: int}
	 */
	public function stats(): array {
		$files = 0;
		$bytes = 0;
		foreach ( $this->files() as $file ) {
			++$files;
			$bytes += (int) filesize( $file );
		}
		return array(
			'files' => $files,
			'bytes' => $bytes,
		);
	}

	/**
	 * Every cached HTML file.
	 *
	 * @return list<string>
	 */
	private function files(): array {
		if ( ! is_dir( $this->base_dir ) ) {
			return array();
		}
		$found = glob( $this->base_dir . '/*/*.html' );
		return is_array( $found ) ? $found : array();
	}

	/**
	 * Keep the cache folder from being listed or served raw.
	 *
	 * @param string $dir Cache root.
	 */
	private function protect( string $dir ): void {
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
		}
	}
}
