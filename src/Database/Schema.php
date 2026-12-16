<?php
/**
 * Table names and CREATE statements.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Database;

/**
 * Describes the custom tables used to store scan history.
 */
final class Schema {

	public const SCANS    = 'wpss_scans';
	public const FINDINGS = 'wpss_findings';

	/**
	 * Constructor.
	 *
	 * @param string $prefix          Table prefix ($wpdb->prefix).
	 * @param string $charset_collate Charset/collation clause ($wpdb->get_charset_collate()).
	 */
	public function __construct(
		private string $prefix,
		private string $charset_collate = ''
	) {
	}

	/**
	 * Fully-qualified scans table.
	 */
	public function scans_table(): string {
		return $this->prefix . self::SCANS;
	}

	/**
	 * Fully-qualified findings table.
	 */
	public function findings_table(): string {
		return $this->prefix . self::FINDINGS;
	}

	/**
	 * Every table this plugin owns.
	 *
	 * @return list<string>
	 */
	public function tables(): array {
		return array( $this->scans_table(), $this->findings_table() );
	}

	/**
	 * CREATE statements compatible with dbDelta (two spaces before PRIMARY KEY, one key per line).
	 *
	 * @return list<string>
	 */
	public function create_statements(): array {
		$collate = $this->charset_collate;

		return array(
			"CREATE TABLE {$this->scans_table()} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  scan_type varchar(20) NOT NULL DEFAULT 'full',
  trigger_source varchar(20) NOT NULL DEFAULT 'manual',
  status varchar(20) NOT NULL DEFAULT 'running',
  score tinyint(3) unsigned DEFAULT NULL,
  grade char(2) DEFAULT NULL,
  summary longtext DEFAULT NULL,
  started_at datetime NOT NULL,
  finished_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY started_at (started_at),
  KEY status (status)
) {$collate};",
			"CREATE TABLE {$this->findings_table()} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  scan_id bigint(20) unsigned NOT NULL,
  check_id varchar(64) NOT NULL,
  category varchar(20) NOT NULL,
  severity varchar(10) NOT NULL,
  status varchar(10) NOT NULL,
  title varchar(191) NOT NULL,
  message text NOT NULL,
  fixable tinyint(1) NOT NULL DEFAULT 0,
  data longtext DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY scan_id (scan_id),
  KEY check_status (check_id,status)
) {$collate};",
		);
	}
}
