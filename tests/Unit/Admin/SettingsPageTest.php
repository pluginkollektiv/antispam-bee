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
	 * callback from another plugin that returns something other than an array on
	 * `plugin_action_links_*` hands that value to this method. That must not end
	 * in a `TypeError`.
	 *
	 * @return void
	 */
	public function test_non_array_action_links_from_an_earlier_filter_callback_does_not_fatal(): void {
		when( 'current_user_can' )->justReturn( true );
		stubs(
			[
				'admin_url'     => 'https://example.org/wp-admin/options-general.php',
				'add_query_arg' => 'https://example.org/wp-admin/options-general.php?page=antispam_bee',
				'esc_url'       => null,
			]
		);

		$expected = [ '<a href="https://example.org/wp-admin/options-general.php?page=antispam_bee">Settings</a>' ];

		$this->assertSame( $expected, ( new SettingsPage() )->add_action_links( null ) );
		$this->assertSame( $expected, ( new SettingsPage() )->add_action_links( 'not an array' ) );
	}

	/**
	 * Same as above for `plugin_row_meta`, on the row of another plugin.
	 *
	 * @return void
	 */
	public function test_non_array_row_meta_on_another_plugin_row_does_not_fatal(): void {
		$this->assertSame( [], ( new SettingsPage() )->add_row_meta( null, 'akismet/akismet.php' ) );
		$this->assertSame( [], ( new SettingsPage() )->add_row_meta( 'not an array', 'akismet/akismet.php' ) );
	}

	/**
	 * Same as above for `plugin_row_meta`, on the row of this plugin.
	 *
	 * @return void
	 */
	public function test_non_array_row_meta_on_this_plugin_row_does_not_fatal(): void {
		foreach ( [ null, 'not an array' ] as $links ) {
			$result = ( new SettingsPage() )->add_row_meta( $links, plugin_basename( \AntispamBee\MAIN_PLUGIN_FILE ) );

			$this->assertCount( 2, $result );
			$this->assertStringContainsString( '>Donate</a>', $result[0] );
			$this->assertStringContainsString( '>Support</a>', $result[1] );
		}
	}
}
