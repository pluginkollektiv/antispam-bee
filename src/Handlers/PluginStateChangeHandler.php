<?php
/**
 * Handle plugin state changes.
 *
 * @package AntispamBee\Helpers
 */

namespace AntispamBee\Handlers;

use AntispamBee\Admin\PreReleaseNotice;
use AntispamBee\Crons\DeleteSpamCron;
use AntispamBee\GeneralOptions\Uninstall;
use AntispamBee\Helpers\Honeypot;
use AntispamBee\Helpers\Settings;
use AntispamBee\PostProcessors\UpdateSpamCount;

/**
 * Plugin state change handler.
 */
class PluginStateChangeHandler {

	/**
	 * Activate callback.
	 */
	public static function activate(): void {
		if ( ! is_blog_installed() ) {
			return;
		}

		self::init_scheduled_hook();
		flush_rewrite_rules();
	}

	/**
	 * Initialize the cronjobs.
	 */
	public static function init_scheduled_hook(): void {
		DeleteSpamCron::maybe_change_cron_state();
	}

	/**
	 * Deactivate callback.
	 *
	 * @param bool $network_wide Whether the plugin is deactivated for the whole network.
	 */
	public static function deactivate( $network_wide = false ): void {
		if ( $network_wide && is_multisite() ) {
			foreach ( self::get_site_ids() as $site_id ) {
				switch_to_blog( $site_id );
				DeleteSpamCron::unregister();
				restore_current_blog();
			}
		} else {
			DeleteSpamCron::unregister();
		}

		flush_rewrite_rules();
	}

	/**
	 * Uninstall callback.
	 */
	public static function uninstall(): void {
		if ( ! is_multisite() ) {
			self::clean_up_site();

			return;
		}

		foreach ( self::get_site_ids() as $site_id ) {
			switch_to_blog( $site_id );
			self::clean_up_site();
			restore_current_blog();
		}

		// The failure list belongs to the network, not to any one site in it.
		delete_site_option( PluginUpdate::NETWORK_FAILURE_OPTION_NAME );
	}

	/**
	 * Get the IDs of all sites in the network.
	 *
	 * @return int[] Site IDs.
	 */
	private static function get_site_ids(): array {
		return get_sites(
			[
				'fields'                 => 'ids',
				// No limit: every site has to be handled, not just the first page.
				'number'                 => 0,
				'update_site_cache'      => false,
				'update_site_meta_cache' => false,
			]
		);
	}

	/**
	 * Clean up the current site on uninstall.
	 *
	 * The cron event is cleared on every site, since a network deactivation only
	 * unschedules it on the site it ran on. The data goes only where it was opted into.
	 *
	 * @return void
	 */
	private static function clean_up_site(): void {
		DeleteSpamCron::unregister();
		self::maybe_remove_antispam_bee_data();
	}

	/**
	 * Remove AntispamBee data, if deletion is configured.
	 *
	 * @return void
	 */
	private static function maybe_remove_antispam_bee_data(): void {
		if ( ! Uninstall::is_active() ) {
			return;
		}

		delete_option( Settings::OPTION_NAME );
		delete_option( PluginUpdate::DB_VERSION_OPTION_NAME );
		delete_option( PluginUpdate::FAILURE_OPTION_NAME );
		delete_option( PluginUpdate::MIGRATION_NOTICE_OPTION_NAME );
		delete_option( Honeypot::SECRET_OPTION );
		delete_option( Honeypot::INJECTION_STATE_OPTION );
		delete_option( UpdateSpamCount::COUNT_OPTION );
		delete_metadata( 'user', 0, PreReleaseNotice::DISMISSED_META_KEY, '', true );
		// delete_option( 'antispam_bee' );
		// See https://github.com/pluginkollektiv/antispam-bee/issues/744 - enable on stable 3.0 release.

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		// $wpdb->query( 'DELETE FROM `' . $wpdb->commentmeta . '`WHERE `meta_key` IN ("antispam_bee_iphash", "antispam_bee_reason")' );
		// See https://github.com/pluginkollektiv/antispam-bee/issues/744 - enable on stable 3.0 release.
	}
}
