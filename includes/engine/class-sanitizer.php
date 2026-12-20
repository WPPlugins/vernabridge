<?php
/**
 * One sanitizing policy for every translated value, whether it came from
 * the AI provider or from a manual edit.
 *
 * @package Vernabridge
 */

namespace Vernabridge\Engine;

defined( 'ABSPATH' ) || exit;

/**
 * Field-aware sanitizing of translated values.
 */
class Sanitizer {

	/**
	 * Fields that hold HTML (block markup, rich text).
	 *
	 * @var string[]
	 */
	const HTML_FIELDS = array( 'content', 'excerpt', 'description' );

	/**
	 * Structured fields that are rebuilt from per-leaf translations and
	 * must never be written as a whole by hand.
	 *
	 * @param string $field Field name.
	 * @return bool
	 */
	public static function is_structured( $field ) {
		return 'meta:_elementor_data' === $field;
	}

	/**
	 * Whether raw HTML may be stored. Only a manual edit by a user with
	 * unfiltered_html qualifies (as in core). AI output is never trusted:
	 * nobody wrote it, so it is always filtered.
	 *
	 * @param \WP_Post|null $post   Unused; kept for call-site clarity.
	 * @param bool          $manual Manual edit by the current user.
	 * @return bool
	 */
	public static function allow_raw( $post = null, $manual = false ) {
		unset( $post );
		return $manual && current_user_can( 'unfiltered_html' );
	}

	/**
	 * Sanitizes HTML unless raw HTML is allowed.
	 *
	 * @param string $value     Value.
	 * @param bool   $allow_raw Raw HTML allowed.
	 * @return string
	 */
	public static function html( $value, $allow_raw ) {
		return $allow_raw ? (string) $value : wp_kses_post( (string) $value );
	}

	/**
	 * Sanitizes one field value.
	 *
	 * @param string $field     Field name.
	 * @param string $value     Value.
	 * @param bool   $allow_raw Raw HTML allowed (HTML fields only).
	 * @return string
	 */
	public static function field( $field, $value, $allow_raw ) {
		if ( in_array( $field, self::HTML_FIELDS, true ) ) {
			return self::html( $value, $allow_raw );
		}
		if ( 'title' === $field || 'name' === $field || 0 === strpos( $field, 'meta:' ) ) {
			return sanitize_text_field( $value );
		}
		// Anything else (e.g. interface strings) may carry inline markup.
		return self::html( $value, $allow_raw );
	}
}
