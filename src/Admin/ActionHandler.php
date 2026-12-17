<?php
/**
 * Non-JavaScript form handlers (admin-post.php) for scans, fixes and tools.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Admin;

use WPShieldSpeed\Checks\FixService;
use WPShieldSpeed\Core\ModuleInterface;
use WPShieldSpeed\Performance\DbCleaner;
use WPShieldSpeed\Performance\PageCacheStore;
use WPShieldSpeed\Scan\ScanEngine;
use WPShieldSpeed\Scan\ScanInProgressException;

/**
 * Every handler checks the capability and a nonce before it does anything, then
 * redirects back with a one-shot notice. The same operations are reachable with
 * JavaScript through the REST API; these handlers keep the screens usable
 * without it.
 */
final class ActionHandler implements ModuleInterface {

	public const ACTIONS = array( 'run_scan', 'fix', 'revert', 'fix_all', 'flush_cache', 'clean_db' );

	/**
	 * Constructor.
	 *
	 * @param ScanEngine     $engine  Scan engine.
	 * @param FixService     $fixer   Fixes.
	 * @param PageCacheStore $cache   Page cache.
	 * @param DbCleaner      $db      Database cleanup.
	 * @param Notices        $notices Flash notices.
	 */
	public function __construct(
		private ScanEngine $engine,
		private FixService $fixer,
		private PageCacheStore $cache,
		private DbCleaner $db,
		private Notices $notices
	) {
	}

	/** {@inheritDoc} */
	public function id(): string {
		return 'admin-actions';
	}

	/** {@inheritDoc} */
	public function register(): void {
		foreach ( self::ACTIONS as $action ) {
			add_action( 'admin_post_wpss_' . $action, fn() => $this->dispatch( $action ) );
		}
	}

