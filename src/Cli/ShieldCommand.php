<?php
/**
 * WP-CLI commands.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Cli;

use WPShieldSpeed\Checks\CheckRegistry;
use WPShieldSpeed\Checks\FixableInterface;
use WPShieldSpeed\Checks\FixService;
use WPShieldSpeed\Demo\DemoSeeder;
use WPShieldSpeed\Performance\DbCleaner;
use WPShieldSpeed\Performance\PageCacheStore;
use WPShieldSpeed\Scan\Finding;
use WPShieldSpeed\Scan\ScanEngine;
use WPShieldSpeed\Scan\ScanInProgressException;
use WPShieldSpeed\Scan\ScanStore;

/**
 * Security and performance scans, fixes, cache and database tools.
 *
 * ## EXAMPLES
 *
 *     wp shield scan
 *     wp shield fix xmlrpc file_editing
 *     wp shield cache flush
 */
final class ShieldCommand {

	/**
	 * Constructor.
	 *
	 * @param ScanEngine     $engine   Scan engine.
	 * @param ScanStore      $store    Scan history.
	 * @param CheckRegistry  $registry Checks.
	 * @param FixService     $fixer    Fixes.
	 * @param PageCacheStore $cache    Page cache.
	 * @param DbCleaner      $db       Database cleanup.
	 * @param DemoSeeder     $demo     Sample scan history.
	 */
	public function __construct(
		private ScanEngine $engine,
		private ScanStore $store,
		private CheckRegistry $registry,
		private FixService $fixer,
		private PageCacheStore $cache,
		private DbCleaner $db,
		private DemoSeeder $demo
	) {
	}

	/**
	 * Register the commands with WP-CLI.
	 *
	 * @param self $command Instance.
	 */
	public static function register( self $command ): void {
		\WP_CLI::add_command( 'shield scan', array( $command, 'scan' ) );
		\WP_CLI::add_command( 'shield fix', array( $command, 'fix' ) );
		\WP_CLI::add_command( 'shield checks', array( $command, 'checks' ) );
		\WP_CLI::add_command( 'shield history', array( $command, 'history' ) );
		\WP_CLI::add_command( 'shield cache flush', array( $command, 'cache_flush' ) );
		\WP_CLI::add_command( 'shield cache status', array( $command, 'cache_status' ) );
		\WP_CLI::add_command( 'shield db stats', array( $command, 'db_stats' ) );
		\WP_CLI::add_command( 'shield db clean', array( $command, 'db_clean' ) );
		\WP_CLI::add_command( 'shield demo seed', array( $command, 'demo_seed' ) );
		\WP_CLI::add_command( 'shield demo clear', array( $command, 'demo_clear' ) );
	}

