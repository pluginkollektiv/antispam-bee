<?php

namespace AntispamBee\Tests\Unit\Admin;

use AntispamBee\Admin\DashboardWidgets;
use Yoast\WPTestUtils\BrainMonkey\TestCase;
use function Brain\Monkey\Functions\when;

/**
 * Unit tests for {@see DashboardWidgets}.
 */
class DashboardWidgetsTest extends TestCase {

	/**
	 * `apply_filters()` pipes each callback's return value into the next one on
	 * `dashboard_glance_items`, so a callback from another plugin that returns
	 * something other than an array hands that value to this method. That must
	 * not end in a `TypeError`.
	 *
	 * @return void
	 */
	public function test_non_array_items_from_an_earlier_filter_callback_does_not_fatal(): void {
		when( 'current_user_can' )->justReturn( false );

		self::assertSame( [], DashboardWidgets::add_dashboard_count( null ) );
		self::assertSame( [], DashboardWidgets::add_dashboard_count( 'not an array' ) );
	}
}
