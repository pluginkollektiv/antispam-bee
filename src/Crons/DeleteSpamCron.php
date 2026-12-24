<?php
/**
 * Delete a spam cron job.
 *
 * @package AntispamBee\Crons
 */

namespace AntispamBee\Crons;

use AntispamBee\GeneralOptions\DeleteOldSpam;
use AntispamBee\Helpers\Settings;

/**
 * Cron job to delete spam from the database.
 */
class DeleteSpamCron {

	const CRONJOB_NAME = 'asb_delete_spam_cronjob';

	/**
	 * Number of comments to delete with a single statement.
	 */
	const BATCH_SIZE = 1000;

	/**
	 * Initialize the cron job.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action(
			'update_option_' . Settings::OPTION_NAME,
			[ __CLASS__, 'maybe_change_cron_state' ]
		);

		// Saving the settings is not the only way the option can change: a site upgraded from v2
		// has its configuration written by the migration, and the activation hook does not fire on
		// every update path. Reconciling on `init` makes the schedule converge on the setting
		// without the user having to re-save the settings page.
		add_action(
			'init',
			[ __CLASS__, 'maybe_change_cron_state' ]
		);

		add_action(
			self::CRONJOB_NAME,
			[ __CLASS__, 'run' ]
		);
	}

	/**
	 * Register the cron job, if is actually enabled.
	 *
	 * @return void
	 */
	public static function maybe_change_cron_state(): void {
		if ( ! DeleteOldSpam::is_active() ) {
			self::unregister();

			return;
		}

		self::register();
	}

	/**
	 * Unregister this cron job.
	 *
	 * @return void
	 */
	public static function unregister(): void {
		if ( wp_next_scheduled( self::CRONJOB_NAME ) ) {
			wp_clear_scheduled_hook( self::CRONJOB_NAME );
		}
	}

	/**
	 * Register (schedule) this cron job.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( ! wp_next_scheduled( self::CRONJOB_NAME ) ) {
			wp_schedule_event(
				time(),
				'daily',
				self::CRONJOB_NAME
			);
		}
	}

	/**
	 * Run the cron job's tasks.
	 * Delete spam from the database.
	 *
	 * @return void
	 */
	public static function run(): void {
		if ( ! defined( 'DOING_CRON' ) ) {
			return;
		}

		if ( ! DeleteOldSpam::is_active() ) {
			return;
		}

		$days = (int) Settings::get_option( DeleteOldSpam::get_option_name( 'delete_spam_cronjob_days' ) );
		if ( empty( $days ) ) {
			return;
		}

		global $wpdb;

		$deleted = 0;

		// Delete in batches, so a large backlog makes progress even if a run is interrupted.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		do {
			$comment_ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT comment_ID FROM `$wpdb->comments` WHERE comment_approved = 'spam' AND SUBDATE(UTC_TIMESTAMP(), %d) > comment_date_gmt LIMIT %d",
					$days,
					self::BATCH_SIZE
				)
			);

			if ( empty( $comment_ids ) ) {
				break;
			}

			$ids = implode( ',', array_map( 'intval', $comment_ids ) );

			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The IDs are cast to integers above.
			$result = $wpdb->query( "DELETE c, cm FROM `$wpdb->comments` AS c LEFT JOIN `$wpdb->commentmeta` AS cm ON (c.comment_ID = cm.comment_id) WHERE c.comment_ID IN ($ids)" );

			// Stop if nothing was deleted, as the next batch would select the same comments again.
			if ( ! $result ) {
				break;
			}

			$deleted      += (int) $result;
			$is_full_batch = count( $comment_ids ) === self::BATCH_SIZE;
		} while ( $is_full_batch );

		// Rebuilding the table is expensive, so only do it if there is space to reclaim.
		if ( $deleted > 0 ) {
			$wpdb->query( "OPTIMIZE TABLE `$wpdb->comments`" );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
	}
}
