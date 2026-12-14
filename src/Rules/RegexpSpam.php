<?php
/**
 * RegExp Rule.
 *
 * @package AntispamBee\Rules
 */

namespace AntispamBee\Rules;

use AntispamBee\Helpers\Sanitize;
use AntispamBee\Helpers\Settings;
use AntispamBee\Helpers\TextHelper;
use AntispamBee\Interfaces\SpamReason;

/**
 * Checks comment fields based on regular expressions.
 */
class RegexpSpam extends ControllableBase implements SpamReason {


	/**
	 * Rule slug.
	 *
	 * @var string
	 */
	protected static $slug = 'asb-regexp';

	/**
	 * Verify an item.
	 *
	 * Content fields using pre-defined and custom regular expressions.
	 *
	 * Handled payload attributes: `ip`, `url`, `host`, `body`, `email`,
	 * `author`, `useragent`.
	 *
	 * @param array<string, mixed> $item Normalized payload to verify.
	 *
	 * @phpstan-param array{
	 *     reaction_type?: string,
	 *     ip?: string,
	 *     url?: string,
	 *     host?: string,
	 *     body?: string,
	 *     email?: string,
	 *     author?: string,
	 *     useragent?: string,
	 * } $item
	 *
	 * @return int Numeric result.
	 */
	public static function verify( array $item ): int {
		$fields = [
			'ip',
			'host',
			'rawurl',
			'body',
			'email',
			'author',
			'useragent',
		];

		// Prepare the payload up front, before anything is built from it.
		$subject = array_map(
			[ self::class, 'prepare_subject' ],
			[
				'ip'        => $item['ip'] ?? '',
				'rawurl'    => $item['url'] ?? '',
				'host'      => $item['host'] ?? '',
				'body'      => $item['body'] ?? '',
				'email'     => $item['email'] ?? '',
				'author'    => $item['author'] ?? '',
				'useragent' => $item['useragent'] ?? '',
			]
		);

		$patterns = [
			'asb-gmail-numeric-domain'       => [
				'host'  => '^(www\.)?\d+\w+\.com$',
				'body'  => '^\w+\s\d+$',
				'email' => '@gmail.com$',
			],
			'asb-gibberish-strings'          => [
				'body'   => '\b[a-z]{30}\b',
				'author' => '\b[a-z]{10}\b',
				'host'   => '\b[a-z]{10}\b',
			],
			'asb-mfunc-injection'            => [
				'body' => '\<\!.+?mfunc.+?\>',
			],
			'asb-spam-keywords-author'       => [
				'author' => 'moncler|north face|vuitton|handbag|burberry|outlet|prada|cialis|viagra|maillot|oakley|ralph lauren|ray ban|iphone|プラダ|[^\w]?porn[o]?[s]?[^\w]?|[^\w]?pornstar[^\w]?|^20bet$',
			],
			'asb-known-spam-hosts'           => [
				'host' => '^(www\.)?fkbook\.co\.uk$|^(www\.)?nsru\.net$|^(www\.)?goo\.gl$|^(www\.)?bit\.ly$',
			],
			'asb-traffic-and-pharma-body'    => [
				'body' => 'target[t]?ed (visitors|traffic)|viagra|cialis',
			],
			'asb-luxury-brand-sale-body'     => [
				'body' => 'purchase amazing|buy amazing|luxurybrandsale',
			],
			'asb-adult-pharma-russian-email' => [
				// Anchored at the start of a word only, so "sexy" still matches but
				// "updating", "Sussex" or "validating" do not.
				'body'  => '\b(dating|sex|lotto|pharmacy)',
				'email' => '@mail\.ru|@yandex\.',
			],
			'asb-shorturl-fm-link-only-body' => [
				'body'   => '^https?:\/\/shorturl\.fm\/[a-zA-Z0-9]{5}$',
				'email'  => '@gmail\.com',
				'author' => '^[A-Z][a-z]+\d{3,4}$',
			],
			'asb-binance-referral-url'       => [
				'rawurl' => '^http[s]?:\/\/(accounts\.)?binance\.com\/[a-zA-Z-]+\/register(-person)?\?ref=[\w]+',
			],
		];

		$patterns = array_merge( $patterns, self::get_additional_builtin_patterns() );

		$quoted_author = preg_quote( $subject['author'], '/' );
		if ( $quoted_author ) {
			$patterns['asb-author-name-as-link-text']    = [
				'body' => sprintf(
					'<a.+?>%s<\/a>$',
					$quoted_author
				),
			];
			$patterns['asb-author-name-followed-by-url'] = [
				'body' => sprintf(
					// Not preceded by a letter, so a short name such as "Ed" does not
					// match the end of "linked".
					'(?<!\w)%s https?:.+?$',
					$quoted_author
				),
			];
			$patterns['asb-author-name-as-host']         = [
				'email'  => '@gmail.com$',
				'author' => '^[a-z0-9-\.]+\.[a-z]{2,6}$',
				'host'   => sprintf(
					'^%s$',
					$quoted_author
				),
			];
		}

		/**
		 * Filters the regular expression patterns used to detect spam.
		 *
		 * Each entry is a map of subject field (`ip`, `host`, `rawurl`, `body`, `email`,
		 * `author`, `useragent`) to a regular expression without delimiters. All fields of
		 * an entry must match for the reaction to be flagged as spam. Array keys are stable
		 * identifiers, so single default patterns can be modified or removed. The built-in
		 * ones are prefixed with `asb-`.
		 *
		 * @since 2.5.2
		 * @since 3.0.0 Patterns are keyed by a stable identifier instead of a numeric index.
		 *
		 * @param array<string, array<string, string>> $patterns Patterns, keyed by identifier.
		 *
		 * @return array<string, array<string, string>> Filtered patterns.
		 */
		$patterns = apply_filters(
			'antispam_bee_patterns',
			$patterns
		);

		if ( ! $patterns ) {
			return 0;
		}

		$disabled_patterns = self::get_disabled_patterns( (string) ( $item['reaction_type'] ?? 'comment' ) );

		foreach ( $patterns as $slug => $pattern ) {
			$hits = [];

			// A pattern can be individually disabled from the settings page, but only
			// if it is one of the catalog patterns listed there in the first place —
			// a pattern added through the filter without a known identifier, or under
			// one not in the catalog, is always applied, exactly as before this was
			// introduced.
			if ( is_string( $slug ) && isset( $disabled_patterns[ $slug ] ) ) {
				continue;
			}

			// A pattern with no fields left to check (emptied out through the filter
			// above) must not match by default: count( [] ) === count( [] ) would
			// otherwise flag every reaction as spam regardless of its content.
			if ( ! is_array( $pattern ) || ! $pattern ) {
				continue;
			}

			foreach ( $pattern as $field => $regexp ) {
				if ( empty( $field ) || ! in_array( $field, $fields, true ) || empty( $regexp ) ) {
					continue;
				}

				/*
				 * Patterns reach this point through the `antispam_bee_patterns` filter
				 * as well, so a third party can supply one that is not valid UTF-8.
				 * Skip it rather than let the compilation warning through.
				 */
				if ( ! self::is_valid_utf8( (string) $regexp ) ) {
					continue;
				}

				if ( empty( $subject[ $field ] ) ) {
					continue;
				}

				if ( preg_match( '/' . $regexp . '/isu', $subject[ $field ] ) ) {
					$hits[ $field ] = true;
				}
			}

			// $hits && guards the case above a second time (a pattern whose every
			// field was skipped leaves $hits empty too), so an all-skipped entry can
			// never satisfy count( $hits ) === count( $pattern ) by both being zero.
			if ( $hits && count( $hits ) === count( $pattern ) ) {
				return 1;
			}
		}

		return 0;
	}

