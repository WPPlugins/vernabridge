<?php
/**
 * Settings storage.
 *
 * @package Vernabridge
 */

namespace Vernabridge;

defined( 'ABSPATH' ) || exit;

/**
 * Typed accessor around a single autoloaded option.
 */
class Settings {

	const OPTION = 'vernabridge_settings';

	/**
	 * Request-level cache.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		$locale  = get_locale();
		$default = Languages::code_from_locale( $locale );

		return array(
			'enabled'            => true,
			'default_language'   => $default ? $default : 'en',
			'languages'          => array(),
			'auto_translate'     => true,
			'translate_on_visit' => true,
			'post_types'         => array( 'post', 'page' ),
			'taxonomies'         => array( 'category', 'post_tag' ),
			'translate_menus'    => true,
			'translate_widgets'  => true,
			'translate_seo'      => true,
			'meta_keys'          => array(),
			'tone'               => 'natural',
			'model'              => '',
			'glossary'           => '',
			'context'            => '',
			'batch_size'         => 5,
			'max_attempts'       => 3,
			'switcher_floating'  => true,
			'switcher_position'  => 'bottom-right',
			'switcher_style'     => 'dropdown',
			'switcher_flags'     => true,
			'switcher_names'     => 'native',
			'switcher_in_menu'   => '',
			'url_mode'           => 'directory',
			'hreflang'           => true,
		);
	}

	/**
	 * Writes defaults when missing.
	 */
	public static function ensure_defaults() {
		if ( false === get_option( self::OPTION ) ) {
			add_option( self::OPTION, self::defaults() );
		}
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
		}
		return self::$cache;
	}

	/**
	 * Single setting.
	 *
	 * @param string $key     Key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Sanitizes and persists a partial update.
	 *
	 * @param array $input Raw values.
	 * @return array Saved settings.
	 */
	public static function update( array $input ) {
		$current  = self::all();
		$defaults = self::defaults();
		$catalog  = Languages::catalog();

		foreach ( $input as $key => $value ) {
			if ( ! array_key_exists( $key, $defaults ) ) {
				continue;
			}
			switch ( $key ) {
				case 'default_language':
					$value = sanitize_key( $value );
					if ( ! isset( $catalog[ $value ] ) ) {
						continue 2;
					}
					break;
				case 'languages':
					$value = array_values(
						array_unique(
							array_filter(
								array_map( 'sanitize_key', (array) $value ),
								static function ( $code ) use ( $catalog ) {
									return isset( $catalog[ $code ] );
								}
							)
						)
					);
					break;
				case 'post_types':
					$value = array_values( array_filter( array_map( 'sanitize_key', (array) $value ), 'post_type_exists' ) );
					break;
				case 'taxonomies':
					$value = array_values( array_filter( array_map( 'sanitize_key', (array) $value ), 'taxonomy_exists' ) );
					break;
				case 'meta_keys':
					if ( is_string( $value ) ) {
						$value = preg_split( '/[\s,]+/', $value );
					}
					$value = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', (array) $value ) ) ) );
					break;
				case 'glossary':
				case 'context':
					$value = sanitize_textarea_field( $value );
					break;
				case 'batch_size':
					$value = max( 1, min( 25, absint( $value ) ) );
					break;
				case 'max_attempts':
					$value = max( 1, min( 10, absint( $value ) ) );
					break;
				case 'tone':
					$value = in_array( $value, array( 'natural', 'formal', 'informal', 'literal' ), true ) ? $value : 'natural';
					break;
				case 'switcher_position':
					$value = in_array( $value, array( 'bottom-right', 'bottom-left' ), true ) ? $value : 'bottom-right';
					break;
				case 'switcher_style':
					$value = in_array( $value, array( 'dropdown', 'list', 'pills' ), true ) ? $value : 'dropdown';
					break;
				case 'switcher_names':
					$value = in_array( $value, array( 'native', 'english', 'code', 'none' ), true ) ? $value : 'native';
					break;
				case 'model':
					$value = preg_replace( '/[^A-Za-z0-9._\/:-]/', '', (string) $value );
					break;
				case 'switcher_in_menu':
					$value = sanitize_key( $value );
					break;
				case 'url_mode':
					$value = in_array( $value, array( 'directory', 'query' ), true ) ? $value : 'directory';
					break;
				default:
					$value = (bool) $value;
			}
			$current[ $key ] = $value;
		}

		// The default language is never a target language.
		$current['languages'] = array_values( array_diff( $current['languages'], array( $current['default_language'] ) ) );

		update_option( self::OPTION, $current );
		self::$cache = null;
		return self::all();
	}

	/**
	 * Clears the request cache (tests, after external updates).
	 */
	public static function flush() {
		self::$cache = null;
	}
}
