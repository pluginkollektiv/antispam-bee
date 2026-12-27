<?php

namespace AntispamBee\Tests\Unit\GeneralOptions;

use AntispamBee\GeneralOptions\Statistics;

class StatisticsTest extends AbstractGeneralOptionTestCase {

	public function __construct() {
		parent::__construct( Statistics::class, 'statistics-on-dashboard' );
	}

	public function test_labels() {
		self::assertNotEmpty( Statistics::get_name(), 'Name should not be empty' );
		self::assertNotEmpty( Statistics::get_label(), 'Label should not be empty' );
		self::assertNotEmpty( Statistics::get_description(), 'Description should not be empty' );
	}

	public function test_has_no_custom_options() {
		self::assertNull( Statistics::get_options(), 'Unexpected custom options' );
	}
}
