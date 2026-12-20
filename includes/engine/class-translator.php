<?php
/**
 * Segment translator with caching and chunking.
 *
 * @package Vernabridge
 */

namespace Vernabridge\Engine;

use Vernabridge\AI\AI_Adapter;
use Vernabridge\Installer;
use Vernabridge\Languages;
use Vernabridge\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Translates arbitrary key => text maps:
 * - identical source strings are served from a persistent memory (cache table),
 *   so the same menu label or button text is only ever paid for once;
 * - uncached segments are grouped into request-sized chunks;
 * - responses are validated so broken HTML or lost block markup is rejected.
 */
class Translator {

	/** Max characters of source text per AI request. */
	const CHUNK_CHARS = 6000;

	/** Max segments per AI request. */
	const CHUNK_KEYS = 40;

	/**
	 * AI adapter.
	 *
	 * @var AI_Adapter
	 */
	private $ai;

	/**
	 * Constructor.
	 *
	 * @param AI_Adapter|null $ai Adapter.
	 */
	public function __construct( $ai = null ) {
		$this->ai = $ai ? $ai : new AI_Adapter();
	}

	/**
	 * Translates many segments.
	 *
	 * @param array<string, string> $segments Key => text.
	 * @param string                $target   Target language.
	 * @return array<string, string>|WP_Error
	 */
	public function translate_many( array $segments, $target ) {
		$source  = Languages::default_language();
		$result  = array();
		$pending = array();

		foreach ( $segments as $key => $text ) {
			$text = (string) $text;
			if ( ! $this->needs_translation( $text ) ) {
				$result[ $key ] = $text;
				continue;
			}
			$cached = $this->cache_get( $text, $target );
			if ( null !== $cached ) {
				$result[ $key ] = $cached;
				continue;
			}
			$pending[ $key ] = $text;
		}

		foreach ( $this->chunk( $pending ) as $chunk ) {
			// Use short numeric keys on the wire: cheaper and avoids exotic key escaping.
			$wire = array();
			$map  = array();
			$i    = 0;
			foreach ( $chunk as $key => $text ) {
				$wire[ 's' . $i ] = $text;
				$map[ 's' . $i ]  = $key;
				++$i;
			}

			$translated = $this->ai->translate( $wire, $target, $source );
			if ( is_wp_error( $translated ) ) {
				return $translated;
			}

			foreach ( $translated as $wire_key => $text ) {
				$original = $wire[ $wire_key ];
				$valid    = $this->validate( $original, $text );
				if ( is_wp_error( $valid ) ) {
					return $valid;
				}
				$this->cache_set( $original, $target, $text );
				$result[ $map[ $wire_key ] ] = $text;
			}
		}

		// Keep caller's key order.
		$ordered = array();
		foreach ( array_keys( $segments ) as $key ) {
			$ordered[ $key ] = $result[ $key ];
		}
		return $ordered;
	}

	/**
	 * Whether a text has anything translatable.
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	private function needs_translation( $text ) {
		$plain = trim( wp_strip_all_tags( preg_replace( '/<!--.*?-->/s', '', $text ) ) );
		return '' !== $plain && (bool) preg_match( '/\p{L}/u', $plain );
	}

	/**
	 * Groups segments into AI-request sized chunks. Oversized single segments
	 * get their own chunk (callers pre-split long content).
	 *
	 * @param array $segments Segments.
	 * @return array[]
	 */
	private function chunk( array $segments ) {
		$chunks = array();
		$cur    = array();
		$size   = 0;
		foreach ( $segments as $key => $text ) {
			$len = strlen( $text );
			if ( $cur && ( $size + $len > self::CHUNK_CHARS || count( $cur ) >= self::CHUNK_KEYS ) ) {
				$chunks[] = $cur;
				$cur      = array();
				$size     = 0;
			}
			$cur[ $key ] = $text;
			$size       += $len;
		}
		if ( $cur ) {
			$chunks[] = $cur;
		}
		return $chunks;
	}