	/**
	 * Get the additional built-in patterns ported from the "Custom Patterns for Antispam Bee" plugin.
	 *
	 * These are hand-picked, opinionated patterns that are not useful to every site, which is why
	 * several of them ship disabled by default (see `get_default_enabled_patterns()`) and all of them
	 * can be turned off individually from the settings page.
	 *
	 * @return array<string, array<string, string>> Patterns, keyed by identifier.
	 */
	private static function get_additional_builtin_patterns(): array {
		return [
			'asb-two-uppercase-letters'        => [
				'body' => '^(?-i:[A-Z]{2})$',
			],
			'asb-spam-email-providers'         => [
				'email' => '@(?:mail\.ru|yandex\.(?:ru|com|by|kz))$',
			],
			'asb-provider-lookalike-domains'   => [
				'email' => '@(?:glmail\.ga|yaghoo\.tk|gmaill\.gq|oogmail\.com|rhiannonathena\.paris-gmail\.top)$',
			],
			'asb-invalid-gmail-address'        => [
				'email' => '^(?![a-z0-9](?:\.?[a-z0-9]){5,29}(?:\+[^@\s]+)?@(?:gmail|googlemail)\.com$).+@(?:gmail|googlemail)\.com$',
			],
			'asb-ru-bid-email-domains'         => [
				'email' => '^[a-zA-Z0-9_.+-]+@[a-zA-Z0-9-]+\.(?:ru|bid)$',
			],
			'asb-numbered-adult-domain-author' => [
				'author' => '(xxx|sex)(\d\d\d)\.(top|xyz)',
			],
			'asb-numbered-adult-domain-email'  => [
				'email' => '(xxx|sex)(\d\d\d)\.(top|xyz)',
			],
			'asb-numbered-adult-domain-host'   => [
				'host' => '(xxx|sex)(\d\d\d)\.(top|xyz)',
			],
			'asb-numbered-adult-domain-body'   => [
				'body' => '(xxx|sex)(\d\d\d)\.(top|xyz)',
			],
			'asb-random-letter-strings'        => [
				'body'   => '^[a-z]{30}$',
				'author' => '^[a-z]{10,11}$',
			],
			'asb-clickbank-link'               => [
				'body' => '<a\b[^>]*href=["\']https?:\/\/[^"\']+\.hop\.clickbank\.net[^"\']*["\'][^>]*>\s*click here\s*<\/a>',
			],
			'asb-weight-loss-template'         => [
				'body' => '\b(?:weight loss|excess weight)\b.{0,700}\b(?:\d+\s*kg|game-changer)\b.{0,700}<a\b[^>]*>\s*click here\s*<\/a>',
			],
			'asb-post-summary-template'        => [
				'body' => '\b(?:your|this) post\b.{0,350}\bfor more details\b.{0,150}<a\b[^>]*>\s*click here\s*<\/a>',
			],
			'asb-elavil-domain'                => [
				'body' => '\belavil\b',
				'host' => '^(?:https?:\/\/)?(?:www\.)?elavil365y\.com(?:\/|$)',
			],
			'asb-host-without-dot'             => [
				'host' => '^(?:https?:\/\/)?[^.\/\s]+\/?$',
			],
			'asb-numeric-author'               => [
				'author' => '^\d{5,}$',
			],
			'asb-buy-link'                     => [
				'body' => '^(?=.*\bbuy\b)(?=.*<a\b)',
			],
			'asb-pharma-email'                 => [
				'email' => 'viagra|(?<!spe)cialis|casino',
			],
			'asb-pharma-host'                  => [
				'host' => 'viagra|(?<!spe)cialis|casino',
			],
			'asb-traffic-pharma-body'          => [
				'body' => 'target[t]?ed (?:visitors|traffic)|viagra|(?<!spe)cialis',
			],
			'asb-three-links'                  => [
				'body' => '(?:https?|ftps?):\/\/.*?(?:https?|ftps?):\/\/.*?(?:https?|ftps?):\/\/',
			],
			'asb-non-latin-characters'         => [
				'body' => '\p{Arabic}|\p{Armenian}|\p{Bengali}|\p{Bopomofo}|\p{Braille}|\p{Buhid}|\p{Canadian_Aboriginal}|\p{Cherokee}|\p{Cyrillic}|\p{Devanagari}|\p{Ethiopic}|\p{Georgian}|\p{Greek}|\p{Gujarati}|\p{Gurmukhi}|\p{Han}|\p{Hangul}|\p{Hanunoo}|\p{Hebrew}|\p{Hiragana}|\p{Kannada}|\p{Katakana}|\p{Khmer}|\p{Lao}|\p{Limbu}|\p{Malayalam}|\p{Mongolian}|\p{Myanmar}|\p{Ogham}|\p{Oriya}|\p{Runic}|\p{Sinhala}|\p{Syriac}|\p{Tagalog}|\p{Tagbanwa}|\p{Tamil}|\p{Telugu}|\p{Thaana}|\p{Thai}|\p{Tibetan}|\p{Yi}',
			],
		];
	}

