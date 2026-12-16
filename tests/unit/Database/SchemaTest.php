<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Database;

use PHPUnit\Framework\TestCase;
use WPShieldSpeed\Database\Schema;

final class SchemaTest extends TestCase {

	public function test_table_names_use_prefix(): void {
		$schema = new Schema( 'xy_' );
		$this->assertSame( 'xy_wpss_scans', $schema->scans_table() );
		$this->assertSame( 'xy_wpss_findings', $schema->findings_table() );
		$this->assertSame( array( 'xy_wpss_scans', 'xy_wpss_findings' ), $schema->tables() );
	}

	public function test_statements_are_dbdelta_compatible(): void {
		$sql = ( new Schema( 'wp_', 'DEFAULT CHARSET=utf8mb4' ) )->create_statements();
		$this->assertCount( 2, $sql );
		foreach ( $sql as $statement ) {
			$this->assertStringStartsWith( 'CREATE TABLE wp_wpss_', $statement );
			// dbDelta requires exactly two spaces between PRIMARY KEY and the column list.
			$this->assertMatchesRegularExpression( '/PRIMARY KEY  \(id\)/', $statement );
			$this->assertStringContainsString( 'DEFAULT CHARSET=utf8mb4', $statement );
			$this->assertStringNotContainsString( 'IF NOT EXISTS', $statement );
		}
	}

	public function test_findings_reference_scans_and_index_lookups(): void {
		$sql = ( new Schema( 'wp_' ) )->create_statements()[1];
		$this->assertStringContainsString( 'scan_id bigint(20) unsigned NOT NULL', $sql );
		$this->assertStringContainsString( 'KEY scan_id (scan_id)', $sql );
		$this->assertStringContainsString( 'KEY check_status (check_id,status)', $sql );
	}
}
