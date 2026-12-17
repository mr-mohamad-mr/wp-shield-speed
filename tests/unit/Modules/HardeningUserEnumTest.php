<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Modules;

use Brain\Monkey\Functions;
use WPShieldSpeed\Modules\Hardening;
use WPShieldSpeed\Settings\Options;
use WPShieldSpeed\Tests\Unit\Doubles\FakeEnvironment;
use WPShieldSpeed\Tests\Unit\TestCase;

final class HardeningUserEnumTest extends TestCase {

	public function test_author_scan_detection(): void {
		$this->assertTrue( Hardening::is_author_scan( array( 'author' => '1' ), false ) );
		$this->assertTrue( Hardening::is_author_scan( array( 'author' => '2abc' ), false ) );
		$this->assertTrue( Hardening::is_author_scan( array( 'author' => '-1' ), false ) );
		$this->assertFalse( Hardening::is_author_scan( array( 'author' => '1' ), true ), 'admins may browse' );
		$this->assertFalse( Hardening::is_author_scan( array( 'author_name' => 'bob' ), false ) );
		$this->assertFalse( Hardening::is_author_scan( array( 'author' => array( 1 ) ), false ) );
		$this->assertFalse( Hardening::is_author_scan( array(), false ) );
	}

	public function test_toggle_registers_hooks(): void {
		$options = new Options();
		$options->set( 'hardening.block_user_enum', true );
		$module = new Hardening( $options, new FakeEnvironment() );
		$module->register();
		$this->assertSame( 1, has_action( 'template_redirect', array( $module, 'block_author_scan' ) ) );
		$this->assertNotFalse( has_filter( 'rest_endpoints', array( $module, 'restrict_user_endpoints' ) ) );
		$this->assertNotFalse( has_filter( 'oembed_response_data', array( $module, 'strip_oembed_author' ) ) );
	}

	public function test_rest_user_routes_hidden_from_visitors(): void {
		$endpoints = array(
			'/wp/v2/users'                                         => 1,
			'/wp/v2/users/(?P<id>[\d]+)'                           => 1,
			'/wp/v2/users/me'                                      => 1,
			'/wp/v2/users/(?P<user_id>(?:[\d]+|me))/application-passwords' => 1,
			'/wp/v2/posts'                                         => 1,
		);
		$module    = new Hardening( new Options(), new FakeEnvironment() );

		Functions\when( 'current_user_can' )->justReturn( false );
		$this->assertSame(
			array( '/wp/v2/users/me', '/wp/v2/users/(?P<user_id>(?:[\d]+|me))/application-passwords', '/wp/v2/posts' ),
			array_keys( $module->restrict_user_endpoints( $endpoints ) )
		);

		Functions\when( 'current_user_can' )->justReturn( true );
		$this->assertSame( $endpoints, $module->restrict_user_endpoints( $endpoints ) );
	}

	public function test_oembed_author_removed(): void {
		$data = ( new Hardening( new Options(), new FakeEnvironment() ) )->strip_oembed_author(
			array(
				'title'       => 'Hello',
				'author_name' => 'admin',
				'author_url'  => 'https://example.test/author/admin/',
			)
		);
		$this->assertSame( array( 'title' => 'Hello' ), $data );
	}
}
