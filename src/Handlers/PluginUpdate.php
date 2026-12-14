<?php
/**
 * Plugin Update handler.
 *
 * @package AntispamBee\Handlers
 */

namespace AntispamBee\Handlers;

use AntispamBee\Helpers\Settings;
use AntispamBee\Rules\RegexpSpam;
use Throwable;
use const AntispamBee\MAIN_PLUGIN_FILE;

/**
 * Runs, if needed, things after a plugin update.
 */
class PluginUpdate {
	/**
	 * Name of the option holding the database version.
	 */
	const DB_VERSION_OPTION_NAME = 'antispambee_db_version';

	/**
	 * Name of the option holding the state of failed migration attempts.
	 */
	const FAILURE_OPTION_NAME = 'antispambee_db_update_failures';

	/**
	 * Name of the network option listing the sites whose migration failed.
	 *
	 * The failure state itself is a per-site option, and the network screens are served
	 * by the main site, so from there every other site's state is simply unreadable.
	 * Reading them would mean switching to each site in the network on every page load,
	 * which is the same thing the migration itself refuses to do. A network-level list of
	 * the sites that actually failed is one read, and only grows with real failures.
	 */
	const NETWORK_FAILURE_OPTION_NAME = 'antispambee_db_update_failed_sites';

	/**
	 * Name of the option recording a migration that completed and has not been reported yet.
	 *
	 * A migration usually finishes in a request nobody is watching — an update run over
	 * WP-CLI, a cron job, a front-end hit that happened to read a setting. Recording it
	 * lets the next admin page load say so once, instead of leaving the user to guess
	 * whether the settings they are looking at are their own or the defaults.
	 */
	const MIGRATION_NOTICE_OPTION_NAME = 'antispambee_db_migration_notice';

	/**
	 * How often a migration to the same plugin version may be attempted before giving up.
	 */
	const MAX_UPDATE_ATTEMPTS = 10;

	/**
	 * Mapping of spam reason keys (key is pre-3.0, value 3.0 and later).
	 *
	 * @var array<string, string|null>
	 */
	public static $spam_reasons_mapping = [
		'css'           => 'asb-honeypot',
		'time'          => 'asb-too-fast-submit',
		'empty'         => 'asb-empty',
		'localdb'       => 'asb-db-spam',
		// this is a reason we removed but need to keep because of old spam comments having that reason.
		'server'        => null,
		'country'       => 'asb-country-spam',
		'bbcode'        => 'asb-bbcode',
		'lang'          => 'asb-lang-spam',
		'regexp'        => 'asb-regexp',
		'title_is_name' => 'asb-linkback-post-title-is-blogname',
		'manually'      => 'asb-marked-manually',
	];

	/**
	 * Was DB update triggered?
	 *
	 * @var bool
	 */
	private static $db_update_triggered = false;

	/**
	 * Is DB at current version?
	 *
	 * @var bool|null
	 */
	private static $db_version_is_current = null;

	/**
	 * Register the hooks of this handler.
	 */
	public static function init(): void {
		add_action( 'admin_init', [ __CLASS__, 'maybe_run_plugin_updated_logic' ] );

		// A deleted site must not keep a place in the list it can never be removed from.
		add_action( 'wp_delete_site', [ __CLASS__, 'forget_deleted_site' ] );
	}

	/**
	 * Drop a site from the failure list when the site itself is deleted.
	 *
	 * @param object $site The site being deleted.
	 */
	public static function forget_deleted_site( $site ): void {
		if ( isset( $site->blog_id ) ) {
			self::forget_failed_site( (int) $site->blog_id );
		}
	}

	/**
	 * Run after Antispam Bee was upgraded.
	 */
	public static function maybe_run_plugin_updated_logic(): void {
		if ( self::db_version_is_current() || self::$db_update_triggered ) {
			return;
		}

		self::maybe_update_database();
	}

	/**
	 * Whether the database structure is up-to-date.
	 *
	 * @return bool Whether the database structure is up-to-date.
	 */
	private static function db_version_is_current(): bool {
		if ( ! is_null( self::$db_version_is_current ) ) {
			return self::$db_version_is_current;
		}

		self::$db_version_is_current = (bool) version_compare(
			get_option( self::DB_VERSION_OPTION_NAME, '1.0' ),
			self::get_plugin_version(),
			'=='
		);

		return self::$db_version_is_current;
	}

