<?php

namespace AntispamBee\Tests\Unit\Handlers;

use AntispamBee\Handlers\PluginUpdate;
use AntispamBee\Helpers\Settings;
use AntispamBee\Rules\RegexpSpam;
use ReflectionProperty;
use RuntimeException;
use Yoast\WPTestUtils\BrainMonkey\TestCase;

use function Brain\Monkey\Functions\when;

if ( ! defined( 'AntispamBee\MAIN_PLUGIN_FILE' ) ) {
	define( 'AntispamBee\MAIN_PLUGIN_FILE', dirname( __DIR__, 3 ) . DIRECTORY_SEPARATOR . 'antispam_bee.php' );
}

/**
 * Unit tests for the v2 to v3 option migration in {@see PluginUpdate}.
 */
class PluginUpdateTest extends TestCase {

	/**
	 * Options captured from `update_option()` calls, keyed by option name.
	 *
	 * @var array<string, mixed>
	 */
	private $written_options = [];

	/**
	 * Options removed via `delete_option()`.
	 *
	 * @var string[]
	 */
	private $deleted_options = [];

	/**
	 * Option names in the order they were written.
	 *
	 * @var string[]
	 */
	private $write_order = [];

	/**
	 * Whether the simulated install is a network.
	 *
	 * @var bool
	 */
	private $is_multisite = false;

	/**
	 * The simulated network option store.
	 *
	 * @var array<string, mixed>
	 */
	private $network_options = [];

	/**
	 * The simulated option store that `get_option()` reads from.
	 *
	 * @var array<string, mixed>
	 */
	private $stored_options = [];

	/**
	 * Option name whose read should blow up, standing in for a broken stored value.
	 *
	 * @var string|null
	 */
	private $explode_on_option = null;

	/**
	 * Reset the memoized migration state and stub the option and plugin-file functions.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->reset_static( 'db_update_triggered', false );
		$this->reset_static( 'db_version_is_current', null );

		FailingPluginUpdate::$calls             = 0;
		FailingPluginUpdate::$state_during_call = null;

		$this->written_options = [];
		$this->deleted_options = [];
		$this->write_order     = [];
		$this->is_multisite    = false;
		$this->network_options = [];
		$this->stored_options  = [];

		$this->explode_on_option = null;

		when( 'get_file_data' )->justReturn( [ 'Version' => '3.0.0-beta.1' ] );
		when( 'is_multisite' )->alias(
			function () {
				return $this->is_multisite;
			}
		);
		when( 'get_current_blog_id' )->justReturn( 7 );
		when( 'get_site_option' )->alias(
			function ( $name, $default = false ) {
				return array_key_exists( $name, $this->network_options ) ? $this->network_options[ $name ] : $default;
			}
		);
		when( 'update_site_option' )->alias(
			function ( $name, $value ) {
				$this->network_options[ $name ] = $value;

				return true;
			}
		);
		when( 'delete_site_option' )->alias(
			function ( $name ) {
				unset( $this->network_options[ $name ] );

				return true;
			}
		);
		when( 'get_option' )->alias(
			function ( $name, $default = false ) {
				if ( null !== $this->explode_on_option && $name === $this->explode_on_option ) {
					throw new RuntimeException( 'Reading ' . $name . ' failed' );
				}

				return array_key_exists( $name, $this->stored_options ) ? $this->stored_options[ $name ] : $default;
			}
		);
		when( 'update_option' )->alias(
			function ( $name, $value ) {
				$this->written_options[ $name ] = $value;
				$this->stored_options[ $name ]  = $value;
				$this->write_order[]            = $name;

				return true;
			}
		);
		when( 'delete_option' )->alias(
			function ( $name ) {
				$this->deleted_options[] = $name;
				unset( $this->stored_options[ $name ] );

				return true;
			}
		);
	}

	/**
	 * Reset a private static property of the handler between tests.
	 *
	 * @param string $name  Property name.
	 * @param mixed  $value Value to reset it to.
	 *
	 * @return void
	 */
	private function reset_static( string $name, $value ): void {
		$property = new ReflectionProperty( PluginUpdate::class, $name );
		$property->setAccessible( true );
		$property->setValue( null, $value );
	}

	/**
	 * Seed the simulated option store.
	 *
	 * @param array<string, mixed> $stored Option values keyed by option name.
	 *
	 * @return void
	 */
	private function stub_options( array $stored ): void {
		$this->stored_options = $stored;
	}

