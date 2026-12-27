<?php

namespace AntispamBee\Tests\Unit\GeneralOptions;

use AntispamBee\Admin\Fields\Text;
use AntispamBee\GeneralOptions\DeleteOldSpam;

class DeleteOldSpamTest extends AbstractGeneralOptionTestCase {

	public function __construct() {
		parent::__construct( DeleteOldSpam::class, 'delete-spam-cronjob-enabled' );
	}

	public function test_labels() {
		self::assertNotEmpty( DeleteOldSpam::get_name(), 'Name should not be empty' );
		self::assertNull( DeleteOldSpam::get_label(), 'Label should always be null' );
		self::assertNull( DeleteOldSpam::get_description(), 'Description should always be null' );
	}

	/**
	 * Unlike the other general options, this one renders a number input (the
	 * retention period) inline with its "active" checkbox.
	 */
	public function test_get_options_structure() {
		$options = DeleteOldSpam::get_options();

		self::assertCount( 1, $options, 'Exactly one option group is expected' );

		$option = $options[0];

		self::assertSame( 'inline', $option['type'], 'The retention days field should render inline with the checkbox' );
		self::assertSame( 'active', $option['option_name'], 'Unexpected option_name' );
		self::assertInstanceOf( Text::class, $option['input'], 'The inline input should be a Text field' );
	}

	/**
	 * The checkbox sanitizer only accepts the literal "on" the checkbox submits.
	 */
	public function test_sanitize_only_accepts_on() {
		$sanitize = DeleteOldSpam::get_options()[0]['sanitize'];

		self::assertSame( 'on', $sanitize( 'on' ), 'The literal "on" value should be preserved' );
		self::assertNull( $sanitize( '1' ), 'Any other value should be rejected' );
		self::assertNull( $sanitize( null ), 'A missing value should be rejected' );
	}
}
