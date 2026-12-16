<?php
/**
 * Versioned schema migrations.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Database;

/**
 * Brings the custom tables up to the current schema version.
 *
 * The dbDelta() function is idempotent, so every migration step re-applies the full
 * CREATE statements; version-specific data changes go in $steps.
 */
final class Migrator {

	public const VERSION_OPTION = 'wpss_db_version';
	public const CURRENT        = '1.0.0';

	/**
	 * Runs dbDelta for a list of statements.
	 *
	 * @var callable(list<string>): mixed
	 */
	private $delta;

	/**
	 * Constructor.
	 *
	 * @param Schema                              $schema Schema.
	 * @param (callable(list<string>):mixed)|null $delta  dbDelta runner (injectable for tests).
	 */
	public function __construct( private Schema $schema, ?callable $delta = null ) {
		$this->delta = $delta ?? static function ( array $sql ) {
			if ( ! function_exists( 'dbDelta' ) ) {
				require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			}
			return dbDelta( $sql );
		};
	}

	/**
	 * Installed schema version, '0' when never installed.
	 */
	public function installed_version(): string {
		$version = get_option( self::VERSION_OPTION, '0' );
		return is_string( $version ) && '' !== $version ? $version : '0';
	}

	/**
	 * Whether the stored schema is older than the code's.
	 */
	public function needs_migration(): bool {
		return version_compare( $this->installed_version(), self::CURRENT, '<' );
	}

	/**
	 * Apply pending migrations.
	 *
	 * @return bool True when anything ran.
	 */
	public function migrate(): bool {
		if ( ! $this->needs_migration() ) {
			return false;
		}
		( $this->delta )( $this->schema->create_statements() );
		update_option( self::VERSION_OPTION, self::CURRENT, true );
		return true;
	}

	/**
	 * Drop all plugin tables and forget the version (used by uninstall).
	 *
	 * @param \wpdb $wpdb Database handle.
	 */
	public function drop( $wpdb ): void {
		foreach ( $this->schema->tables() as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- table names come from our own schema, not input.
		}
		delete_option( self::VERSION_OPTION );
	}
}
