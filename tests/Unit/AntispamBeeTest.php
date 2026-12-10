<?php

namespace AntispamBee\Tests\Unit\Core;

use Antispam_Bee as Testee;
use AntispamBee\Tests\TestCase;
use Brain\Monkey\Functions;
use Brain\Monkey\WP\Filters;

/**
 * Test case for the factory class.
 *
 * @since   2.7.0
 */
class FactoryTest extends TestCase {

	/**
	 * Set up the test environment.
	 *
	 * @since 2.7.0
	 */
	protected function setUp() {
		parent::setUp();

		Functions::when( 'get_bloginfo' )->justReturn( 'https://domain.com/' );
		Functions::when( 'wp_parse_url' )->alias('parse_url');
		Functions::when( 'is_admin' )->justReturn( false );
		Functions::expect( 'wp_unslash' )
			->andReturnUsing(
				function( $data ) {
					return $data;
				}
			);

		Functions::when( 'get_option' )->justReturn( $this->get_options() );

		Testee::init();
	}

	/**
	 * Get a modified set of default options.
	 *
	 * @since 2.7.0
	 *
	 * @return array
	 */
	private function get_options() {
		$defaults = Testee::$defaults['options'];

		$defaults['no_notice']         = 0;
		$defaults['spam_ip']           = 0;
		$defaults['already_commented'] = 0;
		$defaults['gravatar_check']    = 0;

		return $defaults;
	}

	/**
	 * Tests whether the IP address is fetched.
	 *
	 * @since  2.7.0
	 *
	 * @covers Testee::handle_incoming_request()
	 */
	public function test_gets_ip_address() {
		$comment = $this->get_base_comment();

		$_SERVER['REMOTE_ADDR']          = '192.0.2.1';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '192.0.2.2, 10.0.0.10';
		$_SERVER['HTTP_X_REAL_IP']       = 'bogus';
		$_SERVER['SCRIPT_NAME']          = '/wp-comments-post.php';
		$_POST['comment']                = $comment;

		$result = Testee::handle_incoming_request( $comment );
		$this->assertSame( '192.0.2.1', $result['comment_author_IP'], 'Unexpected IP with default detection' );

		Filters::expectApplied( 'antispam_bee_trusted_ip' )
				->once()
				->with( '192.0.2.1' )
				->andReturn( '192.0.2.2' );

        $result = Testee::handle_incoming_request( $comment );
        $this->assertSame( '192.0.2.2', $result['comment_author_IP'], 'Unexpected IP with custom hook' );
	}

	/**
	 * Tests various spam reasons.
	 *
	 * @since        2.7.0
	 *
	 * @dataProvider spam_reasons_data_provider
	 *
	 * @covers       Testee::handle_incoming_request()
	 *
	 * @param array  $comment Comment overrides to use.
	 * @param string $reason  Expected spam reason to catch.
	 */
	public function test_spam_reasons( $comment, $reason ) {
		$comment = array_merge( $this->get_base_comment(), $comment );

		$_SERVER['REMOTE_ADDR'] = '12.23.34.45';
		$_SERVER['SCRIPT_NAME'] = '/wp-comments-post.php';
		$_POST['comment']       = $comment;

		// This is where we check for the spam reason that was detected.
		Functions::expect( 'add_comment_meta' )->once()
		         ->with(
			         1,
			         'antispam_bee_reason',
			         $reason
		         );

		// We need to explicitly trigger the handling and...
		Testee::handle_incoming_request( $comment );
		// ... let Antispam Bee add the spam reason as comment meta.
		Testee::add_spam_reason_to_comment( 1 );
	}

