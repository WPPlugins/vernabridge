<?php
/**
 * Language switcher: shortcode, block, menu item, floating widget.
 *
 * @package Vernabridge
 */

namespace Vernabridge\Frontend;

use Vernabridge\Languages;
use Vernabridge\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Renders accessible, theme-friendly language switchers.
 */
class Switcher {

	/**
	 * Registers hooks.
	 */
	public function register() {
		add_shortcode( 'vernabridge_switcher', array( $this, 'shortcode' ) );
		add_action( 'init', array( $this, 'register_block' ) );

		if ( is_admin() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_footer', array( $this, 'floating' ) );
		add_filter( 'wp_nav_menu_items', array( $this, 'menu_item' ), 10, 2 );
	}

	/**
	 * Frontend assets (tiny, no dependencies).
	 */
	public function assets() {
		if ( ! Languages::targets() ) {
			return;
		}
		wp_enqueue_style( 'vernabridge-switcher', VERNABRIDGE_URL . 'assets/css/switcher.css', array(), vernabridge_asset_version( 'assets/css/switcher.css' ) );
		wp_enqueue_script( 'vernabridge-switcher', VERNABRIDGE_URL . 'assets/js/switcher.js', array(), vernabridge_asset_version( 'assets/js/switcher.js' ), array( 'strategy' => 'defer' ) );
	}

	/**
	 * Language items for the current page.
	 *
	 * @return array
	 */
	public static function items() {
		$items   = array();
		$current = Languages::current();
		foreach ( Languages::active() as $code ) {
			$lang = Languages::get( $code );
			if ( ! $lang ) {
				continue;
			}
			$items[] = array(
				'code'    => $code,
				'name'    => $lang['name'],
				'native'  => $lang['native'],
				'flag'    => $lang['flag'],
				'locale'  => $lang['locale'],
				'url'     => Router::current_url( $code ),
				'current' => $code === $current,
			);
		}
		/**
		 * Filters switcher items.
		 *
		 * @param array $items Items.
		 */
		return apply_filters( 'vernabridge_switcher_items', $items );
	}

	/**
	 * Label for an item.
	 *
	 * @param array  $item  Item.
	 * @param string $names native|english|code|none.
	 * @param bool   $flags Show flags.
	 * @return string HTML.
	 */
	private static function label( $item, $names, $flags ) {
		$html = '';
		if ( $flags && $item['flag'] ) {
			$html .= '<span class="vb-switcher__flag" aria-hidden="true">' . esc_html( $item['flag'] ) . '</span>';
		}
		$text = array(
			'native'  => $item['native'],
			'english' => $item['name'],
			'code'    => strtoupper( $item['code'] ),
			'none'    => '',
		);
		$label = isset( $text[ $names ] ) ? $text[ $names ] : $item['native'];
		if ( '' !== $label ) {
			$html .= '<span class="vb-switcher__name">' . esc_html( $label ) . '</span>';
		} else {
			$html .= '<span class="screen-reader-text">' . esc_html( $item['native'] ) . '</span>';
		}
		return $html;
	}

	/**
	 * Renders a switcher.
	 *
	 * @param array $args style (dropdown|list|pills), flags, names, class.
	 * @return string
	 */
	public static function render( $args = array() ) {
		if ( ! Languages::targets() ) {
			return '';
		}
		$args  = wp_parse_args(
			$args,
			array(
				'style' => Settings::get( 'switcher_style', 'dropdown' ),
				'flags' => Settings::get( 'switcher_flags', true ),
				'names' => Settings::get( 'switcher_names', 'native' ),
				'class' => '',
			)
		);
		$flags = filter_var( $args['flags'], FILTER_VALIDATE_BOOLEAN );
		$style = in_array( $args['style'], array( 'dropdown', 'list', 'pills' ), true ) ? $args['style'] : 'dropdown';
		$items = self::items();

		$current = null;
		foreach ( $items as $item ) {
			if ( $item['current'] ) {
				$current = $item;
			}
		}

		$classes = 'vb-switcher vb-switcher--' . $style . ( $args['class'] ? ' ' . $args['class'] : '' );
		$list    = '';
		foreach ( $items as $item ) {
			$list .= sprintf(
				'<li class="vb-switcher__item%1$s"><a class="vb-switcher__link" href="%2$s" hreflang="%3$s" lang="%3$s"%4$s>%5$s</a></li>',
				$item['current'] ? ' is-current' : '',
				esc_url( $item['url'] ),
				esc_attr( $item['code'] ),
				$item['current'] ? ' aria-current="true"' : '',
				self::label( $item, $args['names'], $flags )
			);
		}

		if ( 'dropdown' === $style && $current ) {
			return sprintf(
				'<div class="%1$s"><details class="vb-switcher__details"><summary class="vb-switcher__toggle" aria-label="%2$s">%3$s<svg class="vb-switcher__chevron" width="10" height="10" viewBox="0 0 10 10" aria-hidden="true"><path d="M2 3.5 5 6.5 8 3.5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></summary><ul class="vb-switcher__menu">%4$s</ul></details></div>',
				esc_attr( $classes ),
				esc_attr__( 'Choose language', 'vernabridge' ),
				self::label( $current, $args['names'], $flags ),
				$list
			);
		}

		return sprintf(
			'<nav class="%1$s" aria-label="%2$s"><ul class="vb-switcher__list">%3$s</ul></nav>',
			esc_attr( $classes ),
			esc_attr__( 'Languages', 'vernabridge' ),
			$list
		);
	}

	/**
	 * [vernabridge_switcher style="list" flags="yes" names="code"].
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		$html = self::render( (array) $atts );
		// Block-level wrapper so theme content-width layouts position it like other content.
		return '' === $html ? '' : '<div class="vb-switcher-wrap">' . $html . '</div>';
	}

	/**
	 * Dynamic block rendered on the server.
	 */
	public function register_block() {
		wp_register_script(
			'vernabridge-switcher-block',
			VERNABRIDGE_URL . 'assets/js/switcher-block.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ),
			vernabridge_asset_version( 'assets/js/switcher-block.js' ),
			true
		);
		register_block_type(
			'vernabridge/language-switcher',
			array(
				'api_version'     => 3,
				'title'           => __( 'Language Switcher', 'vernabridge' ),
				'category'        => 'widgets',
				'icon'            => 'translation',
				'editor_script'   => 'vernabridge-switcher-block',
				'style'           => 'vernabridge-switcher-style',
				'attributes'      => array(
					'style' => array(
						'type'    => 'string',
						'default' => 'dropdown',
					),
					'flags' => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'names' => array(
						'type'    => 'string',
						'default' => 'native',
					),
				),
				'supports'        => array(
					'align'   => array( 'left', 'center', 'right' ),
					'spacing' => array( 'margin' => true ),
				),
				'render_callback' => static function ( $attrs ) {
					$html = self::render( $attrs );
					if ( '' === $html ) {
						return '';
					}
					// Standard block wrapper so theme layouts (content width, alignment) apply.
					return '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
				},
			)
		);
		wp_register_style( 'vernabridge-switcher-style', VERNABRIDGE_URL . 'assets/css/switcher.css', array(), vernabridge_asset_version( 'assets/css/switcher.css' ) );
	}

	/**
	 * Floating switcher in the footer.
	 */
	public function floating() {
		if ( ! Settings::get( 'switcher_floating' ) || ! Languages::targets() ) {
			return;
		}
		$position = Settings::get( 'switcher_position', 'bottom-right' );
		echo '<div class="vb-floating vb-floating--' . esc_attr( $position ) . '">' . self::render( array( 'style' => 'dropdown' ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render() escapes.
	}

	/**
	 * Appends the switcher to a chosen menu location.
	 *
	 * @param string $items Menu HTML.
	 * @param object $args  Menu args.
	 * @return string
	 */
	public function menu_item( $items, $args ) {
		$location = Settings::get( 'switcher_in_menu' );
		if ( ! $location || empty( $args->theme_location ) || $args->theme_location !== $location ) {
			return $items;
		}
		return $items . '<li class="menu-item vb-menu-switcher">' . self::render( array( 'style' => 'dropdown' ) ) . '</li>';
	}
}
