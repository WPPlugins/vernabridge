<?php
/**
 * Keeps translations in sync with source edits.
 *
 * @package Vernabridge
 */

namespace Vernabridge\Engine;

use Vernabridge\Data\Translations;
use Vernabridge\Languages;
use Vernabridge\Queue\Queue;
use Vernabridge\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Marks translations outdated when the original changes and, with
 * automatic translation on, queues a refresh.
 */
class Change_Tracker {

	/**
	 * Registers hooks.
	 */
	public function register() {
		add_action( 'wp_after_insert_post', array( $this, 'post_saved' ), 20, 2 );
		add_action( 'deleted_post', array( $this, 'post_deleted' ) );
		add_action( 'edited_term', array( $this, 'term_saved' ), 20, 1 );
		add_action( 'created_term', array( $this, 'term_saved' ), 20, 1 );
		add_action( 'delete_term', array( $this, 'term_deleted' ) );
	}

	/**
	 * Post types under translation.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		return (array) Settings::get( 'post_types', array() );
	}

	/**
	 * After a post is saved.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 */
	public function post_saved( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! in_array( $post->post_type, self::post_types(), true ) ) {
			return;
		}

		$hashes = array_map( array( Translations::class, 'hash' ), Post_Translator::source_fields( $post ) );
		Translations::mark_outdated( 'post', $post_id, $hashes );

		if ( 'publish' === $post->post_status && Settings::get( 'auto_translate' ) ) {
			foreach ( Languages::targets() as $lang ) {
				if ( $this->needs_work( 'post', $post_id, $lang, $hashes ) ) {
					Queue::enqueue( 'post', $post_id, $lang, 5 );
				}
			}
		}
	}

	/**
	 * Whether any field is missing or outdated for a language.
	 *
	 * @param string $type   Type.
	 * @param int    $id     ID.
	 * @param string $lang   Language.
	 * @param array  $hashes field => hash.
	 * @return bool
	 */
	private function needs_work( $type, $id, $lang, array $hashes ) {
		$rows = Translations::for_object( $type, $id, $lang );
		foreach ( $hashes as $field => $hash ) {
			if ( ! isset( $rows[ $field ] ) ) {
				return true;
			}
			if ( ! $rows[ $field ]->is_manual && $rows[ $field ]->source_hash !== $hash ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Post deleted.
	 *
	 * @param int $post_id Post ID.
	 */
	public function post_deleted( $post_id ) {
		Translations::delete_object( 'post', $post_id );
	}

	/**
	 * Term created or edited.
	 *
	 * @param int $term_id Term ID.
	 */
	public function term_saved( $term_id ) {
		$term = get_term( $term_id );
		if ( ! $term || is_wp_error( $term ) || ! in_array( $term->taxonomy, (array) Settings::get( 'taxonomies', array() ), true ) ) {
			return;
		}
		$hashes = array_map( array( Translations::class, 'hash' ), Term_Translator::source_fields( $term ) );
		Translations::mark_outdated( 'term', $term_id, $hashes );
		if ( Settings::get( 'auto_translate' ) ) {
			foreach ( Languages::targets() as $lang ) {
				if ( $this->needs_work( 'term', $term_id, $lang, $hashes ) ) {
					Queue::enqueue( 'term', $term_id, $lang, 8 );
				}
			}
		}
	}

	/**
	 * Term deleted.
	 *
	 * @param int $term_id Term ID.
	 */
	public function term_deleted( $term_id ) {
		Translations::delete_object( 'term', $term_id );
	}
}