	public function test_prepare_comment_field() {
        Functions::when( 'esc_js' )->returnArg();
        Functions::when( 'esc_attr' )->returnArg();

        // Empty data.
        self::assertSame( '', Testee::prepare_comment_field( '' ) );

        // Non-matching textarea.
        $raw = '<p>Text before</p>' .
               '<textarea id="my-textarea" name="text" class="some-class">My Content</textarea>' .
               '<p>Text after</p>';
        self::assertSame( $raw, Testee::prepare_comment_field( $raw ) );

        // Matching textarea.
        $raw = '<p>Text before</p>' .
               '<textarea id="my-textarea" name="comment" class="some-class">My Content</textarea>' .
               '<p>Text after</p>';
        $expected_regex = '#^<p>Text before</p>' .
                          '<textarea autocomplete="new-password"  id="[a-f0-9]{10}"  name="[a-f0-9]{10}"   class="some-class">My Content</textarea>' .
                          '<textarea id="comment" aria-label="hp-comment" aria-hidden="true" name="comment" autocomplete="new-password" style=".+" tabindex="-1"></textarea>' .
                          '<script data-noptimize>.+document.getElementById\("[a-f0-9]{10}"\).setAttribute\( "id", "comment" \);</script>' .
                          '<p>Text after</p>$#';
        self::assertRegExp( $expected_regex, Testee::prepare_comment_field( $raw ) );

        // Unquoted name.
        $raw = '<p>Text before</p>' .
               '<textarea id="my-textarea" name=comment class="some-class">My Content</textarea>' .
               '<p>Text after</p>';
        self::assertRegExp( $expected_regex, Testee::prepare_comment_field( $raw ) );
	}

	/**
	 * A `name=comment` string sitting inside another attribute's quoted value must
	 * never be treated as a real `name` attribute: splicing the plugin's own
	 * `name="..."` into the match would close that attacker-chosen quote early and
	 * turn the rest of its value into real, executing attributes of the served tag.
	 *
	 * @since 2.11.14
	 */
	public function test_prepare_comment_field_ignores_name_comment_hidden_in_a_quoted_attribute() {
		Functions::when( 'esc_js' )->returnArg();
		Functions::when( 'esc_attr' )->returnArg();

		$decoy = '<textarea data-x="name=comment autofocus onfocus=alert(1) x"></textarea>';
		self::assertSame( $decoy, Testee::prepare_comment_field( $decoy ), 'a decoy with no leading space must not be rewritten' );

		$decoy_with_space = '<textarea data-x=" name=comment autofocus onfocus=alert(1) x"></textarea>';
		self::assertSame( $decoy_with_space, Testee::prepare_comment_field( $decoy_with_space ), 'a decoy with a leading space inside the quoted value must not be rewritten either' );

		$nested_quotes = '<textarea data-x=\'id="comment"\' name="real"></textarea>';
		self::assertSame( $nested_quotes, Testee::prepare_comment_field( $nested_quotes ), 'an id hidden behind nested opposite quotes must not be rewritten' );

		// A genuine comment textarea elsewhere on the same page must still be rewritten.
		$page = $decoy_with_space . '<form><textarea id="comment" name="comment" class="real"></textarea></form>';
		$result = Testee::prepare_comment_field( $page );
		self::assertStringContainsString( $decoy_with_space, $result, 'the decoy must survive untouched' );
		self::assertStringNotContainsString( 'name="comment" class="real"', $result, 'the genuine textarea must still be rewritten' );
	}

	/**
	 * `name=` must only match a complete, properly closed `comment` attribute.
	 * Without the trailing boundary, `name="comment` (no closing quote) matched
	 * too, so everything after it -- including attacker-chosen text such as
	 * `autofocus onfocus=...` -- fell through to the surrounding before/between
	 * groups and was echoed back as literal, executing attributes.
	 *
	 * @since 2.11.15
	 */
	public function test_prepare_comment_field_ignores_name_comment_with_an_unterminated_quote() {
		Functions::when( 'esc_js' )->returnArg();
		Functions::when( 'esc_attr' )->returnArg();

		$decoy = '<textarea data-x=" name=comment autofocus onfocus=alert(1) x="y"></textarea>';
		self::assertSame( $decoy, Testee::prepare_comment_field( $decoy ), 'an unterminated name="comment value must not be rewritten' );
	}

	/**
	 * An `id` attribute's opening and closing quote must be the same character.
	 * Matching them independently (`["\']` on each side) let `id="x' ...` close
	 * on the single quote instead of the real double quote, so the text after it
	 * -- again attacker-chosen -- was echoed back as literal, executing attributes.
	 *
	 * @since 2.11.15
	 */
	public function test_prepare_comment_field_ignores_id_with_mismatched_quotes() {
		Functions::when( 'esc_js' )->returnArg();
		Functions::when( 'esc_attr' )->returnArg();

		$decoy = '<textarea id="x\' autofocus onfocus=alert(1) y=\'z" name="comment"></textarea>';
		$result = Testee::prepare_comment_field( $decoy );

		self::assertStringNotContainsString( 'autofocus', $result );
		self::assertStringNotContainsString( 'onfocus', $result );
	}

