<?php

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) );
}

function register_activation_hook( $file, $callback ) { }

function register_deactivation_hook( $file, $callback ) { }

function register_uninstall_hook( $file, $callback ) { }

function wp_cache_get( $key ) { return false; }

function wp_cache_set( $key, $data ) { return true; }

function wp_cache_delete( $key ) { return true; }

function wp_parse_args( $args, $defaults = '' ) {
	if ( is_object( $args ) ) {
		$r = get_object_vars( $args );
	} elseif ( is_array( $args ) ) {
		$r =& $args;
	} else {
		parse_str( $args, $r );
	}

	if ( is_array( $defaults ) ) {
		return array_merge( $defaults, $r );
	}

	return $r;
}

// Core's implementation, minus the stream wrapper branch.
function path_is_absolute( $path ) {
	if ( realpath( $path ) === $path ) {
		return true;
	}

	if ( strlen( $path ) === 0 || '.' === $path[0] ) {
		return false;
	}

	if ( preg_match( '#^[a-zA-Z]:\\\\#', $path ) ) {
		return true;
	}

	return ( '/' === $path[0] || '\\' === $path[0] );
}

function plugin_basename( $file ) { return dirname( dirname( __DIR__ ) ); }

function __( $text, $domain ) { return $text; }
function esc_attr__( $text, $domain ) { return $text; }
function esc_html__( $text, $domain ) { return $text; }
function _e( $text, $domain ) { echo $text; }
function esc_attr_e( $text, $domain ) { echo $text; }
function esc_html_e( $text, $domain ) { echo $text; }
function load_plugin_textdomain( $domain, $deprecated = false, $plugin_rel_path = false ) { return true; }

if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}

if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 60 * MINUTE_IN_SECONDS );
}

/**
 * In-memory transients, so a cached lookup behaves the way it does in production.
 * Reset between tests with `$GLOBALS['asb_test_transients'] = [];`.
 */
$GLOBALS['asb_test_transients'] = [];

function get_transient( $key ) {
	return $GLOBALS['asb_test_transients'][ $key ] ?? false;
}

function set_transient( $key, $value, $expiration = 0 ) {
	$GLOBALS['asb_test_transients'][ $key ] = $value;

	return true;
}

function delete_transient( $key ) {
	unset( $GLOBALS['asb_test_transients'][ $key ] );

	return true;
}

/**
 * Real, unmodified implementations `WP_HTML_Tag_Processor` itself calls
 * unconditionally from `set_attribute()`, copied from WordPress core rather
 * than stubbed, so attribute writes behave exactly as they do in production.
 * `esc_url()` is deliberately left undefined: it is only reached for URI
 * attributes (href, src, ...), which the honeypot never touches, and leaving
 * it undefined surfaces a clear error if a future test ever does reach it,
 * rather than silently papering over the behaviour with a stub.
 */
function wp_has_noncharacters( string $text ): bool {
	return 1 === preg_match(
		'~
			# U+FDD0-U+FDEF, U+FFFE-U+FFFF
			\xEF(?:\xB7[\x90-\xAF]|\xBF[\xBE\xBF])
			|
			# U+nFFFE/U+nFFFF
			(?:\xF0[\x9F\xAF\xBF]|[\xF1-\xF3][\x8F\x9F\xAF\xBF]|\xF4\x8F)\xBF[\xBE\xBF]
		~x',
		$text
	);
}

function wp_kses_uri_attributes() {
	$uri_attributes = array(
		'action',
		'archive',
		'background',
		'cite',
		'classid',
		'codebase',
		'data',
		'formaction',
		'href',
		'icon',
		'longdesc',
		'manifest',
		'poster',
		'profile',
		'src',
		'usemap',
		'xmlns',
	);

	return apply_filters( 'wp_kses_uri_attributes', $uri_attributes );
}

/*
 * `WP_HTML_Tag_Processor` (available since WordPress 6.2) is a real, vendored
 * copy of WordPress core's own implementation and its dependencies -- not a
 * hand-rolled double -- so that code gated on `class_exists( 'WP_HTML_Tag_Processor' )`
 * is exercised against the real parsing behaviour, including the attribute
 * handling the honeypot stored-XSS fix depends on.
 */
require_once __DIR__ . '/html-api/class-wp-token-map.php';
require_once __DIR__ . '/html-api/html5-named-character-references.php';
require_once __DIR__ . '/html-api/class-wp-html-attribute-token.php';
require_once __DIR__ . '/html-api/class-wp-html-span.php';
require_once __DIR__ . '/html-api/class-wp-html-doctype-info.php';
require_once __DIR__ . '/html-api/class-wp-html-text-replacement.php';
require_once __DIR__ . '/html-api/class-wp-html-decoder.php';
require_once __DIR__ . '/html-api/class-wp-html-tag-processor.php';
