<?php

namespace AntispamBee\Tests\Unit\Admin;

use AntispamBee\Admin\CommentsColumns;
use Yoast\WPTestUtils\BrainMonkey\TestCase;
use function Brain\Monkey\Functions\stubs;

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

/**
 * Unit tests for {@see CommentsColumns}.
 */
class CommentsColumnsTest extends TestCase {

	/**
	 * Stub the escaping functions with their real escaping behaviour, so double escaping
	 * shows up in the output.
	 *
	 * @return void
	 */
	private function stub_escaping(): void {
		stubs(
			[
				'esc_html'   => function ( string $text ) {
					return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
				},
				'esc_html_x' => function ( string $text ) {
					return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
				},
				'esc_attr'   => function ( string $text ) {
					return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
				},
				'selected'   => '',
			]
		);
	}

	/**
	 * Fake `$wpdb` that reports the given stored reason values.
	 *
	 * @param string[] $reasons Stored `antispam_bee_reason` meta values.
	 *
	 * @return void
	 */
	private function stub_stored_reasons( array $reasons ): void {
		$GLOBALS['wpdb'] = new class( $reasons ) {
			public $commentmeta = 'wp_commentmeta';

			/**
			 * Stored meta values.
			 *
			 * @var string[]
			 */
			private $reasons;

			public function __construct( array $reasons ) {
				$this->reasons = $reasons;
			}

			public function get_results( $query, $output ) {
				return array_map(
					function ( $reason ) {
						return [ 'meta_value' => $reason ];
					},
					$this->reasons
				);
			}
		};
	}

	/**
	 * The reason texts come back escaped from {@see \AntispamBee\Helpers\SpamReasonTextHelper},
	 * so the dropdown must not escape them a second time.
	 *
	 * @return void
	 */
	public function test_filter_labels_are_escaped_exactly_once(): void {
		$this->stub_escaping();
		$this->stub_stored_reasons( [ 'a&b' ] );

		ob_start();
		CommentsColumns::filter_columns();
		$output = (string) ob_get_clean();

		$this->assertStringContainsString( '>Unknown rule: a&amp;b</option>', $output );
		$this->assertStringNotContainsString( '&amp;amp;', $output );
	}

	/**
	 * `apply_filters()` pipes each callback's return value into the next one, so a
	 * callback from another plugin that returns something other than an array on
	 * `manage_edit-comments_columns` hands that value to this method. That must
	 * not end in a `TypeError`.
	 *
	 * @return void
	 */
	public function test_non_array_columns_from_an_earlier_filter_callback_does_not_fatal(): void {
		$this->assertSame(
			[ 'antispam_bee_reason' => 'Spam Reason' ],
			CommentsColumns::register_plugin_columns( null )
		);
		$this->assertSame(
			[ 'antispam_bee_reason' => 'Spam Reason' ],
			CommentsColumns::register_plugin_columns( 'not an array' )
		);
	}

	/**
	 * Same as above for `manage_edit-comments_sortable_columns`.
	 *
	 * @return void
	 */
	public function test_non_array_sortable_columns_from_an_earlier_filter_callback_does_not_fatal(): void {
		$this->assertSame(
			[ 'antispam_bee_reason' => 'antispam_bee_reason' ],
			CommentsColumns::register_sortable_columns( null )
		);
		$this->assertSame(
			[ 'antispam_bee_reason' => 'antispam_bee_reason' ],
			CommentsColumns::register_sortable_columns( 'not an array' )
		);
	}
}
