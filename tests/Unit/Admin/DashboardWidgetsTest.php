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
	 * WordPress core seeds the `dashboard_glance_items` filter with an array, but
	 * `apply_filters()` chains every registered callback on the hook, piping each
	 * callback's return value into the next one's `$items` argument. A misbehaving
	 * callback from another plugin, registered at an earlier priority, can return
	 * `null` instead of an array, which is exactly what reaches this method then.
	 *
	 * Before the fix, the non-nullable `array $items` type declaration turned that
	 * into an uncaught `TypeError` the moment such a `null` was piped in.
	 *
	 * @return void
	 */
	public function test_null_items_from_an_earlier_filter_callback_does_not_fatal(): void {
		when( 'current_user_can' )->justReturn( false );

		self::assertSame( [], DashboardWidgets::add_dashboard_count( null ) );
	}
}