	/**
	 * A legacy option array that predates most v2 options must migrate without warnings.
	 *
	 * PHPUnit is configured with `convertWarningsToExceptions`, so an `Undefined array key`
	 * warning raised by the migration fails this test.
	 *
	 * @return void
	 */
	public function test_partial_legacy_options_migrate_without_warnings(): void {
		$this->stub_options(
			[
				'antispam_bee'          => [
					'regexp_check' => 1,
					'spam_ip'      => 1,
				],
				'antispambee_db_version' => '1.02',
			]
		);

		PluginUpdate::maybe_run_plugin_updated_logic();

		$this->assertArrayHasKey( Settings::OPTION_NAME, $this->written_options );
	}

	/**
	 * 2.x only wrote `antispambee_db_version` from its settings page, so legacy settings without
	 * a recorded revision still have to be migrated instead of being treated as a fresh install.
	 *
	 * @return void
	 */
	public function test_legacy_options_without_a_db_version_are_migrated(): void {
		$this->stub_options(
			[
				'antispam_bee' => [ 'regexp_check' => 1 ],
			]
		);

		// The oldest revision also runs the 1.01 cleanup query.
		$GLOBALS['wpdb'] = new class() {
			public $commentmeta = 'wp_commentmeta';

			public function query( $query ) {
				return 0;
			}
		};

		PluginUpdate::maybe_run_plugin_updated_logic();

		$this->assertArrayHasKey( Settings::OPTION_NAME, $this->written_options );
		$this->assertSame( '1.0', $this->written_options[ PluginUpdate::MIGRATION_NOTICE_OPTION_NAME ] );
	}

	/**
	 * A fresh install has neither a revision nor legacy settings, so nothing is migrated.
	 *
	 * @return void
	 */
	public function test_fresh_install_runs_no_migration(): void {
		$this->stub_options( [] );

		PluginUpdate::maybe_run_plugin_updated_logic();

		$this->assertArrayNotHasKey( Settings::OPTION_NAME, $this->written_options );
		$this->assertArrayNotHasKey( PluginUpdate::MIGRATION_NOTICE_OPTION_NAME, $this->written_options );
	}

	/**
	 * Legacy options that are present and enabled are migrated as enabled, and keys that are
	 * absent from the legacy array are migrated as disabled rather than raising a warning.
	 *
	 * @return void
	 */
	public function test_missing_legacy_keys_migrate_as_disabled(): void {
		$this->stub_options(
			[
				'antispam_bee'          => [
					'regexp_check' => 1,
					'spam_ip'      => 1,
				],
				'antispambee_db_version' => '1.02',
			]
		);

		PluginUpdate::maybe_run_plugin_updated_logic();

		$comment = $this->written_options[ Settings::OPTION_NAME ]['comment'];

		$this->assertSame( 'on', $comment['rule_asb_regexp_active'], 'A present, enabled legacy option stays enabled.' );
		$this->assertSame( 'on', $comment['rule_asb_db_spam_active'], 'A present, enabled legacy option stays enabled.' );

		$this->assertSame( '', $comment['post_processor_asb_send_email_active'], 'A missing legacy option migrates as disabled.' );
		$this->assertSame( '', $comment['rule_asb_bbcode_active'], 'A missing legacy option migrates as disabled.' );
		$this->assertSame( '', $comment['rule_asb_country_spam_active'], 'A missing legacy option migrates as disabled.' );
		$this->assertSame( '', $comment['rule_asb_lang_spam_active'], 'A missing legacy option migrates as disabled.' );

		$general = $this->written_options[ Settings::OPTION_NAME ]['general'];

		$this->assertSame( '', $general['general_delete_spam_cronjob_enabled_active'], 'A missing legacy option migrates as disabled.' );
		$this->assertSame( '', $general['general_statistics_on_dashboard_active'], 'A missing legacy option migrates as disabled.' );
		$this->assertSame( '', $general['general_ignore_linkbacks_active'], 'A missing legacy option migrates as disabled.' );
		$this->assertSame( '', $general['general_delete_data_on_uninstall_active'], 'A missing legacy option migrates as disabled.' );
	}

