<?php
/**
 * Elementor integration.
 *
 * @package Vernabridge
 */

namespace Vernabridge\Compat;

use Vernabridge\Languages;

defined( 'ABSPATH' ) || exit;

/**
 * Elementor stores layouts as JSON in `_elementor_data`. We translate the
 * human-readable widget settings inside that JSON and serve the translated
 * JSON on translated requests; markup, IDs and styles stay untouched.
 */
class Elementor {

	const META = '_elementor_data';

	/**
	 * Registers hooks.
	 */
	public function register() {
		add_filter( 'vernabridge_post_source_fields', array( $this, 'source_fields' ), 10, 2 );
		add_filter( 'vernabridge_split_field', array( $this, 'split' ), 10, 3 );
		add_filter( 'get_post_metadata', array( $this, 'disable_element_cache' ), 5, 3 );
	}

	/**
	 * Setting keys that hold visible text.
	 *
	 * @return string[]
	 */
	public static function text_keys() {
		return apply_filters(
			'vernabridge_elementor_text_keys',
			array(
				'title',
				'title_text',
				'description_text',
				'editor',
				'text',
				'button_text',
				'heading',
				'sub_heading',
				'caption',
				'description',
				'content',
				'tab_title',
				'tab_content',
				'alert_title',
				'alert_description',
				'testimonial_content',
				'testimonial_name',
				'testimonial_job',
				'inner_text',
				'prefix',
				'suffix',
				'link_text',
				'placeholder',
				'field_label',
				'before_text',
				'highlighted_text',
				'rotating_text',
				'after_text',
				'item_description',
				'price',
				'period',
				'heading_title',
				'sub_title',
				'ribbon_title',
				'footer_additional_info',
				'cta_text',
				'step_title',
				'label',
				'excerpt',
				'acceptance_text',
				'success_message',
				'error_message',
				'required_field_message',
				'invalid_message',
			)
		);
	}

	/**
	 * Adds the Elementor layout as a translatable field.
	 *
	 * @param array    $fields Fields.
	 * @param \WP_Post $post   Post.
	 * @return array
	 */
	public function source_fields( $fields, $post ) {
		if ( 'builder' !== get_post_meta( $post->ID, '_elementor_edit_mode', true ) ) {
			return $fields;
		}
		$data = get_post_meta( $post->ID, self::META, true );
		if ( is_string( $data ) && '' !== $data ) {
			$fields[ 'meta:' . self::META ] = $data;
		}
		return $fields;
	}

	/**
	 * Splits the JSON into text segments and provides an assembler.
	 *
	 * @param array|null $parts Default null.
	 * @param string     $field Field.
	 * @param string     $text  JSON.
	 * @return array|null
	 */
	public function split( $parts, $field, $text ) {
		if ( 'meta:' . self::META !== $field ) {
			return $parts;
		}
		$tree = json_decode( $text, true );
		if ( ! is_array( $tree ) ) {
			return $parts;
		}
		$segments = array();
		$keys     = array_flip( self::text_keys() );
		$this->collect( $tree, '', $keys, $segments );

		return array(
			'segments' => $segments,
			'assemble' => static function ( array $translated ) use ( $tree ) {
				foreach ( $translated as $path => $value ) {
					$ref = &$tree;
					foreach ( explode( '/', $path ) as $step ) {
						if ( ! is_array( $ref ) || ! array_key_exists( $step, $ref ) ) {
							continue 2;
						}
						$ref = &$ref[ $step ];
					}
					$ref = $value;
					unset( $ref );
				}
				return wp_json_encode( $tree );
			},
		);
	}

	/**
	 * Walks Elementor data collecting text settings.
	 *
	 * @param array  $node     Node.
	 * @param string $path     Path.
	 * @param array  $keys     Text keys (flipped).
	 * @param array  $segments Output.
	 */
	private function collect( array $node, $path, array $keys, array &$segments ) {
		foreach ( $node as $key => $value ) {
			$child = '' === $path ? (string) $key : $path . '/' . $key;
			if ( is_array( $value ) ) {
				$this->collect( $value, $child, $keys, $segments );
			} elseif ( is_string( $value ) && isset( $keys[ $key ] ) && false !== strpos( $path, 'settings' ) && preg_match( '/\p{L}/u', wp_strip_all_tags( $value ) ) ) {
				$segments[ $child ] = $value;
			}
		}
	}

	/**
	 * Elementor caches rendered widgets per post; bypass it on translated
	 * requests so the translated layout is rendered.
	 *
	 * @param mixed  $value    Short-circuit value.
	 * @param int    $post_id  Post ID.
	 * @param string $meta_key Key.
	 * @return mixed
	 */
	public function disable_element_cache( $value, $post_id, $meta_key ) {
		if ( '_elementor_element_cache' === $meta_key && Languages::is_translating() ) {
			return array( '' );
		}
		return $value;
	}
}