	/**
	 * Get a human-readable label for every pattern listed on the settings page.
	 *
	 * The 3 author-derived patterns built in `verify()` are left out on purpose: their regular
	 * expression depends on the submitted author name, so they cannot be meaningfully listed or
	 * toggled on a settings page, and are always applied.
	 *
	 * @return array<string, string> Pattern label, keyed by identifier.
	 */
	public static function get_patterns_catalog(): array {
		return [
			'asb-gmail-numeric-domain'         => __( 'Gmail address with a numeric domain', 'antispam-bee' ),
			'asb-gibberish-strings'            => __( 'Gibberish letter strings', 'antispam-bee' ),
			'asb-mfunc-injection'              => __( 'mfunc code injection', 'antispam-bee' ),
			'asb-spam-keywords-author'         => __( 'Spam keywords in the author name', 'antispam-bee' ),
			'asb-known-spam-hosts'             => __( 'Known spam link shorteners', 'antispam-bee' ),
			'asb-traffic-and-pharma-body'      => __( 'Traffic and pharmacy keywords in the comment', 'antispam-bee' ),
			'asb-luxury-brand-sale-body'       => __( 'Luxury brand sale spam', 'antispam-bee' ),
			'asb-adult-pharma-russian-email'   => __( 'Adult or pharmacy keywords with a Mail.ru or Yandex address', 'antispam-bee' ),
			'asb-shorturl-fm-link-only-body'   => __( 'A lone shorturl.fm link', 'antispam-bee' ),
			'asb-binance-referral-url'         => __( 'Binance referral link', 'antispam-bee' ),
			'asb-two-uppercase-letters'        => __( 'Exactly two uppercase letters', 'antispam-bee' ),
			'asb-spam-email-providers'         => __( 'Mail.ru and Yandex addresses', 'antispam-bee' ),
			'asb-provider-lookalike-domains'   => __( 'Provider lookalike domains', 'antispam-bee' ),
			'asb-invalid-gmail-address'        => __( 'Invalid Gmail address', 'antispam-bee' ),
			'asb-ru-bid-email-domains'         => __( 'Email domains ending in .ru or .bid', 'antispam-bee' ),
			'asb-numbered-adult-domain-author' => __( 'Adult domain in the author name', 'antispam-bee' ),
			'asb-numbered-adult-domain-email'  => __( 'Adult domain in the email address', 'antispam-bee' ),
			'asb-numbered-adult-domain-host'   => __( 'Adult domain in the website', 'antispam-bee' ),
			'asb-numbered-adult-domain-body'   => __( 'Adult domain in the comment', 'antispam-bee' ),
			'asb-random-letter-strings'        => __( 'Random letter strings', 'antispam-bee' ),
			'asb-clickbank-link'               => __( 'ClickBank affiliate link', 'antispam-bee' ),
			'asb-weight-loss-template'         => __( 'Weight-loss advertisement', 'antispam-bee' ),
			'asb-post-summary-template'        => __( 'Generic post-summary comment', 'antispam-bee' ),
			'asb-elavil-domain'                => __( 'Elavil spam domain', 'antispam-bee' ),
			'asb-host-without-dot'             => __( 'Website without a dot in its hostname', 'antispam-bee' ),
			'asb-numeric-author'               => __( 'Numeric-only author name', 'antispam-bee' ),
			'asb-buy-link'                     => __( 'Purchase solicitation with a link', 'antispam-bee' ),
			'asb-pharma-email'                 => __( 'Pharmaceutical and casino terms in the email address', 'antispam-bee' ),
			'asb-pharma-host'                  => __( 'Pharmaceutical and casino terms in the website', 'antispam-bee' ),
			'asb-traffic-pharma-body'          => __( 'Traffic and pharmaceutical terms in the comment', 'antispam-bee' ),
			'asb-three-links'                  => __( 'At least three links', 'antispam-bee' ),
			'asb-non-latin-characters'         => __( 'Non-Latin characters', 'antispam-bee' ),
		];
	}