	/**
	 * Migrating from 2.x seeds the new regular-expression pattern toggles with every pattern that
	 * ships enabled by default, and leaves out the ones that ship disabled, for both the comment
	 * and the linkback reaction type.
	 *
	 * @return void
	 */
	public function test_regexp_patterns_are_seeded_on_migration_from_2x(): void {
		$this->stub_options(
			[
				'antispam_bee'          => [ 'regexp_check' => 1 ],
				'antispambee_db_version' => '1.02',
			]
		);

		PluginUpdate::maybe_run_plugin_updated_logic();

		$default_enabled_patterns = RegexpSpam::get_default_enabled_patterns();

		foreach ( [ 'comment', 'linkback' ] as $reaction_type ) {
			$stored_patterns = $this->written_options[ Settings::OPTION_NAME ][ $reaction_type ]['rule_asb_regexp_patterns'];

			$this->assertSame(
				$default_enabled_patterns,
				$stored_patterns,
				"The $reaction_type patterns should match the default-enabled set exactly"
			);
		}
	}

	/**
	 * A legacy option that is explicitly disabled must not be migrated as enabled.
	 *
	 * @return void
	 */
	public function test_disabled_legacy_options_stay_disabled(): void {
		$this->stub_options(
			[
				'antispam_bee'          => [
					'regexp_check'  => 0,
					'bbcode_check'  => '',
					'country_code'  => false,
					'cronjob_enable' => 1,
				],
				'antispambee_db_version' => '1.02',
			]
		);

		PluginUpdate::maybe_run_plugin_updated_logic();

		$comment = $this->written_options[ Settings::OPTION_NAME ]['comment'];

		$this->assertSame( '', $comment['rule_asb_regexp_active'] );
		$this->assertSame( '', $comment['rule_asb_bbcode_active'] );
		$this->assertSame( '', $comment['rule_asb_country_spam_active'] );

		$general = $this->written_options[ Settings::OPTION_NAME ]['general'];

		$this->assertSame( 'on', $general['general_delete_spam_cronjob_enabled_active'] );
	}

	/**
	 * A legacy option value that is not an array at all must not abort the migration.
	 *
	 * @return void
	 */
	public function test_non_array_legacy_options_do_not_abort_the_migration(): void {
		$this->stub_options(
			[
				'antispam_bee'          => 'corrupted',
				'antispambee_db_version' => '1.02',
			]
		);

		PluginUpdate::maybe_run_plugin_updated_logic();

		$comment = $this->written_options[ Settings::OPTION_NAME ]['comment'];

		$this->assertSame( '', $comment['rule_asb_regexp_active'] );
		$this->assertSame( 'on', $comment['rule_asb_honeypot_active'], 'The honeypot rule is always migrated as enabled.' );
	}

	/**
	 * A legacy `translate_lang` that is still a plain string must not abort the migration.
	 *
	 * The option was a single value before the multiselect rework, so a 2.x install that
	 * never re-saved its settings still holds a string here. Passing it into an `array`
	 * parameter raised an uncaught `TypeError`.
	 *
	 * @return void
	 */
	public function test_scalar_translate_lang_does_not_abort_the_migration(): void {
		$this->stub_options(
			[
				'antispam_bee'           => [
					'translate_lang' => 'de',
				],
				'antispambee_db_version' => '1.02',
			]
		);

		PluginUpdate::maybe_run_plugin_updated_logic();

		$this->assertArrayHasKey( Settings::OPTION_NAME, $this->written_options );
		$this->assertSame(
			[ 'de' => 'on' ],
			$this->written_options[ Settings::OPTION_NAME ]['comment']['rule_asb_lang_spam_allowed'],
			'A single legacy language is migrated as one selected value.'
		);
	}

	/**
	 * A legacy `ignore_reasons` that is still a plain string must migrate through the mapping.
	 *
	 * @return void
	 */
	public function test_scalar_ignore_reasons_does_not_abort_the_migration(): void {
		$this->stub_options(
			[
				'antispam_bee'           => [
					'ignore_reasons' => 'css',
				],
				'antispambee_db_version' => '1.02',
			]
		);

		PluginUpdate::maybe_run_plugin_updated_logic();

		$this->assertSame(
			[ 'asb-honeypot' => 'on' ],
			$this->written_options[ Settings::OPTION_NAME ]['comment']['post_processor_asb_delete_for_reasons_reasons'],
			'The legacy reason slug is mapped to its 3.0 equivalent.'
		);
	}

