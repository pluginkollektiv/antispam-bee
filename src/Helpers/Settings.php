<?php
/**
 * Settings helper.
 *
 * @package AntispamBee\Helpers
 */

namespace AntispamBee\Helpers;

use AntispamBee\Handlers\PluginUpdate;
use AntispamBee\Rules\RegexpSpam;

// phpcs:disable Universal.NamingConventions.NoReservedKeywordParameterNames.arrayFound

/**
 * Settings helper.
 */
class Settings {

	const OPTION_NAME = 'antispam_bee_options';
	/**
	 * Default options.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	protected static $defaults = [
		'comment'  => [
			'rule_asb_regexp_active'                => 'on',
			'rule_asb_honeypot_active'              => 'on',
			'rule_asb_db_spam_active'               => 'on',
			'rule_asb_bbcode_active'                => 'on',
			'post_processor_asb_save_reason_active' => 'on',
			'rule_asb_approved_email_active'        => 'on',
		],
		'linkback' => [
			'rule_asb_regexp_active'                => 'on',
			'rule_asb_db_spam_active'               => 'on',
			'rule_asb_bbcode_active'                => 'on',
			'post_processor_asb_save_reason_active' => 'on',
		],
		'general'  => [
			'general_delete_data_on_uninstall_active' => 'on',
		],
	];

	/**
	 * Get a single option field.
	 *
	 * @param string $option_name   Option name.
	 * @param string $reaction_type The reaction type.
	 *
	 * @return mixed Field value.
	 */
	public static function get_option( string $option_name, string $reaction_type = 'general' ) {
		$options = self::get_options();

		$value_path = "$option_name";
		if ( ! empty( $reaction_type ) ) {
			$value_path = "$reaction_type.$option_name";
		}
		$value_path = str_replace( '-', '_', $value_path );

		return self::get_array_value_by_path( $value_path, $options );
	}

	/**
	 * Get all plugin options.
	 *
	 * @return array<string, mixed> An array with option fields.
	 */
	public static function get_options(): array {
		PluginUpdate::maybe_run_plugin_updated_logic();

		$defaults = self::get_defaults();

		/*
		 * Read straight through `get_option()`. The option is autoloaded, so core
		 * already keeps it in the `alloptions` cache; a second copy here bought
		 * nothing and had to be invalidated on every path that writes or deletes
		 * the option — including uninstall, where `register_uninstall_hook()` runs
		 * after `plugins_loaded`, so the hooks were never registered and the stale
		 * copy resurrected settings that had just been deleted.
		 */
		$options = get_option( self::OPTION_NAME, $defaults );

		/*
		 * `get_option()` only substitutes the default when the row is missing, so a
		 * row holding a scalar — an empty string written by a migration that went
		 * wrong, for one — comes back as-is and would break the `: array` return
		 * type, fataling every request that reads a setting.
		 */
		if ( ! is_array( $options ) ) {
			$options = $defaults;
		}

		return self::add_missing_defaults( $options, $defaults );
	}

	/**
	 * Get the default options.
	 *
	 * @return array<string, array<string, mixed>> The default options, keyed by reaction type.
	 */
	public static function get_defaults(): array {
		$defaults = self::$defaults;

		// Computed rather than hardcoded, since the patterns enabled by default are the single
		// source of truth shared with the 2.x-to-3.0 migration (`PluginUpdate::run_migration_steps()`).
		$default_enabled_patterns                         = RegexpSpam::get_default_enabled_patterns();
		$defaults['comment']['rule_asb_regexp_patterns']  = $default_enabled_patterns;
		$defaults['linkback']['rule_asb_regexp_patterns'] = $default_enabled_patterns;

		/**
		 * Filters the default options, keyed by reaction type.
		 *
		 * Plugins that register a custom reaction type can use this filter to
		 * declare which rules and post-processors should be active for it out of
		 * the box. Without defaults, every controllable rule starts inactive for
		 * a custom reaction type, so nothing is checked until an administrator
		 * enables rules on its settings tab.
		 *
		 * Defaults only apply to reaction types that are absent from the stored
		 * options. As soon as a reaction type has been saved, the stored state
		 * wins — otherwise a rule an administrator deliberately disabled would be
		 * re-enabled on the next request.
		 *
		 * @since 3.0.0
		 *
		 * @param array $defaults The default options, keyed by reaction type.
		 */
		return (array) apply_filters( 'antispam_bee_default_options', $defaults );
	}

