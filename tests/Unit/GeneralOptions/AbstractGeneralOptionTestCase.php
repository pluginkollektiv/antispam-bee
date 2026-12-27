<?php

namespace AntispamBee\Tests\Unit\GeneralOptions;

use Yoast\WPTestUtils\BrainMonkey\TestCase;

/**
 * Abstract test case for ASB general options.
 *
 * Mirrors AbstractRuleTestCase in tests/Unit/Rules, since general options share
 * the same Controllable contract and Base implementation as rules do.
 */
abstract class AbstractGeneralOptionTestCase extends TestCase {

	protected $option;
	protected $slug;

	/**
	 * Test case constructor.
	 *
	 * @param mixed  $option General option class to test.
	 * @param string $slug   Expected option slug.
	 */
	public function __construct( $option, string $slug ) {
		parent::__construct();

		$this->option = $option;
		$this->slug   = $slug;
	}

	/**
	 * Test for expected slug.
	 *
	 * @return void
	 */
	public function test_slug() {
		self::assertSame( $this->slug, $this->option::get_slug(), 'Unexpected slug' );
	}

	/**
	 * Every general option is of component type "general".
	 *
	 * @return void
	 */
	public function test_component_type() {
		self::assertSame( 'general', $this->option::get_component_type(), 'Unexpected component type' );
	}

	/**
	 * The option name is assembled from the component type, slug and suffix, with
	 * dashes in the slug turned into underscores so it is usable as an option key.
	 *
	 * @return void
	 */
	public function test_option_name() {
		$expected = 'general_' . str_replace( '-', '_', $this->slug ) . '_active';

		self::assertSame( $expected, $this->option::get_option_name( 'active' ), 'Unexpected option name' );
	}

	/**
	 * General options default to supporting only the "general" reaction type.
	 *
	 * @return void
	 */
	public function test_supported_types() {
		self::assertSame( [ 'general' ], $this->option::get_supported_types(), 'Unexpected supported types' );
	}

	/**
	 * Test initialization.
	 * All general options should add themselves to the general options filter.
	 *
	 * @return void
	 */
	public function test_init() {
		$this->option::init();

		self::assertNotFalse(
			has_filter( 'antispam_bee_general_options', [ $this->option, 'add_general_option' ] ),
			'The add_general_option filter was not added'
		);
	}
}
