<?php

namespace AntispamBee\Tests\Unit\Rules;

use AntispamBee\Rules\RegexpSpam;
use function Brain\Monkey\Filters\expectApplied;
use function Brain\Monkey\Functions\when;

class RegexpSpamTest extends AbstractRuleTestCase {

	public function __construct() {
		parent::__construct( RegexpSpam::class, 'asb-regexp' );
	}

	public function test_verify() {
		self::assertSame(
			0,
			RegexpSpam::verify( self::make_comment() ),
			'Clean comment should not be flagged'
		);

		self::assertSame(
			0,
			RegexpSpam::verify( [ 'reaction_type' => 'unknown' ] ),
			'Unknown reaction type should not be flagged'
		);

		$spam_author           = self::make_comment();
		$spam_author['author'] = 'Buy Viagra';
		self::assertSame(
			1,
			RegexpSpam::verify( $spam_author ),
			'Known spam word in the author name should be flagged'
		);

		$spam_body          = self::make_comment();
		$spam_body['body']  = 'this is a pharmacy, why does it work now?.';
		$spam_body['email'] = 'test@yandex.ru';
		self::assertSame(
			1,
			RegexpSpam::verify( $spam_body ),
			'Matching body and email pattern combination should be flagged'
		);

		$partial_match         = self::make_comment();
		$partial_match['body'] = 'this is a pharmacy, why does it work now?.';
		self::assertSame(
			0,
			RegexpSpam::verify( $partial_match ),
			'A pattern combination should only match if all of its fields match'
		);
	}

	public function test_verify_respects_custom_patterns_filter() {
		$item         = self::make_comment();
		$item['body'] = 'A perfectly harmless custom message.';

		expectApplied( 'antispam_bee_patterns' )
			->once()
			->andReturn(
				[
					[
						'body' => 'harmless custom message',
					],
				]
			);

		self::assertSame(
			1,
			RegexpSpam::verify( $item ),
			'Custom patterns added via the antispam_bee_patterns filter should be applied'
		);
	}

	public function test_verify_allows_removing_a_default_pattern() {
		$item           = self::make_comment();
		$item['author'] = 'Buy Viagra';

		expectApplied( 'antispam_bee_patterns' )
			->once()
			->andReturnUsing(
				static function ( $patterns ) {
					unset( $patterns['asb-spam-keywords-author'] );

					return $patterns;
				}
			);

		self::assertSame(
			0,
			RegexpSpam::verify( $item ),
			'A default pattern removed by its identifier should no longer be applied'
		);
	}

	/**
	 * The filter's own docblock invites editing a pattern field by field (to modify
	 * or remove a single field of a default entry), which can empty one out without
	 * removing it. `count( [] ) === count( [] )` would otherwise be true, matching
	 * every reaction regardless of its content.
	 */
	public function test_verify_does_not_match_a_pattern_emptied_through_the_filter() {
		$item           = self::make_comment();
		$item['author'] = 'An entirely unremarkable author';

		expectApplied( 'antispam_bee_patterns' )
			->once()
			->andReturnUsing(
				static function ( $patterns ) {
					$patterns['asb-spam-keywords-author'] = [];

					return $patterns;
				}
			);

		self::assertSame(
			0,
			RegexpSpam::verify( $item ),
			'A pattern emptied out field by field must not match everything'
		);
	}

	public function test_verify_allows_modifying_a_default_pattern() {
		expectApplied( 'antispam_bee_patterns' )
			->twice()
			->andReturnUsing(
				static function ( $patterns ) {
					$patterns['asb-spam-keywords-author']['author'] .= '|customspamword';

					return $patterns;
				}
			);

		$custom_match           = self::make_comment();
		$custom_match['author'] = 'A customspamword author';
		self::assertSame(
			1,
			RegexpSpam::verify( $custom_match ),
			'A default pattern extended by its identifier should match the added keyword'
		);

		$default_match           = self::make_comment();
		$default_match['author'] = 'Buy Viagra';
		self::assertSame(
			1,
			RegexpSpam::verify( $default_match ),
			'Extending a default pattern should keep its original keywords working'
		);
	}

	public function test_verify_passes_all_documented_pattern_keys_to_the_filter() {
		$expected_keys = [
			'asb-gmail-numeric-domain',
			'asb-gibberish-strings',
			'asb-mfunc-injection',
			'asb-spam-keywords-author',
			'asb-known-spam-hosts',
			'asb-traffic-and-pharma-body',
			'asb-luxury-brand-sale-body',
			'asb-adult-pharma-russian-email',
			'asb-shorturl-fm-link-only-body',
			'asb-binance-referral-url',
			'asb-author-name-as-link-text',
			'asb-author-name-followed-by-url',
			'asb-author-name-as-host',
		];

		$filtered_keys = [];
		expectApplied( 'antispam_bee_patterns' )
			->once()
			->andReturnUsing(
				static function ( $patterns ) use ( &$filtered_keys ) {
					$filtered_keys = array_keys( $patterns );

					return $patterns;
				}
			);

		RegexpSpam::verify( self::make_comment() );

		self::assertSame(
			$expected_keys,
			$filtered_keys,
			'The filter should receive all built-in patterns under their documented identifiers'
		);
	}

