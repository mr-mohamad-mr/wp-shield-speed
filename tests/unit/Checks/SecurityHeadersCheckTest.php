<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Checks;

use Brain\Monkey\Functions;
use WPShieldSpeed\Checks\Security\SecurityHeadersCheck;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Checks\Status;
use WPShieldSpeed\Http\ProbeResponse;
use WPShieldSpeed\Settings\Options;
use WPShieldSpeed\Tests\Unit\Doubles\FakeHttpProbe;
use WPShieldSpeed\Tests\Unit\TestCase;

final class SecurityHeadersCheckTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
	}

	private function http( array $headers ): FakeHttpProbe {
		return new FakeHttpProbe( array( 'https://example.test/' => new ProbeResponse( 200, $headers, '<html></html>', 0.1 ) ) );
	}

	public function test_fails_listing_missing_headers(): void {
		$result = ( new SecurityHeadersCheck( new Options(), $this->http( array( 'x-frame-options' => 'DENY' ) ) ) )->run();
		$this->assertSame( Status::FAIL, $result->status );
		$this->assertSame( array( 'x-content-type-options', 'referrer-policy', 'permissions-policy' ), $result->data['missing'] );
		$this->assertFalse( $result->data['hsts'] );
	}

	public function test_passes_when_all_present(): void {
		$headers                              = array_fill_keys( SecurityHeadersCheck::EXPECTED, 'x' );
		$headers['strict-transport-security'] = 'max-age=1';
		$result                               = ( new SecurityHeadersCheck( new Options(), $this->http( $headers ) ) )->run();
		$this->assertSame( Status::PASS, $result->status );
		$this->assertTrue( $result->data['hsts'] );
	}

	public function test_warns_when_enabled_but_stripped(): void {
		$options = new Options();
		$options->set( 'headers.enabled', true );
		$result = ( new SecurityHeadersCheck( $options, $this->http( array() ) ) )->run();
		$this->assertSame( Status::WARN, $result->status );
		$this->assertSame( Severity::LOW, $result->severity );
	}

	public function test_unreachable_home_page_depends_on_setting(): void {
		$options = new Options();
		$check   = new SecurityHeadersCheck( $options, new FakeHttpProbe() );
		$this->assertSame( Status::FAIL, $check->run()->status );
		$check->fix();
		$this->assertSame( Status::PASS, $check->run()->status );
		$this->assertTrue( $options->get( 'headers.enabled' ) );
		$this->assertFalse( $options->get( 'headers.hsts' ), 'HSTS must stay opt-in' );
	}
}
