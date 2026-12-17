<?php
declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Modules;

use Brain\Monkey\Functions;
use WPShieldSpeed\Modules\Assets;
use WPShieldSpeed\Settings\Options;
use WPShieldSpeed\Tests\Unit\TestCase;

final class AssetsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'is_admin' )->justReturn( false );
	}

	public function test_registers_only_enabled_tweaks(): void {
		$options = new Options();
		$options->set( 'assets.lazy_load', false );
		$module = new Assets( $options );
		$module->register();
		$this->assertFalse( has_action( 'init', array( $module, 'disable_emojis' ) ) );
		$this->assertFalse( has_filter( 'script_loader_tag', array( $module, 'add_loading_attribute' ) ) );
		$this->assertFalse( has_filter( 'wp_lazy_loading_enabled', array( $module, 'enable_lazy_loading' ) ) );
	}

	public function test_registers_all_tweaks(): void {
		$options = new Options();
		$options->update(
			array(
				'assets.disable_emojis'       => true,
				'assets.disable_embeds'       => true,
				'assets.remove_query_strings' => true,
				'assets.async_js'             => true,
			)
		);
		$module = new Assets( $options );
		$module->register();
		$this->assertNotFalse( has_action( 'init', array( $module, 'disable_emojis' ) ) );
		$this->assertSame( 9999, has_action( 'init', array( $module, 'disable_embeds' ) ) );
		$this->assertNotFalse( has_filter( 'script_loader_src', array( $module, 'strip_version' ) ) );
		$this->assertNotFalse( has_filter( 'style_loader_src', array( $module, 'strip_version' ) ) );
		$this->assertNotFalse( has_filter( 'script_loader_tag', array( $module, 'add_loading_attribute' ) ) );
		$this->assertNotFalse( has_filter( 'wp_lazy_loading_enabled', array( $module, 'enable_lazy_loading' ) ) );
	}

	public function test_remove_query_arg(): void {
		$this->assertSame( 'https://x.test/a.js', Assets::remove_query_arg( 'https://x.test/a.js?ver=6.4', 'ver' ) );
		$this->assertSame( 'https://x.test/a.js?b=2', Assets::remove_query_arg( 'https://x.test/a.js?ver=6.4&b=2', 'ver' ) );
		$this->assertSame( 'https://x.test/a.js?version=1#h', Assets::remove_query_arg( 'https://x.test/a.js?version=1&ver=2#h', 'ver' ) );
		$this->assertSame( 'https://x.test/a.js', Assets::remove_query_arg( 'https://x.test/a.js', 'ver' ) );
	}

	public function test_strip_version_skips_admin(): void {
		$module = new Assets( new Options() );
		$this->assertSame( '/a.css', $module->strip_version( '/a.css?ver=1' ) );
		$this->assertFalse( $module->strip_version( false ) );
		Functions\when( 'is_admin' )->justReturn( true );
		$this->assertSame( '/a.css?ver=1', $module->strip_version( '/a.css?ver=1' ) );
	}

	public function test_defer_and_async(): void {
		$options = new Options();
		$options->set( 'assets.defer_js', true );
		$module = new Assets( $options );
		$tag    = "<script src='https://x.test/app.js' id='app-js'></script>\n";

		$this->assertSame( "<script defer src='https://x.test/app.js' id='app-js'></script>\n", $module->add_loading_attribute( $tag, 'app' ) );
		$this->assertSame( $tag, $module->add_loading_attribute( $tag, 'jquery-core' ), 'excluded handle' );

		$with_inline = "<script id='app-js-before'>var a=1;</script>\n" . $tag;
		$this->assertSame( $with_inline, $module->add_loading_attribute( $with_inline, 'app' ), 'inline code keeps order' );

		$already = "<script async src='x.js'></script>";
		$this->assertSame( $already, $module->add_loading_attribute( $already, 'app' ) );

		$module_tag = "<script type='module' src='x.js'></script>";
		$this->assertSame( $module_tag, $module->add_loading_attribute( $module_tag, 'app' ) );

		$options->update(
			array(
				'assets.defer_js' => false,
				'assets.async_js' => true,
			)
		);
		$this->assertStringStartsWith( '<script async ', $module->add_loading_attribute( $tag, 'app' ) );
	}

	public function test_emoji_and_embed_removal(): void {
		$module = new Assets( new Options() );
		Functions\expect( 'remove_action' )->atLeast()->times( 6 );
		Functions\expect( 'remove_filter' )->times( 3 );
		$module->disable_emojis();
		$this->assertSame( array( 'lists' ), $module->remove_tinymce_emoji( array( 'wpemoji', 'lists' ) ) );
		$this->assertSame( array(), $module->remove_tinymce_emoji( null ) );

		Functions\expect( 'wp_deregister_script' )->once()->with( 'wp-embed' );
		$module->disable_embeds();
	}

	public function test_lazy_loading_forced_for_img_and_iframe(): void {
		$module = new Assets( new Options() );
		$this->assertTrue( $module->enable_lazy_loading( false, 'img' ) );
		$this->assertTrue( $module->enable_lazy_loading( false, 'iframe' ) );
		$this->assertFalse( $module->enable_lazy_loading( true, 'video' ) );
	}
}
