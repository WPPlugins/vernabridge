<?php
/**
 * Translates taxonomy terms.
 *
 * @package Vernabridge
 */

namespace Vernabridge\Engine;

use Vernabridge\Data\Translations;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Term name + description.
 */
class Term_Translator {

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
	 * Source fields.
	 *
	 * @param \WP_Term $term Term.
	 * @return array
	 */
	public static function source_fields( $term ) {
		return array_filter(
			array(
				'name'        => $term->name,
				'description' => $term->description,
			),
			static function ( $v ) {
				return '' !== trim( (string) $v );
			}
		);
	}

	/**
	 * Translates a term.
	 *
	 * @param int    $term_id Term ID.
	 * @param string $lang    Language.
	 * @param bool   $force   Force.
	 * @return array|WP_Error
	 */
	public function translate( $term_id, $lang, $force = false ) {
		$term = get_term( $term_id );
		if ( ! $term || is_wp_error( $term ) ) {
			return new WP_Error( 'vernabridge_missing_term', __( 'The term no longer exists.', 'vernabridge' ) );
		}

		$existing = Translations::for_object( 'term', $term->term_id, $lang );
		$todo     = array();
		foreach ( self::source_fields( $term ) as $field => $text ) {
			$row = isset( $existing[ $field ] ) ? $existing[ $field ] : null;
			if ( ! $force && $row && 'translated' === $row->status && ( $row->source_hash === Translations::hash( $text ) || $row->is_manual ) ) {
				continue;
			}
			$todo[ $field ] = $text;
		}
		if ( ! $todo ) {
			return array( 'fields' => 0 );
		}

		$translated = $this->translator->translate_many( $todo, $lang );
		if ( is_wp_error( $translated ) ) {
			return $translated;
		}
		foreach ( $translated as $field => $value ) {
			Translations::save( 'term', $term->term_id, $field, $lang, $todo[ $field ], trim( Sanitizer::field( $field, $value, false ) ), false );
		}
		return array( 'fields' => count( $todo ) );
	}
}
