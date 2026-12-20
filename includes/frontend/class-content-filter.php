<?php
/**
 * Serves translated content on the frontend.
 *
 * @package Vernabridge
 */

namespace Vernabridge\Frontend;

use Vernabridge\Data\Translations;
use Vernabridge\Engine\Post_Translator;
use Vernabridge\Engine\Strings;
use Vernabridge\Languages;
use Vernabridge\Queue\Queue;
use Vernabridge\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Swaps original values for stored translations at render time. When a
 * translation is missing the original is shown and (optionally) a
 * background job is queued — visitors never wait for AI.
 */
class Content_Filter {

	/**
	 * Translatable meta keys, flipped.
	 *
	 * @var array|null
	 */
	private $meta_keys = null;

	/**
	 * Registers hooks once the language is known.
	 */
	public function register() {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		add_action( 'init', array( $this, 'maybe_hook' ), 1 );
	}

	/**
	 * Hooks filters only for translated requests.
	 */
	public function maybe_hook() {
		if ( ! Languages::is_translating() ) {
			return;
		}

		add_filter( 'the_posts', array( $this, 'translate_posts' ), 10, 2 );
		add_filter( 'the_title', array( $this, 'translate_title' ), 10, 2 );
		add_filter( 'single_post_title', array( $this, 'translate_single_title' ), 10, 2 );
		add_filter( 'get_the_excerpt', array( $this, 'translate_excerpt' ), 5, 2 );
		add_filter( 'get_post_metadata', array( $this, 'translate_meta' ), 10, 4 );
		add_filter( 'get_term', array( $this, 'translate_term' ), 10, 2 );

		if ( Settings::get( 'translate_menus' ) ) {
			add_filter( 'wp_nav_menu_objects', array( $this, 'translate_menu_items' ), 5 );
			add_filter( 'render_block_data', array( $this, 'translate_navigation_block' ) );
		}
		if ( Settings::get( 'translate_widgets' ) ) {
			add_filter( 'widget_title', array( $this, 'translate_widget_title' ), 99 );
			add_filter( 'widget_text', array( $this, 'translate_widget_html' ), 99 );
			add_filter( 'widget_block_content', array( $this, 'translate_widget_html' ), 5 );
		}
		add_filter( 'option_blogname', array( Strings::class, 'translate' ) );
		add_filter( 'option_blogdescription', array( Strings::class, 'translate' ) );
	}

	/**
	 * Post types configured for translation.
	 *
	 * @param string $type Post type.
	 * @return bool
	 */
	private function supported( $type ) {
		return in_array( $type, (array) Settings::get( 'post_types', array() ), true );
	}

	/**
	 * Replaces title/content/excerpt on queried posts before the loop runs.
	 *
	 * @param \WP_Post[] $posts Posts.
	 * @param \WP_Query  $query Query.
	 * @return \WP_Post[]
	 */
	public function translate_posts( $posts, $query ) {
		$lang = Languages::current();
		foreach ( $posts as $post ) {
			if ( ! $post instanceof \WP_Post || ! $this->supported( $post->post_type ) ) {
				continue;
			}
			$rows = Translations::for_object( 'post', $post->ID, $lang );
			foreach ( array(
				'title'   => 'post_title',
				'content' => 'post_content',
				'excerpt' => 'post_excerpt',
			) as $field => $prop ) {
				if ( isset( $rows[ $field ] ) && 'pending' !== $rows[ $field ]->status && '' !== $rows[ $field ]->translated ) {
					$value = $rows[ $field ]->translated;
					if ( 'title' === $field ) {
						$value = sanitize_text_field( $value );
					} elseif ( empty( $rows[ $field ]->is_manual ) ) {
						$value = wp_kses_post( $value );
					}
					$post->$prop = $value;
				}
			}
			if ( ! isset( $rows['title'] ) && $query->is_main_query() && $query->is_singular() ) {
				$this->queue_on_visit( 'post', $post->ID );
			}
		}

		if ( $query->is_main_query() && ( $query->is_category() || $query->is_tag() || $query->is_tax() ) ) {
			$term = $query->get_queried_object();
			if ( $term instanceof \WP_Term && in_array( $term->taxonomy, (array) Settings::get( 'taxonomies' ), true ) && ! Translations::for_object( 'term', $term->term_id, $lang ) ) {
				$this->queue_on_visit( 'term', $term->term_id );
			}
		}
		return $posts;
	}

	/**
	 * Queues a translation when a visitor finds missing content.
	 *
	 * @param string $type Type.
	 * @param int    $id   ID.
	 */
	private function queue_on_visit( $type, $id ) {
		if ( Settings::get( 'auto_translate' ) && Settings::get( 'translate_on_visit' ) ) {
			Queue::enqueue( $type, $id, Languages::current(), 1 );
		}
	}

	/**
	 * Translated title by post ID.
	 *
	 * @param string $title   Title.
	 * @param int    $post_id Post ID.
	 * @return string
	 */
	public function translate_title( $title, $post_id = 0 ) {
		if ( ! $post_id ) {
			return $title;
		}
		$type = get_post_type( $post_id );
		if ( ! $type || ! $this->supported( $type ) ) {
			return $title;
		}
		$translated = Translations::get( 'post', $post_id, 'title', Languages::current() );
		return null !== $translated && '' !== $translated ? esc_html( $translated ) : $title;
	}

	/**
	 * Document title for singular views.
	 *
	 * @param string   $title Title.
	 * @param \WP_Post $post  Post.
	 * @return string
	 */
	public function translate_single_title( $title, $post = null ) {
		return $post instanceof \WP_Post ? $this->translate_title( $title, $post->ID ) : $title;
	}

