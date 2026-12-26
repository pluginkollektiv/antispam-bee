<?php

namespace AntispamBee\Tests\Unit\Handlers;

use AntispamBee\Handlers\Linkback;
use Yoast\WPTestUtils\BrainMonkey\TestCase;

use function Brain\Monkey\Functions\stubs;
use function Brain\Monkey\Functions\when;

/**
 * Unit tests for {@see Linkback}.
 */
class LinkbackTest extends TestCase {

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
	 * Invoke the protected static build_payload().
	 *
	 * @param array $reaction Raw reaction data.
	 * @return array Normalized payload.
	 */
	private static function build_payload( array $reaction ): array {
		when( 'wp_parse_url' )->alias( 'parse_url' ); // used for the 'host' attribute
		when( 'wp_unslash' )->alias( [ self::class, 'stripslashes_deep' ] );
		$method = new \ReflectionMethod( Linkback::class, 'build_payload' );
		$method->setAccessible( true );

		return $method->invoke( null, $reaction );
	}

	/**
	 * The linkback's blog name lives in comment_author; the normalized payload
	 * must carry it so LinkbackPostTitleIsBlogName can compare it to the title.
	 */
	public function test_payload_maps_author_from_comment_author() {
		$payload = self::build_payload(
			[
				'comment_author'     => 'Example Blog',
				'comment_content'    => 'Some excerpt.',
				'comment_author_url' => 'https://example.com/post/',
				'comment_author_IP'  => '192.0.2.10',
				'comment_post_ID'    => 1,
			]
		);

		self::assertSame( 'linkback', $payload['reaction_type'] );
		self::assertSame( 'Example Blog', $payload['author'], 'author must be mapped from comment_author' );
		self::assertSame( 'Some excerpt.', $payload['body'] );
		self::assertSame( 'https://example.com/post/', $payload['url'] );
		self::assertSame( 'example.com', $payload['host'] );
	}

	/**
	 * Linkback fields can arrive as arrays; they must be normalized to scalars.
	 */
	public function test_payload_normalizes_array_valued_author() {
		$payload = self::build_payload(
			[
				'comment_author'     => [ 'Example Blog', 'ignored' ],
				'comment_content'    => 'x',
				'comment_author_url' => '',
				'comment_author_IP'  => '192.0.2.10',
			]
		);

		self::assertSame( 'Example Blog', $payload['author'], 'array author must be reduced to its first element' );
	}

	/**
	 * A missing author yields an empty string (not a warning / null).
	 */
	public function test_payload_author_defaults_to_empty() {
		$payload = self::build_payload(
			[
				'comment_content'    => 'x',
				'comment_author_url' => '',
				'comment_author_IP'  => '192.0.2.10',
			]
		);

		self::assertSame( '', $payload['author'] );
	}

	/**
	 * Core populates comment_agent for linkbacks just as it does for comments, so the
	 * payload must carry it: RegexpSpam requires a hit for every field of a pattern, so
	 * an always-empty useragent makes any pattern naming that field unsatisfiable.
	 */
	public function test_payload_maps_useragent_from_comment_agent() {
		$payload = self::build_payload(
			[
				'comment_author'     => 'Example Blog',
				'comment_content'    => 'Some excerpt.',
				'comment_author_url' => 'https://example.com/post/',
				'comment_author_IP'  => '192.0.2.10',
				'comment_agent'      => 'WordPress/6.9; https://example.com',
				'comment_post_ID'    => 1,
			]
		);

		self::assertSame(
			'WordPress/6.9; https://example.com',
			$payload['useragent'],
			'useragent must be mapped from comment_agent'
		);
	}

	/**
	 * A missing user agent yields an empty string rather than a warning.
	 */
	public function test_payload_useragent_defaults_to_empty() {
		$payload = self::build_payload(
			[
				'comment_author'     => 'Example Blog',
				'comment_content'    => '',
				'comment_author_url' => '',
				'comment_author_IP'  => '192.0.2.10',
				'comment_post_ID'    => 1,
			]
		);

		self::assertSame( '', $payload['useragent'] );
	}