	/**
	 * An empty legacy multiselect value must migrate to an empty selection, not to an empty key.
	 *
	 * @return void
	 */
	public function test_empty_scalar_multiselect_migrates_to_an_empty_selection(): void {
		$this->stub_options(
			[
				'antispam_bee'           => [
					'translate_lang' => '',
				],
				'antispambee_db_version' => '1.02',
			]
		);

		PluginUpdate::maybe_run_plugin_updated_logic();

		$this->assertSame(
			[],
			$this->written_options[ Settings::OPTION_NAME ]['comment']['rule_asb_lang_spam_allowed']
		);
	}

	/**
	 * The database version is raised only after the migrated options were written.
	 *
	 * Ported from the suite that landed with #857: the ordering is the whole point of
	 * writing the version last, so it is asserted rather than assumed.
	 *
	 * @return void
	 */
	public function test_db_version_is_raised_after_the_options_were_written(): void {
		$this->stub_options(
			[
				'antispam_bee'           => [
					'regexp_check' => 1,
				],
				'antispambee_db_version' => '1.02',
			]
		);

		PluginUpdate::maybe_run_plugin_updated_logic();

		$options_position = array_search( Settings::OPTION_NAME, $this->write_order, true );
		$version_position = array_search( PluginUpdate::DB_VERSION_OPTION_NAME, $this->write_order, true );

		$this->assertNotFalse( $options_position, 'The migrated options were written.' );
		$this->assertNotFalse( $version_position, 'The database version was written.' );
		$this->assertGreaterThan(
			$options_position,
			$version_position,
			'The database version is raised after the migrated options, so an aborted migration is retried.'
		);
	}

	/**
	 * On a network, a failing site puts itself on a list the network screens can read.
	 *
	 * The failure state is a per-site option, and the network screens are served by the
	 * main site, so without this a failure anywhere else is simply invisible there.
	 *
	 * @return void
	 */
	public function test_a_failing_site_registers_itself_with_the_network(): void {
		$this->is_multisite = true;
		$this->stub_options( [ 'antispambee_db_version' => '1.02' ] );
		$this->explode_on_option = 'antispam_bee';

		PluginUpdate::maybe_run_plugin_updated_logic();

		$this->assertSame( [ 7 ], PluginUpdate::get_failed_sites() );
	}

	/**
	 * A site that migrates in the end takes itself off that list again.
	 *
	 * @return void
	 */
	public function test_a_site_that_succeeds_is_taken_off_the_network_list(): void {
		$this->is_multisite    = true;
		$this->network_options = [ PluginUpdate::NETWORK_FAILURE_OPTION_NAME => [ 7, 9 ] ];
		$this->stub_options(
			[
				'antispam_bee'           => [ 'regexp_check' => 1 ],
				'antispambee_db_version' => '1.02',
			]
		);

		PluginUpdate::maybe_run_plugin_updated_logic();

		$this->assertSame( [ 9 ], PluginUpdate::get_failed_sites(), 'Only the site that succeeded is removed.' );
	}

	/**
	 * Keeping the current settings also ends the network-level report.
	 *
	 * @return void
	 */
	public function test_keeping_the_settings_takes_the_site_off_the_network_list(): void {
		$this->is_multisite    = true;
		$this->network_options = [ PluginUpdate::NETWORK_FAILURE_OPTION_NAME => [ 7 ] ];
		$this->stub_options( [ 'antispambee_db_version' => '1.02' ] );

		PluginUpdate::mark_as_migrated();

		$this->assertSame( [], PluginUpdate::get_failed_sites() );
	}

	/**
	 * A single site has no network list to keep.
	 *
	 * @return void
	 */
	public function test_a_single_site_records_nothing_network_wide(): void {
		$this->stub_options( [ 'antispambee_db_version' => '1.02' ] );
		$this->explode_on_option = 'antispam_bee';

		PluginUpdate::maybe_run_plugin_updated_logic();

		$this->assertSame( [], PluginUpdate::get_failed_sites() );
		$this->assertSame( [], $this->network_options );
	}

