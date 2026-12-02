<?php
/**
 * Integration tests for filtering the comment list by spam reason.
 *
 * @package AntispamBee\Tests\Integration\Admin
 */

namespace AntispamBee\Tests\Integration\Admin;

use AntispamBee\Admin\CommentsColumns;
use Yoast\WPTestUtils\WPIntegration\TestCase;

/**
 * A reason filter finds comments stored under the current slug and under its legacy one.
 */
final class CommentsColumnsFilterTest extends TestCase {

	/**
	 * Comment IDs keyed by their stored reason.
	 *
	 * @var array<string, int>
	 */
	private $comments = [];

	public function set_up(): void {
		parent::set_up();

		$post_id = self::factory()->post->create();
		foreach ( [ 'css', 'asb-honeypot', 'asb-regexp' ] as $reason ) {
			$this->comments[ $reason ] = (int) self::factory()->comment->create(
				[
					'comment_post_ID'  => $post_id,
					'comment_approved' => 'spam',
				]
			);
			update_comment_meta( $this->comments[ $reason ], 'antispam_bee_reason', $reason );
		}

		add_action( 'pre_get_comments', [ CommentsColumns::class, 'filter_by_spam_reason' ] );
	}

	public function tear_down(): void {
		remove_action( 'pre_get_comments', [ CommentsColumns::class, 'filter_by_spam_reason' ] );
		unset( $_GET['comment_spam_reason'] );

		parent::tear_down();
	}

	/**
	 * Comment IDs the filter finds for a reason.
	 *
	 * @param string $reason Value of the `comment_spam_reason` parameter.
	 *
	 * @return int[] Sorted comment IDs.
	 */
	private function filter( string $reason ): array {
		$_GET['comment_spam_reason'] = $reason;

		$ids = array_map( 'intval', get_comments( [ 'status' => 'spam', 'fields' => 'ids' ] ) );
		sort( $ids );

		return $ids;
	}

	public function test_a_current_slug_also_finds_its_legacy_slug(): void {
		$expected = [ $this->comments['css'], $this->comments['asb-honeypot'] ];
		sort( $expected );

		self::assertSame( $expected, $this->filter( 'asb-honeypot' ) );
	}

	public function test_a_legacy_slug_filters_like_its_current_slug(): void {
		$expected = [ $this->comments['css'], $this->comments['asb-honeypot'] ];
		sort( $expected );

		self::assertSame( $expected, $this->filter( 'css' ) );
	}

	public function test_a_slug_without_a_legacy_counterpart_is_filtered_alone(): void {
		self::assertSame( [ $this->comments['asb-regexp'] ], $this->filter( 'asb-regexp' ) );
	}
}
