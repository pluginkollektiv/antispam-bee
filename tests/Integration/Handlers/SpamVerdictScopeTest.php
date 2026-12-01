<?php
/**
 * Integration tests for the scope of a spam verdict within one request.
 *
 * @package AntispamBee\Tests\Integration\Handlers
 */

namespace AntispamBee\Tests\Integration\Handlers;

use AntispamBee\Handlers\Comment;
use AntispamBee\Handlers\Reaction;
use AntispamBee\Handlers\Rules;
use AntispamBee\PostProcessors\SaveReason;
use AntispamBee\PostProcessors\SendEmail;
use Yoast\WPTestUtils\WPIntegration\TestCase;

/**
 * A spam verdict and the work deferred to `wp_insert_comment` belong to the comment
 * that was checked, not to whatever comment is created next in the same request.
 */
final class SpamVerdictScopeTest extends TestCase {

	/**
	 * Post the comments are written to.
	 *
	 * @var int
	 */
	private $post_id;

	/**
	 * Mails sent during a test.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $mails = [];

	/**
	 * Create a post and catch outgoing mails before they reach PHPMailer.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->post_id = self::factory()->post->create();
		$this->mails   = [];

		add_filter( 'pre_wp_mail', [ $this, 'catch_mail' ], 10, 2 );
	}

	/**
	 * Remove anything a test left hooked.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		Reaction::discard_verdict();
		remove_filter( 'wp_is_comment_flood', '__return_false', 9999 );
		remove_action( 'wp_insert_comment', [ SaveReason::class, 'save_reasons' ], 10 );
		remove_action( 'wp_insert_comment', [ SendEmail::class, 'send_notification' ], 10 );
		remove_filter( 'pre_wp_mail', [ $this, 'catch_mail' ], 10 );

		parent::tear_down();
	}

	public function test_the_spam_verdict_applies_to_one_comment_only(): void {
		add_filter( 'pre_comment_approved', [ Reaction::class, 'mark_as_spam' ] );

		self::assertSame( 'spam', apply_filters( 'pre_comment_approved', 1, [] ) );
		self::assertSame( 1, apply_filters( 'pre_comment_approved', 1, [] ), 'A second comment must not inherit the verdict' );
	}

	public function test_the_reasons_skip_a_comment_inserted_before_the_spam_comment(): void {
		SaveReason::process(
			[
				'comment_post_ID' => $this->post_id,
				'asb_reasons'     => [ 'asb-honeypot' ],
			]
		);

		$other = $this->create_comment( '1' );
		$spam  = $this->create_comment( 'spam' );

		self::assertSame( '', get_comment_meta( $other, 'antispam_bee_reason', true ) );
		self::assertSame( 'asb-honeypot', get_comment_meta( $spam, 'antispam_bee_reason', true ) );
	}

	public function test_the_notification_skips_a_comment_inserted_before_the_spam_comment(): void {
		SendEmail::process(
			[
				'reaction_type'   => 'comment',
				'comment_post_ID' => $this->post_id,
				'asb_reasons'     => [ 'asb-honeypot' ],
			]
		);

		$this->create_comment( '1' );
		self::assertSame( [], $this->mails, 'No mail for a comment that is not spam' );

		$spam = $this->create_comment( 'spam' );

		self::assertCount( 1, $this->mails );
		self::assertStringContainsString( (string) $spam, $this->mails[0]['message'] );
	}

	/**
	 * Core rejects a duplicate after `preprocess_comment`, where the verdict is reached, but
	 * before `pre_comment_approved`, where it is applied. With `$wp_error` set it returns
	 * instead of dying, so the next comment in the same request must not inherit the verdict.
	 *
	 * @return void
	 */
	public function test_a_rejected_duplicate_does_not_pass_its_verdict_on(): void {
		$data = [
			'comment_post_ID'      => $this->post_id,
			'comment_author'       => 'Spammer',
			'comment_author_email' => 'spammer@example.org',
			'comment_author_url'   => '',
			'comment_content'      => 'Buy cheap pills',
			'comment_type'         => 'comment',
			'comment_author_IP'    => '192.0.2.1',
			'comment_agent'        => 'Bot',
			'comment_date'         => current_time( 'mysql' ),
			'comment_date_gmt'     => current_time( 'mysql', true ),
			'comment_parent'       => 0,
			'user_id'              => 0,
		];
		self::factory()->comment->create( $data );

		// What the comment handler does for a spam verdict on `preprocess_comment`.
		$handle_spam = new \ReflectionMethod( Comment::class, 'handle_spam' );
		$handle_spam->setAccessible( true );
		$handle_spam->invoke( null, $data, new Rules( 'comment' ) );
		self::assertNotFalse( has_filter( 'pre_comment_approved', [ Reaction::class, 'mark_as_spam' ] ) );

		self::assertInstanceOf( \WP_Error::class, wp_allow_comment( $data, true ) );

		self::assertFalse( has_filter( 'pre_comment_approved', [ Reaction::class, 'mark_as_spam' ] ) );
		self::assertFalse( has_action( 'wp_insert_comment', [ SaveReason::class, 'save_reasons' ] ) );
		self::assertFalse( has_action( 'wp_insert_comment', [ SendEmail::class, 'send_notification' ] ) );
	}

