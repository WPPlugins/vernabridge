<?php
/**
 * Interface strings: menus, widgets, site title, builder labels.
 *
 * @package Vernabridge
 */

namespace Vernabridge\Engine;

use Vernabridge\Data\Translations;
use Vernabridge\Installer;
use Vernabridge\Languages;
use Vernabridge\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Free-standing strings are identified by the hash of their source text,
 * so one translation is shared wherever the same text appears.
 */
class Strings {

	/**
	 * Loaded translations per language: hash => translated|null.
	 *
	 * @var array
	 */
	private static $loaded = array();

	/**
	 * Strings discovered during this request that need translating.
	 *
	 * @var array lang => [ hash => source ].
	 */
	private static $discovered = array();

	/**
	 * Translates a string for the current language, registering it for
	 * background translation when unknown.
	 *
	 * @param string $text Source.
	 * @return string
	 */
	public static function translate( $text ) {
		if ( ! Languages::is_translating() || ! is_string( $text ) || '' === trim( $text ) ) {
			return $text;
		}
		$lang = Languages::current();
		$map  = self::load( $lang );
		$hash = Translations::hash( $text );

		if ( array_key_exists( $hash, $map ) && null !== $map[ $hash ] ) {
			return $map[ $hash ];
		}

		if ( Settings::get( 'auto_translate' ) && Settings::get( 'translate_on_visit' ) && strlen( $text ) < 20000 ) {
			if ( empty( self::$discovered ) ) {
				add_action( 'shutdown', array( __CLASS__, 'flush_discovered' ) );
			}
			// Known-but-pending strings only need a job; new ones are also stored.
			self::$discovered[ $lang ][ $hash ] = array_key_exists( $hash, $map ) ? null : $text;
		}
		return $text;
	}

	/**
	 * Loads every string translation of a language once per request.
	 *
	 * @param string $lang Language.
	 * @return array
	 */
	private static function load( $lang ) {
		global $wpdb;
		if ( isset( self::$loaded[ $lang ] ) ) {
			return self::$loaded[ $lang ];
		}
		$key = 'strings:' . $lang;
		$map = wp_cache_get( $key, Translations::CACHE_GROUP );
		if ( false === $map ) {
			$table = Installer::table( 'translations' );
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT field, translated, status FROM %i WHERE object_type = 'string' AND language = %s", $table, $lang ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$map   = array();
			foreach ( (array) $rows as $row ) {
				$map[ $row->field ] = ( 'pending' === $row->status || '' === $row->translated ) ? null : $row->translated;
			}
			wp_cache_set( $key, $map, Translations::CACHE_GROUP, HOUR_IN_SECONDS );
		}
		self::$loaded[ $lang ] = $map;
		return $map;
	}

	/**
	 * Clears the string cache of a language.
	 *
	 * @param string $lang Language.
	 */
	public static function forget( $lang ) {
		unset( self::$loaded[ $lang ] );
		wp_cache_delete( 'strings:' . $lang, Translations::CACHE_GROUP );
	}

	/**
	 * Persists newly discovered strings as pending and queues a job.
	 */
	public static function flush_discovered() {
		foreach ( self::$discovered as $lang => $strings ) {
			foreach ( $strings as $text ) {
				if ( null !== $text ) {
					Translations::save( 'string', 0, Translations::hash( $text ), $lang, $text, null );
				}
			}
			self::forget( $lang );
			\Vernabridge\Queue\Queue::enqueue( 'strings', 0, $lang, 20 );
		}
		self::$discovered = array();
	}

	/**
	 * Background job: translates a batch of pending strings.
	 *
	 * @param string $lang Language.
	 * @return array|\WP_Error [ translated => n, remaining => n ].
	 */
	public static function process_pending( $lang ) {
		$pending = Translations::pending_strings( $lang, 80 );
		if ( ! $pending ) {
			return array(
				'translated' => 0,
				'remaining'  => 0,
			);
		}
		$translated = ( new Translator() )->translate_many( $pending, $lang );
		if ( is_wp_error( $translated ) ) {
			return $translated;
		}
		foreach ( $translated as $hash => $value ) {
			Translations::save( 'string', 0, $hash, $lang, $pending[ $hash ], Sanitizer::html( $value, false ) );
		}
		self::forget( $lang );
		$counts = Translations::pending_string_counts();
		return array(
			'translated' => count( $translated ),
			'remaining'  => isset( $counts[ $lang ] ) ? (int) $counts[ $lang ] : 0,
		);
	}
}
