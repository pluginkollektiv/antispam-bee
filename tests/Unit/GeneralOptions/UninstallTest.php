<?php

namespace AntispamBee\Tests\Unit\GeneralOptions;

use AntispamBee\GeneralOptions\Uninstall;

class UninstallTest extends AbstractGeneralOptionTestCase {

	public function __construct() {
		parent::__construct( Uninstall::class, 'delete-data-on-uninstall' );
	}

	public function test_labels() {
		self::assertNotEmpty( Uninstall::get_name(), 'Name should not be empty' );
		self::assertNotEmpty( Uninstall::get_label(), 'Label should not be empty' );
		self::assertNotEmpty( Uninstall::get_description(), 'Description should not be empty' );
	}

	public function test_has_no_custom_options() {
		self::assertNull( Uninstall::get_options(), 'Unexpected custom options' );
	}
}
