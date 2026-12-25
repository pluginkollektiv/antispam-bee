<?php

namespace AntispamBee\Tests\Unit\Rules;

use AntispamBee\Helpers\ContentTypeHelper;
use AntispamBee\Rules\EmptyData;
use function Brain\Monkey\Functions\when;

class EmptyDataTest extends AbstractRuleTestCase {

	public function __construct() {
		parent::__construct( EmptyData::class, 'asb-empty' );
	}

	public function test_verify_comment() {
		$item = [ 'reaction_type' => ContentTypeHelper::COMMENT_TYPE ];
		self::assertSame( 999, EmptyData::verify( $item ), 'Unexpected result for empty comment' );

		$item['body'] = 'This is a test.';
		self::assertSame( 999, EmptyData::verify( $item ), 'Unexpected result for empty author IP' );

		$item['ip'] = '192.0.2.91';
		when( 'get_option' )->justReturn( false );
		self::assertSame( 0, EmptyData::verify( $item ), 'Unexpected result with no name required' );

		when( 'get_option' )->justReturn( true );
		self::assertSame( 999, EmptyData::verify( $item ), 'Unexpected result without name and mail' );

		$item['email'] = 'comments@example.com';
		self::assertSame( 999, EmptyData::verify( $item ), 'Unexpected result without author name' );

		$item['author'] = 'A. Tester';
		self::assertSame( 0, EmptyData::verify( $item ), 'Unexpected result with name and mail' );
	}

	/**
	 * WordPress core accepts a comment and an author name that are just "0", so the rule must
	 * not treat them as missing the way `empty()` does.
	 */
	public function test_verify_zero_is_not_empty() {
		when( 'get_option' )->justReturn( true );

		$item = [
			'reaction_type' => ContentTypeHelper::COMMENT_TYPE,
			'body'          => '0',
			'ip'            => '192.0.2.91',
			'email'         => 'comments@example.com',
			'author'        => '0',
		];

		self::assertSame( 0, EmptyData::verify( $item ) );
	}

	public function test_verify_linkback() {
		$item = [ 'reaction_type' => ContentTypeHelper::LINKBACK_TYPE ];
		self::assertSame( 999, EmptyData::verify( $item ), 'Unexpected result for empty comment' );

		$item['body'] = 'This is a test.';
		self::assertSame( 999, EmptyData::verify( $item ), 'Unexpected result for empty author IP' );

		$item['ip'] = '192.0.2.91';
		self::assertSame( 999, EmptyData::verify( $item ), 'Unexpected result with empty URL' );

		$item['url'] = 'https://linkback.example.com/';
		self::assertSame( 0, EmptyData::verify( $item ), 'Unexpected result with non-empty URL' );
	}
}