	/**
	 * Fill in the defaults of reaction types that are absent from the stored options.
	 *
	 * @param array<string, mixed>                $options  The stored options.
	 * @param array<string, array<string, mixed>> $defaults The default options.
	 *
	 * @return array<string, mixed> The options, with missing reaction types defaulted.
	 */
	private static function add_missing_defaults( array $options, array $defaults ): array {
		foreach ( $defaults as $reaction_type => $default_options ) {
			if ( ! isset( $options[ $reaction_type ] ) && is_array( $default_options ) ) {
				$options[ $reaction_type ] = $default_options;
			}
		}

		return $options;
	}

	/**
	 * Get the value from an array by path.
	 *
	 * @param string                  $path  Dot-separated path to the wanted value.
	 * @param array<array-key, mixed> $array Options array.
	 *
	 * @return null|mixed Value at given path, if present.
	 */
	public static function get_array_value_by_path( string $path, array $array ) {
		$path_array = self::get_path_parts( $path );
		if ( empty( $path_array ) ) {
			return null;
		}

		$option_value = $array;

		foreach ( $path_array as $path_part ) {
			if ( ! isset( $option_value[ $path_part ] ) ) {
				return null;
			}

			$option_value = $option_value[ $path_part ];
		}

		return $option_value;
	}

	/**
	 * Get the path parts from a dot-separated notation.
	 *
	 * @param mixed $path Dot-separated path to the wanted value.
	 *
	 * @return string[] The path parts.
	 */
	private static function get_path_parts( $path ): array {
		if ( ! is_string( $path ) ) {
			return [];
		}

		return explode( '.', $path );
	}

	/**
	 * Update a single option field.
	 *
	 * @param string $field Field name.
	 * @param mixed  $value The field value.
	 */
	public static function update_option( string $field, $value ): void {
		self::update_options(
			[
				$field => $value,
			]
		);
	}

	/**
	 * Update multiple option fields.
	 *
	 * @param array<string, mixed> $data An array with plugin option fields.
	 */
	public static function update_options( array $data ): void {
		$options = get_option( self::OPTION_NAME );

		if ( is_array( $options ) ) {
			$options = array_merge(
				$options,
				$data
			);
		} else {
			$options = $data;
		}

		update_option( self::OPTION_NAME, $options );
	}

	/**
	 * Check and return an array key.
	 *
	 * @param array<array-key, mixed> $array An array with values.
	 * @param string                  $key   The name of the key.
	 *
	 * @return  mixed The value of the requested key.
	 */
	public static function get_key( array $array, string $key ) {
		if ( empty( $array ) || empty( $key ) || ! isset( $array[ $key ] ) ) {
			return null;
		}

		return $array[ $key ];
	}

	/**
	 * Remove array item(s) by key.
	 *
	 * @param string               $path  Dot-separated path to the wanted value.
	 * @param array<string, mixed> $array The array to filter.
	 *
	 * @return void
	 */
	public static function remove_array_key_by_path( string $path, array &$array ): void {
		$path_parts = self::get_path_parts( $path );
		if ( empty( $path_parts ) ) {
			return;
		}

		$tmp      = &$array;
		$last_key = array_key_last( $path_parts );
		foreach ( $path_parts as $key => $value ) {
			if ( $key === $last_key ) {
				unset( $tmp[ $value ] );
				break;
			}

			// Stop rather than descend into a scalar: taking a reference into one
			// is an uncatchable fatal, and there is nothing further down to remove.
			if ( ! isset( $tmp[ $value ] ) || ! is_array( $tmp[ $value ] ) ) {
				return;
			}

			$tmp = &$tmp[ $value ];
		}
	}

	/**
	 * Set an array item at a given path.
	 *
	 * @param string               $path      Dot-separated path to the wanted value.
	 * @param mixed                $sanitized Sanitized value.
	 * @param array<string, mixed> $options   Options array to process.
	 *
	 * @return void
	 */
	public static function set_array_value_by_path( string $path, $sanitized, array &$options ): void {
		if ( null === $sanitized ) {
			return;
		}

		$path_parts = self::get_path_parts( $path );
		if ( empty( $path_parts ) ) {
			return;
		}

		$last_key = array_key_last( $path_parts );
		$tmp      = &$options;
		foreach ( $path_parts as $key => $value ) {
			if ( $key === $last_key ) {
				$tmp[ $value ] = $sanitized;
				break;
			}

			/*
			 * Replace anything that is not an array before descending. The walker
			 * takes a reference into each segment, and doing that to a scalar is an
			 * uncatchable fatal during the settings save.
			 */
			if ( ! isset( $tmp[ $value ] ) || ! is_array( $tmp[ $value ] ) ) {
				$tmp[ $value ] = [];
			}

			$tmp = &$tmp[ $value ];
		}
	}
}
