<?php

namespace AntispamBee\Tests\Unit\Rules;

use AntispamBee\Rules\InvalidRequest;

class InvalidRequestTest extends AbstractRuleTestCase {

	public function __construct() {
		parent::__construct( InvalidRequest::class, 'asb-invalid-request' );
	}

	protected function tearDown(): void {
		unset( $_POST['ab_spam__invalid_request'] );

		parent::tearDown();
	}

	public function test_is_final() {
		self::assertTrue( InvalidRequest::is_final(), 'An invalid request must be a definitive spam signal' );
	}

	public function test_verify_without_the_field() {
		self::assertSame( 0, InvalidRequest::verify( [] ), 'Unexpected result without ab_spam__invalid_request' );
	}

	public function test_verify_with_a_truthy_field() {
		$_POST['ab_spam__invalid_request'] = '1';

		self::assertSame( 999, InvalidRequest::verify( [] ), 'A truthy ab_spam__invalid_request must be flagged as spam' );
	}

	public function test_verify_with_an_empty_field() {
		// The honeypot field for this check is always rendered, so an empty
		// string (the unmodified default) must not be treated as spam.
		$_POST['ab_spam__invalid_request'] = '';

		self::assertSame( 0, InvalidRequest::verify( [] ), 'An empty ab_spam__invalid_request must not be flagged as spam' );
	}
}
