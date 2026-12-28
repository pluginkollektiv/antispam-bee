<?php
/**
 * Honeypot Rule.
 *
 * @package AntispamBee\Rules
 */

namespace AntispamBee\Rules;

use AntispamBee\Admin\Fields\FieldBuilder;
use AntispamBee\Admin\Fields\FieldOptions;
use AntispamBee\Helpers\ContentTypeHelper;
use AntispamBee\Helpers\DataHelper;
use AntispamBee\Helpers\Honeypot as HoneypotField;
use AntispamBee\Helpers\Sanitize;
use AntispamBee\Helpers\Settings;
use AntispamBee\Interfaces\SpamReason;

/**
 * Adds honeypot to comment form and checks if it is filled.
 */
class Honeypot extends ControllableBase implements SpamReason {

	/**
	 * Rule slug.
	 *
	 * @var string
	 */
	protected static $slug = 'asb-honeypot';

	/**
	 * A filled honeypot is a definitive spam signal.
	 *
	 * @var bool
	 */
	protected static $is_final = true;

	/**
	 * Only comments are supported.
	 *
	 * @var string[]
	 */
	protected static $supported_types = [ ContentTypeHelper::COMMENT_TYPE ];

	/**
	 * Initialize the rule.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'antispam_bee_rules', [ __CLASS__, 'add_rule' ] );

		add_filter( 'comment_form_field_comment', [ static::class, 'inject_honeypot_field' ], 99 );
		add_action( 'template_redirect', [ static::class, 'start_output_buffering' ] );
	}

	/**
	 * Get the rule's additional options.
	 *
	 * @return array<int, FieldOptions> The options.
	 */
	public static function get_options(): ?array {
		$description = __( 'For comment forms that are not built with comment_form(), for example by a theme or page builder', 'antispam-bee' );
		if ( ! static::output_buffering_available() ) {
			$description .= ' ' . __( 'Requires WordPress 6.2 or higher.', 'antispam-bee' );
		}

		return [
			FieldBuilder::checkbox()
				->option_name( 'output_buffer' )
				->label( __( 'Inject through output buffering', 'antispam-bee' ) )
				->description( $description )
				->sanitize( [ Sanitize::class, 'checkbox' ] )
				->disabled( ! static::output_buffering_available() ),
		];
	}

	/**
	 * Whether the environment supports injecting the honeypot into a whole buffered
	 * page.
	 *
	 * The whole-page rewrite has to locate the comment textarea in markup it does
	 * not control (anything rendered on the page, including other users' stored
	 * post content), so it relies on `WP_HTML_Tag_Processor` (available since
	 * WordPress 6.2) to rename only a genuine `name`/`id` attribute. Earlier
	 * WordPress versions do not get this rule at all, rather than falling back to
	 * a less precise rewrite of untrusted markup.
	 *
	 * @return bool True if the environment can safely support output buffering.
	 */
	public static function output_buffering_available(): bool {
		/**
		 * Filters whether the environment can safely support output buffering.
		 *
		 * Defaults to whether `WP_HTML_Tag_Processor` exists. Mainly useful to
		 * force the whole-page rewrite off on an environment that reports the
		 * class but cannot be trusted to parse markup safely.
		 *
		 * @since 3.0.0
		 *
		 * @param bool $available Whether the environment supports output buffering.
		 */
		return (bool) apply_filters( 'antispam_bee_honeypot_output_buffering_available', class_exists( 'WP_HTML_Tag_Processor' ) );
	}

	/**
	 * Whether the honeypot is injected into the whole page instead of the form field.
	 *
	 * @return bool True if output buffering is used.
	 */
	public static function uses_output_buffering(): bool {
		return static::output_buffering_available()
			&& 'on' === Settings::get_option( static::get_option_name( 'output_buffer' ), ContentTypeHelper::COMMENT_TYPE );
	}

	/**
	 * Start buffering the front-end page so the honeypot can be injected into it.
	 *
	 * The `comment_form_field_comment` filter only sees forms built with
	 * `comment_form()`. A theme or page builder that renders the textarea itself
	 * never reaches it, so for such sites the whole page is searched instead, as
	 * Antispam Bee 2.x did with its `use_output_buffer` setting.
	 *
	 * @return void
	 */
	public static function start_output_buffering(): void {
		if ( ! static::is_active( ContentTypeHelper::COMMENT_TYPE ) || ! static::uses_output_buffering() ) {
			return;
		}

		if ( is_feed() || is_trackback() || is_robots() || is_embed() ) {
			return;
		}

		ob_start( [ static::class, 'inject_into_page' ] );
	}

	/**
	 * Inject the honeypot into every comment field of a buffered page.
	 *
	 * @param string $html The buffered page.
	 *
	 * @return string The page, with the honeypot injected.
	 */
	public static function inject_into_page( $html ) {
		/*
		 * Every front-end page passes through here, so pages without a comment field
		 * are handed back before any parsing, and without being recorded as a failed
		 * injection: there was no form to inject into.
		 */
		if ( ! is_string( $html ) || ! preg_match( '/<textarea[^>]*\sname=["\']?comment["\'\s>]/i', $html ) ) {
			return $html;
		}

		$markup = HoneypotField::inject_into_page(
			$html,
			[
				'field_id'   => 'comment',
				'field_name' => 'comment',
			]
		);

		HoneypotField::record_injection( $markup !== $html );

		return $markup;
	}