	/**
	 * A migration that completes clears the failure state and records the new version.
	 *
	 * @return void
	 */
	public function test_a_successful_migration_clears_the_failure_state(): void {
		$this->stub_options(
			[
				'antispam_bee'                   => [ 'regexp_check' => 1 ],
				'antispambee_db_version'         => '1.02',
				'antispambee_db_update_failures' => [
					'version'  => '3.0.0-beta.1',
					'attempts' => 1,
					'message'  => 'Migration exploded',
						],
			]
		);

		PluginUpdate::maybe_run_plugin_updated_logic();

		$this->assertContains( PluginUpdate::FAILURE_OPTION_NAME, $this->deleted_options );
		$this->assertSame( '3.0.0-beta.1', $this->written_options[ PluginUpdate::DB_VERSION_OPTION_NAME ] );
	}

	/**
	 * A failing step records the attempt and leaves the database version untouched.
	 *
	 * The version has to stay stale so the migration is retried, and the failure must not
	 * escape: the request continues on the defaults rather than fataling.
	 *
	 * @return void
	 */
	public function test_a_failing_step_records_an_attempt_and_keeps_the_version_stale(): void {
		$this->stub_options( [ 'antispambee_db_version' => '1.02' ] );

		FailingPluginUpdate::maybe_run_plugin_updated_logic();

		$state = $this->written_options[ PluginUpdate::FAILURE_OPTION_NAME ];

		$this->assertSame( 1, $state['attempts'] );
		$this->assertSame( 'Migration exploded', $state['message'] );
		$this->assertArrayNotHasKey(
			PluginUpdate::DB_VERSION_OPTION_NAME,
			$this->written_options,
			'A failed migration must not mark the database as up-to-date.'
		);
	}

	/**
	 * The attempt is persisted before the step runs, not after it.
	 *
	 * A step killed by a timeout or a fatal never returns, so a counter raised afterwards
	 * would stay at zero and the migration would be retried forever.
	 *
	 * @return void
	 */
	public function test_the_attempt_is_recorded_before_the_step_runs(): void {
		$this->stub_options( [ 'antispambee_db_version' => '1.02' ] );

		FailingPluginUpdate::maybe_run_plugin_updated_logic();

		$this->assertIsArray( FailingPluginUpdate::$state_during_call );
		$this->assertSame( 1, FailingPluginUpdate::$state_during_call['attempts'] );
	}

	/**
	 * Once the cap is reached the migration is not attempted again.
	 *
	 * @return void
	 */
	public function test_the_migration_is_not_attempted_after_the_cap_is_reached(): void {
		$this->stub_options(
			[
				'antispambee_db_version'         => '1.02',
				'antispambee_db_update_failures' => [
					'version'  => '3.0.0-beta.1',
					'attempts' => PluginUpdate::MAX_UPDATE_ATTEMPTS,
					'message'  => 'Migration exploded',
						],
			]
		);

		FailingPluginUpdate::maybe_run_plugin_updated_logic();

		$this->assertSame( 0, FailingPluginUpdate::$calls );
		$this->assertSame( [], $this->written_options );
	}

	/**
	 * A failure recorded against another plugin version does not block the migration.
	 *
	 * A release that fixes whatever made the migration fail has to get its own attempts,
	 * so a site that gave up recovers on update instead of needing a manual retry.
	 *
	 * @return void
	 */
	public function test_a_failure_state_from_another_version_is_discarded(): void {
		$this->stub_options(
			[
				'antispam_bee'                   => [ 'regexp_check' => 1 ],
				'antispambee_db_version'         => '1.02',
				'antispambee_db_update_failures' => [
					'version'  => '3.0.0-beta.0',
					'attempts' => PluginUpdate::MAX_UPDATE_ATTEMPTS,
					'message'  => 'Migration exploded',
						],
			]
		);

		PluginUpdate::maybe_run_plugin_updated_logic();

		$this->assertArrayHasKey( Settings::OPTION_NAME, $this->written_options );
	}

	/**
	 * Settings the user saved while the database version was still stale are not overwritten.
	 *
	 * @return void
	 */
	public function test_existing_options_are_not_overwritten(): void {
		$saved_by_hand = [ 'comment' => [ 'rule_asb_regexp_active' => '' ] ];

		$this->stub_options(
			[
				'antispam_bee'           => [ 'regexp_check' => 1 ],
				'antispam_bee_options'   => $saved_by_hand,
				'antispambee_db_version' => '1.02',
			]
		);

		PluginUpdate::maybe_run_plugin_updated_logic();

		$this->assertArrayNotHasKey( Settings::OPTION_NAME, $this->written_options );
		$this->assertSame(
			$saved_by_hand,
			$this->stored_options[ Settings::OPTION_NAME ],
			'The stored settings are left exactly as the user saved them.'
		);
	}

