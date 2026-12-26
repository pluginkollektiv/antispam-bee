<?php
/**
 * Default settings hint.
 *
 * @package AntispamBee\Admin
 */

namespace AntispamBee\Admin;

use AntispamBee\Handlers\PluginUpdate;
use const AntispamBee\MAIN_PLUGIN_FILE;
use const AntispamBee\PLUGIN_VERSION;

/**
 * Show a dismissible notice telling first-time users the defaults already work well.
 */
class DefaultSettingsHint {

	/**
	 * The user meta key that stores whether the notice was dismissed.
	 *
	 * @var string
	 */
	public const DISMISSED_META_KEY = 'antispam_bee_default_settings_hint_dismissed';

	/**
	 * The nonce action used to dismiss the notice.
	 *
	 * @var string
	 */
	public const DISMISS_ACTION = 'antispam_bee_dismiss_default_settings_hint';

	/**
	 * Register the notice hooks.
	 */
	public static function init(): void {
		add_action( 'admin_notices', [ __CLASS__, 'admin_notices' ] );
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'maybe_enqueue_assets' ] );
	}

	/**
	 * Register the dismissal handlers.
	 *
	 * The handlers must be available whenever a request hits them, so they are
	 * registered here rather than in {@see init()}, which the bootloader skips
	 * during AJAX requests.
	 */
	public static function always_init(): void {
		add_action( 'wp_ajax_' . self::DISMISS_ACTION, [ __CLASS__, 'handle_dismiss' ] );
		add_action( 'admin_post_' . self::DISMISS_ACTION, [ __CLASS__, 'handle_dismiss' ] );
	}

	/**
	 * Render the notice, reading the page WordPress does not pass along.
	 *
	 * `admin_notices` invokes callbacks without the hook suffix, so it is read
	 * from the global that WordPress sets for admin pages.
	 */
	public static function admin_notices(): void {
		global $hook_suffix;

		self::maybe_render( (string) $hook_suffix );
	}

	/**
	 * Render the notice on the settings page, unless it no longer applies.
	 *
	 * @param string $hook_suffix The current admin page hook suffix.
	 */
	public static function maybe_render( string $hook_suffix = '' ): void {
		if ( ! self::should_show( $hook_suffix ) ) {
			return;
		}

		$dismiss_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=' . self::DISMISS_ACTION ),
			self::DISMISS_ACTION
		);

		printf(
			'<div class="notice notice-info is-dismissible" data-antispam-bee-dismissible-notice ' .
			'data-antispam-bee-dismiss-link="%2$s" data-antispam-bee-dismiss-action="%4$s" data-antispam-bee-dismiss-nonce="%5$s">' .
			'<p>%1$s</p>' .
			'<p><a class="button" href="%2$s" data-antispam-bee-dismiss>%3$s</a></p>' .
			'</div>',
			esc_html__(
				'The default settings already work well for most sites. You do not need to change anything to get started.',
				'antispam-bee'
			),
			esc_url( $dismiss_url ),
			esc_html__( 'Dismiss', 'antispam-bee' ),
			esc_attr( self::DISMISS_ACTION ),
			esc_attr( wp_create_nonce( self::DISMISS_ACTION ) )
		);
	}

	/**
	 * Enqueue the dismiss handler on the pages that show the notice.
	 *
	 * @param string $hook_suffix The current admin page hook suffix.
	 */
	public static function maybe_enqueue_assets( string $hook_suffix = '' ): void {
		if ( ! self::should_show( $hook_suffix ) ) {
			return;
		}

		wp_enqueue_script(
			'antispam-bee-dismissible-notice',
			plugin_dir_url( MAIN_PLUGIN_FILE ) . 'assets/js/dismissible-notice.js',
			[ 'wp-util' ],
			PLUGIN_VERSION,
			true
		);
	}

	/**
	 * Whether the notice should render for the current user and page.
	 *
	 * Shown only while the site has no settings of its own stored yet, i.e. it
	 * is still running on defaults, and only until the user dismisses it.
	 * Saving the settings form for the first time persists `antispam_bee_options`,
	 * which hides the notice for everyone from then on.
	 *
	 * @param string $hook_suffix The current admin page hook suffix.
	 *
	 * @return bool Whether to show the notice.
	 */
	private static function should_show( string $hook_suffix ): bool {
		if ( 'settings_page_' . SettingsPage::SETTINGS_PAGE_SLUG !== $hook_suffix ) {
			return false;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		if ( PluginUpdate::has_stored_settings() ) {
			return false;
		}

		return ! get_user_meta( get_current_user_id(), self::DISMISSED_META_KEY, true );
	}

	/**
	 * Persist the dismissal, then acknowledge an AJAX request or redirect.
	 *
	 * `wp_send_json_success()` ends an AJAX request, so the non-AJAX branch is
	 * the only one that reaches the redirect and `exit`.
	 */
	public static function handle_dismiss(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			$message = esc_html__( 'You do not have permission to do this.', 'antispam-bee' );

			if ( wp_doing_ajax() ) {
				wp_send_json_error( $message, 403 );
			}

			// The message is escaped by esc_html__() above.
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			wp_die( $message, '', 403 );
		}

		$is_ajax = wp_doing_ajax();

		if ( $is_ajax ) {
			check_ajax_referer( self::DISMISS_ACTION );
		} else {
			check_admin_referer( self::DISMISS_ACTION );
		}

		update_user_meta( get_current_user_id(), self::DISMISSED_META_KEY, true );

		if ( $is_ajax ) {
			wp_send_json_success();
		}

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );

		exit;
	}
}
