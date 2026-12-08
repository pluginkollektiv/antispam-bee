<?php

namespace AntispamBee\Tests\Unit\Handlers;

use AntispamBee\Handlers\Comment;
use AntispamBee\Rules\Base as RuleBase;
use Yoast\WPTestUtils\BrainMonkey\TestCase;
use function Brain\Monkey\Functions\stubs;
use function Brain\Monkey\Functions\when;

if ( ! defined( 'AntispamBee\PLUGIN_PATH' ) ) {
	define( 'AntispamBee\PLUGIN_PATH', dirname( __DIR__, 3 ) . DIRECTORY_SEPARATOR );
}

/**
 * Ham rule that records every payload it was asked to verify.
 */
class CommentTestCountingRule extends RuleBase {
	protected static $slug = 'test-counting';

	public static $verified = [];

	public static function verify( array $item ): int {
		self::$verified[] = $item;

		return 0;
	}

	public static function get_name(): string {
		return 'Counting test rule';
	}
}

/**
 * Unit tests for {@see Comment}.
 */
class CommentTest extends TestCase {

	/**
	 * Stand-in for `wp_unslash()`, which strips one level of slashes recursively.
	 *
	 * @param mixed $value Value to unslash.
	 * @return mixed Unslashed value.
	 */
	public static function stripslashes_deep( $value ) {
		if ( is_array( $value ) ) {
			return array_map( [ self::class, 'stripslashes_deep' ], $value );
		}

		return is_string( $value ) ? stripslashes( $value ) : $value;
	}

	/**
	 * A comment reaching `preprocess_comment` is slashed, but a rule compares the
	 * payload against stored data, which WordPress unslashes before writing. The
	 * payload therefore has to arrive unslashed.
	 */
	public function test_payload_is_unslashed() {
		$_SERVER = [ 'REMOTE_ADDR' => '192.0.2.100' ];

		stubs(
			[
				'esc_url_raw'   => function ( string $url ) {
					return $url;
				},
				'wp_parse_url'  => 'parse_url',
				'wp_unslash'    => [ self::class, 'stripslashes_deep' ],
				'wp_installing' => false,
				'is_admin'      => false,
			]
		);
		when( 'current_user_can' )->justReturn( false );
		when( 'apply_filters' )->alias(
			function ( $hook, $value = null ) {
				return 'antispam_bee_rules' === $hook ? [ CommentTestCountingRule::class ] : $value;
			}
		);

		CommentTestCountingRule::$verified = [];

		$result = Comment::process(
			[
				'comment_type'         => 'comment',
				'comment_author'       => "O\\'Brien",
				'comment_author_email' => "o\\'brien@example.com",
				'comment_content'      => "It\\'s me.",
			]
		);

		$payload = CommentTestCountingRule::$verified[0];

		self::assertSame( "O'Brien", $payload['author'], 'The author name should reach the rules unslashed' );
		self::assertSame( "o'brien@example.com", $payload['email'], 'The email should reach the rules unslashed' );
		self::assertSame( "It's me.", $payload['body'], 'The content should reach the rules unslashed' );

		self::assertSame(
			"O\\'Brien",
			$result['comment_author'],
			'The comment handed back to WordPress must stay slashed'
		);
	}

