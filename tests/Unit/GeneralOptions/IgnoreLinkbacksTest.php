<?php

namespace AntispamBee\Tests\Unit\GeneralOptions;

use AntispamBee\GeneralOptions\IgnoreLinkbacks;

class IgnoreLinkbacksTest extends AbstractGeneralOptionTestCase {

	public function __construct() {
		parent::__construct( IgnoreLinkbacks::class, 'ignore-linkbacks' );
	}

	public function test_labels() {
		self::assertNotEmpty( IgnoreLinkbacks::get_name(), 'Name should not be empty' );
		self::assertNotEmpty( IgnoreLinkbacks::get_label(), 'Label should not be empty' );
		self::assertNotEmpty( IgnoreLinkbacks::get_description(), 'Description should not be empty' );
	}

	/**
	 * This option has no custom options of its own; it only toggles the
	 * "active" checkbox the settings page renders for every general option.
	 */
	public function test_has_no_custom_options() {
		self::assertNull( IgnoreLinkbacks::get_options(), 'Unexpected custom options' );
	}
}