	public function test_verify_still_supports_appended_patterns_without_a_key() {
		$item         = self::make_comment();
		$item['body'] = 'A perfectly harmless custom message.';

		expectApplied( 'antispam_bee_patterns' )
			->once()
			->andReturnUsing(
				static function ( $patterns ) {
					$patterns[] = [
						'body' => 'harmless custom message',
					];

					return $patterns;
				}
			);

		self::assertSame(
			1,
			RegexpSpam::verify( $item ),
			'Patterns appended without an identifier should still be applied'
		);
	}

	/**
	 * The keywords of the Russian email pattern only match at the start of a word, so
	 * ordinary words that contain them are not flagged, but their spammy forms still are.
	 */
	public function test_verify_russian_email_keywords_match_at_word_start_only() {
		$item          = self::make_comment();
		$item['email'] = 'reader@mail.ru';

		$item['body'] = 'Thanks for updating the docs, greetings from Sussex';
		self::assertSame( 0, RegexpSpam::verify( $item ), 'Words that merely contain a keyword must not be flagged' );

		$item['body'] = 'Meet sexy singles tonight';
		self::assertSame( 1, RegexpSpam::verify( $item ), 'A word starting with a keyword should still be flagged' );
	}

	/**
	 * "porn" and "xxx" are deliberately not anchored to a word start, because
	 * link-farm spam from these addresses routinely glues them into a CamelCase
	 * URL slug where no word boundary exists for \b to match on.
	 */
	public function test_verify_russian_email_pattern_matches_porn_and_xxx_inside_a_slug() {
		$item          = self::make_comment();
		$item['email'] = 'reader@yandex.com';

		$item['body'] = 'Check out https://example.com/ChineseXxxPornChineseXxxPorn0';
		self::assertSame( 1, RegexpSpam::verify( $item ), 'A slug gluing "xxx" and "porn" together should still be flagged' );
	}

	/**
	 * Cyrillic equivalents of the Latin keywords catch the same spam when its
	 * own text is written in Cyrillic, instead of relying on a Latin host or
	 * domain name for the match.
	 */
	public function test_verify_russian_email_pattern_matches_cyrillic_keywords() {
		$item          = self::make_comment();
		$item['email'] = 'reader@mail.ru';

		$item['body'] = 'Секс шоп для взрослых';
		self::assertSame( 1, RegexpSpam::verify( $item ), 'A Cyrillic keyword at the start of a word should be flagged' );

		$item['body'] = 'Обсуждаем интерсекс людей на форуме';
		self::assertSame( 0, RegexpSpam::verify( $item ), 'A Cyrillic keyword inside another word must not be flagged' );
	}

	/**
	 * The author name followed by a URL only matches the name as a whole word, so a short
	 * name such as "Ed" does not match inside "linked".
	 */
	public function test_verify_author_name_followed_by_url_matches_whole_names_only() {
		$item           = self::make_comment();
		$item['author'] = 'Ed';

		$item['body'] = 'I linked https://wordpress.org for details';
		self::assertSame( 0, RegexpSpam::verify( $item ), 'A name inside another word must not be flagged' );

		$item['body'] = 'Great post Ed https://spam.example';
		self::assertSame( 1, RegexpSpam::verify( $item ), 'The name followed by a URL should still be flagged' );
	}

	/**
	 * The `porn`/`pornstar`/`20bet` author terms must be detected.
	 */
	public function test_verify_author_terms() {
		$porn           = self::make_comment();
		$porn['author'] = 'freehdporn';
		self::assertSame( 1, RegexpSpam::verify( $porn ), 'A porn author term should be flagged' );

		$bet           = self::make_comment();
		$bet['author'] = '20bet';
		self::assertSame( 1, RegexpSpam::verify( $bet ), 'The 20bet author term should be flagged' );
	}

	/**
	 * A Binance referral registration URL must be detected via the `rawurl`
	 * pattern.
	 *
	 * Regression test: the rule declares a `rawurl` subject and pattern, but the
	 * field was missing from the `$fields` allow-list, so the pattern never fired.
	 */
	public function test_verify_binance_rawurl() {
		$item        = self::make_comment();
		$item['url'] = 'https://accounts.binance.com/en/register?ref=ABCDE123';
		self::assertSame( 1, RegexpSpam::verify( $item ), 'A Binance referral URL should be flagged via rawurl' );
	}

	/**
	 * A non-referral Binance URL must not match, guarding the pattern's specificity.
	 */
	public function test_verify_binance_non_referral() {
		$item        = self::make_comment();
		$item['url'] = 'https://www.binance.com/en/support';
		self::assertSame( 0, RegexpSpam::verify( $item ), 'A non-referral Binance URL should not be flagged' );
	}

