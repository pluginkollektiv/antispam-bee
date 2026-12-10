<?php
/**
 * Reaction handler.
 *
 * @package AntispamBee\Handlers
 */

namespace AntispamBee\Handlers;

use AntispamBee\PostProcessors\SaveReason;
use AntispamBee\PostProcessors\SendEmail;
use WP_Comment;

/**
 * Abstract reaction handler.
 */
abstract class Reaction {

	/**
	 * Reaction type (default: "comment").
	 *
	 * @var string
	 */
	protected static $reaction_type = 'comment';

	/**
	 * Initialize the handler.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter(
			'preprocess_comment',
			[ static::class, 'process' ],
			1
		);

		// Add our manual spam reason to the list of reasons.
		add_filter( 'antispam_bee_additional_spam_reasons', [ self::class, 'add_manual_spam_reason' ] );
	}

	/**
	 * Add the "marked manually" reason to the list of spam reasons.
	 *
	 * @param array<string, string> $reasons The registered spam reasons.
	 *
	 * @return array<string, string> The reasons, including the manual one.
	 */
	public static function add_manual_spam_reason( $reasons ) {
		$reasons['asb-marked-manually'] = __( 'Manually', 'antispam-bee' );

		return $reasons;
	}

	/**
	 * Always init.
	 *
	 * @return void
	 */
	public static function always_init(): void {
		add_action( 'transition_comment_status', [ __CLASS__, 'handle_comment_status_changes' ], 10, 3 );
	}

	/**
	 * Process a reaction.
	 *
	 * @param mixed $reaction Reaction to process.
	 *
	 * @return mixed Processed reaction.
	 */
	public static function process( $reaction ) {
		if ( ! is_array( $reaction ) ) {
			return $reaction;
		}

		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$rules   = new Rules( static::$reaction_type );
		$payload = static::build_payload( $reaction );
		$is_spam = $rules->apply( $payload );

		if ( $is_spam ) {
			return self::handle_spam( $reaction, $rules );
		}

		return $reaction;
	}

	/**
	 * Build the normalized payload from the raw reaction data.
	 *
	 * Each reaction is responsible for mapping its own content (e.g. the
	 * WordPress `comment_*` fields) onto the generic payload attributes the
	 * rules consume, and for any helper-based enrichment (IP lookup, host
	 * parsing). The returned payload must include the `reaction_type` attribute.
	 *
	 * The payload a rule receives is always unslashed, so that a rule can compare
	 * it against stored data — WordPress unslashes a comment before writing it —
	 * without having to know which channel the reaction arrived on.
	 *
	 * @param array<string, mixed> $reaction Raw reaction data.
	 * @param bool                 $slashed  Whether the reaction data is slashed.
	 * @return array<string, mixed> Normalized payload.
	 */
	abstract protected static function build_payload( array $reaction, bool $slashed = true ): array;

	/**
	 * Handle spam.
	 *
	 * @param array<string, mixed> $reaction Reaction to handle.
	 * @param Rules                $rules    Ruleset to apply.
	 *
	 * @return array<string, mixed>|never-return Handled reaction (or die, if item was deleted).
	 */
	protected static function handle_spam( array $reaction, Rules $rules ) {
		if ( ! static::marked_as_delete( static::run_post_processors( $reaction, $rules ) ) ) {
			add_filter( 'pre_comment_approved', [ self::class, 'mark_as_spam' ] );

			/*
			 * Core rejects a duplicate or flooding comment after `preprocess_comment`
			 * but before `pre_comment_approved`. With `$wp_error` set, it returns
			 * instead of dying, and the pending verdict would apply to the next
			 * comment created in the same request.
			 *
			 * A duplicate is always rejected once `comment_duplicate_trigger` fires.
			 * `comment_flood_trigger` is not enough for a flood: it fires inside core's
			 * own check, and a later `wp_is_comment_flood` filter can still let the
			 * comment through. Only the final value of that filter decides.
			 */
			add_action( 'comment_duplicate_trigger', [ self::class, 'discard_verdict' ] );
			add_filter( 'wp_is_comment_flood', [ self::class, 'discard_verdict_of_flood' ], PHP_INT_MAX );

			return $reaction;
		}

		status_header( 403 );
		die( 'Spam deleted.' );
	}