	/**
	 * Store an earlier comment from the same sender and hand a second one to the spam
	 * handler, the way the comment handler does on `preprocess_comment`.
	 *
	 * @return array<string, mixed> The second comment, with a pending spam verdict.
	 */
	private function pending_verdict_for_a_flood(): array {
		$data = [
			'comment_post_ID'      => $this->post_id,
			'comment_author'       => 'Spammer',
			'comment_author_email' => 'spammer@example.org',
			'comment_author_url'   => '',
			'comment_content'      => 'First',
			'comment_type'         => 'comment',
			'comment_author_IP'    => '192.0.2.2',
			'comment_agent'        => 'Bot',
			'comment_date'         => current_time( 'mysql' ),
			'comment_date_gmt'     => current_time( 'mysql', true ),
			'comment_parent'       => 0,
			'user_id'              => 0,
		];
		self::factory()->comment->create( $data );

		$data['comment_content'] = 'Second, a moment later';

		$handle_spam = new \ReflectionMethod( Comment::class, 'handle_spam' );
		$handle_spam->setAccessible( true );
		$handle_spam->invoke( null, $data, new Rules( 'comment' ) );
		self::assertNotFalse( has_filter( 'pre_comment_approved', [ Reaction::class, 'mark_as_spam' ] ) );

		return $data;
	}

	public function test_a_rejected_flood_does_not_pass_its_verdict_on(): void {
		$data = $this->pending_verdict_for_a_flood();

		self::assertInstanceOf( \WP_Error::class, wp_allow_comment( $data, true ) );

		self::assertFalse( has_filter( 'pre_comment_approved', [ Reaction::class, 'mark_as_spam' ] ) );
		self::assertFalse( has_action( 'wp_insert_comment', [ SaveReason::class, 'save_reasons' ] ) );
		self::assertFalse( has_action( 'wp_insert_comment', [ SendEmail::class, 'send_notification' ] ) );
	}

	/**
	 * Core fires `comment_flood_trigger` inside its own flood check, but a later filter can
	 * still let the comment through. The verdict then has to stay, or the comment is stored
	 * as not spam.
	 *
	 * @return void
	 */
	public function test_a_flood_that_a_later_filter_lets_through_keeps_its_verdict(): void {
		add_filter( 'wp_is_comment_flood', '__return_false', 9999 );
		$data = $this->pending_verdict_for_a_flood();

		self::assertSame( 'spam', wp_allow_comment( $data, true ) );
	}

	/**
	 * Record a mail instead of sending it.
	 *
	 * @param null|bool            $result Short-circuit result.
	 * @param array<string, mixed> $atts   Mail arguments.
	 *
	 * @return bool Always true, so the mail counts as sent.
	 */
	public function catch_mail( $result, $atts ): bool {
		$this->mails[] = $atts;

		return true;
	}

	/**
	 * Insert a comment with the given status.
	 *
	 * @param string $status Approval status.
	 *
	 * @return int Comment ID.
	 */
	private function create_comment( string $status ): int {
		return (int) self::factory()->comment->create(
			[
				'comment_post_ID'  => $this->post_id,
				'comment_approved' => $status,
			]
		);
	}
}