	/**
	 * A nested array must be flattened all the way down, not peeled one level.
	 *
	 * A single reset() leaves an array in place, which then reaches string-typed sinks
	 * such as DataHelper::parse_url() and raises an uncaught TypeError on the
	 * unauthenticated trackback path.
	 */
	public function test_payload_flattens_nested_array_values() {
		$payload = self::build_payload(
			[
				'comment_author'     => [ [ 'Example Blog' ] ],
				'comment_content'    => '',
				'comment_author_url' => [ [ 'https://example.com/post/' ] ],
				'comment_author_IP'  => '192.0.2.10',
				'comment_post_ID'    => 1,
			]
		);

		self::assertSame( 'Example Blog', $payload['author'], 'a nested author must be flattened to a string' );
		self::assertSame( 'https://example.com/post/', $payload['url'], 'a nested url must be flattened to a string' );
		self::assertSame( 'example.com', $payload['host'] );
	}

	/**
	 * An empty array must normalize to an empty string, not to the false that reset() returns.
	 */
	public function test_payload_empty_array_becomes_empty_string() {
		$payload = self::build_payload(
			[
				'comment_author'     => [],
				'comment_content'    => [],
				'comment_author_url' => [],
				'comment_author_IP'  => '192.0.2.10',
				'comment_post_ID'    => 1,
			]
		);

		self::assertSame( '', $payload['author'] );
		self::assertSame( '', $payload['body'] );
		self::assertSame( '', $payload['url'] );
	}

	/**
	 * `apply_filters()` pipes each callback's return value into the next one on
	 * `preprocess_comment`, so a callback from another plugin that returns
	 * something other than an array hands that value to this method. There is no
	 * safe way to repair an unrecognized value into a linkback, so it must be
	 * handed back unchanged instead of fatal-ing or being processed as if it were
	 * a real linkback.
	 *
	 * @return void
	 */
	public function test_non_array_reaction_from_an_earlier_filter_callback_is_left_untouched(): void {
		self::assertNull( Linkback::process( null ) );
		self::assertSame( 'not an array', Linkback::process( 'not an array' ) );
	}

	/**
	 * Stub everything `Linkback::process()` needs to reach a "not spam" verdict
	 * without any registered rule, so the IP handling can be asserted on the
	 * reaction it hands back unchanged.
	 *
	 * @return void
	 */
	private function stub_process_dependencies(): void {
		stubs(
			[
				'wp_unslash'    => function ( $value ) {
					return $value;
				},
				'wp_parse_url'  => 'parse_url',
				'wp_installing' => false,
				// Both report the same version, so PluginUpdate sees the DB as already
				// current and skips the migration logic this test has no reason to run.
				'get_option'    => '0.0.0-test',
				'get_file_data' => [ 'Version' => '0.0.0-test' ],
			]
		);
		when( 'apply_filters' )->alias(
			function ( $hook, $value = null ) {
				return $value;
			}
		);
	}

	/**
	 * A linkback is not a public submission's REMOTE_ADDR re-resolved for no reason:
	 * when IpHelper::get_client_ip() returns '' (REMOTE_ADDR is set but not a valid
	 * IP, e.g. a zone-scoped IPv6 address), the IP core already stored must survive,
	 * mirroring Comment::prepare_for_verification()'s same guard.
	 *
	 * @return void
	 */
	public function test_process_does_not_clobber_a_valid_ip_with_an_empty_one(): void {
		$this->stub_process_dependencies();
		$_SERVER['REMOTE_ADDR'] = 'fe80::1%eth0';

		$result = Linkback::process(
			[
				'comment_type'      => 'trackback',
				'comment_author_IP' => '203.0.113.9',
			]
		);

		self::assertSame(
			'203.0.113.9',
			$result['comment_author_IP'],
			'A valid IP must not be clobbered with an empty string'
		);
	}

	/**
	 * An IP supplied by the caller (importer, migration) that does not match
	 * REMOTE_ADDR must survive untouched.
	 *
	 * @return void
	 */
	public function test_process_keeps_a_supplied_ip_that_differs_from_remote_addr(): void {
		$this->stub_process_dependencies();
		$_SERVER['REMOTE_ADDR'] = '192.0.2.100';

		$result = Linkback::process(
			[
				'comment_type'      => 'trackback',
				'comment_author_IP' => '198.51.100.7',
			]
		);

		self::assertSame( '198.51.100.7', $result['comment_author_IP'], 'A supplied IP must not be overwritten' );
	}
}