	/**
	 * A fault raised by the step's own work is contained like any other failure.
	 *
	 * The other failure tests replace `run_migration_steps()` wholesale, so none of them
	 * touch the real one. Blowing up the legacy read instead exercises the step itself.
	 *
	 * @return void
	 */
	public function test_a_failure_raised_inside_the_real_step_is_contained(): void {
		$this->stub_options( [ 'antispambee_db_version' => '1.02' ] );
		$this->explode_on_option = 'antispam_bee';

		PluginUpdate::maybe_run_plugin_updated_logic();

		$state = $this->written_options[ PluginUpdate::FAILURE_OPTION_NAME ];

		$this->assertSame( 1, $state['attempts'] );
		$this->assertStringContainsString( 'Reading antispam_bee failed', $state['message'] );
		$this->assertArrayNotHasKey(
			PluginUpdate::DB_VERSION_OPTION_NAME,
			$this->written_options,
			'A step that died must not mark the database as up-to-date.'
		);
	}

	/**
	 * A retry the user asked for clears the stored settings, so the migration really runs.
	 *
	 * Without this the guard that protects the automatic retries would make the manual one
	 * skip its work and report success, which is the opposite of what the button promises.
	 *
	 * @return void
	 */
	public function test_resetting_for_a_retry_clears_the_stored_settings(): void {
		$this->stub_options(
			[
				'antispam_bee'                   => [ 'regexp_check' => 1 ],
				'antispam_bee_options'           => [ 'comment' => [ 'rule_asb_regexp_active' => '' ] ],
				'antispambee_db_version'         => '1.02',
				'antispambee_db_update_failures' => [
					'version'  => '3.0.0-beta.1',
					'attempts' => PluginUpdate::MAX_UPDATE_ATTEMPTS,
					'message'  => 'Migration exploded',
						],
			]
		);

		PluginUpdate::reset_for_retry();

		$this->assertContains( Settings::OPTION_NAME, $this->deleted_options );
		$this->assertContains( PluginUpdate::FAILURE_OPTION_NAME, $this->deleted_options );

		PluginUpdate::maybe_run_plugin_updated_logic();

		$this->assertSame(
			'on',
			$this->written_options[ Settings::OPTION_NAME ]['comment']['rule_asb_regexp_active'],
			'The legacy settings are migrated again instead of being skipped.'
		);
		$this->assertSame( '3.0.0-beta.1', $this->written_options[ PluginUpdate::DB_VERSION_OPTION_NAME ] );
	}

	/**
	 * Marking the database as migrated stops the retries without touching the settings.
	 *
	 * @return void
	 */
	public function test_marking_as_migrated_stops_the_retries(): void {
		$saved_by_hand = [ 'comment' => [ 'rule_asb_regexp_active' => '' ] ];

		$this->stub_options(
			[
				'antispam_bee'                   => [ 'regexp_check' => 1 ],
				'antispam_bee_options'           => $saved_by_hand,
				'antispambee_db_version'         => '1.02',
				'antispambee_db_update_failures' => [
					'version'  => '3.0.0-beta.1',
					'attempts' => PluginUpdate::MAX_UPDATE_ATTEMPTS,
					'message'  => 'Migration exploded',
						],
			]
		);

		PluginUpdate::mark_as_migrated();

		$this->assertContains( PluginUpdate::FAILURE_OPTION_NAME, $this->deleted_options );
		$this->assertSame( '3.0.0-beta.1', $this->written_options[ PluginUpdate::DB_VERSION_OPTION_NAME ] );
		$this->assertSame(
			$saved_by_hand,
			$this->stored_options[ Settings::OPTION_NAME ],
			'The settings the user configured by hand are left untouched.'
		);
	}

	/**
	 * A stored value that is not an array is corrupt, not a configuration, and is replaced.
	 *
	 * @return void
	 */
	public function test_corrupt_existing_options_are_replaced(): void {
		$this->stub_options(
			[
				'antispam_bee'           => [ 'regexp_check' => 1 ],
				'antispam_bee_options'   => 'corrupted',
				'antispambee_db_version' => '1.02',
			]
		);

		PluginUpdate::maybe_run_plugin_updated_logic();

		$this->assertSame(
			'on',
			$this->written_options[ Settings::OPTION_NAME ]['comment']['rule_asb_regexp_active']
		);
	}