	/**
	 * Get the plugin version.
	 *
	 * @return string The plugin version.
	 */
	private static function get_plugin_version(): string {
		$meta = get_file_data( MAIN_PLUGIN_FILE, [ 'Version' => 'Version' ] );

		return $meta['Version'];
	}

	/**
	 * Make database changes, if needed.
	 *
	 * Runs for the current site only. In a multisite network every site migrates
	 * lazily and independently, the first time something on that site reads a
	 * setting — there is deliberately no network-wide loop, because migrating
	 * thousands of sites synchronously inside one request cannot work. The attempt
	 * cap below bounds the cost of a failing migration per site.
	 */
	private static function maybe_update_database(): void {
		// Prevent further update triggers during the same request that run before the DB version is updated.
		self::$db_update_triggered = true;

		$failures = self::get_failure_state();
		if ( $failures['attempts'] >= self::MAX_UPDATE_ATTEMPTS ) {
			return;
		}

		$version_from_db = get_option( self::DB_VERSION_OPTION_NAME, null );
		$migrated_from   = null;

		/*
		 * 2.x only recorded its revision when an admin opened its settings page, so a
		 * configured 2.x site can have legacy settings but no revision at all. Treat that
		 * as the oldest revision rather than as a fresh install, or the settings would
		 * silently be replaced by the defaults.
		 */
		if ( null === $version_from_db ) {
			$legacy_options = get_option( 'antispam_bee' );
			if ( is_array( $legacy_options ) && ! empty( $legacy_options ) ) {
				$version_from_db = '1.0';
			}
		}

		/*
		 * `null` is a fresh install, which has nothing to migrate. A recorded revision
		 * that is not a scalar cannot be compared against at all, and since the version
		 * write below no longer happens first, retrying such a value would now fatal on
		 * every request rather than once. Neither case has a migration to run, so both
		 * fall through to the version write without spending an attempt.
		 */
		if ( is_scalar( $version_from_db ) ) {
			/*
			 * Recorded before the attempt, not after it: a step killed by a timeout or a
			 * true fatal never returns here, so a counter raised afterwards would stay at
			 * zero and the site would retry — and fatal — on every single request, forever.
			 * Burning the attempt up front is what makes the cap hold for uncatchable
			 * failures too.
			 */
			++$failures['attempts'];
			self::save_failure_state( $failures );

			try {
				static::run_migration_steps( (string) $version_from_db );
			} catch ( Throwable $throwable ) {
				/*
				 * Catchable failures are recorded and swallowed rather than propagated. The
				 * request then continues on `Settings::$defaults`, which for a comment being
				 * submitted means slightly wrong spam settings — far better than the fatal a
				 * rethrow would turn every commenting visitor's request into.
				 */
				$failures['message'] = $throwable->getMessage();
				self::save_failure_state( $failures );

				return;
			}

			$migrated_from = (string) $version_from_db;
		}

		/*
		 * Only now that every step has completed. Writing the version first would spend
		 * the one chance a site gets: `db_version_is_current()` would report the database
		 * as up-to-date on every later request, so a step interrupted by a fatal, a DB
		 * error, a timeout or a warning promoted to an exception would never run again.
		 * The legacy option would still be in place while `antispam_bee_options` was
		 * never written, leaving the site on `Settings::$defaults` — the user's entire
		 * configuration gone, with no way to retrigger the migration short of editing
		 * the option by hand.
		 *
		 * Deferring the write cannot make the migration run twice within a request,
		 * because `self::$db_update_triggered` is already set above.
		 */
		delete_option( self::FAILURE_OPTION_NAME );
		self::forget_failed_site();
		update_option( self::DB_VERSION_OPTION_NAME, self::get_plugin_version() );

		/*
		 * Only a migration that actually had legacy settings to convert is worth
		 * reporting. A fresh install falls through the block above without running a
		 * single step, and telling that user their settings were migrated would be
		 * both untrue and confusing.
		 */
		if ( null !== $migrated_from ) {
			update_option( self::MIGRATION_NOTICE_OPTION_NAME, $migrated_from );
		}
	}

