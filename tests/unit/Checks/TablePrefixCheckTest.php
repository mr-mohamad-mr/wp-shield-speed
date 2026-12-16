<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Checks;

use WPShieldSpeed\Checks\Security\TablePrefixCheck;
use WPShieldSpeed\Checks\Status;
use WPShieldSpeed\Tests\Unit\TestCase;

final class TablePrefixCheckTest extends TestCase {

	public function test_default_prefix_warns(): void {
		$this->assertSame( Status::WARN, ( new TablePrefixCheck( 'wp_' ) )->run()->status );
		$this->assertSame( Status::WARN, ( new TablePrefixCheck( 'WP_' ) )->run()->status );
	}

	public function test_custom_prefix_passes(): void {
		$result = ( new TablePrefixCheck( 'k7x_' ) )->run();
		$this->assertSame( Status::PASS, $result->status );
		$this->assertSame( 'k7x_', $result->data['prefix'] );
	}
}
