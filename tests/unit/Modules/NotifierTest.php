<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Modules;

use Brain\Monkey\Functions;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Checks\Status;
use WPShieldSpeed\Modules\Notifier;
use WPShieldSpeed\Scan\Diff;
use WPShieldSpeed\Scan\Finding;
use WPShieldSpeed\Scan\ScanReport;
use WPShieldSpeed\Settings\Options;
use WPShieldSpeed\Tests\Unit\TestCase;

final class NotifierTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'get_bloginfo' )->justReturn( 'My Site' );
		Functions\when( 'wp_specialchars_decode' )->returnArg();
		Functions\when( 'admin_url' )->alias( fn( $p ) => 'https://example.test/wp-admin/' . $p );
	}

	private static function report( string $trigger, array $new = array(), string $grade = 'B', ?string $previous = 'B' ): ScanReport {
		$findings = array(
			new Finding( 'xmlrpc', 'security', Severity::MEDIUM, Status::FAIL, 'XML-RPC endpoint', 'xmlrpc.php accepts requests.' ),
			new Finding( 'core_version', 'security', Severity::HIGH, Status::PASS, 'Core', 'ok' ),
		);
		return new ScanReport( 3, 'full', $trigger, 85, $grade, array( 'security' => 85 ), $findings, new Diff( $new, array( 'old' ), array(), 2, -3 ), 'a', 'b', $previous );
	}

	private function notifier( bool $enabled = true ): Notifier {
		$options = new Options();
		$options->set( 'scan.email_notice', $enabled );
		return new Notifier( $options );
	}

	public function test_should_notify_rules(): void {
		$this->assertTrue( $this->notifier()->should_notify( self::report( 'cron', array( 'xmlrpc' ) ) ) );
		$this->assertTrue( $this->notifier()->should_notify( self::report( 'fallback', array(), 'C', 'B' ) ), 'grade dropped' );
		$this->assertFalse( $this->notifier()->should_notify( self::report( 'cron', array(), 'A', 'B' ) ), 'grade improved' );
		$this->assertFalse( $this->notifier()->should_notify( self::report( 'cron' ) ), 'nothing new' );
		$this->assertFalse( $this->notifier()->should_notify( self::report( 'manual', array( 'xmlrpc' ) ) ), 'manual scans never mail' );
		$this->assertFalse( $this->notifier( false )->should_notify( self::report( 'cron', array( 'xmlrpc' ) ) ), 'setting off' );
	}

	public function test_mail_content(): void {
		$n    = $this->notifier();
		$body = $n->body( self::report( 'cron', array( 'xmlrpc' ) ) );
		$this->assertSame( '[My Site] WP Shield & Speed scan: grade B (85/100)', $n->subject( self::report( 'cron' ) ) );
		$this->assertStringContainsString( '- [MEDIUM] XML-RPC endpoint: xmlrpc.php accepts requests.', $body );
		$this->assertStringContainsString( 'Resolved since the last scan: 1', $body );
		$this->assertStringContainsString( 'admin.php?page=wp-shield-speed', $body );
		$this->assertStringNotContainsString( 'Core', $body );
	}

	public function test_sends_to_admin_email(): void {
		$this->wp_options['admin_email'] = 'owner@example.test';
		Functions\when( 'is_email' )->returnArg();
		Functions\expect( 'wp_mail' )->once()->with( 'owner@example.test', \Mockery::type( 'string' ), \Mockery::type( 'string' ) )->andReturn( true );
		$this->assertTrue( $this->notifier()->maybe_notify( self::report( 'cron', array( 'xmlrpc' ) ) ) );
		$this->assertFalse( $this->notifier()->maybe_notify( 'not a report' ) );
	}

	public function test_action_callback_returns_nothing_but_still_sends(): void {
		$this->wp_options['admin_email'] = 'owner@example.test';
		Functions\when( 'is_email' )->returnArg();
		Functions\expect( 'wp_mail' )->once()->andReturn( true );
		$this->assertNull( $this->notifier()->on_scan_completed( self::report( 'cron', array( 'xmlrpc' ) ) ) );
	}

	public function test_registers_on_scan_completed(): void {
		$n = $this->notifier();
		$n->register();
		$this->assertNotFalse( has_action( 'wpss_scan_completed', array( $n, 'on_scan_completed' ) ) );
	}
}
