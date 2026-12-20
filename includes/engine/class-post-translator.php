<?php
/**
 * Translates posts of any type.
 *
 * @package Vernabridge
 */

namespace Vernabridge\Engine;

use Vernabridge\Data\Translations;
use Vernabridge\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Extracts translatable fields from a post, translates what is missing or
 * outdated, and stores the result. The original post is never modified.
 */
class Post_Translator {

	/**
	 * Translator.
	 *
	 * @var Translator
	 */
	private $translator;

	/**
	 * Constructor.
	 *
	 * @param Translator|null $translator Translator.
	 */
	public function __construct( $translator = null ) {
		$this->translator = $translator ? $translator : new Translator();
	}

	/**
	 * Meta keys translated for every post (SEO + user configured).
	 *
	 * @return string[]
	 */
	public static function meta_keys() {
		$keys = (array) Settings::get( 'meta_keys', array() );
		if ( Settings::get( 'translate_seo' ) ) {
			$keys = array_merge( $keys, \Vernabridge\Compat\Seo_Plugins::meta_keys() );
		}
		/**
		 * Filters post meta keys whose (string) values are translated.
		 *
		 * @param string[] $keys Meta keys.
		 */
		return array_values( array_unique( apply_filters( 'vernabridge_translatable_meta_keys', $keys ) ) );
	}

	/**
	 * Source fields of a post: field => text.
	 *
	 * @param \WP_Post $post Post.
	 * @return array<string, string>
	 */
	public static function source_fields( $post ) {
		$fields = array(
			'title'   => $post->post_title,
			'content' => $post->post_content,
			'excerpt' => $post->post_excerpt,
		);
		foreach ( self::meta_keys() as $key ) {
			$value = get_post_meta( $post->ID, $key, true );
			if ( is_string( $value ) && '' !== trim( $value ) ) {
				$fields[ 'meta:' . $key ] = $value;
			}
		}

		/**
		 * Filters the translatable fields of a post. Values must be strings.
		 * Integrations (Elementor) add their own fields here.
		 *
		 * @param array    $fields Field => source text.
		 * @param \WP_Post $post   Post.
		 */
		$fields = apply_filters( 'vernabridge_post_source_fields', $fields, $post );
		return array_filter(
			$fields,
			static function ( $value ) {
				return is_string( $value ) && '' !== trim( $value );
			}
		);
	}

	/**
	 * Translates a post into one language.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $lang    Language.
	 * @param bool   $force   Re-translate up-to-date and manual fields too.
	 * @return array|WP_Error Summary: [ fields => n ].
	 */
	public function translate( $post_id, $lang, $force = false ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'vernabridge_missing_post', __( 'The content no longer exists.', 'vernabridge' ) );
		}

		$fields   = self::source_fields( $post );
		$existing = Translations::for_object( 'post', $post->ID, $lang );
		$todo     = array();

		foreach ( $fields as $field => $text ) {
			$row = isset( $existing[ $field ] ) ? $existing[ $field ] : null;
			if ( ! $force && $row && 'translated' === $row->status && ( $row->source_hash === Translations::hash( $text ) || $row->is_manual ) ) {
				continue;
			}
			$todo[ $field ] = $text;
		}

		if ( ! $todo ) {
			return array( 'fields' => 0 );
		}

		// Expand into segments; complex fields (JSON builders) can provide their own.
		$segments  = array();
		$assembler = array();
		foreach ( $todo as $field => $text ) {
			/**
			 * Lets integrations split a structured field into text segments.
			 * Return null to use default handling.
			 *
			 * @param array|null $parts  [ 'segments' => [ key => text ], 'assemble' => callable( array $translated ): string ].
			 * @param string     $field  Field name.
			 * @param string     $text   Source.
			 * @param \WP_Post   $post   Post.
			 */
			$custom = apply_filters( 'vernabridge_split_field', null, $field, $text, $post );
			if ( is_array( $custom ) && isset( $custom['segments'], $custom['assemble'] ) ) {
				foreach ( $custom['segments'] as $k => $v ) {
					$segments[ $field . '#' . $k ] = $v;
				}
				$assembler[ $field ] = $custom;
				continue;
			}
			$parts = 'content' === $field ? Translator::split_content( $text ) : array( $text );
			foreach ( $parts as $i => $part ) {
				$segments[ $field . '#' . $i ] = $part;
			}
		}

		$translated = $this->translator->translate_many( $segments, $lang );
		if ( is_wp_error( $translated ) ) {
			return $translated;
		}

		// Regroup segments per field.
		$grouped = array();
		foreach ( $translated as $key => $text ) {
			list( $field, $part ) = explode( '#', $key, 2 );
			$grouped[ $field ][ $part ] = $text;
		}

		foreach ( $todo as $field => $source ) {
			$parts = isset( $grouped[ $field ] ) ? $grouped[ $field ] : array();
			$raw   = Sanitizer::allow_raw( $post );
			if ( isset( $assembler[ $field ] ) ) {
				// Structured data (Elementor JSON): sanitize each translated leaf, then rebuild.
				foreach ( $parts as $k => $part ) {
					$parts[ $k ] = Sanitizer::html( $part, $raw );
				}
				$value = call_user_func( $assembler[ $field ]['assemble'], $parts );
			} else {
				$value = Sanitizer::field( $field, implode( '', $parts ), $raw );
			}
			if ( 'title' === $field || 0 === strpos( $field, 'meta:' ) ) {
				$value = trim( $value );
			}
			Translations::save( 'post', $post->ID, $field, $lang, $source, $value, false );
		}

		/**
		 * Fires after a post translation was stored.
		 *
		 * @param int    $post_id Post ID.
		 * @param string $lang    Language.
		 * @param array  $fields  Translated field names.
		 */
		do_action( 'vernabridge_post_translated', $post->ID, $lang, array_keys( $todo ) );

		return array( 'fields' => count( $todo ) );
	}
}