	/**
	 * Entry point of every admin-post action.
	 *
	 * @param string $action One of ACTIONS.
	 */
	public function dispatch( string $action ): void {
		if ( ! in_array( $action, self::ACTIONS, true ) ) {
			wp_die( esc_html__( 'Unknown action.', 'wp-shield-speed' ), '', array( 'response' => 400 ) );
		}
		if ( ! current_user_can( Ui::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to manage WP Shield & Speed.', 'wp-shield-speed' ), '', array( 'response' => 403 ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is verified right below; the check id is part of its action.
		$check_id = isset( $_POST['check_id'] ) ? sanitize_key( wp_unslash( (string) $_POST['check_id'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		check_admin_referer( self::nonce_action( $action, $check_id ) );

		$input = array(
			'check_id' => $check_id,
			'type'     => isset( $_POST['scan_type'] ) ? sanitize_key( wp_unslash( (string) $_POST['scan_type'] ) ) : 'full',
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every element is passed through sanitize_key().
			'items'    => isset( $_POST['items'] ) ? array_map( 'sanitize_key', array_map( 'strval', (array) wp_unslash( $_POST['items'] ) ) ) : array(),
		);

		$notice = $this->perform( $action, $input );
		$this->notices->flash( get_current_user_id(), $notice['type'], $notice['message'] );

		$return = isset( $_POST['wpss_return'] ) ? sanitize_key( wp_unslash( (string) $_POST['wpss_return'] ) ) : Ui::SLUG_OVERVIEW;
		wp_safe_redirect( Ui::url( $return ) );
		exit;
	}

	/**
	 * Nonce action for a handler.
	 *
	 * @param string $action   Action without prefix.
	 * @param string $check_id Check id for fix and revert.
	 */
	public static function nonce_action( string $action, string $check_id = '' ): string {
		$suffix = in_array( $action, array( 'fix', 'revert' ), true ) && '' !== $check_id ? '_' . $check_id : '';
		return 'wpss_' . $action . $suffix;
	}

	/**
	 * Do the work and describe the outcome.
	 *
	 * @param string                                                    $action One of ACTIONS.
	 * @param array{check_id?: string, type?: string, items?: string[]} $input  Sanitised input.
	 * @return array{type: string, message: string}
	 */
	public function perform( string $action, array $input ): array {
		return match ( $action ) {
			'run_scan'    => $this->run_scan( (string) ( $input['type'] ?? 'full' ) ),
			'fix'         => $this->fix( (string) ( $input['check_id'] ?? '' ), true ),
			'revert'      => $this->fix( (string) ( $input['check_id'] ?? '' ), false ),
			'fix_all'     => $this->fix_all(),
			'flush_cache' => $this->flush_cache(),
			'clean_db'    => $this->clean_db( (array) ( $input['items'] ?? array() ) ),
			default       => $this->notice( 'error', __( 'Unknown action.', 'wp-shield-speed' ) ),
		};
	}

	/**
	 * Run a scan.
	 *
	 * @param string $type Scan type.
	 * @return array{type: string, message: string}
	 */
	private function run_scan( string $type ): array {
		$type = in_array( $type, ScanEngine::TYPES, true ) ? $type : 'full';
		try {
			$report = $this->engine->run( $type, 'manual' );
		} catch ( ScanInProgressException $e ) {
			return $this->notice( 'warning', $e->getMessage() );
		} catch ( \Throwable $e ) {
			/* translators: %s: error message. */
			return $this->notice( 'error', sprintf( __( 'The scan failed: %s', 'wp-shield-speed' ), $e->getMessage() ) );
		}

		return $this->notice(
			'success',
			sprintf(
				/* translators: 1: score, 2: grade, 3: number of problems. */
				__( 'Scan finished: score %1$s (grade %2$s), %3$d problems found.', 'wp-shield-speed' ),
				null === $report->score ? '—' : (string) $report->score,
				$report->grade ?? '—',
				count( $report->problems() )
			)
		);
	}

	/**
	 * Apply or revert one fix.
	 *
	 * @param string $check_id Check id.
	 * @param bool   $apply    True to apply, false to revert.
	 * @return array{type: string, message: string}
	 */
	private function fix( string $check_id, bool $apply ): array {
		$result = $apply ? $this->fixer->apply( $check_id ) : $this->fixer->revert( $check_id );
		return $this->notice( $result->success ? 'success' : 'error', $result->message );
	}

	/**
	 * Apply every available fix.
	 *
	 * @return array{type: string, message: string}
	 */
	private function fix_all(): array {
		$results = $this->fixer->apply_all();
		if ( array() === $results ) {
			return $this->notice( 'info', __( 'Nothing to fix: no fixable problems right now.', 'wp-shield-speed' ) );
		}
		$ok = count( array_filter( $results, static fn( $r ) => $r->success ) );
		return $this->notice(
			count( $results ) === $ok ? 'success' : 'warning',
			sprintf(
				/* translators: 1: fixes applied, 2: fixes tried. */
				__( 'Applied %1$d of %2$d fixes. Run a new scan to update your score.', 'wp-shield-speed' ),
				$ok,
				count( $results )
			)
		);
	}

	/**
	 * Empty the page cache.
	 *
	 * @return array{type: string, message: string}
	 */
	private function flush_cache(): array {
		$deleted = $this->cache->flush();
		return $this->notice(
			'success',
			sprintf(
				/* translators: %d: number of cached pages. */
				_n( 'Page cache cleared: %d page removed.', 'Page cache cleared: %d pages removed.', $deleted, 'wp-shield-speed' ),
				$deleted
			)
		);
	}

	/**
	 * Clean selected database items.
	 *
	 * @param string[] $items Selected items.
	 * @return array{type: string, message: string}
	 */
	private function clean_db( array $items ): array {
		$items = array_values( array_intersect( DbCleaner::ITEMS, $items ) );
		if ( array() === $items ) {
			return $this->notice( 'warning', __( 'Select at least one item to clean.', 'wp-shield-speed' ) );
		}
		$done = $this->db->clean( $items );
		return $this->notice(
			'success',
			sprintf(
				/* translators: %d: number of rows removed. */
				_n( 'Database cleaned: %d row removed.', 'Database cleaned: %d rows removed.', array_sum( $done ), 'wp-shield-speed' ),
				array_sum( $done )
			)
		);
	}

	/**
	 * Build a notice.
	 *
	 * @param string $type    Notice type.
	 * @param string $message Message.
	 * @return array{type: string, message: string}
	 */
	private function notice( string $type, string $message ): array {
		return array(
			'type'    => $type,
			'message' => $message,
		);
	}
}