	/**
	 * Get the patterns that ship enabled by default.
	 *
	 * A handful of the ported patterns are too broad (blocking entire legitimate email providers or
	 * TLDs, or any non-Latin script) or too narrow/stale (tied to a single historical spam campaign)
	 * to be useful for every site, so they ship disabled until an administrator opts in.
	 *
	 * Used both as the default for a fresh install (see `Settings::$defaults`) and to seed existing
	 * installs migrating from Antispam Bee 2.x (see `PluginUpdate::run_migration_steps()`), so both
	 * start from the same enabled set.
	 *
	 * @return array<string, string> `'on'`, keyed by every pattern identifier enabled by default.
	 */
	public static function get_default_enabled_patterns(): array {
		$disabled_by_default = [
			'asb-spam-email-providers' => true,
			'asb-ru-bid-email-domains' => true,
			'asb-elavil-domain'        => true,
			'asb-buy-link'             => true,
			'asb-three-links'          => true,
			'asb-non-latin-characters' => true,
		];

		return array_fill_keys(
			array_diff( array_keys( self::get_patterns_catalog() ), array_keys( $disabled_by_default ) ),
			'on'
		);
	}

	/**
	 * Get the catalog patterns currently disabled for a reaction type.
	 *
	 * @param string $reaction_type The reaction type (e.g. comment, linkback).
	 *
	 * @return array<string, true> `true`, keyed by every disabled pattern identifier.
	 */
	private static function get_disabled_patterns( string $reaction_type ): array {
		$stored = Settings::get_option( static::get_option_name( 'patterns' ), $reaction_type );

		if ( ! is_array( $stored ) ) {
			return [];
		}

		$disabled = [];
		foreach ( self::get_patterns_catalog() as $slug => $label ) {
			if ( ! isset( $stored[ $slug ] ) || 'on' !== $stored[ $slug ] ) {
				$disabled[ $slug ] = true;
			}
		}

		return $disabled;
	}

