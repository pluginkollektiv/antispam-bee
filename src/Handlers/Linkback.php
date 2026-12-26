<?php
/**
 * Linkback handler.
 *
 * @package AntispamBee\Handlers
 */

namespace AntispamBee\Handlers;

use AntispamBee\GeneralOptions\IgnoreLinkbacks;
use AntispamBee\Helpers\ContentTypeHelper;
use AntispamBee\Helpers\DataHelper;
use AntispamBee\Helpers\IpHelper;

/**
 * Linkback handler.
 */
class Linkback extends Reaction {

	/**
	 * Reaction type.
	 *
	 * @var string
	 */
	protected static $reaction_type = 'linkback';

	/**
	 * Process a linkback.
	 *
	 * @param mixed $reaction Linkback to process.
	 *
	 * @return mixed Processed linkback.
	 */
	public static function process( $reaction ) {
		if ( ! is_array( $reaction ) ) {
			return $reaction;
		}

		if ( ! ContentTypeHelper::reaction_is_one_of( $reaction, [ 'pingback', 'trackback', 'pings' ], 'linkback' ) ) {
			return $reaction;
		}

		if ( IgnoreLinkbacks::is_active() ) {
			return $reaction;
		}

		/*
		 * Re-resolved whenever the caller did not supply one, or supplied exactly what
		 * core already filled in from REMOTE_ADDR before this runs - mirrors the guard
		 * in Comment::prepare_for_verification(). An unusable REMOTE_ADDR is left alone
		 * rather than written back as an empty string: IpHelper::get_client_ip() returns
		 * '' for anything FILTER_VALIDATE_IP rejects, such as a zone-scoped IPv6 address,
		 * and storing that would drop an IP core would have kept.
		 */
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		$remote_addr = isset( $_SERVER['REMOTE_ADDR'] ) ? wp_unslash( $_SERVER['REMOTE_ADDR'] ) : null;

		if ( empty( $reaction['comment_author_IP'] ) || $reaction['comment_author_IP'] === $remote_addr ) {
			$client_ip = IpHelper::get_client_ip();

			if ( '' !== $client_ip ) {
				$reaction['comment_author_IP'] = $client_ip;
			}
		}

		return parent::process( $reaction );
	}

	/**
	 * Build the normalized payload from a linkback.
	 *
	 * Linkback fields can arrive as arrays; they are normalized to scalars so
	 * rules can treat every payload value uniformly.
	 *
	 * @param array<string, mixed> $reaction Raw linkback data.
	 * @param bool                 $slashed  Whether the linkback data is slashed.
	 * @return array<string, mixed> Normalized payload.
	 */
	protected static function build_payload( array $reaction, bool $slashed = true ): array {
		if ( $slashed ) {
			$reaction = wp_unslash( $reaction );
		}

		$url = self::scalar( $reaction['comment_author_url'] ?? '' );

		return [
			'reaction_type' => static::$reaction_type,
			'ip'            => self::scalar( $reaction['comment_author_IP'] ?? '' ),
			'url'           => $url,
			'host'          => $url ? DataHelper::parse_url( $url ) : '',
			'body'          => self::scalar( $reaction['comment_content'] ?? '' ),
			'email'         => '',
			'author'        => self::scalar( $reaction['comment_author'] ?? '' ),
			'useragent'     => self::scalar( $reaction['comment_agent'] ?? '' ),
			'post_id'       => self::scalar( $reaction['comment_post_ID'] ?? null ),
		];
	}

	/**
	 * Normalize a possibly array-valued linkback field to a scalar.
	 *
	 * Nested arrays are flattened all the way down, because a single `reset()`
	 * peels one level only and would hand an array to string-typed sinks such as
	 * `DataHelper::parse_url()` or `preg_quote()`. An array that holds nothing
	 * becomes an empty string rather than the `false` that `reset()` returns.
	 *
	 * @param mixed $value Raw field value.
	 * @return mixed First scalar for arrays, the value otherwise.
	 */
	private static function scalar( $value ) {
		while ( is_array( $value ) ) {
			$value = reset( $value );
		}

		return false === $value ? '' : $value;
	}
}
