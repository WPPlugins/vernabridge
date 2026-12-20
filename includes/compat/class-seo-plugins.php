<?php
/**
 * Yoast SEO, Rank Math and SEOPress integration.
 *
 * @package Vernabridge
 */

namespace Vernabridge\Compat;

use Vernabridge\Data\Translations;
use Vernabridge\Languages;

defined( 'ABSPATH' ) || exit;

/**
 * SEO meta is translated like any other post meta (see Post_Translator).
 * These plugins render titles from their own caches/indexables, so we also
 * hook their output filters on translated requests.
 */
class Seo_Plugins {

	/**
	 * SEO meta keys of supported plugins.
	 *
	 * @return string[]
	 */
	public static function meta_keys() {
		return array(
			// Yoast SEO.
			'_yoast_wpseo_title',
			'_yoast_wpseo_metadesc',
			'_yoast_wpseo_opengraph-title',
			'_yoast_wpseo_opengraph-description',
			'_yoast_wpseo_twitter-title',
			'_yoast_wpseo_twitter-description',
			// Rank Math.
			'rank_math_title',
			'rank_math_description',
			'rank_math_facebook_title',
			'rank_math_facebook_description',
			'rank_math_twitter_title',
			'rank_math_twitter_description',
			// SEOPress.
			'_seopress_titles_title',
			'_seopress_titles_desc',
			'_seopress_social_fb_title',
			'_seopress_social_fb_desc',
		);
	}

	/**
	 * Registers output filters.
	 */
	public function register() {
		if ( is_admin() ) {
			return;
		}
		$map = array(
			'wpseo_title'                          => array( '_yoast_wpseo_title', 'title' ),
			'wpseo_metadesc'                       => array( '_yoast_wpseo_metadesc', 'excerpt' ),
			'wpseo_opengraph_title'                => array( '_yoast_wpseo_opengraph-title', 'title' ),
			'wpseo_opengraph_desc'                 => array( '_yoast_wpseo_opengraph-description', 'excerpt' ),
			'rank_math/frontend/title'             => array( 'rank_math_title', 'title' ),
			'rank_math/frontend/description'       => array( 'rank_math_description', 'excerpt' ),
			'rank_math/opengraph/facebook/og_title' => array( 'rank_math_facebook_title', 'title' ),
			'seopress_titles_title'                => array( '_seopress_titles_title', 'title' ),
			'seopress_titles_desc'                 => array( '_seopress_titles_desc', 'excerpt' ),
		);
		foreach ( $map as $hook => $fields ) {
			add_filter(
				$hook,
				function ( $value ) use ( $fields ) {
					return $this->filter_value( $value, $fields[0], $fields[1] );
				},
				99
			);
		}

		add_filter( 'wpseo_locale', array( $this, 'locale' ) );
		add_filter( 'rank_math/opengraph/facebook/og_locale', array( $this, 'locale' ) );
		// Let vernabridge print hreflang; Yoast/Rank Math don't, so nothing to disable.
	}

	/**
	 * Replaces a rendered SEO value with its translation.
	 *
	 * @param string $value    Rendered value.
	 * @param string $meta_key Meta key holding the custom value.
	 * @param string $fallback Post field used in templates.
	 * @return string
	 */
	public function filter_value( $value, $meta_key, $fallback ) {
		if ( ! Languages::is_translating() || ! is_string( $value ) || ! is_singular() ) {
			return $value;
		}
		$post_id = get_queried_object_id();
		$lang    = Languages::current();

		$custom = Translations::get( 'post', $post_id, 'meta:' . $meta_key, $lang );
		if ( null !== $custom && '' !== get_post_meta( $post_id, $meta_key, true ) ) {
			// The plugin may have expanded variables; only use the stored value when it has none.
			if ( false === strpos( $custom, '%%' ) && false === strpos( $custom, '%' ) ) {
				return $custom;
			}
		}

		// Template-based value: swap the original title/excerpt for the translated one.
		$post = get_post( $post_id );
		if ( ! $post ) {
			return $value;
		}
		$original   = 'title' === $fallback ? $post->post_title : $post->post_excerpt;
		$translated = Translations::get( 'post', $post_id, $fallback, $lang );
		if ( $translated && '' !== $original ) {
			$value = str_replace( $original, $translated, $value );
		}
		return $value;
	}

	/**
	 * Open Graph locale.
	 *
	 * @param string $locale Locale.
	 * @return string
	 */
	public function locale( $locale ) {
		if ( Languages::is_translating() ) {
			$lang = Languages::get( Languages::current() );
			return $lang ? $lang['locale'] : $locale;
		}
		return $locale;
	}
}
