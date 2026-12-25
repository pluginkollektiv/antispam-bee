<?php
/**
 * Integration tests for the spam reason across comment status changes.
 *
 * @package AntispamBee\Tests\Integration\Handlers
 */

namespace AntispamBee\Tests\Integration\Handlers;

use Yoast\WPTestUtils\WPIntegration\TestCase;

/**
 * The spam reason follows manual moderation, but not a trip through the trash.
 */
final class CommentStatusChangeTest extends TestCase {

	/**
	 * Create a spam comment with a rule reason.
	 *
	 * @return int Comment ID.
	 */
	private function create_spam_comment(): int {
		$comment_id = (int) self::factory()->comment->create(
			[
				'comment_post_ID'  => self::factory()->post->create(),
				'comment_approved' => 'spam',
			]
		);
		update_comment_meta( $comment_id, 'antispam_bee_reason', 'asb-regexp' );

		return $comment_id;
	}

	public function test_the_reason_survives_trashing_and_restoring_a_spam_comment(): void {
		$comment_id = $this->create_spam_comment();

		wp_trash_comment( $comment_id );
		wp_untrash_comment( $comment_id );

		self::assertSame( 'spam', wp_get_comment_status( $comment_id ) );
		self::assertSame( 'asb-regexp', get_comment_meta( $comment_id, 'antispam_bee_reason', true ) );
	}

	public function test_approving_a_trashed_spam_comment_removes_the_reason(): void {
		$comment_id = $this->create_spam_comment();

		wp_trash_comment( $comment_id );
		wp_set_comment_status( $comment_id, 'approve' );

		self::assertSame( '', get_comment_meta( $comment_id, 'antispam_bee_reason', true ) );
	}

	public function test_marking_a_trashed_comment_as_spam_records_it_as_manual(): void {
		$comment_id = (int) self::factory()->comment->create(
			[
				'comment_post_ID' => self::factory()->post->create(),
			]
		);

		wp_trash_comment( $comment_id );
		wp_spam_comment( $comment_id );

		self::assertSame( 'asb-marked-manually', get_comment_meta( $comment_id, 'antispam_bee_reason', true ) );
	}

	public function test_approving_a_spam_comment_removes_the_reason(): void {
		$comment_id = $this->create_spam_comment();

		wp_set_comment_status( $comment_id, 'approve' );

		self::assertSame( '', get_comment_meta( $comment_id, 'antispam_bee_reason', true ) );
	}

	public function test_marking_a_comment_as_spam_records_it_as_manual(): void {
		$comment_id = (int) self::factory()->comment->create(
			[
				'comment_post_ID' => self::factory()->post->create(),
			]
		);

		wp_spam_comment( $comment_id );

		self::assertSame( 'asb-marked-manually', get_comment_meta( $comment_id, 'antispam_bee_reason', true ) );
	}
}