	/**
	 * The verification decision is driven by the request context, not by the executing script.
	 */
	public function test_process() {
		global $_POST;
		global $_SERVER;

		$_POST   = null;
		$_SERVER = [
			'REMOTE_ADDR' => '192.0.2.100',
		];

		$is_admin     = false;
		$can_moderate = false;
		$skip_filter  = null;
		$trusted_ip   = null;

		stubs(
			[
				'esc_url_raw'   => function ( string $url ) {
					return $url;
				},
				'wp_parse_url'  => 'parse_url',
				'wp_unslash'    => function ( $value ) {
					return $value;
				},
				'wp_installing' => false,
			]
		);

		when( 'is_admin' )->alias(
			function () use ( &$is_admin ) {
				return $is_admin;
			}
		);
		when( 'current_user_can' )->alias(
			function () use ( &$can_moderate ) {
				return $can_moderate;
			}
		);
		when( 'apply_filters' )->alias(
			function ( $hook, $value = null ) use ( &$skip_filter, &$trusted_ip ) {
				if ( 'antispam_bee_skip_comment_verification' === $hook && null !== $skip_filter ) {
					return $skip_filter;
				}

				if ( 'antispam_bee_rules' === $hook ) {
					return [ CommentTestCountingRule::class ];
				}

				if ( 'pre_comment_user_ip' === $hook && null !== $trusted_ip ) {
					return $trusted_ip;
				}

				return $value;
			}
		);

		/**
		 * Reset the recorded payloads and return how many the rule saw last time.
		 */
		$processed = function () {
			$count = count( CommentTestCountingRule::$verified );

			CommentTestCountingRule::$verified = [];

			return $count;
		};

		$processed();
		$comment = [ 'comment_type' => 'comment' ];

		// The front-end comment form is verified, as it always was.
		$_SERVER['SCRIPT_NAME'] = '/wp-comments-post.php';
		$_POST                  = [ 'comment' => 'Hello' ];
		$result                 = Comment::process( $comment );
		self::assertSame( '192.0.2.100', $result['comment_author_IP'], 'The client IP fills an empty author IP' );
		self::assertSame( 1, $processed(), 'Comment should have been processed on wp-comments-post.php' );

		/*
		 * Every caller of `wp_new_comment()` reaches this handler through
		 * `preprocess_comment`. XML-RPC's `wp.newComment` is served by /xmlrpc.php with
		 * an empty $_POST (the payload is a raw XML body), and used to skip every rule.
		 */
		$_SERVER['SCRIPT_NAME'] = '/xmlrpc.php';
		$_POST                  = [];
		$result                 = Comment::process( $comment );
		self::assertSame( 1, $processed(), 'Comment submitted over XML-RPC should have been processed' );

		// A headless front-end submission is verified too.
		$_SERVER['SCRIPT_NAME'] = '/index.php';
		$result                 = Comment::process( $comment );
		self::assertSame( 1, $processed(), 'Comment submitted outside the comment form should have been processed' );

		// A moderator working in the admin is not a public submission.
		$is_admin     = true;
		$can_moderate = true;
		$result       = Comment::process( $comment );
		self::assertSame( 0, $processed(), 'Comment created by a moderator in the admin should not have been processed' );

		// A visitor hitting an admin-side endpoint is still verified.
		$can_moderate = false;
		$result       = Comment::process( $comment );
		self::assertSame( 1, $processed(), 'Comment from a non-moderator should have been processed' );

		// The decision is filterable.
		$is_admin    = false;
		$skip_filter = true;
		$result      = Comment::process( $comment );
		self::assertSame( 0, $processed(), 'The filter should have skipped the verification' );
		$skip_filter = null;

		/*
		 * An IP supplied by the caller survives. Core only falls back to REMOTE_ADDR for
		 * an absent value, so importers and plugins passing a historical IP must keep it.
		 */
		$result = Comment::process(
			[
				'comment_type'      => 'comment',
				'comment_author_IP' => '198.51.100.7',
			]
		);
		self::assertSame( '198.51.100.7', $result['comment_author_IP'], 'A supplied IP must not be overwritten' );
		$processed();

		// An unusable REMOTE_ADDR is left alone instead of blanking the field.
		$_SERVER['REMOTE_ADDR'] = 'fe80::1%eth0';
		$result                 = Comment::process(
			[
				'comment_type'      => 'comment',
				'comment_author_IP' => '203.0.113.9',
			]
		);
		self::assertSame( '203.0.113.9', $result['comment_author_IP'], 'A valid IP must not be clobbered with an empty string' );
		$_SERVER['REMOTE_ADDR'] = '192.0.2.100';
		$processed();

		/*
		 * Since WP 5.6, `wp_new_comment()` fills `comment_author_IP` from `REMOTE_ADDR`
		 * before `preprocess_comment` runs, so a real comment never arrives with an empty
		 * value - the `pre_comment_user_ip` filter (the documented way to supply a
		 * trusted-proxy IP) must still apply in that case, or it would have no effect.
		 */
		$trusted_ip = '203.0.113.55';
		$result     = Comment::process(
			[
				'comment_type'      => 'comment',
				'comment_author_IP' => '192.0.2.100',
			]
		);
		self::assertSame(
			'203.0.113.55',
			$result['comment_author_IP'],
			'pre_comment_user_ip must apply when core already filled in REMOTE_ADDR'
		);
		$trusted_ip = null;
		$processed();

		// A reaction of another type is left untouched.
		$linkback = [ 'comment_type' => 'linkback' ];
		$result   = Comment::process( $linkback );
		self::assertSame( $linkback, $result, 'Linkback should not be modified by comment handler' );
		self::assertSame( 0, $processed(), 'Linkback should not have been processed by the comment handler' );
	}

	/**
	 * `apply_filters()` pipes each callback's return value into the next one on
	 * `preprocess_comment`, so a callback from another plugin that returns
	 * something other than an array hands that value to this method. There is no
	 * safe way to repair an unrecognized value into a comment, so it must be
	 * handed back unchanged instead of fatal-ing or being processed as if it were
	 * real comment data.
	 *
	 * @return void
	 */
	public function test_non_array_reaction_from_an_earlier_filter_callback_is_left_untouched(): void {
		self::assertNull( Comment::process( null ) );
		self::assertSame( 'not an array', Comment::process( 'not an array' ) );
	}
}
