<?php

namespace AntispamBee\Tests\Unit\Admin;

use AntispamBee\Admin\DefaultSettingsHint;
use RuntimeException;
use Yoast\WPTestUtils\BrainMonkey\TestCase;
use function Brain\Monkey\Functions\when;

/**
 * Unit tests for {@see DefaultSettingsHint}.
 */
class DefaultSettingsHintTest extends TestCase {

	/**
	 * Stub the WordPress functions the notice depends on.
	 *
	 * @param bool $can_manage     Whether the mock user may manage options.
	 * @param bool $has_settings   Whether the site already has settings stored.
	 * @param bool $dismissed      Whether the mock user dismissed the notice.
	 */
	private function mock_dependencies( bool $can_manage = true, bool $has_settings = false, bool $dismissed = false ): void {
		when( 'esc_url' )->returnArg();
		when( 'esc_attr' )->returnArg();
		when( 'wp_nonce_url' )->returnArg();
		when( 'admin_url' )->returnArg();
		when( 'current_user_can' )->justReturn( $can_manage );
		when( 'get_current_user_id' )->justReturn( 1 );
		when( 'get_user_meta' )->alias(
			static function ( $id, $key ) use ( $dismissed ) {
				if ( $key !== DefaultSettingsHint::DISMISSED_META_KEY ) {
					return false;
				}

				return $dismissed;
			}
		);
		when( 'get_option' )->alias(
			static function ( $name, $default = false ) use ( $has_settings ) {
				if ( 'antispam_bee_options' !== $name ) {
					return $default;
				}

				return $has_settings ? [ 'comment' => [] ] : null;
			}
		);
		when( 'plugin_dir_url' )->returnArg();
		when( 'wp_create_nonce' )->justReturn( 'nonce' );
	}

	/**
	 * Stub a function that halts the request so the test can record it was reached.
	 *
	 * @param string   $function The halting function name.
	 * @param \Closure $record   Receives the arguments the trampoline was called with.
	 */
	private function stub_terminator( string $function, \Closure $record ): void {
		when( $function )->alias(
			static function ( ...$args ) use ( $record ): void {
				$record( ...$args );

				throw new RuntimeException( '__ANTISPAM_BEE_EXPECTED_HALT__' );
			}
		);
	}

	/**
	 * Assert the handler ended the request as expected.
	 *
	 * @param \Closure $run The handler invocation under test.
	 */
	private function assert_and_terminates( \Closure $run ): void {
		try {
			$run();
		} catch ( RuntimeException $e ) {
			if ( '__ANTISPAM_BEE_EXPECTED_HALT__' !== $e->getMessage() ) {
				throw $e;
			}

			return;
		}

		self::fail( 'Expected the handler to end the request' );
	}

	/**
	 * Render the notice and return the buffered output.
	 *
	 * @param string $hook_suffix Admin page hook suffix.
	 *
	 * @return string Rendered output.
	 */
	private function render_for( string $hook_suffix ): string {
		ob_start();
		DefaultSettingsHint::maybe_render( $hook_suffix );

		return (string) ob_get_clean();
	}

	public function test_renders_on_the_settings_page_without_stored_settings(): void {
		self::mock_dependencies();

		$output = self::render_for( 'settings_page_antispam_bee' );

		self::assertStringContainsString( 'default settings already work well', $output );
		self::assertStringContainsString( 'is-dismissible', $output );
	}

	public function test_renders_using_the_global_hook_suffix(): void {
		self::mock_dependencies();
		$GLOBALS['hook_suffix'] = 'settings_page_antispam_bee';

		ob_start();
		DefaultSettingsHint::admin_notices();

		self::assertStringContainsString( 'default settings already work well', (string) ob_get_clean() );
	}

	public function test_does_not_render_on_other_admin_pages(): void {
		self::mock_dependencies();

		self::assertSame( '', self::render_for( 'dashboard' ) );
	}

	public function test_does_not_render_without_manage_options_capability(): void {
		self::mock_dependencies( false );

		self::assertSame( '', self::render_for( 'settings_page_antispam_bee' ) );
	}

	public function test_does_not_render_once_settings_are_stored(): void {
		self::mock_dependencies( true, true );

		self::assertSame( '', self::render_for( 'settings_page_antispam_bee' ) );
	}

	public function test_does_not_render_when_dismissed(): void {
		self::mock_dependencies( true, false, true );

		self::assertSame( '', self::render_for( 'settings_page_antispam_bee' ) );
	}

	public function test_always_init_registers_the_dismissal_handlers(): void {
		$actions = [];
		when( 'add_action' )->alias(
			static function ( $hook, $callback ) use ( &$actions ): void {
				$actions[ $hook ] = $callback;
			}
		);

		DefaultSettingsHint::always_init();

		self::assertArrayHasKey(
			'wp_ajax_' . DefaultSettingsHint::DISMISS_ACTION,
			$actions,
			'The AJAX dismissal handler must be registered'
		);
		self::assertArrayHasKey(
			'admin_post_' . DefaultSettingsHint::DISMISS_ACTION,
			$actions,
			'The no-JavaScript dismissal handler must be registered'
		);
	}

