<?php
/**
 * Directory listing check.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks\Security;

use WPShieldSpeed\Checks\AbstractCheck;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\FixableInterface;
use WPShieldSpeed\Checks\FixResult;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Http\HttpProbe;

/**
 * Requests the uploads folder and looks for an auto-generated "Index of" page.
 * The fix drops a marked index.php into it; revert removes only that file.
 */
final class DirectoryListingCheck extends AbstractCheck implements FixableInterface {

	public const MARKER = "<?php\n// Silence is golden. Added by WP Shield & Speed to stop directory listing.\n";

	/**
	 * Constructor.
	 *
	 * @param HttpProbe $http HTTP client.
	 */
	public function __construct( private HttpProbe $http ) {
	}

	/** {@inheritDoc} */
	public function id(): string {
		return 'directory_listing';
	}

	/** {@inheritDoc} */
	public function title(): string {
		return __( 'Directory listing', 'wp-shield-speed' );
	}

	/** {@inheritDoc} */
	public function severity(): Severity {
		return Severity::MEDIUM;
	}

	/** {@inheritDoc} */
	public function run(): CheckResult {
		$uploads = self::uploads();
		if ( null === $uploads ) {
			return CheckResult::skipped( __( 'The uploads folder is not available.', 'wp-shield-speed' ) );
		}

		$response  = $this->http->get( trailingslashit( $uploads['url'] ) );
		$has_index = self::has_index_file( $uploads['dir'] );

		if ( null !== $response && 200 === $response->code && self::looks_like_listing( $response->body ) ) {
			return CheckResult::fail(
				__( 'The uploads folder lists its files to anyone who opens it.', 'wp-shield-speed' ),
				array( 'url' => $uploads['url'] )
			);
		}

		if ( null === $response && ! $has_index ) {
			return CheckResult::warn(
				__( 'The uploads folder has no index file and could not be requested to confirm listing is off.', 'wp-shield-speed' ),
				array( 'url' => $uploads['url'] ),
				Severity::LOW
			);
		}

		return CheckResult::pass( __( 'The uploads folder does not list its files.', 'wp-shield-speed' ) );
	}

	/** {@inheritDoc} */
	public function fix(): FixResult {
		$uploads = self::uploads();
		if ( null === $uploads || ! is_dir( $uploads['dir'] ) ) {
			return FixResult::failed( __( 'The uploads folder is not available.', 'wp-shield-speed' ) );
		}
		$file = trailingslashit( $uploads['dir'] ) . 'index.php';
		if ( file_exists( $file ) ) {
			return FixResult::ok( __( 'The uploads folder already has an index.php.', 'wp-shield-speed' ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- WP_Filesystem is not loaded outside wp-admin; tiny static file.
		if ( false === file_put_contents( $file, self::MARKER ) ) {
			return FixResult::failed( __( 'Could not write index.php to the uploads folder.', 'wp-shield-speed' ) );
		}
		return FixResult::ok( __( 'Added an empty index.php to the uploads folder.', 'wp-shield-speed' ) );
	}

	/** {@inheritDoc} */
	public function revert(): FixResult {
		$uploads = self::uploads();
		if ( null === $uploads ) {
			return FixResult::failed( __( 'The uploads folder is not available.', 'wp-shield-speed' ) );
		}
		$file = trailingslashit( $uploads['dir'] ) . 'index.php';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		if ( ! file_exists( $file ) || self::MARKER !== file_get_contents( $file ) ) {
			return FixResult::failed( __( 'No index.php added by WP Shield & Speed was found; nothing was removed.', 'wp-shield-speed' ) );
		}
		wp_delete_file( $file );
		return FixResult::ok( __( 'Removed the index.php added by WP Shield & Speed.', 'wp-shield-speed' ) );
	}

	/**
	 * Whether a body is a server-generated listing (Apache, nginx, LiteSpeed, IIS).
	 *
	 * @param string $body Response body.
	 */
	public static function looks_like_listing( string $body ): bool {
		return 1 === preg_match( '#<title>\s*Index of /|<h1>\s*Index of /|\[To Parent Directory\]#i', $body );
	}

	/**
	 * Whether a directory contains an index document.
	 *
	 * @param string $dir Directory.
	 */
	private static function has_index_file( string $dir ): bool {
		foreach ( array( 'index.php', 'index.html', 'index.htm' ) as $name ) {
			if ( file_exists( trailingslashit( $dir ) . $name ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Base uploads dir and URL.
	 *
	 * @return array{dir: string, url: string}|null
	 */
	private static function uploads(): ?array {
		$uploads = wp_upload_dir( null, false );
		if ( ! is_array( $uploads ) || ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) || empty( $uploads['baseurl'] ) ) {
			return null;
		}
		return array(
			'dir' => (string) $uploads['basedir'],
			'url' => (string) $uploads['baseurl'],
		);
	}
}