	/**
	 * Whether the plugin already has settings of its own stored.
	 *
	 * @return bool Whether `antispam_bee_options` holds a configuration.
	 */
	public static function has_stored_settings(): bool {
		$stored = get_option( Settings::OPTION_NAME, null );

		return is_array( $stored ) && ! empty( $stored );
	}

	/**
	 * Throw away the stored settings so the next run migrates the legacy ones again.
	 *
	 * The automatic retries deliberately never touch a stored configuration — see the
	 * guard in the 3.0.0 step. A retry the user asked for is the opposite situation:
	 * they are looking at a notice that says their old settings were not migrated and
	 * are choosing to have them back, so the settings standing in the way have to go,
	 * or the retry would silently do nothing at all.
	 */
	public static function reset_for_retry(): void {
		delete_option( Settings::OPTION_NAME );
		delete_option( self::FAILURE_OPTION_NAME );
		self::forget_failed_site();
	}

	/**
	 * Record the database as migrated without running the migration.
	 *
	 * For the user who gave up on the migration and configured the plugin by hand
	 * instead: their settings are the ones that should survive, and nothing is left
	 * to migrate. Writing the version is what actually stops the retries, because
	 * `db_version_is_current()` then reports the database as up-to-date.
	 */
	public static function mark_as_migrated(): void {
		delete_option( self::FAILURE_OPTION_NAME );
		self::forget_failed_site();
		update_option( self::DB_VERSION_OPTION_NAME, self::get_plugin_version() );
	}

	/**
	 * The version a completed migration converted from, if it has not been reported yet.
	 *
	 * @return string|null The legacy database version, or `null` when there is nothing to report.
	 */
	public static function get_pending_migration_notice(): ?string {
		$migrated_from = get_option( self::MIGRATION_NOTICE_OPTION_NAME, null );

		return is_scalar( $migrated_from ) ? (string) $migrated_from : null;
	}

	/**
	 * Forget a completed migration once it has been reported.
	 */
	public static function clear_pending_migration_notice(): void {
		delete_option( self::MIGRATION_NOTICE_OPTION_NAME );
	}

	/**
	 * Read the recorded state of failed migration attempts.
	 *
	 * State recorded against a different plugin version is discarded: a release that
	 * ships a fix for whatever made the migration fail has to get its own attempts,
	 * so a site that gave up recovers on update instead of needing a manual retry.
	 *
	 * @return array{version: string, attempts: int, message: string} The failure state.
	 */
	public static function get_failure_state(): array {
		$version = self::get_plugin_version();
		$default = [
			'version'  => $version,
			'attempts' => 0,
			'message'  => '',
		];

		$state = get_option( self::FAILURE_OPTION_NAME, null );
		if ( ! is_array( $state ) || ( $state['version'] ?? null ) !== $version ) {
			return $default;
		}

		return array_merge( $default, $state );
	}

	/**
	 * The sites in this network whose migration failed.
	 *
	 * @return int[] Blog IDs, newest registration last.
	 */
	public static function get_failed_sites(): array {
		if ( ! is_multisite() ) {
			return [];
		}

		$sites = get_site_option( self::NETWORK_FAILURE_OPTION_NAME, [] );
		if ( ! is_array( $sites ) ) {
			return [];
		}

		return array_values( array_unique( array_map( 'intval', array_filter( $sites, 'is_scalar' ) ) ) );
	}

	/**
	 * Note that this site's migration failed, so the network screens can report it.
	 */
	private static function register_failed_site(): void {
		if ( ! is_multisite() ) {
			return;
		}

		$sites   = self::get_failed_sites();
		$site_id = get_current_blog_id();

		if ( in_array( $site_id, $sites, true ) ) {
			return;
		}

		$sites[] = $site_id;
		update_site_option( self::NETWORK_FAILURE_OPTION_NAME, $sites );
	}

	/**
	 * Forget a site, because its migration is no longer outstanding.
	 *
	 * @param int|null $site_id Blog ID, or `null` for the current site.
	 */
	public static function forget_failed_site( ?int $site_id = null ): void {
		if ( ! is_multisite() ) {
			return;
		}

		$sites     = self::get_failed_sites();
		$site_id   = $site_id ?? get_current_blog_id();
		$remaining = array_values( array_diff( $sites, [ $site_id ] ) );

		if ( $remaining === $sites ) {
			return;
		}

		if ( empty( $remaining ) ) {
			delete_site_option( self::NETWORK_FAILURE_OPTION_NAME );

			return;
		}

		update_site_option( self::NETWORK_FAILURE_OPTION_NAME, $remaining );
	}

