<?php
/**
 * Language-aware URLs.
 *
 * @package Vernabridge
 */

namespace Vernabridge\Frontend;

use Vernabridge\Languages;
use Vernabridge\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Directory mode: https://site.com/es/about/ serves "about" in Spanish.
 * Query mode:     https://site.com/about/?lang=es.
 *
 * The language prefix is stripped from REQUEST_URI before WordPress parses
 * the request, so no rewrite rules are needed and every permalink keeps
 * working. Outgoing links are localized through the home_url filter.
 */
class Router {

	/**
	 * Request URI without the language prefix.
	 *
	 * @var string
	 */
	private static $request_uri = '';

	/**
	 * Runs at plugin load, before parse_request.
	 */
	public static function early_boot() {
		self::$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';

		if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) || ! Settings::get( 'enabled' ) ) {
			return;
		}
		$targets = Languages::targets();
		if ( ! $targets ) {
			return;
		}

		if ( 'query' === Settings::get( 'url_mode' ) ) {
			$lang = isset( $_GET['lang'] ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( in_array( $lang, $targets, true ) ) {
				Languages::set_current( $lang );
			}
			return;
		}

		$home_path = wp_parse_url( get_option( 'home' ), PHP_URL_PATH );
		$home_path = trailingslashit( $home_path ? $home_path : '/' );
		$uri       = self::$request_uri;

		if ( 0 !== strpos( $uri, $home_path ) ) {
			return;
		}
		$relative = substr( $uri, strlen( $home_path ) );
		if ( ! preg_match( '#^([a-z]{2}(?:-[a-z]{2})?)(/|\?|$)#', $relative, $m ) || ! in_array( $m[1], $targets, true ) ) {
			return;
		}

		Languages::set_current( $m[1] );
		$rest = substr( $relative, strlen( $m[1] ) );
		$rest = ltrim( $rest, '/' );

		self::$request_uri      = $home_path . $rest;
		$_SERVER['REQUEST_URI'] = self::$request_uri;
	}

	/**
	 * Registers runtime hooks.
	 */
	public function register() {
		if ( is_admin() ) {
			return;
		}
		add_filter( 'home_url', array( $this, 'filter_home_url' ), 20, 2 );
		add_filter( 'locale', array( $this, 'filter_locale' ) );
		add_filter( 'redirect_canonical', array( $this, 'filter_redirect_canonical' ) );
		add_filter( 'language_attributes', array( $this, 'filter_language_attributes' ) );
		add_action( 'send_headers', array( $this, 'send_headers' ) );
	}

	/**
	 * Localizes generated URLs.
	 *
	 * @param string $url  URL.
	 * @param string $path Requested path.
	 * @return string
	 */
	public function filter_home_url( $url, $path = '' ) {
		if ( ! Languages::is_translating() ) {
			return $url;
		}
		return self::localize( $url, Languages::current() );
	}

	/**
	 * Builds a URL in a given language.
	 *
	 * @param string $url  Absolute URL on this site.
	 * @param string $lang Language.
	 * @return string
	 */
	public static function localize( $url, $lang ) {
		$home   = untrailingslashit( get_option( 'home' ) );
		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		if ( $scheme ) {
			$home = set_url_scheme( $home, $scheme );
		}
		if ( 0 !== strpos( $url, $home ) ) {
			return $url;
		}
		$rest = (string) substr( $url, strlen( $home ) );

		// Never localize backend, REST or asset URLs.
		if ( preg_match( '#^/(wp-admin|wp-json|wp-content|wp-includes|wp-login\.php|xmlrpc\.php|wp-cron\.php|[^?\#]+\.(php|xml|txt|js|css|json|jpe?g|png|gif|webp|svg|ico|pdf|zip))#i', $rest ) ) {
			return $url;
		}

		$default = Languages::default_language();

		if ( 'query' === Settings::get( 'url_mode' ) ) {
			$url = remove_query_arg( 'lang', $url );
			return $lang === $default ? $url : add_query_arg( 'lang', $lang, $url );
		}

		$targets = Languages::targets();
		if ( $targets ) {
			$pattern = '#^/(' . implode( '|', array_map( 'preg_quote', $targets ) ) . ')(?=/|\?|\#|$)#';
			$rest    = preg_replace( $pattern, '', $rest );
		}
		if ( $lang !== $default ) {
			$rest = '/' . $lang . ( '' === $rest ? '/' : ( '/' === $rest[0] ? $rest : '/' . $rest ) );
		}
		return $home . $rest;
	}

	/**
	 * The current page in another language.
	 *
	 * @param string $lang Language.
	 * @return string
	 */
	public static function current_url( $lang ) {
		$home      = untrailingslashit( get_option( 'home' ) );
		$home_path = (string) wp_parse_url( $home, PHP_URL_PATH );
		$uri       = self::$request_uri ? self::$request_uri : '/';
		if ( '' !== $home_path && 0 === strpos( $uri, $home_path ) ) {
			$uri = substr( $uri, strlen( $home_path ) );
		}
		$url = set_url_scheme( $home . '/' . ltrim( $uri, '/' ) );
		$url = remove_query_arg( array( 'lang' ), $url );
		return self::localize( $url, $lang );
	}

	/**
	 * Switches WordPress locale so theme/plugin strings follow the language.
	 *
	 * @param string $locale Locale.
	 * @return string
	 */
	public function filter_locale( $locale ) {
		if ( Languages::is_translating() ) {
			$lang = Languages::get( Languages::current() );
			if ( $lang ) {
				return $lang['locale'];
			}
		}
		return $locale;
	}

	/**
	 * Canonical redirects compare against the un-prefixed request; skip them
	 * on translated URLs to avoid redirect loops.
	 *
	 * @param string|false $redirect Redirect URL.
	 * @return string|false
	 */
	public function filter_redirect_canonical( $redirect ) {
		return Languages::is_translating() ? false : $redirect;
	}

	/**
	 * Adds dir="rtl" for right-to-left languages even without a language pack.
	 *
	 * @param string $output Attributes.
	 * @return string
	 */
	public function filter_language_attributes( $output ) {
		$lang = Languages::get( Languages::current() );
		if ( Languages::is_translating() && $lang ) {
			$output = preg_replace( '/lang="[^"]*"/', 'lang="' . esc_attr( str_replace( '_', '-', $lang['locale'] ) ) . '"', $output );
			if ( $lang['rtl'] && false === strpos( $output, 'dir=' ) ) {
				$output .= ' dir="rtl"';
			}
		}
		return $output;
	}

	/**
	 * Content-Language header + cache variation.
	 */
	public function send_headers() {
		if ( ! headers_sent() ) {
			header( 'Content-Language: ' . Languages::current() );
		}
	}
}
