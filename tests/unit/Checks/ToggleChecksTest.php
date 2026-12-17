<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Checks;

use Brain\Monkey\Functions;
use WPShieldSpeed\Checks\AbstractToggleCheck;
use WPShieldSpeed\Checks\Performance\AssetOptimisationCheck;
use WPShieldSpeed\Checks\Performance\HeartbeatCheck;
use WPShieldSpeed\Checks\Performance\LazyLoadCheck;
use WPShieldSpeed\Checks\Performance\PageCacheCheck;
use WPShieldSpeed\Checks\Security\LoginLimitCheck;
use WPShieldSpeed\Checks\Security\UserEnumerationCheck;
use WPShieldSpeed\Checks\Status;
use WPShieldSpeed\Settings\Options;
use WPShieldSpeed\Tests\Unit\Doubles\FakeEnvironment;
use WPShieldSpeed\Tests\Unit\TestCase;

final class ToggleChecksTest extends TestCase {

	/**
	 * @return array<string, array{0: callable(Options): AbstractToggleCheck, 1: array<string, mixed>, 2: Status}>
	 */
	public static function checks(): array {
		return array(
			'user enumeration' => array( static fn( Options $o ) => new UserEnumerationCheck( $o ), array(), Status::FAIL ),
			'login limit'      => array( static fn( Options $o ) => new LoginLimitCheck( $o ), array( 'login.limit_attempts' => false ), Status::FAIL ),
			'asset tweaks'     => array( static fn( Options $o ) => new AssetOptimisationCheck( $o ), array(), Status::WARN ),
			'heartbeat'        => array( static fn( Options $o ) => new HeartbeatCheck( $o ), array(), Status::WARN ),
			'lazy load'        => array( static fn( Options $o ) => new LazyLoadCheck( $o ), array( 'assets.lazy_load' => false ), Status::FAIL ),
			'page cache'       => array( static fn( Options $o ) => new PageCacheCheck( $o, new FakeEnvironment(), '/nonexistent' ), array(), Status::FAIL ),
		);
	}

	/**
	 * @dataProvider checks
	 */
	public function test_fix_then_revert_restores_previous_state( callable $factory, array $initial, Status $problem ): void {
		Functions\when( 'wp_lazy_loading_enabled' )->justReturn( false );
		$options = new Options();
		$options->update( $initial );
		$before = $options->all();
		$check  = $factory( $options );

		$this->assertSame( $problem, $check->run()->status );
		$this->assertTrue( $check->fix()->success );
		$this->assertSame( Status::PASS, $check->run()->status );
		$this->assertArrayHasKey( $check->id(), $this->wp_options[ AbstractToggleCheck::BACKUP_OPTION ] );

		$this->assertTrue( $check->revert()->success );
		$this->assertSame( $before, $options->all() );
		$this->assertSame( $problem, $check->run()->status );
		$this->assertArrayNotHasKey( $check->id(), $this->wp_options[ AbstractToggleCheck::BACKUP_OPTION ] );
	}

	public function test_second_fix_does_not_overwrite_backup(): void {
		$options = new Options();
		$check   = new HeartbeatCheck( $options );
		$check->fix();
		$check->fix();
		$check->revert();
		$this->assertSame( 'default', $options->get( 'heartbeat.mode' ) );
	}

	public function test_revert_without_backup_falls_back_to_defaults(): void {
		$options = new Options();
		$options->set( 'heartbeat.mode', 'slow' );
		( new HeartbeatCheck( $options ) )->revert();
		$this->assertSame( 'default', $options->get( 'heartbeat.mode' ) );

		// Default equals the target: flip booleans so revert still changes something.
		$options->set( 'login.limit_attempts', true );
		( new LoginLimitCheck( $options ) )->revert();
		$this->assertFalse( $options->get( 'login.limit_attempts' ) );
	}

	public function test_lazy_load_passes_when_core_lazy_loading_is_on(): void {
		Functions\when( 'wp_lazy_loading_enabled' )->justReturn( true );
		$options = new Options();
		$options->set( 'assets.lazy_load', false );
		$this->assertSame( Status::PASS, ( new LazyLoadCheck( $options ) )->run()->status );
	}

	public function test_page_cache_passes_with_another_advanced_cache(): void {
		$dir = sys_get_temp_dir() . '/wpss-content-' . uniqid();
		mkdir( $dir );
		touch( $dir . '/advanced-cache.php' );
		$check  = new PageCacheCheck( new Options(), new FakeEnvironment( array( 'WP_CACHE' => true ) ), $dir );
		$result = $check->run();
		unlink( $dir . '/advanced-cache.php' );
		rmdir( $dir );

		$this->assertSame( Status::PASS, $result->status );
		$this->assertSame( 'advanced-cache', $result->data['source'] );
		$this->assertSame( 'performance', $check->category() );
	}

	public function test_asset_check_lists_what_is_off(): void {
		$options = new Options();
		$options->set( 'assets.disable_emojis', true );
		$result = ( new AssetOptimisationCheck( $options ) )->run();
		$this->assertSame( array( 'disable_embeds', 'remove_query_strings' ), $result->data['off'] );
	}

	public function test_login_limit_message_mentions_configuration(): void {
		$options = new Options();
		$options->update(
			array(
				'login.max_attempts'    => 3,
				'login.lockout_minutes' => 30,
			)
		);
		$result = ( new LoginLimitCheck( $options ) )->run();
		$this->assertSame( Status::PASS, $result->status );
		$this->assertStringContainsString( '3 failed', $result->message );
		$this->assertStringContainsString( '30 minutes', $result->message );
	}
}