	/**
	 * Run the post-processors for a reaction that was classified as spam.
	 *
	 * Split out of `handle_spam()` so that channels which cannot mark a reaction
	 * through the `pre_comment_approved` filter — the REST API decides the approval
	 * status before the plugin is given the reaction — still run the same
	 * post-processors.
	 *
	 * @param array<string, mixed> $reaction Reaction that was classified as spam.
	 * @param Rules                $rules    Ruleset that classified it.
	 *
	 * @return array<string, mixed> The post-processed item.
	 */
	protected static function run_post_processors( array $reaction, Rules $rules ): array {
		return PostProcessors::apply( static::$reaction_type, $reaction, $rules->get_spam_reasons() );
	}

	/**
	 * Whether a post-processor marked the item for deletion.
	 *
	 * @param array<string, mixed> $item Post-processed item.
	 *
	 * @return bool Whether the item is to be deleted instead of being stored as spam.
	 */
	protected static function marked_as_delete( array $item ): bool {
		return isset( $item['asb_marked_as_delete'] );
	}

	/**
	 * Force the approval status of a comment to "spam".
	 *
	 * Removes itself on the first call, so the verdict only applies to the comment
	 * that was checked and not to any other comment created in the same request.
	 *
	 * @return string Always `spam`.
	 */
	public static function mark_as_spam() {
		remove_filter( 'pre_comment_approved', [ self::class, 'mark_as_spam' ] );
		remove_action( 'comment_duplicate_trigger', [ self::class, 'discard_verdict' ] );
		remove_filter( 'wp_is_comment_flood', [ self::class, 'discard_verdict_of_flood' ], PHP_INT_MAX );

		return 'spam';
	}

	/**
	 * Drop the pending spam verdict if core rejects the comment as a flood.
	 *
	 * Runs last on `wp_is_comment_flood`, so it sees the decision core acts on.
	 *
	 * @param bool|mixed $is_flood Whether the comment is a flood.
	 *
	 * @return bool|mixed The unchanged value.
	 */
	public static function discard_verdict_of_flood( $is_flood ) {
		if ( $is_flood ) {
			self::discard_verdict();
		}

		return $is_flood;
	}

	/**
	 * Drop the pending spam verdict of a comment that core rejected.
	 *
	 * Removes the approval filter and the hooks the post-processors left waiting for
	 * the comment to be inserted, since that comment is never going to be.
	 *
	 * @return void
	 */
	public static function discard_verdict(): void {
		remove_filter( 'pre_comment_approved', [ self::class, 'mark_as_spam' ] );
		remove_action( 'comment_duplicate_trigger', [ self::class, 'discard_verdict' ] );
		remove_filter( 'wp_is_comment_flood', [ self::class, 'discard_verdict_of_flood' ], PHP_INT_MAX );
		remove_action( 'wp_insert_comment', [ SaveReason::class, 'save_reasons' ] );
		remove_action( 'wp_insert_comment', [ SendEmail::class, 'send_notification' ] );
	}

	/**
	 * React to changes of comment status.
	 *
	 * @param int|string $new_status The new comment status.
	 * @param int|string $old_status The old comment status.
	 * @param WP_Comment $comment    Comment object.
	 */
	public static function handle_comment_status_changes( $new_status, $old_status, WP_Comment $comment ): void {
		$comment_id = (int) $comment->comment_ID;

		if ( $comment_id < 1 ) {
			return;
		}

		/*
		 * Trashing a spam comment and restoring it again is not a verdict, so the
		 * reason has to survive the round trip instead of being replaced by "marked
		 * manually". A comment that leaves the trash for any other status loses it.
		 */
		if ( 'trash' === $new_status ) {
			return;
		}

		if ( 'trash' === $old_status ) {
			if ( 'spam' !== $new_status ) {
				delete_comment_meta( $comment_id, 'antispam_bee_reason' );
			} elseif ( '' === get_comment_meta( $comment_id, 'antispam_bee_reason', true ) ) {
				update_comment_meta( $comment_id, 'antispam_bee_reason', 'asb-marked-manually' );
			}

			return;
		}

		if ( 'spam' === $new_status && 'spam' !== $old_status ) {
			update_comment_meta( $comment_id, 'antispam_bee_reason', 'asb-marked-manually' );

			return;
		}

		if ( 'spam' === $old_status && 'spam' !== $new_status ) {
			delete_comment_meta(
				$comment_id,
				'antispam_bee_reason'
			);
		}
	}
}
