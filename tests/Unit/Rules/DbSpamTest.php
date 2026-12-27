<?php

namespace AntispamBee\Tests\Unit\Rules;

use AntispamBee\Rules\DbSpam;

class DbSpamTest extends AbstractRuleTestCase {

	public function __construct() {
		parent::__construct( DbSpam::class, 'asb-db-spam' );
	}

	/**
	 * Fake `$wpdb` that reports a match whenever the assembled query contains
	 * the given substring, mirroring the quoted value `prepare()` substitutes.
	 *
	 * @param string $matching_fragment Substring that must be present in the
	 *                                  final query for a match to be reported.
	 *
	 * @return void
	 */
	private function stub_wpdb( string $matching_fragment ): void {
		$GLOBALS['wpdb'] = new class( $matching_fragment ) {
			public $comments = 'wp_comments';

			private $matching_fragment;

			public function __construct( string $matching_fragment ) {
				$this->matching_fragment = $matching_fragment;
			}

			/**
			 * Substitute the %s placeholders so get_var() can inspect the values,
			 * the same way $wpdb::prepare() does when given an array of values.
			 */
			public function prepare( $query, $args ) {
				foreach ( (array) $args as $arg ) {
					$query = preg_replace( '/%s/', "'" . $arg . "'", $query, 1 );
				}

				return $query;
			}

			public function get_var( $query ) {
				self::assertStringContainsString( 'FROM `wp_comments`', $query, 'The query should target the comments table' );

				return false !== strpos( $query, $this->matching_fragment ) ? 1 : null;
			}

			private static function assertStringContainsString( $needle, $haystack, $message ) {
				\PHPUnit\Framework\Assert::assertStringContainsString( $needle, $haystack, $message );
			}
		};
	}

	public function test_verify_without_any_payload_attribute() {
		self::assertSame( 0, DbSpam::verify( [] ), 'An item without url, ip or email should never query the database' );
	}

	public function test_verify_matches_by_url() {
		$this->stub_wpdb( "`comment_author_url` = 'spam-url.example'" );

		$item = self::make_comment( 1, 'Test Author', 'test.author@example.com', 'spam-url.example' );

		self::assertSame( 1, DbSpam::verify( $item ), 'A URL found in the local spam database should be flagged' );
	}

	public function test_verify_matches_by_ip() {
		$this->stub_wpdb( "`comment_author_IP` = '203.0.113.9'" );

		$item = self::make_comment( 1, 'Test Author', 'test.author@example.com', 'www.example.com', '203.0.113.9' );

		self::assertSame( 1, DbSpam::verify( $item ), 'An IP found in the local spam database should be flagged' );
	}

	public function test_verify_matches_by_email() {
		$this->stub_wpdb( "`comment_author_email` = 'spammer@example.com'" );

		$item = self::make_comment( 1, 'Test Author', 'spammer@example.com' );

		self::assertSame( 1, DbSpam::verify( $item ), 'An email found in the local spam database should be flagged' );
	}

	public function test_verify_no_match() {
		$this->stub_wpdb( 'this-fragment-never-matches' );

		$item = self::make_comment();

		self::assertSame( 0, DbSpam::verify( $item ), 'An item absent from the local spam database should not be flagged' );
	}
}