	/**
	 * 2.x used to treat a missing `use_output_buffer` as enabled, which rewrote
	 * untrusted page markup without the site owner ever opting in. Migration
	 * mirrors the corrected default, so a site installed before 2.10.0, which never
	 * saved the setting, does not inherit it as enabled either.
	 *
	 * @dataProvider provide_legacy_output_buffer_values
	 *
	 * @param array<string, mixed> $legacy_options The 2.x options.
	 * @param string               $expected       The migrated value.
	 *
	 * @return void
	 */
	public function test_the_output_buffer_setting_is_migrated_from_2x( array $legacy_options, string $expected ): void {
		$this->stub_options(
			[
				'antispam_bee'           => $legacy_options,
				'antispambee_db_version' => '1.02',
			]
		);

		PluginUpdate::maybe_run_plugin_updated_logic();

		$this->assertSame(
			$expected,
			$this->written_options[ Settings::OPTION_NAME ]['comment']['rule_asb_honeypot_output_buffer']
		);
	}

	/**
	 * Legacy `use_output_buffer` values and what they migrate to.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public function provide_legacy_output_buffer_values(): array {
		return [
			'not set (installed before 2.10.0)' => [ [ 'regexp_check' => 1 ], '' ],
			'enabled'                           => [ [ 'use_output_buffer' => 1 ], 'on' ],
			'enabled as a string'               => [ [ 'use_output_buffer' => '1' ], 'on' ],
			'disabled'                          => [ [ 'use_output_buffer' => 0 ], '' ],
		];
	}

	/**
	 * A site migrated by a build without the setting gets it from the 2.x options that
	 * are still stored.
	 *
	 * @return void
	 */
	public function test_a_site_migrated_before_beta_4_gets_the_output_buffer_setting(): void {
		when( 'get_file_data' )->justReturn( [ 'Version' => '3.0.0-beta.4' ] );
		$this->stub_options(
			[
				'antispam_bee'           => [ 'use_output_buffer' => 1 ],
				'antispam_bee_options'   => [ 'comment' => [ 'rule_asb_honeypot_active' => 'on' ] ],
				'antispambee_db_version' => '3.0.0-beta.3',
			]
		);

		PluginUpdate::maybe_run_plugin_updated_logic();

		$this->assertSame(
			[
				'comment' => [
					'rule_asb_honeypot_active'        => 'on',
					'rule_asb_honeypot_output_buffer' => 'on',
				],
			],
			$this->written_options[ Settings::OPTION_NAME ]
		);
	}

	/**
	 * The beta step never switches output buffering on against the 2.x setting, never
	 * overrides a value the v3 settings already hold, and needs the 2.x options.
	 *
	 * @dataProvider provide_sites_the_beta_step_leaves_alone
	 *
	 * @param array<string, mixed> $stored The stored options.
	 *
	 * @return void
	 */
	public function test_the_beta_step_leaves_the_setting_alone( array $stored ): void {
		when( 'get_file_data' )->justReturn( [ 'Version' => '3.0.0-beta.4' ] );
		$this->stub_options( $stored + [ 'antispambee_db_version' => '3.0.0-beta.3' ] );

		PluginUpdate::maybe_run_plugin_updated_logic();

		$this->assertArrayNotHasKey( Settings::OPTION_NAME, $this->written_options );
	}

	/**
	 * Sites whose output-buffer setting the beta step must not touch.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public function provide_sites_the_beta_step_leaves_alone(): array {
		$v3_options = [ 'comment' => [ 'rule_asb_honeypot_active' => 'on' ] ];

		return [
			'not set (installed before 2.10.0)' => [
				[
					'antispam_bee'         => [ 'regexp_check' => 1 ],
					'antispam_bee_options' => $v3_options,
				],
			],
			'disabled in 2.x'          => [
				[
					'antispam_bee'         => [ 'use_output_buffer' => 0 ],
					'antispam_bee_options' => $v3_options,
				],
			],
			'already set in v3'        => [
				[
					'antispam_bee'         => [ 'regexp_check' => 1 ],
					'antispam_bee_options' => [ 'comment' => [ 'rule_asb_honeypot_output_buffer' => '' ] ],
				],
			],
			'no 2.x options left'      => [
				[
					'antispam_bee_options' => $v3_options,
				],
			],
		];
	}
}