	/**
	 * An author that is not valid UTF-8 must not raise a warning.
	 *
	 * Regression test for #587: the author is spliced into three of the patterns,
	 * so malformed bytes travel into the pattern rather than the subject, and the
	 * `u` modifier then fails to *compile* it — which warns instead of not matching.
	 * `\xC0\xAF` is an overlong encoding of `/`, the sequence class from the report.
	 */
	public function test_verify_author_with_invalid_utf8() {
		$item           = self::make_comment();
		$item['author'] = "Spam\xC0\xAFName";

		self::assertSame(
			0,
			RegexpSpam::verify( $item ),
			'An author that is not valid UTF-8 should be handled without a warning'
		);
	}

	/**
	 * A body that is not valid UTF-8 must not raise a warning either.
	 *
	 * The former `iconv( 'utf-8', 'utf-8//TRANSLIT', … )` sanitisation warned on
	 * exactly this input and returned `false`, so it never sanitised anything.
	 */
	public function test_verify_body_with_invalid_utf8() {
		$item         = self::make_comment();
		$item['body'] = "Harmless \xE2\x28\xA1 text";

		self::assertSame(
			0,
			RegexpSpam::verify( $item ),
			'A body that is not valid UTF-8 should be handled without a warning'
		);
	}

	/**
	 * Repairing the author must not cost detection: a spam term next to malformed
	 * bytes still has to be flagged.
	 */
	public function test_verify_still_detects_spam_author_with_invalid_utf8() {
		$item           = self::make_comment();
		$item['author'] = "Buy Viagra\xC0\xAF";

		self::assertSame(
			1,
			RegexpSpam::verify( $item ),
			'A known spam term should still be flagged when the author also carries malformed bytes'
		);
	}

	/**
	 * A pattern supplied through the filter can be malformed too, and must be
	 * skipped rather than allowed to fail compilation.
	 */
	public function test_verify_skips_custom_patterns_that_are_not_valid_utf8() {
		$item         = self::make_comment();
		$item['body'] = 'A perfectly harmless custom message.';

		expectApplied( 'antispam_bee_patterns' )
			->once()
			->andReturn(
				[
					[
						'body' => "harmless\xC0\xAF custom message",
					],
				]
			);

		self::assertSame(
			0,
			RegexpSpam::verify( $item ),
			'A custom pattern that is not valid UTF-8 should be skipped without a warning'
		);
	}

	/**
	 * A host written with a lookalike dot must match the pattern for its ASCII
	 * spelling, see #931: `http://bit。ly/foo` opens bit.ly in a browser, so the
	 * `bit\.ly` pattern has to catch it.
	 */
	public function test_verify_folds_lookalike_dots_in_the_host() {
		$dots = [
			'ideographic full stop'           => "\u{3002}",
			'fullwidth full stop'             => "\u{FF0E}",
			'halfwidth ideographic full stop' => "\u{FF61}",
		];

		foreach ( $dots as $description => $dot ) {
			$url          = "http://bit{$dot}ly/foo";
			$item         = self::make_comment();
			$item['url']  = $url;
			$item['host'] = parse_url( $url, PHP_URL_HOST );

			self::assertSame(
				"bit{$dot}ly",
				$item['host'],
				"the host of a URL with a $description is passed through unfolded, as parse_url() returns it"
			);
			self::assertSame(
				1,
				RegexpSpam::verify( $item ),
				"a bit.ly host written with a $description should be flagged"
			);
		}
	}

	/**
	 * The same spelling trick inside the comment body and the raw URL.
	 */
	public function test_verify_folds_lookalike_characters_in_body_and_rawurl() {
		$body           = self::make_comment();
		$body['body']   = "https://shorturl\u{3002}fm/Ab1cD";
		$body['email']  = 'someone@gmail.com';
		$body['author'] = 'Jane1234';
		self::assertSame( 1, RegexpSpam::verify( $body ), 'A shorturl.fm link written with an ideographic full stop should be flagged' );

		$fullwidth        = self::make_comment();
		$fullwidth['url'] = "https://accounts\u{FF0E}binance\u{FF0E}com/en/register?ref=ABCDE123";
		self::assertSame( 1, RegexpSpam::verify( $fullwidth ), 'A Binance referral URL written with fullwidth full stops should be flagged via rawurl' );

		$letters        = self::make_comment();
		$letters['url'] = "https://\u{FF41}\u{FF43}\u{FF43}\u{FF4F}\u{FF55}\u{FF4E}\u{FF54}\u{FF53}.binance.com/en/register?ref=ABCDE123";
		self::assertSame( 1, RegexpSpam::verify( $letters ), 'A Binance referral URL written with fullwidth letters should be flagged via rawurl' );
	}

	/**
	 * Folding must not turn ordinary CJK prose into spam: the ideographic full stop
	 * is the regular sentence delimiter in Japanese and Chinese.
	 */
	public function test_verify_does_not_flag_cjk_prose_for_its_full_stops() {
		$item         = self::make_comment();
		$item['body'] = "とても参考になりました。ありがとうございます。また読みに来ます。";

		self::assertSame( 0, RegexpSpam::verify( $item ), 'Japanese prose with ideographic full stops should not be flagged' );
	}

	/**
	 * Set up the test environment.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		when( 'wp_parse_url' )->alias( 'parse_url' );
	}
}
