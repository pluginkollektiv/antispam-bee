<?php

namespace AntispamBee\Tests\Unit\Admin;

use AntispamBee\Admin\SettingsPage;
use Yoast\WPTestUtils\BrainMonkey\TestCase;
use function Brain\Monkey\Functions\stubs;
use function Brain\Monkey\Functions\when;

if ( ! defined( 'AntispamBee\MAIN_PLUGIN_FILE' ) ) {
	define( 'AntispamBee\MAIN_PLUGIN_FILE', dirname( __DIR__, 3 ) . DIRECTORY_SEPARATOR . 'antispam_bee.php' );
}

/**
 * Unit tests for {@see SettingsPage}.
 */
class SettingsPageTest extends TestCase {

	/**
	 * `apply_filters()` pipes each callback's return value into the next one, so a
	 * callback from another plugin that returns `null` on `plugin_action_links_*`
	 * hands `null` to this method. That must not end in a `TypeError`.
	 *
	 * @return void
	 */
	public function test_null_action_links_from_an_earlier_filter_callback_does_not_fatal(): void {
		when( 'current_user_can' )->justReturn( true );
		stubs(
			[
				'admin_url'     => 'https://example.org/wp-admin/options-general.php',
				'add_query_arg' => 'https://example.org/wp-admin/options-general.php?page=antispam_bee',
				'esc_url'       => null,
			]
		);

		$this->assertSame(
			[ '<a href="https://example.org/wp-admin/options-general.php?page=antispam_bee">Settings</a>' ],
			( new SettingsPage() )->add_action_links( null )
		);
	}

	/**
	 * Same as above for `plugin_row_meta`, on the row of another plugin.
	 *
	 * @return void
	 */
	public function test_null_row_meta_on_another_plugin_row_does_not_fatal(): void {
		$this->assertSame( [], ( new SettingsPage() )->add_row_meta( null, 'akismet/akismet.php' ) );
	}

	/**
	 * Same as above for `plugin_row_meta`, on the row of this plugin.
	 *
	 * @return void
	 */
	public function test_null_row_meta_on_this_plugin_row_does_not_fatal(): void {
		$links = ( new SettingsPage() )->add_row_meta( null, plugin_basename( \AntispamBee\MAIN_PLUGIN_FILE ) );

		$this->assertCount( 2, $links );
		$this->assertStringContainsString( '>Donate</a>', $links[0] );
		$this->assertStringContainsString( '>Support</a>', $links[1] );
	}
}