	public function test_enqueues_assets_on_the_settings_page(): void {
		self::mock_dependencies();
		$enqueued = [];
		when( 'wp_enqueue_script' )->alias(
			static function ( $handle ) use ( &$enqueued ): void {
				$enqueued[] = $handle;
			}
		);
		when( 'wp_localize_script' )->justReturn( null );

		DefaultSettingsHint::maybe_enqueue_assets( 'settings_page_antispam_bee' );

		self::assertSame( [ 'antispam-bee-dismissible-notice' ], $enqueued );
	}

	public function test_does_not_enqueue_assets_on_other_admin_pages(): void {
		self::mock_dependencies();
		$enqueued = [];
		when( 'wp_enqueue_script' )->alias(
			static function ( $handle ) use ( &$enqueued ): void {
				$enqueued[] = $handle;
			}
		);
		when( 'wp_localize_script' )->justReturn( null );

		DefaultSettingsHint::maybe_enqueue_assets( 'dashboard' );

		self::assertSame( [], $enqueued );
	}

	public function test_handle_dismiss_persists_per_user(): void {
		when( 'wp_doing_ajax' )->justReturn( true );
		self::mock_dependencies();
		$updated = [];
		when( 'check_ajax_referer' )->justReturn( 1 );
		when( 'update_user_meta' )->alias(
			static function ( $id, $key, $value ) use ( &$updated ) {
				$updated[] = [ $id, $key, $value ];

				return true;
			}
		);
		$sent = false;
		when( 'wp_send_json_success' )->alias(
			static function () use ( &$sent ): void {
				$sent = true;

				throw new RuntimeException( '__ANTISPAM_BEE_EXPECTED_HALT__' );
			}
		);

		self::assert_and_terminates(
			static function (): void {
				DefaultSettingsHint::handle_dismiss();
			}
		);

		self::assertSame( [ [ 1, DefaultSettingsHint::DISMISSED_META_KEY, true ] ], $updated );
		self::assertTrue( $sent, 'The AJAX request must be acknowledged' );
	}

	public function test_handle_dismiss_redirects_when_javascript_is_disabled(): void {
		self::mock_dependencies();
		when( 'wp_doing_ajax' )->justReturn( false );
		$updated = [];
		when( 'check_admin_referer' )->justReturn( 1 );
		when( 'update_user_meta' )->alias(
			static function ( $id, $key, $value ) use ( &$updated ) {
				$updated[] = [ $id, $key, $value ];

				return true;
			}
		);
		when( 'wp_get_referer' )->justReturn( 'https://example.com/wp-admin/options-general.php?page=antispam_bee' );
		$target = null;
		when( 'wp_safe_redirect' )->alias(
			static function ( $url ) use ( &$target ): void {
				$target = $url;
				throw new RuntimeException( '__ANTISPAM_BEE_EXPECTED_HALT__' );
			}
		);

		self::assert_and_terminates(
			static function (): void {
				DefaultSettingsHint::handle_dismiss();
			}
		);

		self::assertSame( [ [ 1, DefaultSettingsHint::DISMISSED_META_KEY, true ] ], $updated );
		self::assertSame( 'https://example.com/wp-admin/options-general.php?page=antispam_bee', $target );
	}

	public function test_handle_dismiss_denies_ajax_without_capability(): void {
		self::mock_dependencies( false );
		when( 'wp_doing_ajax' )->justReturn( true );

		$captured = null;
		when( 'wp_send_json_error' )->alias(
			static function ( ...$args ) use ( &$captured ): void {
				$captured = $args;

				throw new RuntimeException( '__ANTISPAM_BEE_EXPECTED_HALT__' );
			}
		);

		self::assert_and_terminates(
			static function (): void {
				DefaultSettingsHint::handle_dismiss();
			}
		);

		self::assertNotNull( $captured, 'The handler must refuse users without the capability' );
		self::assertCount( 2, $captured );
		self::assertSame( 403, $captured[1], 'The AJAX denial must carry an HTTP 403 status' );
	}

	public function test_handle_dismiss_denies_form_request_without_capability(): void {
		self::mock_dependencies( false );
		when( 'wp_doing_ajax' )->justReturn( false );

		$captured = null;
		self::stub_terminator( 'wp_die', static function ( ...$args ) use ( &$captured ): void {
			$captured = $args;
		} );

		self::assert_and_terminates(
			static function (): void {
				DefaultSettingsHint::handle_dismiss();
			}
		);

		self::assertNotNull( $captured, 'The handler must refuse users without the capability' );
		self::assertCount( 3, $captured );
		self::assertSame( '', $captured[1], 'The page title must be an empty string' );
		self::assertSame( 403, $captured[2], 'The non-AJAX denial must carry an HTTP 403 status' );
	}
}