	/**
	 * Run a scan and print its findings.
	 *
	 * ## OPTIONS
	 *
	 * [--type=<type>]
	 * : Which checks to run.
	 * ---
	 * default: full
	 * options:
	 *   - full
	 *   - security
	 *   - performance
	 * ---
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 * ---
	 *
	 * [--problems]
	 * : Only list findings that need attention.
	 *
	 * ## EXAMPLES
	 *
	 *     wp shield scan --type=security --problems
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function scan( array $args, array $assoc_args ): void {
		unset( $args );
		$type   = $assoc_args['type'] ?? 'full';
		$format = $assoc_args['format'] ?? 'table';

		try {
			$report = $this->engine->run( $type, 'cli' );
		} catch ( ScanInProgressException $e ) {
			\WP_CLI::error( $e->getMessage() );
		} catch ( \InvalidArgumentException $e ) {
			\WP_CLI::error( $e->getMessage() );
		}

		if ( 'json' === $format ) {
			\WP_CLI::line( (string) wp_json_encode( $report->to_array(), JSON_PRETTY_PRINT ) );
			return;
		}

		$findings = isset( $assoc_args['problems'] ) ? $report->problems() : $report->findings;
		\WP_CLI\Utils\format_items( $format, self::rows( $findings ), array( 'check', 'category', 'status', 'severity', 'fixable', 'message' ) );

		foreach ( $report->category_scores as $category => $score ) {
			\WP_CLI::log( sprintf( '%s: %d/100', ucfirst( $category ), $score ) );
		}
		if ( null !== $report->diff->previous_id ) {
			\WP_CLI::log( sprintf( 'Since scan #%d: %d new, %d resolved.', $report->diff->previous_id, count( $report->diff->added ), count( $report->diff->resolved ) ) );
		}
		\WP_CLI::success( sprintf( 'Scan #%d finished: grade %s (%d/100).', $report->id, (string) $report->grade, (int) $report->score ) );
	}

	/**
	 * Apply (or revert) one-click fixes.
	 *
	 * ## OPTIONS
	 *
	 * [<check>...]
	 * : Check ids to fix. See `wp shield checks`.
	 *
	 * [--all]
	 * : Fix every fixable check that currently reports a problem.
	 *
	 * [--revert]
	 * : Undo the fix instead.
	 *
	 * ## EXAMPLES
	 *
	 *     wp shield fix xmlrpc user_enumeration
	 *     wp shield fix --all
	 *     wp shield fix security_headers --revert
	 *
	 * @param string[]              $args       Check ids.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function fix( array $args, array $assoc_args ): void {
		$revert = isset( $assoc_args['revert'] );

		if ( isset( $assoc_args['all'] ) ) {
			if ( $revert ) {
				\WP_CLI::error( '--all cannot be combined with --revert; name the checks to revert.' );
			}
			$results = $this->fixer->apply_all();
			if ( array() === $results ) {
				\WP_CLI::success( 'Nothing to fix: every fixable check passes.' );
				return;
			}
		} else {
			if ( array() === $args ) {
				\WP_CLI::error( 'Name at least one check id, or use --all.' );
			}
			$results = array();
			foreach ( $args as $id ) {
				$results[ $id ] = $revert ? $this->fixer->revert( $id ) : $this->fixer->apply( $id );
			}
		}

		$failed = 0;
		foreach ( $results as $id => $result ) {
			if ( $result->success ) {
				\WP_CLI::log( sprintf( '%s: %s', $id, $result->message ) );
			} else {
				++$failed;
				\WP_CLI::warning( sprintf( '%s: %s', $id, $result->message ) );
			}
		}

		if ( $failed > 0 ) {
			\WP_CLI::error( sprintf( '%d of %d failed.', $failed, count( $results ) ) );
		}
		\WP_CLI::success( sprintf( '%d %s.', count( $results ), $revert ? 'reverted' : 'fixed' ) );
	}

	/**
	 * List registered checks.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 * ---
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function checks( array $args, array $assoc_args ): void {
		unset( $args );
		$rows = array();
		foreach ( $this->registry->all() as $check ) {
			$rows[] = array(
				'id'       => $check->id(),
				'title'    => $check->title(),
				'category' => $check->category(),
				'severity' => $check->severity()->value,
				'fixable'  => $check instanceof FixableInterface ? 'yes' : 'no',
			);
		}
		\WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'id', 'title', 'category', 'severity', 'fixable' ) );
	}

	/**
	 * Show recent scans.
	 *
	 * ## OPTIONS
	 *
	 * [--limit=<limit>]
	 * : How many scans.
	 * ---
	 * default: 10
	 * ---
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 * ---
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function history( array $args, array $assoc_args ): void {
		unset( $args );
		$page = $this->store->paginate( 1, max( 1, (int) ( $assoc_args['limit'] ?? 10 ) ) );
		$rows = array_map(
			static fn( array $scan ) => array(
				'id'          => $scan['id'],
				'type'        => $scan['type'],
				'trigger'     => $scan['trigger'],
				'status'      => $scan['status'],
				'score'       => $scan['score'] ?? '-',
				'grade'       => $scan['grade'] ?? '-',
				'finished_at' => $scan['finished_at'] ?? '-',
			),
			$page['items']
		);
		\WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'id', 'type', 'trigger', 'status', 'score', 'grade', 'finished_at' ) );
	}

	/**
	 * Delete every cached page.
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function cache_flush( array $args = array(), array $assoc_args = array() ): void {
		unset( $args, $assoc_args );
		\WP_CLI::success( sprintf( 'Page cache flushed (%d files removed).', $this->cache->flush() ) );
	}

	/**
	 * Show page cache size.
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function cache_status( array $args = array(), array $assoc_args = array() ): void {
		unset( $args, $assoc_args );
		$stats = $this->cache->stats();
		\WP_CLI::log( sprintf( 'Cached pages: %d (%s) in %s', $stats['files'], (string) size_format( $stats['bytes'], 1 ), $this->cache->base_dir() ) );
	}

	/**
	 * Show removable rows and autoloaded options size.
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function db_stats( array $args = array(), array $assoc_args = array() ): void {
		unset( $args );
		$rows = array();
		foreach ( $this->db->stats() as $item => $count ) {
			$rows[] = array(
				'item'  => $item,
				'count' => $count,
			);
		}
		\WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'item', 'count' ) );
		$autoload = $this->db->autoload_report();
		\WP_CLI::log( sprintf( 'Autoloaded options: %d (%d bytes)', $autoload['count'], $autoload['bytes'] ) );
	}

	/**
	 * Permanently delete database clutter.
	 *
	 * ## OPTIONS
	 *
	 * [<item>...]
	 * : Items to clean: revisions, auto_drafts, trashed_posts, spam_comments, trashed_comments, expired_transients, orphan_postmeta. Defaults to all.
	 *
	 * [--dry-run]
	 * : Show how many rows each item would remove, and delete nothing.
	 *
	 * [--yes]
	 * : Skip the confirmation.
	 *
	 * ## EXAMPLES
	 *
	 *     wp shield db clean --dry-run
	 *     wp shield db clean revisions spam_comments --yes
	 *
	 * @param string[]              $args       Items.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function db_clean( array $args, array $assoc_args ): void {
		$items   = array() === $args ? DbCleaner::ITEMS : $args;
		$unknown = array_diff( $items, DbCleaner::ITEMS );
		if ( array() !== $unknown ) {
			\WP_CLI::error( 'Unknown item(s): ' . implode( ', ', $unknown ) );
		}
		if ( isset( $assoc_args['dry-run'] ) ) {
			$stats = $this->db->stats();
			foreach ( $items as $item ) {
				\WP_CLI::log( sprintf( '%s: %d would be removed', $item, $stats[ $item ] ?? 0 ) );
			}
			\WP_CLI::success( 'Dry run: nothing was deleted.' );
			return;
		}
		\WP_CLI::confirm( 'Permanently delete ' . implode( ', ', $items ) . '?', $assoc_args );
		foreach ( $this->db->clean( array_values( $items ) ) as $item => $count ) {
			\WP_CLI::log( sprintf( '%s: %d removed', $item, $count ) );
		}
		\WP_CLI::success( 'Database cleaned.' );
	}

	/**
	 * Add sample scan history (for demos and screenshots).
	 *
	 * Creates up to eight sample full scans, two days apart, that tell the story of a
	 * site being hardened. They are labelled "demo" and never touch real findings or settings.
	 *
	 * ## OPTIONS
	 *
	 * [--scans=<scans>]
	 * : How many sample scans to create (2 to 8).
	 * ---
	 * default: 8
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp shield demo seed
	 *     wp shield demo clear
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function demo_seed( array $args, array $assoc_args ): void {
		unset( $args );
		$scans = (int) ( $assoc_args['scans'] ?? DemoSeeder::MAX_SCANS );
		if ( $scans < 2 || $scans > DemoSeeder::MAX_SCANS ) {
			\WP_CLI::error( sprintf( '--scans must be between 2 and %d.', DemoSeeder::MAX_SCANS ) );
		}
		$ids = $this->demo->seed( $scans );
		if ( array() === $ids ) {
			\WP_CLI::error( 'No sample scans were created. Check that the plugin tables exist (deactivate and reactivate the plugin).' );
		}
		\WP_CLI::success( sprintf( 'Created %d sample scans (#%d to #%d). Remove them with `wp shield demo clear`.', count( $ids ), min( $ids ), max( $ids ) ) );
	}

	/**
	 * Remove the sample scan history created by `wp shield demo seed`.
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function demo_clear( array $args = array(), array $assoc_args = array() ): void {
		unset( $args, $assoc_args );
		\WP_CLI::success( sprintf( 'Removed %d sample scans.', $this->demo->clear() ) );
	}

	/**
	 * Table rows for findings.
	 *
	 * @param Finding[] $findings Findings.
	 * @return list<array<string, string>>
	 */
	private static function rows( array $findings ): array {
		return array_values(
			array_map(
				static fn( Finding $f ) => array(
					'check'    => $f->check_id,
					'category' => $f->category,
					'status'   => $f->status->value,
					'severity' => $f->severity->value,
					'fixable'  => $f->fixable ? 'yes' : 'no',
					'message'  => $f->message,
				),
				$findings
			)
		);
	}
}
