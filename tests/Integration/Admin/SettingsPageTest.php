<?php
/**
 * Integration tests for the settings page.
 *
 * @package AntispamBee\Tests\Integration\Admin
 */

namespace AntispamBee\Tests\Integration\Admin;

use AntispamBee\Admin\SettingsPage;
use Yoast\WPTestUtils\WPIntegration\TestCase;

/**
 * The settings page always shows one of its tabs.
 */
final class SettingsPageTest extends TestCase {

	public function tear_down(): void {
		unset( $_GET['tab'] );

		parent::tear_down();
	}

	/**
	 * Render the settings page for a `tab` parameter.
	 *
	 * @param string $tab Value of the `tab` parameter.
	 *
	 * @return string Rendered page.
	 */
	private function render( string $tab ): string {
		$_GET['tab'] = $tab;

		$page = new SettingsPage();
		$page->init();
		$page->setup_settings();

		ob_start();
		$page->options_page();

		return (string) ob_get_clean();
	}

	public function test_an_unknown_tab_falls_back_to_the_general_tab(): void {
		$output = $this->render( 'no-such-tab' );

		self::assertMatchesRegularExpression( '/id="tab-general"[^>]*aria-selected="true"/s', $output );
	}

	public function test_the_help_links_belong_to_the_general_tab_only(): void {
		$output = $this->render( 'comment' );

		self::assertSame( 1, substr_count( $output, 'class="ab-help-links"' ) );
		self::assertMatchesRegularExpression( '/id="nav-tab__content--general".*?ab-help-links.*?id="nav-tab__content--comment"/s', $output );
	}

	public function test_a_known_tab_is_selected(): void {
		$output = $this->render( 'comment' );

		self::assertMatchesRegularExpression( '/id="tab-comment"[^>]*aria-selected="true"/s', $output );
	}
}
