<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Checks;

use Brain\Monkey\Functions;
use WPShieldSpeed\Checks\Performance\AutoloadSizeCheck;
use WPShieldSpeed\Checks\Performance\DatabaseBloatCheck;
use WPShieldSpeed\Checks\Performance\ObjectCacheCheck;
use WPShieldSpeed\Checks\Performance\ResponseProbeCheck;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Checks\Status;
use WPShieldSpeed\Http\ProbeResponse;
use WPShieldSpeed\Performance\DbCleaner;
use WPShieldSpeed\Tests\Unit\Doubles\FakeHttpProbe;
use WPShieldSpeed\Tests\Unit\TestCase;

final class PerformanceChecksTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'size_format' )->alias( fn( $bytes ) => $bytes . ' B' );
		Functions\when( '_n' )->alias( fn( $single, $plural, $n ) => 1 === $n ? $single : $plural );
		Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
	}

	private function db( array $stats = array(), int $autoload = 0 ): DbCleaner {
		$db = \Mockery::mock( DbCleaner::class );
		$db->shouldReceive( 'stats' )->andReturn( $stats );
		$db->shouldReceive( 'autoload_report' )->andReturn(
			array(
				'bytes'   => $autoload,
				'count'   => 12,
				'largest' => array(),
			)
		);
		return $db;
	}

	public function test_object_cache(): void {
		Functions\when( 'wp_using_ext_object_cache' )->justReturn( true );
		$check = new ObjectCacheCheck();
		$this->assertSame( Status::PASS, $check->run()->status );
		$this->assertSame( 'performance', $check->category() );

		Functions\when( 'wp_using_ext_object_cache' )->justReturn( false );
		$this->assertSame( Status::WARN, $check->run()->status );
	}

	/**
	 * @return array<string, array{int, Status}>
	 */
	public static function autoload_sizes(): array {
		return array(
			'small'  => array( 100 * 1024, Status::PASS ),
			'large'  => array( AutoloadSizeCheck::WARN_BYTES, Status::WARN ),
			'huge'   => array( AutoloadSizeCheck::FAIL_BYTES + 1, Status::FAIL ),
		);
	}

	/**
	 * @dataProvider autoload_sizes
	 */
	public function test_autoload_thresholds( int $bytes, Status $expected ): void {
		$result = ( new AutoloadSizeCheck( $this->db( array(), $bytes ) ) )->run();
		$this->assertSame( $expected, $result->status );
		$this->assertSame( $bytes, $result->data['bytes'] );
	}

	public function test_database_bloat_thresholds(): void {
		$this->assertSame( Status::PASS, ( new DatabaseBloatCheck( $this->db( array( 'revisions' => 10 ) ) ) )->run()->status );

		$warn = ( new DatabaseBloatCheck( $this->db( array( 'revisions' => 600, 'spam_comments' => 400 ) ) ) )->run();
		$this->assertSame( Status::WARN, $warn->status );
		$this->assertSame( 1000, $warn->data['total'] );

		$this->assertSame( Status::FAIL, ( new DatabaseBloatCheck( $this->db( array( 'revisions' => DatabaseBloatCheck::FAIL_ROWS ) ) ) )->run()->status );
	}

	private function probe( ?ProbeResponse $response ): ResponseProbeCheck {
		return new ResponseProbeCheck( new FakeHttpProbe( null === $response ? array() : array( 'https://example.test/' => $response ) ) );
	}

	public function test_response_probe_outcomes(): void {
		$html = '<html><script src="a.js"></script><link rel="stylesheet" href="s.css"><img src="i.png"></html>';

		$this->assertSame( Status::SKIPPED, $this->probe( null )->run()->status );

		$fast = $this->probe( new ProbeResponse( 200, array(), $html, 0.2 ) )->run();
		$this->assertSame( Status::PASS, $fast->status );
		$this->assertSame( 200, $fast->data['ms'] );
		$this->assertSame( 1, $fast->data['scripts'] );

		$this->assertSame( Status::WARN, $this->probe( new ProbeResponse( 200, array(), $html, 1.0 ) )->run()->status );
		$this->assertSame( Status::WARN, $this->probe( new ProbeResponse( 200, array(), str_repeat( 'x', ResponseProbeCheck::HEAVY_HTML_BYTES ), 0.1 ) )->run()->status );
		$this->assertSame( Status::FAIL, $this->probe( new ProbeResponse( 200, array(), $html, 2.5 ) )->run()->status );

		$error = $this->probe( new ProbeResponse( 503, array(), '', 0.1 ) )->run();
		$this->assertSame( Status::FAIL, $error->status );
		$this->assertSame( Severity::HIGH, $error->severity );
	}

	public function test_measure_counts_assets(): void {
		$html = '<script src="1"></script><script>inline()</script><SCRIPT SRC="2"></SCRIPT>'
			. '<link rel="stylesheet" href="a"><link rel=stylesheet href="b"><link rel="preload">'
			. '<img src="x"><img src="y">';
		$m    = ResponseProbeCheck::measure( $html, 0.1234, 200 );
		$this->assertSame( 123, $m['ms'] );
		$this->assertSame( 2, $m['scripts'] );
		$this->assertSame( 2, $m['stylesheets'] );
		$this->assertSame( 2, $m['images'] );
		$this->assertSame( strlen( $html ), $m['html_bytes'] );
	}
}
