<?php
/**
 * Language catalog and current-language state.
 *
 * @package Vernabridge
 */

namespace Vernabridge;

defined( 'ABSPATH' ) || exit;

/**
 * Static helpers for languages.
 */
class Languages {

	/**
	 * Language of the current request.
	 *
	 * @var string|null
	 */
	private static $current = null;

	/**
	 * Supported languages: code => [ english name, native name, locale, flag region, rtl ].
	 *
	 * @return array<string, array>
	 */
	public static function catalog() {
		static $catalog = null;
		if ( null !== $catalog ) {
			return $catalog;
		}

		$raw = array(
			'en'    => array( 'English', 'English', 'en_US', 'us', false ),
			'es'    => array( 'Spanish', 'Español', 'es_ES', 'es', false ),
			'fr'    => array( 'French', 'Français', 'fr_FR', 'fr', false ),
			'de'    => array( 'German', 'Deutsch', 'de_DE', 'de', false ),
			'it'    => array( 'Italian', 'Italiano', 'it_IT', 'it', false ),
			'pt'    => array( 'Portuguese', 'Português', 'pt_PT', 'pt', false ),
			'pt-br' => array( 'Portuguese (Brazil)', 'Português (Brasil)', 'pt_BR', 'br', false ),
			'nl'    => array( 'Dutch', 'Nederlands', 'nl_NL', 'nl', false ),
			'sv'    => array( 'Swedish', 'Svenska', 'sv_SE', 'se', false ),
			'da'    => array( 'Danish', 'Dansk', 'da_DK', 'dk', false ),
			'nb'    => array( 'Norwegian', 'Norsk bokmål', 'nb_NO', 'no', false ),
			'fi'    => array( 'Finnish', 'Suomi', 'fi', 'fi', false ),
			'pl'    => array( 'Polish', 'Polski', 'pl_PL', 'pl', false ),
			'cs'    => array( 'Czech', 'Čeština', 'cs_CZ', 'cz', false ),
			'sk'    => array( 'Slovak', 'Slovenčina', 'sk_SK', 'sk', false ),
			'hu'    => array( 'Hungarian', 'Magyar', 'hu_HU', 'hu', false ),
			'ro'    => array( 'Romanian', 'Română', 'ro_RO', 'ro', false ),
			'bg'    => array( 'Bulgarian', 'Български', 'bg_BG', 'bg', false ),
			'el'    => array( 'Greek', 'Ελληνικά', 'el', 'gr', false ),
			'hr'    => array( 'Croatian', 'Hrvatski', 'hr', 'hr', false ),
			'sr'    => array( 'Serbian', 'Српски', 'sr_RS', 'rs', false ),
			'sl'    => array( 'Slovenian', 'Slovenščina', 'sl_SI', 'si', false ),
			'uk'    => array( 'Ukrainian', 'Українська', 'uk', 'ua', false ),
			'ru'    => array( 'Russian', 'Русский', 'ru_RU', 'ru', false ),
			'tr'    => array( 'Turkish', 'Türkçe', 'tr_TR', 'tr', false ),
			'ar'    => array( 'Arabic', 'العربية', 'ar', 'sa', true ),
			'he'    => array( 'Hebrew', 'עברית', 'he_IL', 'il', true ),
			'fa'    => array( 'Persian', 'فارسی', 'fa_IR', 'ir', true ),
			'ur'    => array( 'Urdu', 'اردو', 'ur', 'pk', true ),
			'hi'    => array( 'Hindi', 'हिन्दी', 'hi_IN', 'in', false ),
			'bn'    => array( 'Bengali', 'বাংলা', 'bn_BD', 'bd', false ),
			'ne'    => array( 'Nepali', 'नेपाली', 'ne_NP', 'np', false ),
			'ta'    => array( 'Tamil', 'தமிழ்', 'ta_IN', 'in', false ),
			'th'    => array( 'Thai', 'ไทย', 'th', 'th', false ),
			'vi'    => array( 'Vietnamese', 'Tiếng Việt', 'vi', 'vn', false ),
			'id'    => array( 'Indonesian', 'Bahasa Indonesia', 'id_ID', 'id', false ),
			'ms'    => array( 'Malay', 'Bahasa Melayu', 'ms_MY', 'my', false ),
			'tl'    => array( 'Filipino', 'Filipino', 'tl', 'ph', false ),
			'zh'    => array( 'Chinese (Simplified)', '简体中文', 'zh_CN', 'cn', false ),
			'zh-tw' => array( 'Chinese (Traditional)', '繁體中文', 'zh_TW', 'tw', false ),
			'ja'    => array( 'Japanese', '日本語', 'ja', 'jp', false ),
			'ko'    => array( 'Korean', '한국어', 'ko_KR', 'kr', false ),
			'sw'    => array( 'Swahili', 'Kiswahili', 'sw', 'ke', false ),
		);

		$catalog = array();
		foreach ( $raw as $code => $row ) {
			$catalog[ $code ] = array(
				'code'   => $code,
				'name'   => $row[0],
				'native' => $row[1],
				'locale' => $row[2],
				'flag'   => self::flag_emoji( $row[3] ),
				'rtl'    => $row[4],
			);
		}

		/**
		 * Filters the language catalog.
		 *
		 * @param array $catalog Languages keyed by code.
		 */
		$catalog = apply_filters( 'vernabridge_language_catalog', $catalog );
		return $catalog;
	}