	/**
	 * Persist the state of failed migration attempts.
	 *
	 * @param array{version: string, attempts: int, message: string} $state The failure state.
	 */
	private static function save_failure_state( array $state ): void {
		update_option( self::FAILURE_OPTION_NAME, $state );
		self::register_failed_site();
	}

	/**
	 * Bring an existing install up to the current database revision.
	 *
	 * Called for an install that has a recorded revision; a fresh install has nothing
	 * to migrate and only gets the revision written.
	 *
	 * Every step has to tolerate running against an install that already passed it: a
	 * later step may fail and bring the whole method back on the next request.
	 *
	 * @param string $version_from_db The database revision the install is on.
	 *
	 * @return void
	 */
	protected static function run_migration_steps( string $version_from_db ): void {
		if ( (float) $version_from_db < 1.01 ) {
			global $wpdb;

			// In Version 2.9 the IP of the commenter was saved as a hash. We reverted this solution.
			// Therefore, we need to delete this unused data.
			// phpcs:disable WordPress.DB.DirectDatabaseQuery
			// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
			// The statement is a constant string; the only interpolated value is the table name from $wpdb.
			// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
			$sql = 'DELETE FROM `' . $wpdb->commentmeta . '` WHERE `meta_key` IN ("antispam_bee_iphash")';
			$wpdb->query( $sql );
			// phpcs:enable WordPress.DB.DirectDatabaseQuery
			// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
			// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter
		}

		// DB version was raised in ASB 2.10.0 to 1.02.
		if ( (float) $version_from_db < 1.02 ) {
			// Update option names.
			$options = get_option( 'antispam_bee' );
			if ( isset( $options['country_black'] ) ) {
				$options['country_denied'] = $options['country_black'];
				unset( $options['country_black'] );
			}
			if ( isset( $options['country_white'] ) ) {
				$options['country_allowed'] = $options['country_white'];
				unset( $options['country_white'] );
			}

			update_option(
				'antispam_bee',
				$options
			);
		}

		// DB version was raised in ASB 3.0.0 to 1.03.
		if ( version_compare(
			$version_from_db,
			'3.0.0-alpha.1',
			'<'
		) ) {
			/*
			 * This step creates `antispam_bee_options` out of the legacy option, so anything
			 * already stored under that name is either a run that got this far or settings the
			 * user saved by hand while the database version was still stale — and rebuilding
			 * over either would throw away their configuration. The write below is the step's
			 * last action, so a run cut short left nothing behind and a present array is always
			 * one of those two. A stored value that is not an array is corrupt, not a
			 * configuration, and is replaced. A retry the user explicitly asked for clears
			 * the option first, so this guard only ever holds back the automatic retries.
			 */
			if ( self::has_stored_settings() ) {
				return;
			}

			// Update options (we migrate to a new option name `antispam_bee_options` in this release).
			$options = get_option( 'antispam_bee', [] );
			if ( ! is_array( $options ) ) {
				$options = [];
			}

			$allowed_languages = self::convert_multiselect_values( $options['translate_lang'] ?? [] );

			$delete_reasons = self::convert_multiselect_values( $options['ignore_reasons'] ?? [], self::$spam_reasons_mapping );

			/*
			 * Every legacy flag is read through `empty()`, because the legacy option array grew
			 * over the lifetime of Antispam Bee 2.x and a site that never re-saved its settings
			 * after an upgrade can hold an array that predates any given key. Reading such a key
			 * directly emits an `Undefined array key` warning, which aborts the whole migration on
			 * installs that promote warnings to exceptions — and since the database version is
			 * raised before the migration runs, it is then never retried. A missing key means the
			 * feature did not exist yet, so it is migrated as disabled.
			 */
			$default_enabled_patterns = RegexpSpam::get_default_enabled_patterns();

			$new_options = [
				'comment'    => [
					'post_processor_asb_delete_spam_active' => isset( $options['flag_spam'] ) && ! $options['flag_spam'] ? 'on' : '',
					'post_processor_asb_send_email_active' => empty( $options['email_notify'] ) ? '' : 'on',
					'post_processor_asb_save_reason_active' => isset( $options['no_notice'] ) && ! $options['no_notice'] ? 'on' : '',
					'rule_asb_regexp_active'               => empty( $options['regexp_check'] ) ? '' : 'on',
					'rule_asb_regexp_patterns'             => $default_enabled_patterns,
					'rule_asb_honeypot_active'             => 'on',
					'rule_asb_honeypot_output_buffer'      => self::legacy_output_buffer_enabled( $options ) ? 'on' : '',
					'rule_asb_db_spam_active'              => empty( $options['spam_ip'] ) ? '' : 'on',
					'rule_asb_approved_email_active'       => empty( $options['already_commented'] ) ? '' : 'on',
					'rule_asb_too_fast_submit_active'      => empty( $options['time_check'] ) ? '' : 'on',
					'post_processor_asb_delete_for_reasons_active' => empty( $options['reasons_enable'] ) ? '' : 'on',
					'post_processor_asb_delete_for_reasons_reasons' => $delete_reasons,
					'rule_asb_bbcode_active'               => empty( $options['bbcode_check'] ) ? '' : 'on',
					'rule_asb_valid_gravatar_active'       => empty( $options['gravatar_check'] ) ? '' : 'on',
					'rule_asb_country_spam_active'         => empty( $options['country_code'] ) ? '' : 'on',
					'rule_asb_country_spam_denied'         => $options['country_denied'] ?? '',
					'rule_asb_country_spam_allowed'        => $options['country_allowed'] ?? '',
					'rule_asb_lang_spam_active'            => empty( $options['translate_api'] ) ? '' : 'on',
					'rule_asb_lang_spam_allowed'           => $allowed_languages,
				],
				'linkback'   => [
					'post_processor_asb_delete_spam_active' => isset( $options['flag_spam'] ) && ! $options['flag_spam'] ? 'on' : '',
					'post_processor_asb_send_email_active' => empty( $options['email_notify'] ) ? '' : 'on',
					'post_processor_asb_save_reason_active' => isset( $options['no_notice'] ) && ! $options['no_notice'] ? 'on' : '',
					'rule_asb_regexp_active'               => empty( $options['regexp_check'] ) ? '' : 'on',
					'rule_asb_regexp_patterns'             => $default_enabled_patterns,
					'rule_asb_db_spam_active'              => empty( $options['spam_ip'] ) ? '' : 'on',
					'post_processor_asb_delete_for_reasons_active' => empty( $options['reasons_enable'] ) ? '' : 'on',
					'post_processor_asb_delete_for_reasons_reasons' => $delete_reasons,
					'rule_asb_bbcode_active'               => empty( $options['bbcode_check'] ) ? '' : 'on',
					'rule_asb_valid_gravatar_active'       => empty( $options['gravatar_check'] ) ? '' : 'on',
					'rule_asb_country_spam_active'         => empty( $options['country_code'] ) ? '' : 'on',
					'rule_asb_country_spam_denied'         => $options['country_denied'] ?? '',
					'rule_asb_country_spam_allowed'        => $options['country_allowed'] ?? '',
					'rule_asb_lang_spam_active'            => empty( $options['translate_api'] ) ? '' : 'on',
					'rule_asb_lang_spam_allowed'           => $allowed_languages,
				],
				'general'    => [
					'general_delete_spam_cronjob_enabled_active' => empty( $options['cronjob_enable'] ) ? '' : 'on',
					'general_delete_spam_cronjob_enabled_delete_spam_cronjob_days' => $options['cronjob_interval'] ?? 30,
					'general_statistics_on_dashboard_active' => empty( $options['dashboard_count'] ) ? '' : 'on',
					'general_ignore_linkbacks_active' => empty( $options['ignore_pings'] ) ? '' : 'on',
					'general_delete_data_on_uninstall_active' => empty( $options['delete_data_on_uninstall'] ) ? '' : 'on',
				],
				'spam_count' => $options['spam_count'] ?? 0,
			];

			update_option(
				Settings::OPTION_NAME,
				$new_options
			);
		}

		/*
		 * Builds before 3.0.0-beta.4 migrated without the output-buffer setting and had
		 * no field for it, so on a site they migrated a missing value was never chosen.
		 * A site still coming from 2.x gets the value from the step above instead —
		 * and one that saved settings by hand on a build with the field keeps them.
		 */
		if (
			version_compare( $version_from_db, '3.0.0-alpha.1', '>=' )
			&& version_compare( $version_from_db, '3.0.0-beta.4', '<' )
		) {
			self::migrate_output_buffer_setting();
		}
	}