	/**
	 * On WordPress 6.2+, the whole-page honeypot rewrite uses `WP_HTML_Tag_Processor`
	 * instead of the regex fallback, so that a fake textarea hidden inside another
	 * tag's attribute value is never mistaken for a real one, no matter how well
	 * formed -- unlike the regex, a real parser never sees it as a separate tag at
	 * all, so its other, attacker-chosen attributes are never echoed back as live
	 * markup. This only runs where that class exists.
	 *
	 * @since 2.12.0
	 */
	public function test_prepare_whole_page_with_tag_processor_ignores_a_well_formed_fake_textarea_in_an_attribute_value() {
		if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			$this->markTestSkipped( 'WP_HTML_Tag_Processor is not available in this test environment (requires WordPress 6.2+).' );
		}

		Functions::when( 'esc_js' )->returnArg();
		Functions::when( 'esc_attr' )->returnArg();

		$page = '<span data-x="<textarea data-y=\'z\' name=\'comment\' autofocus onfocus=alert(1)></textarea>">decoy</span>' .
				'<form><textarea id="comment" name="comment" class="real"></textarea></form>';

		$result = Testee::prepare_whole_page_with_tag_processor( $page );

		self::assertStringContainsString( '<span data-x="<textarea data-y=\'z\' name=\'comment\' autofocus onfocus=alert(1)></textarea>">decoy</span>', $result, 'the decoy must survive byte-for-byte, with autofocus/onfocus never becoming real attributes' );
		self::assertStringNotContainsString( 'name="comment" class="real"', $result, 'the genuine textarea must still be rewritten' );
	}

	/**
	 * A draft a visitor already typed must survive the rewrite -- historically
	 * (antispam-bee#147, fixed in 5b33020) the pattern only matched an empty
	 * `<textarea></textarea>`, so any pre-filled comment text was silently
	 * dropped. The hardened attribute-tokenizing match must not reintroduce that.
	 */
	public function test_prepare_comment_field_preserves_prefilled_textarea_content() {
		Functions::when( 'esc_js' )->returnArg();
		Functions::when( 'esc_attr' )->returnArg();

		$raw = '<p>Text before</p>' .
			   '<textarea id="my-textarea" name="comment" class="some-class">A draft the visitor already typed, with &lt;tags&gt; &amp; entities.</textarea>' .
			   '<p>Text after</p>';

		$result = Testee::prepare_comment_field( $raw );

		self::assertStringContainsString(
			'>A draft the visitor already typed, with &lt;tags&gt; &amp; entities.</textarea>',
			$result,
			'the pre-filled content must survive byte-for-byte'
		);
	}

	/**
	 * Provide test data to test_spam_reasons method.
	 *
	 * @since 2.7.0
	 *
	 * @return array
	 */
	public function spam_reasons_data_provider() {
		return array(
			array(
				// Detect spam word regex pattern in author.
				array(
					'comment_author' => 'Buy Viagra',
				),
				'regexp',
			),
			array(
				// Detect BBCode spam in content.
				array(
					'comment_content' => "Test BB Spam\n[url=www.google.com]Link[/url]",
				),
				'bbcode',
			),
			// Detect spam word regex pattern combination content + mail.
			// Attention, the order of the provided data here is important -.-, needs a rework of the codebase
			// @ToDo: static $_reason
			array(
				array(
					'comment_content' => "this is a pharmacy, why does it work now?.",
					'comment_author_email' => 'test@yandex.ru',
				),
				'regexp',
			),
		);
	}

	/**
	 * Get the base comment that is used as standard reference.
	 *
	 * @since 2.7.0
	 *
	 * @return array
	 */
	private function get_base_comment() {
		return array(
			'comment_ID'           => 1,
			'comment_author'       => 'Test Author',
			'comment_author_email' => 'test.author@mail.server',
			'comment_author_url'   => 'www.testdomain.com',
			'comment_author_IP'    => '128.0.0.1',
			'comment_content'      => 'This is the base test comment.',
		);
	}
}
