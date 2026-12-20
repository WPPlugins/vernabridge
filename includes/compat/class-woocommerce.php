<?php
/**
 * WooCommerce integration.
 *
 * @package Vernabridge
 */

namespace Vernabridge\Compat;

use Vernabridge\Data\Translations;
use Vernabridge\Languages;

defined( 'ABSPATH' ) || exit;

/**
 * Products are posts (type "product"), so the engine translates them like
 * any post. WooCommerce reads product data through its own objects, so we
 * hook its getters on translated requests.
 */
class Woocommerce {

	/**
	 * Registers hooks.
	 */
	public function register() {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		add_filter( 'woocommerce_product_get_name', array( $this, 'name' ), 10, 2 );
		add_filter( 'woocommerce_product_variation_get_name', array( $this, 'name' ), 10, 2 );
		add_filter( 'woocommerce_product_get_description', array( $this, 'description' ), 10, 2 );
		add_filter( 'woocommerce_product_get_short_description', array( $this, 'short_description' ), 10, 2 );
		add_filter( 'woocommerce_product_title', array( $this, 'name' ), 10, 2 );
	}

	/**
	 * Generic field lookup.
	 *
	 * @param string $value   Value.
	 * @param object $product Product.
	 * @param string $field   Field.
	 * @return string
	 */
	private function field( $value, $product, $field ) {
		if ( ! Languages::is_translating() || ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
			return $value;
		}
		$id = $product->get_id();
		if ( 'title' === $field && method_exists( $product, 'get_parent_id' ) && $product->get_parent_id() && 'product_variation' === get_post_type( $id ) ) {
			$parent_title = Translations::get( 'post', $product->get_parent_id(), 'title', Languages::current() );
			$original     = get_the_title( $product->get_parent_id() );
			return $parent_title ? str_replace( $original, $parent_title, $value ) : $value;
		}
		$translated = Translations::get( 'post', $id, $field, Languages::current() );
		return null !== $translated ? $translated : $value;
	}

	/**
	 * Product name.
	 *
	 * @param string $value   Value.
	 * @param object $product Product.
	 * @return string
	 */
	public function name( $value, $product = null ) {
		return $this->field( $value, $product, 'title' );
	}

	/**
	 * Description.
	 *
	 * @param string $value   Value.
	 * @param object $product Product.
	 * @return string
	 */
	public function description( $value, $product ) {
		return $this->field( $value, $product, 'content' );
	}

	/**
	 * Short description.
	 *
	 * @param string $value   Value.
	 * @param object $product Product.
	 * @return string
	 */
	public function short_description( $value, $product ) {
		return $this->field( $value, $product, 'excerpt' );
	}
}
