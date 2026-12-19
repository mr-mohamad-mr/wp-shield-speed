<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Integration;

use WPShieldSpeed\Checks\CheckRegistry;
use WPShieldSpeed\Checks\Status;
use WPShieldSpeed\Modules\Hardening;
use WPShieldSpeed\Plugin;
use WPShieldSpeed\Settings\Options;

final class SecurityChecksTest extends \WP_UnitTestCase {

	private function registry(): CheckRegistry {
		return Plugin::instance()->container()->get( CheckRegistry::class );
	}

	public function test_all_registered_checks_run_without_errors(): void {
		foreach ( $this->registry()->run_all() as $id => $result ) {
			$this->assertNotSame( Status::ERROR, $result->status, "{$id}: {$result->message}" );
		}
	}

	public function test_admin_username_check_sees_real_users(): void {
		$check = $this->registry()->get( 'admin_username' );
		// The WP test install creates an "admin" user.
		$this->assertSame( Status::FAIL, $check->run()->status );

		$admin = get_user_by( 'login', 'admin' );
		require_once ABSPATH . 'wp-admin/includes/user.php';
		if ( is_multisite() ) {
			// On multisite wp_delete_user() only removes the user from one site; the login still exists.
			require_once ABSPATH . 'wp-admin/includes/ms.php';
			revoke_super_admin( $admin->ID ); // Super admins cannot be deleted.
			wpmu_delete_user( $admin->ID );
		} else {
			wp_delete_user( $admin->ID );
		}
		$this->assertSame( Status::PASS, $check->run()->status );
	}

	public function test_xmlrpc_fix_disables_xmlrpc_through_core_filter(): void {
		$check = $this->registry()->get( 'xmlrpc' );
		$this->assertTrue( $check->fix()->success );

		( new Hardening( Plugin::instance()->container()->get( Options::class ), new \WPShieldSpeed\Core\Environment() ) )->register();
		$this->assertFalse( apply_filters( 'xmlrpc_enabled', true ) );

		$check->revert();
		remove_all_filters( 'xmlrpc_enabled' );
		$this->assertSame( Status::FAIL, $check->run()->status );
	}
}
