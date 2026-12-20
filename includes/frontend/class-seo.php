<?php
/**
 * hreflang alternates.
 *
 * @package Vernabridge
 */

namespace Vernabridge\Frontend;

use Vernabridge\Languages;
use Vernabridge\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Tells search engines about every language version of a page.
 */
class Seo {

	/**
	 * Registers hooks.
	 */
	public function register() {
		if ( ! is_admin() ) {
			add_action( 'wp_head', array( $this, 'hreflang' ), 2 );
		}
	}

	/**
	 * Prints <link rel="alternate" hreflang>.
	 */
	public function hreflang() {
		if ( ! Settings::get( 'hreflang' ) || is_404() || is_search() || ! Languages::targets() ) {
			return;
		}
		foreach ( Languages::active() as $code ) {
			$lang = Languages::get( $code );
			printf(
				'<link rel="alternate" hreflang="%1$s" href="%2$s" />' . "\n",
				esc_attr( str_replace( '_', '-', $lang ? $lang['locale'] : $code ) ),
				esc_url( Router::current_url( $code ) )
			);
		}
		printf( '<link rel="alternate" hreflang="x-default" href="%s" />' . "\n", esc_url( Router::current_url( Languages::default_language() ) ) );
	}
}