	/**
	 * Excerpt.
	 *
	 * @param string   $excerpt Excerpt.
	 * @param \WP_Post $post    Post.
	 * @return string
	 */
	public function translate_excerpt( $excerpt, $post = null ) {
		if ( ! $post instanceof \WP_Post || '' === $excerpt || ! $this->supported( $post->post_type ) ) {
			return $excerpt;
		}
		$translated = Translations::get( 'post', $post->ID, 'excerpt', Languages::current() );
		return null !== $translated && '' !== $translated ? wp_kses_post( $translated ) : $excerpt;
	}

	/**
	 * Translated post meta values (SEO, custom fields, builder data).
	 *
	 * @param mixed  $value    Short-circuit.
	 * @param int    $post_id  Post ID.
	 * @param string $meta_key Key.
	 * @param bool   $single   Single.
	 * @return mixed
	 */
	public function translate_meta( $value, $post_id, $meta_key, $single ) {
		if ( null !== $value || '' === $meta_key ) {
			return $value;
		}
		if ( null === $this->meta_keys ) {
			$this->meta_keys = array_flip( array_merge( Post_Translator::meta_keys(), array( \Vernabridge\Compat\Elementor::META ) ) );
		}
		if ( ! isset( $this->meta_keys[ $meta_key ] ) ) {
			return $value;
		}
		$translated = Translations::get( 'post', $post_id, 'meta:' . $meta_key, Languages::current() );
		if ( null === $translated || '' === $translated ) {
			return $value;
		}
		// Elementor reads its JSON slashed-agnostic; WordPress returns $value[0] when $single.
		return array( $translated );
	}

	/**
	 * Term name/description.
	 *
	 * @param \WP_Term $term     Term.
	 * @param string   $taxonomy Taxonomy.
	 * @return \WP_Term
	 */
	public function translate_term( $term, $taxonomy ) {
		if ( ! $term instanceof \WP_Term || ! in_array( $taxonomy, (array) Settings::get( 'taxonomies' ), true ) ) {
			return $term;
		}
		$rows = Translations::for_object( 'term', $term->term_id, Languages::current() );
		if ( isset( $rows['name'] ) && '' !== $rows['name']->translated && 'pending' !== $rows['name']->status ) {
			$term->name = sanitize_text_field( $rows['name']->translated );
		}
		if ( isset( $rows['description'] ) && '' !== $rows['description']->translated && 'pending' !== $rows['description']->status ) {
			$term->description = empty( $rows['description']->is_manual ) ? wp_kses_post( $rows['description']->translated ) : $rows['description']->translated;
		}
		return $term;
	}

	/**
	 * Classic menus: labels follow the linked object's translation; custom
	 * labels are interface strings. Internal links are localized.
	 *
	 * @param array $items Menu items.
	 * @return array
	 */
	public function translate_menu_items( $items ) {
		$lang = Languages::current();
		foreach ( $items as $item ) {
			$custom_label = '' !== (string) get_post_field( 'post_title', $item->ID, 'raw' );
			if ( ! $custom_label && 'post_type' === $item->type && $this->supported( $item->object ) ) {
				$t = Translations::get( 'post', (int) $item->object_id, 'title', $lang );
				if ( $t ) {
					$item->title = $t;
				}
			} elseif ( ! $custom_label && 'taxonomy' === $item->type ) {
				$t = Translations::get( 'term', (int) $item->object_id, 'name', $lang );
				if ( $t ) {
					$item->title = $t;
				}
			} else {
				$item->title = Strings::translate( $item->title );
			}
			if ( ! empty( $item->attr_title ) ) {
				$item->attr_title = Strings::translate( $item->attr_title );
			}
			if ( 'custom' === $item->type && ! empty( $item->url ) ) {
				$item->url = Router::localize( $item->url, $lang );
			}
		}
		return $items;
	}

	/**
	 * Block themes: translate navigation link labels.
	 *
	 * @param array $block Parsed block.
	 * @return array
	 */
	public function translate_navigation_block( $block ) {
		if ( ! in_array( $block['blockName'], array( 'core/navigation-link', 'core/navigation-submenu' ), true ) || empty( $block['attrs']['label'] ) ) {
			return $block;
		}
		$attrs = &$block['attrs'];
		$lang  = Languages::current();
		if ( ! empty( $attrs['id'] ) && isset( $attrs['kind'] ) && 'post-type' === $attrs['kind'] ) {
			$t = Translations::get( 'post', (int) $attrs['id'], 'title', $lang );
		} elseif ( ! empty( $attrs['id'] ) && isset( $attrs['kind'] ) && 'taxonomy' === $attrs['kind'] ) {
			$t = Translations::get( 'term', (int) $attrs['id'], 'name', $lang );
		} else {
			$t = null;
		}
		$attrs['label'] = $t ? $t : Strings::translate( $attrs['label'] );
		if ( ! empty( $attrs['url'] ) ) {
			$attrs['url'] = Router::localize( $attrs['url'], $lang );
		}
		return $block;
	}

	/**
	 * Translated widget title, escaped for output.
	 *
	 * @param string $title Widget title.
	 * @return string
	 */
	public function translate_widget_title( $title ) {
		$translated = Strings::translate( $title );
		return $translated !== $title ? esc_html( $translated ) : $title;
	}

	/**
	 * Translated widget HTML, filtered for safe output.
	 *
	 * @param string $html Widget HTML.
	 * @return string
	 */
	public function translate_widget_html( $html ) {
		$translated = Strings::translate( $html );
		return $translated !== $html ? wp_kses_post( $translated ) : $html;
	}
}