	/**
	 * Converts a 2-letter region to a flag emoji.
	 *
	 * @param string $region ISO 3166 region code.
	 * @return string
	 */
	private static function flag_emoji( $region ) {
		$region = strtoupper( $region );
		if ( 2 !== strlen( $region ) || ! function_exists( 'mb_chr' ) ) {
			return '';
		}
		return mb_chr( 0x1F1E6 + ord( $region[0] ) - 65, 'UTF-8' ) . mb_chr( 0x1F1E6 + ord( $region[1] ) - 65, 'UTF-8' );
	}

	/**
	 * Single language data.
	 *
	 * @param string $code Code.
	 * @return array|null
	 */
	public static function get( $code ) {
		$catalog = self::catalog();
		return isset( $catalog[ $code ] ) ? $catalog[ $code ] : null;
	}

	/**
	 * English name of a code.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	public static function name( $code ) {
		$lang = self::get( $code );
		return $lang ? $lang['name'] : $code;
	}

	/**
	 * Maps a WordPress locale to a catalog code.
	 *
	 * @param string $locale Locale.
	 * @return string
	 */
	public static function code_from_locale( $locale ) {
		foreach ( self::catalog() as $code => $lang ) {
			if ( $lang['locale'] === $locale ) {
				return $code;
			}
		}
		$short = strtolower( substr( $locale, 0, 2 ) );
		return isset( self::catalog()[ $short ] ) ? $short : '';
	}

	/**
	 * Source language of the site.
	 *
	 * @return string
	 */
	public static function default_language() {
		return (string) Settings::get( 'default_language', 'en' );
	}

	/**
	 * Target languages (excludes default).
	 *
	 * @return string[]
	 */
	public static function targets() {
		return array_values( array_diff( (array) Settings::get( 'languages', array() ), array( self::default_language() ) ) );
	}

	/**
	 * Default + targets.
	 *
	 * @return string[]
	 */
	public static function active() {
		return array_merge( array( self::default_language() ), self::targets() );
	}

	/**
	 * Whether the code is an active target language.
	 *
	 * @param string $code Code.
	 * @return bool
	 */
	public static function is_target( $code ) {
		return in_array( $code, self::targets(), true );
	}

	/**
	 * Current request language.
	 *
	 * @return string
	 */
	public static function current() {
		return null === self::$current ? self::default_language() : self::$current;
	}

	/**
	 * Sets the current language.
	 *
	 * @param string $code Code.
	 */
	public static function set_current( $code ) {
		self::$current = $code;
	}

	/**
	 * Whether the frontend is currently showing a translation.
	 *
	 * @return bool
	 */
	public static function is_translating() {
		return self::current() !== self::default_language() && self::is_target( self::current() );
	}
}
