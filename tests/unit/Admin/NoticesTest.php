<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Admin;

use WPShieldSpeed\Admin\Notices;
use WPShieldSpeed\Tests\Unit\TestCase;

final class NoticesTest extends TestCase {

	public function test_flash_is_taken_once_per_user(): void {
		$notices = new Notices();
		$notices->flash( 5, 'success', 'Saved' );

		$this->assertNull( $notices->take( 6 ), 'another user sees nothing' );
		$this->assertSame( array( 'success', 'Saved' ), $notices->take( 5 ) );
		$this->assertNull( $notices->take( 5 ), 'shown once' );
	}

	public function test_unknown_type_becomes_info_and_garbage_is_ignored(): void {
		$notices = new Notices();
		$notices->flash( 1, 'sparkly', 'Hi' );
		$this->assertSame( array( 'info', 'Hi' ), $notices->take( 1 ) );

		$this->transients['t:wpss_notice_2'] = 'corrupt';
		$this->assertNull( $notices->take( 2 ) );
		$this->assertArrayNotHasKey( 't:wpss_notice_2', $this->transients );
	}

	public function test_render_escapes_message_and_type(): void {
		ob_start();
		Notices::render( 'error', '<script>alert(1)</script>' );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'notice-error', $html );
		$this->assertStringNotContainsString( '<script>', $html );

		ob_start();
		Notices::render( '" onmouseover="x', 'm' );
		$this->assertStringContainsString( 'notice-info', (string) ob_get_clean() );
	}
}