	/**
	 * Rejects translations that damaged markup.
	 *
	 * @param string $source     Source.
	 * @param string $translated Translation.
	 * @return true|WP_Error
	 */
	private function validate( $source, $translated ) {
		if ( '' === trim( $translated ) ) {
			return new WP_Error( 'vernabridge_empty', __( 'The AI returned an empty translation.', 'vernabridge' ) );
		}
		if ( substr_count( $source, '<!-- wp:' ) !== substr_count( $translated, '<!-- wp:' )
			|| substr_count( $source, '<!-- /wp:' ) !== substr_count( $translated, '<!-- /wp:' ) ) {
			return new WP_Error( 'vernabridge_blocks_damaged', __( 'The translation altered block structure and was rejected.', 'vernabridge' ) );
		}
		$tags_in  = preg_match_all( '/<[a-z][^>]*>/i', $source );
		$tags_out = preg_match_all( '/<[a-z][^>]*>/i', $translated );
		if ( $tags_in > 0 && abs( $tags_in - $tags_out ) > max( 2, (int) ( $tags_in * 0.1 ) ) ) {
			return new WP_Error( 'vernabridge_html_damaged', __( 'The translation altered HTML structure and was rejected.', 'vernabridge' ) );
		}
		return true;
	}

	/**
	 * Cache key for a source text + language + settings that affect output.
	 *
	 * @param string $text   Text.
	 * @param string $target Language.
	 * @return string
	 */
	private function cache_key( $text, $target ) {
		return md5( $target . '|' . Settings::get( 'tone' ) . '|' . md5( (string) Settings::get( 'glossary' ) ) . '|' . $text );
	}

	/**
	 * Cache lookup.
	 *
	 * @param string $text   Text.
	 * @param string $target Language.
	 * @return string|null
	 */
	private function cache_get( $text, $target ) {
		global $wpdb;
		$table = Installer::table( 'cache' );
		$hash  = $this->cache_key( $text, $target );
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT translated FROM %i WHERE hash = %s", $table, $hash ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( null !== $value ) {
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET hits = hits + 1 WHERE hash = %s", $table, $hash ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return $value;
	}

	/**
	 * Cache write.
	 *
	 * @param string $text       Source.
	 * @param string $target     Language.
	 * @param string $translated Translation.
	 */
	private function cache_set( $text, $target, $translated ) {
		global $wpdb;
		$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Installer::table( 'cache' ),
			array(
				'hash'       => $this->cache_key( $text, $target ),
				'language'   => $target,
				'translated' => $translated,
				'hits'       => 0,
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%d', '%s' )
		);
	}

	/**
	 * Empties the translation memory.
	 */
	public static function clear_cache() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', Installer::table( 'cache' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Splits long HTML / block content into top-level pieces no larger than
	 * the chunk budget, so each AI call stays small and blocks stay intact.
	 *
	 * @param string $content Content.
	 * @return string[]
	 */
	public static function split_content( $content ) {
		if ( strlen( $content ) <= self::CHUNK_CHARS ) {
			return array( $content );
		}

		if ( has_blocks( $content ) ) {
			$pieces = array();
			foreach ( parse_blocks( $content ) as $block ) {
				$pieces[] = null === $block['blockName'] ? $block['innerHTML'] : serialize_block( $block );
			}
		} else {
			$pieces = preg_split( '/(?<=\n\n)/', $content );
		}

		$parts = array();
		$cur   = '';
		foreach ( $pieces as $piece ) {
			if ( '' !== $cur && strlen( $cur ) + strlen( $piece ) > self::CHUNK_CHARS ) {
				$parts[] = $cur;
				$cur     = '';
			}
			$cur .= $piece;
		}
		if ( '' !== $cur ) {
			$parts[] = $cur;
		}

		// Guarantee lossless reassembly; otherwise translate as one piece.
		return implode( '', $parts ) === $content ? $parts : array( $content );
	}
}