	/**
	 * Whether Antispam Bee 2.x injected the honeypot through output buffering.
	 *
	 * 2.x used to read `use_output_buffer` without a default and treat a missing
	 * value as enabled; that was a security bug (CVE pending), since it rewrote
	 * untrusted, attacker-controlled markup anywhere on the page without the
	 * site owner ever having opted in. A fixed 2.x release treats a missing value
	 * as disabled, and migration mirrors that corrected default rather than the
	 * old buggy one, so a site that never explicitly turned the option on does not
	 * inherit it here either.
	 *
	 * @param array<string, mixed> $legacy_options The 2.x options.
	 *
	 * @return bool Whether output buffering was enabled.
	 */
	private static function legacy_output_buffer_enabled( array $legacy_options ): bool {
		return isset( $legacy_options['use_output_buffer'] ) && 1 === (int) $legacy_options['use_output_buffer'];
	}

	/**
	 * Carry the 2.x output-buffer setting over to a site already migrated to v3.
	 *
	 * Only fills in a value the v3 settings do not hold yet, and only from 2.x
	 * options that are still stored.
	 *
	 * @return void
	 */
	private static function migrate_output_buffer_setting(): void {
		$legacy_options = get_option( 'antispam_bee' );
		$options        = get_option( Settings::OPTION_NAME );

		if ( ! is_array( $legacy_options ) || ! is_array( $options ) ) {
			return;
		}

		if ( isset( $options['comment']['rule_asb_honeypot_output_buffer'] ) || ! self::legacy_output_buffer_enabled( $legacy_options ) ) {
			return;
		}

		if ( ! isset( $options['comment'] ) || ! is_array( $options['comment'] ) ) {
			$options['comment'] = [];
		}

		$options['comment']['rule_asb_honeypot_output_buffer'] = 'on';

		update_option( Settings::OPTION_NAME, $options );

		wp_cache_set( Settings::OPTION_NAME, $options );
	}

