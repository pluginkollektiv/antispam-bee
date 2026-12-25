<?php
/**
 * Empty Data Rule.
 *
 * @package AntispamBee\Rules
 */

namespace AntispamBee\Rules;

use AntispamBee\Helpers\ContentTypeHelper;
use AntispamBee\Interfaces\SpamReason;

/**
 * Checks for empty data.
 */
class EmptyData extends Base implements SpamReason {

	/**
	 * Rule slug.
	 *
	 * @var string
	 */
	protected static $slug = 'asb-empty';

	/**
	 * Missing required data is a definitive spam signal.
	 *
	 * @var bool
	 */
	protected static $is_final = true;

	/**
	 * Verify an item.
	 *
	 * Check for empty content or author.
	 *
	 * Handled payload attributes: `body`, `ip`, `email`, `author`, `url`,
	 * `reaction_type`.
	 *
	 * @param array<string, mixed> $item Normalized payload to verify.
	 *
	 * @return int Numeric result.
	 */
	public static function verify( array $item ): int {
		/**
		 * Filters whether a reaction with empty content is allowed.
		 *
		 * This reuses WordPress core’s `allow_empty_comment` filter. When it returns
		 * a truthy value, the empty-data rule does not flag the reaction as spam for
		 * having no content.
		 *
		 * @since 2.11.0
		 *
		 * @param bool  $allow_empty_comment Whether to allow an empty reaction. Default false.
		 * @param array $item                The reaction data being verified.
		 */
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$allow_empty_reaction = apply_filters( 'allow_empty_comment', false, $item );
		if ( ! $allow_empty_reaction && self::is_empty( $item['body'] ?? null ) ) {
			return 999;
		}

		if ( empty( $item['ip'] ) ) {
			return 999;
		}

		if ( ContentTypeHelper::COMMENT_TYPE === $item['reaction_type'] ) {
			if ( get_option( 'require_name_email' ) && ( self::is_empty( $item['email'] ?? null ) || self::is_empty( $item['author'] ?? null ) ) ) {
				return 999;
			}
		}

		if ( ContentTypeHelper::LINKBACK_TYPE === $item['reaction_type'] ) {
			$url = $item['url'] ?? '';
			if ( empty( $url ) ) {
				return 999;
			}
		}

		return 0;
	}

	/**
	 * Whether a field holds no value.
	 *
	 * Unlike `empty()`, the string "0" is a value: WordPress core accepts a comment or an
	 * author name that is just "0", so it must not be flagged as missing.
	 *
	 * @param mixed $value Field value.
	 *
	 * @return bool Whether the field is empty.
	 */
	private static function is_empty( $value ): bool {
		if ( is_array( $value ) ) {
			return [] === $value;
		}

		return null === $value || '' === $value || false === $value;
	}

	/**
	 * Get the rule name.
	 *
	 * @return string The rule name.
	 */
	public static function get_name(): string {
		return _x( 'Empty Data', 'spam-reason-form-name', 'antispam-bee' );
	}

	/**
	 * Get a human-readable spam reason.
	 *
	 * @return string The human-readable spam reason.
	 */
	public static function get_reason_text(): string {
		return _x( 'Empty Data', 'spam-reason-text', 'antispam-bee' );
	}
}