	/**
	 * Check whether a string is well-formed UTF-8.
	 *
	 * An empty pattern with the `u` modifier reports malformed input through its
	 * return value instead of a warning, which is what makes it usable as a guard
	 * in front of the patterns that would otherwise fail to compile.
	 *
	 * @param string $value Value to check.
	 *
	 * @return bool Whether the value is valid UTF-8.
	 */
	private static function is_valid_utf8( string $value ): bool {
		return '' === $value || 1 === preg_match( '//u', $value );
	}

	/**
	 * Prepare a payload value for matching.
	 *
	 * First repair it to valid UTF-8. The author is spliced into the patterns, and a
	 * pattern that is not valid UTF-8 makes the `u` modifier fail to compile, which
	 * raises a warning instead of simply not matching.
	 *
	 * Then fold the lookalike characters a browser maps to ASCII when it resolves a
	 * host: `http://bit。ly/foo` opens bit.ly, but `bit\.ly` would never match it
	 * (#931). Every field is folded, not only the host. The same spelling works inside
	 * a URL in the body, and the author is spliced into patterns that are matched
	 * against the body, so both sides have to agree.
	 *
	 * @param mixed $value Payload value.
	 *
	 * @return string Prepared value.
	 */
	private static function prepare_subject( $value ): string {
		return TextHelper::fold_fullwidth_ascii( self::repair_utf8( $value ) );
	}

	/**
	 * Drop byte sequences that are not valid UTF-8.
	 *
	 * Comment payloads are not guaranteed to be well-formed: a client can post an
	 * overlong encoding or a truncated multibyte character, and that value then
	 * travels into both the subjects and the patterns built from them.
	 *
	 * `iconv()` with `//TRANSLIT` is deliberately not used, because it raises a
	 * warning of its own and returns `false` for exactly this input.
	 *
	 * @param mixed $value Value to repair.
	 *
	 * @return string Repaired value, or an empty string when it cannot be repaired.
	 */
	private static function repair_utf8( $value ): string {
		$value = is_scalar( $value ) ? (string) $value : '';

		if ( self::is_valid_utf8( $value ) ) {
			return $value;
		}

		if ( function_exists( 'mb_convert_encoding' ) ) {
			$repaired = mb_convert_encoding( $value, 'UTF-8', 'UTF-8' );
		} elseif ( function_exists( 'iconv' ) ) {
			$repaired = iconv( 'utf-8', 'utf-8//IGNORE', $value );
		} else {
			$repaired = false;
		}

		if ( ! is_string( $repaired ) || ! self::is_valid_utf8( $repaired ) ) {
			return '';
		}

		return $repaired;
	}

	/**
	 * Get the rule name.
	 *
	 * @return string The rule name.
	 */
	public static function get_name(): string {
		return __( 'Regular Expression', 'antispam-bee' );
	}

	/**
	 * Get the rule label.
	 *
	 * @return string|null The rule label, or null.
	 */
	public static function get_label(): ?string {
		return __( 'Use regular expressions', 'antispam-bee' );
	}

	/**
	 * Get the rule description.
	 *
	 * @return string|null The rule description, or null.
	 */
	public static function get_description(): ?string {
		return __( 'Predefined and custom patterns by plugin hook', 'antispam-bee' );
	}

	/**
	 * Get a human-readable spam reason.
	 *
	 * @return string The human-readable spam reason.
	 */
	public static function get_reason_text(): string {
		return _x( 'RegExp match', 'spam-reason-text', 'antispam-bee' );
	}

	/**
	 * Get the rule options.
	 *
	 * {@inheritDoc}
	 *
	 * @return array<int, array<string, mixed>> The rule options.
	 */
	public static function get_options(): array {
		$catalog = self::get_patterns_catalog();

		return [
			[
				'type'        => 'checkbox-group',
				'option_name' => 'patterns',
				'label'       => __( 'Patterns', 'antispam-bee' ),
				'description' => __( 'Deselect a pattern to stop using it for spam detection.', 'antispam-bee' ),
				'options'     => $catalog,
				'sanitize'    => function ( $value ) use ( $catalog ) {
					return Sanitize::checkbox_group( $value, $catalog );
				},
			],
		];
	}
}