	/**
	 * Inject the honeypot field into the comment form.
	 *
	 * @param string $field_markup Markup of the comment field.
	 *
	 * @return string The markup, with the honeypot field injected.
	 */
	public static function inject_honeypot_field( $field_markup ) {
		// With output buffering, the whole page is injected into later on.
		if ( ! static::is_active( ContentTypeHelper::COMMENT_TYPE ) || static::uses_output_buffering() ) {
			return $field_markup;
		}

		$markup = HoneypotField::inject( $field_markup, [ 'field_id' => 'comment' ] );

		// `inject()` hands the markup back untouched whenever it cannot place the field.
		HoneypotField::record_injection( $markup !== $field_markup );

		return $markup;
	}

	/**
	 * Verify an item.
	 *
	 * Check if request contains data from the honeypot field.
	 *
	 * Consumes no payload attributes; reads the request (`$_POST`) directly.
	 *
	 * @param array<string, mixed> $item Normalized payload to verify.
	 *
	 * @return int Numeric result.
	 */
	public static function verify( array $item ): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( isset( $_POST['ab_spam__hidden_field'] ) && 1 === $_POST['ab_spam__hidden_field'] ) {
			return 999;
		}

		return 0;
	}

	/**
	 * Apply pre-checks during initialization.
	 *
	 * @return void
	 */
	public static function precheck(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		if ( is_feed() || is_trackback() || empty( $_POST ) ) {
			return;
		}

		$request_uri  = Settings::get_key( $_SERVER, 'SCRIPT_NAME' );
		$request_path = DataHelper::parse_url( $request_uri, 'path' );

		if ( strpos( $request_path, 'wp-comments-post.php' ) === false ) {
			return;
		}

		$plugin_field_name = HoneypotField::get_secret_name_for_post();

		$hidden_field = Settings::get_key( $_POST, 'comment' );
		$plugin_field = Settings::get_key( $_POST, $plugin_field_name );

		/*
		 * Repair the form before judging it. `Helpers\Honeypot::inject()` moves the
		 * visitor's text to the secret field and leaves an empty decoy behind under
		 * the `comment` name, and this is the only code that moves it back. Any
		 * submission carrying the secret field has to be repaired, whether or not
		 * the honeypot goes on to judge it, or whether the rule is even active - a
		 * form rendered while the rule was on, then switched off (or a page cached
		 * from before this ran), would otherwise arrive with an empty comment and
		 * the visitor's text would be lost.
		 */
		if ( ! is_null( $plugin_field ) ) {
			$_POST['comment'] = $plugin_field;
			unset( $_POST[ $plugin_field_name ] );
		}

		if ( ! self::is_active( ContentTypeHelper::COMMENT_TYPE ) ) {
			return;
		}

		/*
		 * The secret comment field was not present in $_POST data. Once the server has
		 * seen the honeypot placed into the form it renders, a submission without it
		 * did not come from that form: bots posting to `wp-comments-post.php`
		 * directly send the fields core expects, not the ones the form renders. This
		 * is the gate that catches them. It only holds while the last rendered form
		 * carried the field, so a theme the honeypot cannot reach does not lose every
		 * comment.
		 */
		if ( is_null( $plugin_field ) ) {
			if ( HoneypotField::injection_observed() ) {
				$_POST['ab_spam__invalid_request'] = 1;
			}

			return;
		}

		/*
		 * The honeypot field was not present in $_POST data or was filled out.
		 * Compared against the empty string rather than with `empty()`, which
		 * treats the string "0" as empty — a form filler that writes 0 into every
		 * field it does not recognise would otherwise pass the decoy untouched.
		 * Whitespace still counts as filled in, as it did before. A non-string value,
		 * such as an array posted as `comment[]`, cannot come from the form either.
		 */
		if ( ! is_string( $hidden_field ) || '' !== $hidden_field ) {
			$_POST['ab_spam__hidden_field'] = 1;
		}
	}

	/**
	 * Get the rule name.
	 *
	 * @return string The rule name.
	 */
	public static function get_name(): string {
		return _x( 'Honeypot', 'spam-reason-form-name', 'antispam-bee' );
	}

	/**
	 * Get the rule label.
	 *
	 * @return string|null The rule label, or null.
	 */
	public static function get_label(): ?string {
		return __( 'Inject hidden field', 'antispam-bee' );
	}

	/**
	 * Get the rule description.
	 *
	 * @return string|null The rule description, or null.
	 */
	public static function get_description(): ?string {
		return __( 'Adds a hidden field to the comment form to catch bots.', 'antispam-bee' );
	}

	/**
	 * Get a human-readable spam reason.
	 *
	 * @return string The human-readable spam reason.
	 */
	public static function get_reason_text(): string {
		return _x( 'Honeypot', 'spam-reason-text', 'antispam-bee' );
	}
}