	/**
	 * Normalize a legacy multiselect option into a list of non-empty strings.
	 *
	 * These options were single-value settings before the multiselect rework, so a
	 * 2.x install that never re-saved its settings can still hold a plain string
	 * (`'translate_lang' => 'de'`) or an empty string where an array is expected.
	 * PHP does not coerce a scalar into an `array` parameter even in weak mode, so
	 * such a value used to raise an uncaught `TypeError`. 2.x itself cast at every
	 * read site; this restores that tolerance.
	 *
	 * @param mixed $values Raw legacy option value.
	 *
	 * @return string[] Normalized list of selected values.
	 */
	private static function normalize_multiselect_values( $values ): array {
		if ( ! is_array( $values ) ) {
			$values = is_scalar( $values ) ? [ $values ] : [];
		}

		$normalized = [];
		foreach ( $values as $value ) {
			if ( ! is_scalar( $value ) ) {
				continue;
			}

			$value = (string) $value;
			if ( '' !== $value ) {
				$normalized[] = $value;
			}
		}

		return $normalized;
	}

	/**
	 * Convert multiselect values.
	 * Takes an array of selected keys, applies optional mapping and generates a new array using
	 * these values as keys and "on" as value.
	 *
	 * @param mixed                      $values  Selected values, in whatever shape the legacy option holds.
	 * @param array<string, string|null> $mapping Key mapping (optional).
	 *
	 * @return array<string, string> Converted array of selected options.
	 */
	private static function convert_multiselect_values( $values, array $mapping = [] ): array {
		$values = self::normalize_multiselect_values( $values );

		if ( empty( $values ) ) {
			return $values;
		}

		$flipped_values = array_flip( $values );
		$new_array      = [];
		foreach ( $flipped_values as $key => $value ) {
			if ( ! empty( $mapping ) && array_key_exists( $key, $mapping ) ) {
				$key = $mapping[ $key ];
			}
			if ( null === $key ) {
				continue;
			}
			$new_array[ $key ] = 'on';
		}

		return $new_array;
	}
}
