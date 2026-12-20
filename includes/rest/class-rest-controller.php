<?php
/**
 * REST API for the admin app.
 *
 * @package Vernabridge
 */

namespace Vernabridge\Rest;

use Vernabridge\AI\AI_Adapter;
use Vernabridge\Data\Activity;
use Vernabridge\Data\Translations;
use Vernabridge\Engine\Post_Translator;
use Vernabridge\Engine\Sanitizer;
use Vernabridge\Engine\Strings;
use Vernabridge\Engine\Term_Translator;
use Vernabridge\Engine\Translator;
use Vernabridge\Languages;
use Vernabridge\Queue\Queue;
use Vernabridge\Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Namespace vernabridge/v1. Every route checks capabilities; the REST nonce
 * (X-WP-Nonce, sent by wp.apiFetch) protects against CSRF.
 */
class Rest_Controller {

	const NS = 'vernabridge/v1';

	/**
	 * Registers hooks.
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Admin capability check.
	 *
	 * @return bool
	 */
	public function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Content editors may translate what they can edit.
	 *
	 * @return bool
	 */
	public function can_edit() {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Route table.
	 */
	public function routes() {
		$manage = array( $this, 'can_manage' );
		$edit   = array( $this, 'can_edit' );

		register_rest_route( self::NS, '/overview', array( 'methods' => 'GET', 'callback' => array( $this, 'overview' ), 'permission_callback' => $manage ) );
		register_rest_route(
			self::NS,
			'/settings',
			array(
				array( 'methods' => 'GET', 'callback' => array( $this, 'get_settings' ), 'permission_callback' => $manage ),
				array( 'methods' => 'POST', 'callback' => array( $this, 'save_settings' ), 'permission_callback' => $manage ),
			)
		);
		register_rest_route(
			self::NS,
			'/content',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'content' ),
				'permission_callback' => $edit,
				'args'                => array(
					'kind'     => array( 'type' => 'string', 'default' => 'post' ),
					'type'     => array( 'type' => 'string', 'default' => '' ),
					'search'   => array( 'type' => 'string', 'default' => '' ),
					'status'   => array( 'type' => 'string', 'default' => '' ),
					'language' => array( 'type' => 'string', 'default' => '' ),
					'page'     => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ),
					'per_page' => array( 'type' => 'integer', 'default' => 20, 'minimum' => 1, 'maximum' => 100 ),
					'include'  => array( 'type' => 'integer', 'default' => 0 ),
				),
			)
		);
		register_rest_route( self::NS, '/translate', array( 'methods' => 'POST', 'callback' => array( $this, 'translate' ), 'permission_callback' => $edit ) );
		register_rest_route( self::NS, '/translate-all', array( 'methods' => 'POST', 'callback' => array( $this, 'translate_all' ), 'permission_callback' => $manage ) );
		register_rest_route(
			self::NS,
			'/item/(?P<kind>post|term)/(?P<id>\d+)',
			array(
				array( 'methods' => 'GET', 'callback' => array( $this, 'get_item' ), 'permission_callback' => array( $this, 'can_edit_item' ) ),
				array( 'methods' => 'POST', 'callback' => array( $this, 'save_item' ), 'permission_callback' => array( $this, 'can_edit_item' ) ),
				array( 'methods' => 'DELETE', 'callback' => array( $this, 'delete_item' ), 'permission_callback' => array( $this, 'can_edit_item' ) ),
			)
		);
		register_rest_route( self::NS, '/queue/run', array( 'methods' => 'POST', 'callback' => array( $this, 'run_queue' ), 'permission_callback' => $edit ) );
		register_rest_route( self::NS, '/queue/retry', array( 'methods' => 'POST', 'callback' => array( $this, 'retry' ), 'permission_callback' => $manage ) );
		register_rest_route( self::NS, '/queue/clear', array( 'methods' => 'POST', 'callback' => array( $this, 'clear' ), 'permission_callback' => $manage ) );
		register_rest_route( self::NS, '/activity', array( 'methods' => 'GET', 'callback' => array( $this, 'activity' ), 'permission_callback' => $manage ) );
		register_rest_route(
			self::NS,
			'/strings',
			array(
				array( 'methods' => 'GET', 'callback' => array( $this, 'get_strings' ), 'permission_callback' => $manage ),
				array( 'methods' => 'POST', 'callback' => array( $this, 'save_string' ), 'permission_callback' => $manage ),
			)
		);
		register_rest_route( self::NS, '/ai/status', array( 'methods' => 'POST', 'callback' => array( $this, 'ai_status' ), 'permission_callback' => $edit ) );
		register_rest_route( self::NS, '/ai/test', array( 'methods' => 'POST', 'callback' => array( $this, 'ai_test' ), 'permission_callback' => $manage ) );
		register_rest_route( self::NS, '/cache/clear', array( 'methods' => 'POST', 'callback' => array( $this, 'clear_cache' ), 'permission_callback' => $manage ) );
	}

	/**
	 * Per-object capability.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public function can_edit_item( WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( 'term' === $request['kind'] ) {
			return current_user_can( 'edit_term', $id );
		}
		return current_user_can( 'edit_post', $id );
	}

	/**
	 * Language payload for the UI.
	 *
	 * @return array
	 */
	private function languages_payload() {
		$out = array();
		foreach ( Languages::catalog() as $code => $lang ) {
			$out[] = array(
				'code'   => $code,
				'name'   => $lang['name'],
				'native' => $lang['native'],
				'flag'   => $lang['flag'],
				'rtl'    => (bool) $lang['rtl'],
			);
		}
		return $out;
	}

	/**
	 * Dashboard data.
	 *
	 * @return array
	 */
	public function overview() {
		global $wpdb;
		$post_types = (array) Settings::get( 'post_types' );
		$total      = 0;
		$by_type    = array();
		foreach ( $post_types as $type ) {
			$count            = wp_count_posts( $type );
			$n                = isset( $count->publish ) ? (int) $count->publish : 0;
			$by_type[ $type ] = $n;
			$total           += $n;
		}

		$coverage_rows = Translations::coverage_counts( 'post' );
		$coverage      = array();
		foreach ( Languages::targets() as $code ) {
			$row        = isset( $coverage_rows[ $code ] ) ? $coverage_rows[ $code ] : array( 'objects' => 0, 'outdated' => 0 );
			$done       = min( $total, $row['objects'] );
			$coverage[] = array(
				'code'       => $code,
				'translated' => $done,
				'outdated'   => $row['outdated'],
				'total'      => $total,
				'percent'    => $total ? (int) floor( ( $done - $row['outdated'] ) / $total * 100 ) : 0,
			);
		}

		$cache_table = \Vernabridge\Installer::table( 'cache' );
		$memory      = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS entries, COALESCE(SUM(hits),0) AS hits FROM %i", $cache_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// Outstanding tasks: actionable items, most important first.
		$tasks  = array();
		$status = AI_Adapter::status();
		if ( ! $status['ready'] ) {
			$tasks[] = array( 'id' => 'ai', 'severity' => 'critical', 'title' => __( 'Connect an AI provider', 'vernabridge' ), 'text' => $status['message'], 'action' => 'connectors' );
		}
		if ( ! Languages::targets() ) {
			$tasks[] = array( 'id' => 'languages', 'severity' => 'critical', 'title' => __( 'Add your first language', 'vernabridge' ), 'text' => __( 'Choose which languages your visitors can read the site in.', 'vernabridge' ), 'action' => 'languages' );
		}
		$queue = Queue::counts();
		if ( $queue['failed'] ) {
			/* translators: %d: failed jobs */
			$tasks[] = array( 'id' => 'failed', 'severity' => 'warning', 'title' => sprintf( _n( '%d translation failed', '%d translations failed', $queue['failed'], 'vernabridge' ), $queue['failed'] ), 'text' => __( 'Review the errors and retry.', 'vernabridge' ), 'action' => 'retry' );
		}
		$outdated = array_sum( wp_list_pluck( $coverage, 'outdated' ) );
		if ( $outdated ) {
			/* translators: %d: outdated translations */
			$tasks[] = array( 'id' => 'outdated', 'severity' => 'info', 'title' => sprintf( _n( '%d translation is out of date', '%d translations are out of date', $outdated, 'vernabridge' ), $outdated ), 'text' => __( 'The original changed after it was translated.', 'vernabridge' ), 'action' => 'content-outdated' );
		}
		$missing = 0;
		foreach ( $coverage as $c ) {
			$missing += max( 0, $c['total'] - $c['translated'] );
		}
		if ( $missing && Languages::targets() ) {
			/* translators: %d: missing translations */
			$tasks[] = array( 'id' => 'missing', 'severity' => 'info', 'title' => sprintf( _n( '%d translation missing', '%d translations missing', $missing, 'vernabridge' ), $missing ), 'text' => __( 'Translate everything in one click — it runs in the background.', 'vernabridge' ), 'action' => 'translate-all' );
		}

		return array(
			'ai'       => $status,
			'settings' => array(
				'default_language' => Languages::default_language(),
				'languages'        => Languages::targets(),
				'auto_translate'   => (bool) Settings::get( 'auto_translate' ),
			),
			'stats'    => array(
				'content'       => $total,
				'by_type'       => $by_type,
				'languages'     => count( Languages::targets() ),
				'strings'       => Translations::total_strings(),
				'memory'        => (int) $memory->entries,
				'memory_hits'   => (int) $memory->hits,
			),
			'coverage' => $coverage,
			'queue'    => $queue,
			'failed'   => Queue::failed( 5 ),
			'tasks'    => $tasks,
			'activity' => Activity::query( array( 'limit' => 8 ) )['items'],
		);
	}

	/**
	 * Settings + choices for the UI.
	 *
	 * @return array
	 */
	public function get_settings() {
		$post_types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt ) {
			if ( 'attachment' === $pt->name ) {
				continue;
			}
			$post_types[] = array( 'value' => $pt->name, 'label' => $pt->labels->name );
		}
		$taxonomies = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
			if ( 'post_format' === $tax->name ) {
				continue;
			}
			$taxonomies[] = array( 'value' => $tax->name, 'label' => $tax->labels->name );
		}
		$menus = array();
		foreach ( get_registered_nav_menus() as $loc => $label ) {
			$menus[] = array( 'value' => $loc, 'label' => $label );
		}

		return array(
			'settings' => Settings::all(),
			'choices'  => array(
				'languages'  => $this->languages_payload(),
				'post_types' => $post_types,
				'taxonomies' => $taxonomies,
				'menus'      => $menus,
				'models'     => AI_Adapter::available_models(),
				'model_used' => (string) get_option( AI_Adapter::WORKING_MODEL, '' ),
			),
		);
	}

	/**
	 * Saves settings; queues work for newly added languages.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	public function save_settings( WP_REST_Request $request ) {
		$before = Languages::targets();
		$input  = (array) $request->get_json_params();
		Settings::update( $input );
		$after = Languages::targets();
		$added = array_diff( $after, $before );

		foreach ( $added as $code ) {
			Activity::log( 'language_added', '', 0, $code, sprintf( /* translators: %s: language */ __( '%s added', 'vernabridge' ), Languages::name( $code ) ), 'info' );
		}
		foreach ( array_diff( $before, $after ) as $code ) {
			Activity::log( 'language_removed', '', 0, $code, sprintf( /* translators: %s: language */ __( '%s removed — existing translations were kept', 'vernabridge' ), Languages::name( $code ) ), 'info' );
		}
		if ( isset( $input['model'] ) ) {
			delete_transient( AI_Adapter::BAD_MODELS );
		}
		if ( isset( $input['tone'] ) || isset( $input['glossary'] ) ) {
			delete_transient( AI_Adapter::STATUS_TRANSIENT );
		}

		return $this->get_settings();
	}

	/**
	 * Content list (posts or terms) with translation status per language.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	public function content( WP_REST_Request $request ) {
		$langs  = Languages::targets();
		$filter = sanitize_key( $request['status'] );
		$lang_f = sanitize_key( $request['language'] );
		$page   = (int) $request['page'];
		$per    = (int) $request['per_page'];

		if ( 'term' === $request['kind'] ) {
			return $this->content_terms( $request, $langs, $page, $per );
		}

		// Only post types the current user may edit at all.
		$types = array_values(
			array_filter(
				(array) Settings::get( 'post_types' ),
				static function ( $pt ) {
					$obj = get_post_type_object( $pt );
					return $obj && current_user_can( $obj->cap->edit_posts );
				}
			)
		);
		if ( ! $types ) {
			return array(
				'items' => array(),
				'total' => 0,
				'pages' => 0,
			);
		}
		$type = sanitize_key( $request['type'] );
		if ( $type && in_array( $type, $types, true ) ) {
			$types = array( $type );
		}
		// Per-type capabilities; with several types the strictest one wins.
		$others  = true;
		$private = true;
		foreach ( $types as $pt ) {
			$cap     = get_post_type_object( $pt )->cap;
			$others  = $others && current_user_can( $cap->edit_others_posts );
			$private = $private && current_user_can( $cap->read_private_posts );
		}
		$statuses = array( 'publish', 'draft', 'future', 'pending' );
		if ( $private ) {
			$statuses[] = 'private';
		}
		$args = array(
			'post_type'              => $types,
			'post_status'            => $statuses,
			's'                      => sanitize_text_field( $request['search'] ),
			'posts_per_page'         => $per,
			'paged'                  => $page,
			'orderby'                => 'modified',
			'order'                  => 'DESC',
			'no_found_rows'          => false,
			'update_post_meta_cache' => false,
		);

		// Authors and contributors only see their own content, like the core posts list.
		if ( ! $others ) {
			$args['author'] = get_current_user_id();
		}

		if ( (int) $request['include'] ) {
			$include = (int) $request['include'];
			$args['post__in'] = current_user_can( 'edit_post', $include ) ? array( $include ) : array( 0 );
		}

		// Status filters: read per-language title rows once, then decide in PHP.
		if ( $filter && $langs ) {
			global $wpdb;
			$t     = \Vernabridge\Installer::table( 'translations' );
			$check = $lang_f && in_array( $lang_f, $langs, true ) ? array( $lang_f ) : $langs;
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT object_id, language, status FROM %i WHERE object_type = %s AND field = %s", $t, 'post', 'title' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

			$have     = array();
			$outdated = array();
			foreach ( (array) $rows as $row ) {
				if ( ! in_array( $row->language, $check, true ) ) {
					continue;
				}
				$have[ (int) $row->object_id ][ $row->language ] = true;
				if ( 'outdated' === $row->status ) {
					$outdated[ (int) $row->object_id ] = true;
				}
			}
			// Outdated content fields also count, not just the title.
			$stale = $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT object_id, language FROM %i WHERE object_type = %s AND status = %s", $t, 'post', 'outdated' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( (array) $stale as $row ) {
				if ( in_array( $row->language, $check, true ) ) {
					$outdated[ (int) $row->object_id ] = true;
				}
			}
			$complete = array();
			foreach ( $have as $id => $langs_done ) {
				if ( count( $langs_done ) === count( $check ) ) {
					$complete[] = $id;
				}
			}

			if ( 'translated' === $filter ) {
				$ids = array_diff( $complete, array_keys( $outdated ) );
			} elseif ( 'outdated' === $filter ) {
				$ids = array_keys( $outdated );
			} else {
				// Missing: every matching item that is not complete in the checked languages.
				$missing_args = array(
					'post_type'   => $args['post_type'],
					'post_status' => $args['post_status'],
					's'           => $args['s'],
					'numberposts' => -1,
					'fields'      => 'ids',
				);
				if ( isset( $args['author'] ) ) {
					$missing_args['author'] = $args['author'];
				}
				$all = get_posts( $missing_args );
				$ids = array_diff( array_map( 'intval', $all ), $complete );
			}
			$args['post__in'] = $ids ? array_values( $ids ) : array( 0 );
		}

		$query = new \WP_Query( $args );
		$ids   = wp_list_pluck( $query->posts, 'ID' );
		$stat  = Translations::statuses( 'post', $ids );
		$jobs  = Queue::active_for( 'post', $ids );

		$items = array();
		foreach ( $query->posts as $post ) {
			$pt      = get_post_type_object( $post->post_type );
			$items[] = array(
				'id'        => $post->ID,
				'kind'      => 'post',
				'title'     => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
				'type'      => $post->post_type,
				'typeLabel' => $pt ? $pt->labels->singular_name : $post->post_type,
				'status'    => $post->post_status,
				'modified'  => \Vernabridge\Data\Activity::iso( $post->post_modified_gmt ),
				'edit'      => get_edit_post_link( $post->ID, 'raw' ),
				'view'      => get_permalink( $post ),
				'words'     => str_word_count( wp_strip_all_tags( $post->post_content ) ),
				'languages' => $this->language_states( $langs, isset( $stat[ $post->ID ] ) ? $stat[ $post->ID ] : array(), isset( $jobs[ $post->ID ] ) ? $jobs[ $post->ID ] : array() ),
			);
		}

		return array(
			'items' => $items,
			'total' => (int) $query->found_posts,
			'pages' => (int) $query->max_num_pages,
		);
	}

	/**
	 * Terms list.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param array           $langs   Languages.
	 * @param int             $page    Page.
	 * @param int             $per     Per page.
	 * @return array
	 */
	private function content_terms( WP_REST_Request $request, array $langs, $page, $per ) {
		$taxes = array_values(
			array_filter(
				(array) Settings::get( 'taxonomies' ),
				static function ( $tax ) {
					$obj = get_taxonomy( $tax );
					return $obj && current_user_can( $obj->cap->edit_terms );
				}
			)
		);
		$type  = sanitize_key( $request['type'] );
		if ( ! $taxes ) {
			return array( 'items' => array(), 'total' => 0, 'pages' => 0 );
		}
		$args  = array(
			'taxonomy'   => $type && in_array( $type, $taxes, true ) ? $type : $taxes,
			'hide_empty' => false,
			'search'     => sanitize_text_field( $request['search'] ),
		);
		$total = (int) wp_count_terms( $args );
		$terms = get_terms( $args + array( 'number' => $per, 'offset' => ( $page - 1 ) * $per ) );
		$terms = is_wp_error( $terms ) ? array() : $terms;
		$ids   = wp_list_pluck( $terms, 'term_id' );
		$stat  = Translations::statuses( 'term', $ids );
		$jobs  = Queue::active_for( 'term', $ids );
		$items = array();
		foreach ( $terms as $term ) {
			$tax     = get_taxonomy( $term->taxonomy );
			$items[] = array(
				'id'        => $term->term_id,
				'kind'      => 'term',
				'title'     => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
				'type'      => $term->taxonomy,
				'typeLabel' => $tax ? $tax->labels->singular_name : $term->taxonomy,
				'status'    => 'publish',
				'modified'  => null,
				'edit'      => get_edit_term_link( $term->term_id, $term->taxonomy ),
				'view'      => get_term_link( $term ),
				'words'     => str_word_count( $term->name . ' ' . $term->description ),
				'languages' => $this->language_states( $langs, isset( $stat[ $term->term_id ] ) ? $stat[ $term->term_id ] : array(), isset( $jobs[ $term->term_id ] ) ? $jobs[ $term->term_id ] : array() ),
			);
		}
		return array(
			'items' => $items,
			'total' => $total,
			'pages' => (int) ceil( $total / $per ),
		);
	}

	/**
	 * Merges stored + job state into a UI status per language.
	 *
	 * @param array $langs Languages.
	 * @param array $stat  Stored statuses.
	 * @param array $jobs  Active jobs.
	 * @return array
	 */
	private function language_states( array $langs, array $stat, array $jobs ) {
		$out = array();
		foreach ( $langs as $code ) {
			$state = isset( $stat[ $code ] ) ? $stat[ $code ]['status'] : 'missing';
			$error = null;
			if ( isset( $jobs[ $code ] ) ) {
				if ( 'failed' === $jobs[ $code ]['status'] ) {
					$state = 'failed';
					$error = $jobs[ $code ]['error'];
				} else {
					$state = $jobs[ $code ]['status'];
				}
			}
			$out[ $code ] = array(
				'state'  => $state,
				'manual' => isset( $stat[ $code ] ) && $stat[ $code ]['manual'],
				'error'  => $error,
			);
		}
		return $out;
	}

	/**
	 * Queues selected items.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function translate( WP_REST_Request $request ) {
		$items = (array) $request['items'];
		$langs = $this->requested_languages( $request['languages'] );
		$force = (bool) $request['force'];
		$count = 0;

		foreach ( $items as $item ) {
			$kind = isset( $item['kind'] ) && 'term' === $item['kind'] ? 'term' : 'post';
			$id   = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
			if ( ! $id || ( 'post' === $kind && ! current_user_can( 'edit_post', $id ) ) || ( 'term' === $kind && ! current_user_can( 'edit_term', $id ) ) ) {
				continue;
			}
			foreach ( $langs as $lang ) {
				if ( Queue::enqueue( $kind, $id, $lang, 3, $force ) ) {
					++$count;
				}
			}
		}

		// Translate a single item right away so the editor sees results instantly.
		if ( (bool) $request['now'] ) {
			Queue::run( 25 );
		}

		return array(
			'queued' => $count,
			'queue'  => Queue::counts(),
		);
	}

	/**
	 * Queues the whole site.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	public function translate_all( WP_REST_Request $request ) {
		$langs = $this->requested_languages( $request['languages'] );
		$force = (bool) $request['force'];
		$count = 0;

		$posts = get_posts(
			array(
				'post_type'        => (array) Settings::get( 'post_types' ),
				'post_status'      => 'publish',
				'numberposts'      => -1,
				'fields'           => 'ids',
			)
		);
		$count += Queue::enqueue_many( 'post', $posts, $langs, $force );

		$taxes = (array) Settings::get( 'taxonomies' );
		if ( $taxes ) {
			$terms  = get_terms( array( 'taxonomy' => $taxes, 'hide_empty' => false, 'fields' => 'ids' ) );
			$count += is_wp_error( $terms ) ? 0 : Queue::enqueue_many( 'term', $terms, $langs, $force );
		}

		Activity::log( 'bulk', '', 0, implode( ',', $langs ), sprintf( /* translators: %d: jobs */ __( 'Site translation started — %d jobs queued', 'vernabridge' ), $count ), 'info' );

		return array(
			'queued' => $count,
			'queue'  => Queue::counts(),
		);
	}

	/**
	 * Validates requested languages, defaulting to all targets.
	 *
	 * @param mixed $requested Requested.
	 * @return string[]
	 */
	private function requested_languages( $requested ) {
		$targets = Languages::targets();
		if ( empty( $requested ) ) {
			return $targets;
		}
		return array_values( array_intersect( array_map( 'sanitize_key', (array) $requested ), $targets ) );
	}

	/**
	 * Source + translations of one item for the editor.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function get_item( WP_REST_Request $request ) {
		$kind = $request['kind'];
		$id   = (int) $request['id'];
		$lang = sanitize_key( $request['language'] );
		if ( ! Languages::is_target( $lang ) ) {
			return new WP_Error( 'vernabridge_language', __( 'Choose an active language.', 'vernabridge' ), array( 'status' => 400 ) );
		}

		if ( 'term' === $kind ) {
			$obj = get_term( $id );
			if ( ! $obj || is_wp_error( $obj ) ) {
				return new WP_Error( 'vernabridge_not_found', __( 'Not found.', 'vernabridge' ), array( 'status' => 404 ) );
			}
			$fields = Term_Translator::source_fields( $obj );
			$title  = $obj->name;
		} else {
			$obj = get_post( $id );
			if ( ! $obj ) {
				return new WP_Error( 'vernabridge_not_found', __( 'Not found.', 'vernabridge' ), array( 'status' => 404 ) );
			}
			$fields = Post_Translator::source_fields( $obj );
			unset( $fields[ 'meta:' . \Vernabridge\Compat\Elementor::META ] ); // Structured; translated automatically only.
			$title = $obj->post_title;
		}

		$rows = Translations::for_object( $kind, $id, $lang );
		$out  = array();
		foreach ( $fields as $field => $source ) {
			$row   = isset( $rows[ $field ] ) ? $rows[ $field ] : null;
			$out[] = array(
				'field'      => $field,
				'label'      => $this->field_label( $field ),
				'multiline'  => in_array( $field, array( 'content', 'description', 'excerpt' ), true ) || strlen( $source ) > 120,
				'source'     => $source,
				'translated' => $row ? $row->translated : '',
				'status'     => $row ? ( $row->source_hash !== Translations::hash( $source ) && 'translated' === $row->status ? 'outdated' : $row->status ) : 'missing',
				'manual'     => $row ? (bool) $row->is_manual : false,
			);
		}

		return array(
			'id'       => $id,
			'kind'     => $kind,
			'title'    => html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ),
			'language' => $lang,
			'rtl'      => (bool) Languages::get( $lang )['rtl'],
			'view'     => 'post' === $kind ? \Vernabridge\Frontend\Router::localize( get_permalink( $id ), $lang ) : \Vernabridge\Frontend\Router::localize( get_term_link( $id ), $lang ),
			'fields'   => $out,
		);
	}

	/**
	 * Human label for a field.
	 *
	 * @param string $field Field.
	 * @return string
	 */
	private function field_label( $field ) {
		$labels = array(
			'title'                 => __( 'Title', 'vernabridge' ),
			'content'               => __( 'Content', 'vernabridge' ),
			'excerpt'               => __( 'Excerpt', 'vernabridge' ),
			'name'                  => __( 'Name', 'vernabridge' ),
			'description'           => __( 'Description', 'vernabridge' ),
			'meta:_yoast_wpseo_title' => __( 'SEO title (Yoast)', 'vernabridge' ),
			'meta:_yoast_wpseo_metadesc' => __( 'Meta description (Yoast)', 'vernabridge' ),
			'meta:rank_math_title'  => __( 'SEO title (Rank Math)', 'vernabridge' ),
			'meta:rank_math_description' => __( 'Meta description (Rank Math)', 'vernabridge' ),
			'meta:_seopress_titles_title' => __( 'SEO title (SEOPress)', 'vernabridge' ),
			'meta:_seopress_titles_desc' => __( 'Meta description (SEOPress)', 'vernabridge' ),
		);
		if ( isset( $labels[ $field ] ) ) {
			return $labels[ $field ];
		}
		return 0 === strpos( $field, 'meta:' ) ? ucwords( trim( str_replace( array( '_', '-' ), ' ', substr( $field, 5 ) ) ) ) : $field;
	}

	/**
	 * Saves manual edits.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function save_item( WP_REST_Request $request ) {
		$kind   = $request['kind'];
		$id     = (int) $request['id'];
		$lang   = sanitize_key( $request['language'] );
		$values = (array) $request['fields'];
		if ( ! Languages::is_target( $lang ) ) {
			return new WP_Error( 'vernabridge_language', __( 'Choose an active language.', 'vernabridge' ), array( 'status' => 400 ) );
		}

		$source = 'term' === $kind ? Term_Translator::source_fields( get_term( $id ) ) : Post_Translator::source_fields( get_post( $id ) );
		$saved  = 0;
		foreach ( $values as $field => $value ) {
			if ( ! isset( $source[ $field ] ) || ! is_string( $value ) || Sanitizer::is_structured( $field ) ) {
				continue;
			}
			// Same policy as the post editor: unfiltered_html users may save raw HTML.
			$clean = Sanitizer::field( $field, $value, Sanitizer::allow_raw( null, true ) );
			if ( '' === trim( $clean ) ) {
				continue;
			}
			Translations::save( $kind, $id, $field, $lang, $source[ $field ], $clean, true );
			++$saved;
		}
		Activity::log( 'edited', $kind, $id, $lang, sprintf( /* translators: %d: fields */ _n( '%d field edited manually', '%d fields edited manually', $saved, 'vernabridge' ), $saved ), 'success' );

		return $this->get_item( $request );
	}

	/**
	 * Deletes translations of an item (one or all languages).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	public function delete_item( WP_REST_Request $request ) {
		$lang = sanitize_key( $request['language'] );
		Translations::delete_object( $request['kind'], (int) $request['id'], $lang ? $lang : null );
		Activity::log( 'reset', $request['kind'], (int) $request['id'], $lang, __( 'Translation removed', 'vernabridge' ), 'info' );
		return array( 'deleted' => true );
	}

	/**
	 * Processes a slice of the queue (dashboard polling keeps work moving even
	 * where WP-Cron is unreliable).
	 *
	 * @return array
	 */
	public function run_queue() {
		$result          = Queue::run( 15 );
		$result['queue'] = Queue::counts();
		return $result;
	}

	/**
	 * Retries failed jobs.
	 *
	 * @return array
	 */
	public function retry() {
		return array(
			'retried' => Queue::retry_failed(),
			'queue'   => Queue::counts(),
		);
	}

	/**
	 * Clears pending jobs.
	 *
	 * @return array
	 */
	public function clear() {
		return array(
			'cleared' => Queue::clear(),
			'queue'   => Queue::counts(),
		);
	}

	/**
	 * Activity log.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	public function activity( WP_REST_Request $request ) {
		$per = max( 1, min( 100, (int) ( $request['per_page'] ? $request['per_page'] : 30 ) ) );
		$pg  = max( 1, (int) $request['page'] );
		return Activity::query(
			array(
				'level'  => in_array( $request['level'], array( 'info', 'success', 'error' ), true ) ? $request['level'] : '',
				'limit'  => $per,
				'offset' => ( $pg - 1 ) * $per,
			)
		);
	}

	/**
	 * Interface strings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function get_strings( WP_REST_Request $request ) {
		$lang = sanitize_key( $request['language'] );
		if ( ! Languages::is_target( $lang ) ) {
			return new WP_Error( 'vernabridge_language', __( 'Choose an active language.', 'vernabridge' ), array( 'status' => 400 ) );
		}
		$page = max( 1, (int) $request['page'] );
		$res  = Translations::list_strings( $lang, sanitize_text_field( (string) $request['search'] ), 50, ( $page - 1 ) * 50 );
		return array(
			'total' => $res['total'],
			'pages' => (int) ceil( $res['total'] / 50 ),
			'items' => array_map(
				static function ( $row ) {
					return array(
						'hash'       => $row->field,
						'source'     => $row->source_text,
						'translated' => $row->translated,
						'status'     => $row->status,
						'manual'     => (bool) $row->is_manual,
					);
				},
				$res['items']
			),
		);
	}

	/**
	 * Saves one interface string.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function save_string( WP_REST_Request $request ) {
		$lang = sanitize_key( $request['language'] );
		$hash = sanitize_key( $request['hash'] );
		if ( ! Languages::is_target( $lang ) ) {
			return new WP_Error( 'vernabridge_language', __( 'Choose an active language.', 'vernabridge' ), array( 'status' => 400 ) );
		}
		$list = Translations::for_object( 'string', 0, $lang );
		if ( ! isset( $list[ $hash ] ) ) {
			return new WP_Error( 'vernabridge_not_found', __( 'Not found.', 'vernabridge' ), array( 'status' => 404 ) );
		}
		global $wpdb;
		$source = $wpdb->get_var( $wpdb->prepare( "SELECT source_text FROM %i WHERE object_type = 'string' AND field = %s AND language = %s", \Vernabridge\Installer::table( 'translations' ), $hash, $lang ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
		$value  = current_user_can( 'unfiltered_html' ) ? (string) $request['translated'] : wp_kses_post( (string) $request['translated'] );
		Translations::save( 'string', 0, $hash, $lang, $source, $value, true );
		Strings::forget( $lang );
		return array( 'saved' => true );
	}

	/**
	 * Re-checks AI availability.
	 *
	 * @return array
	 */
	public function ai_status() {
		return AI_Adapter::status( true );
	}

	/**
	 * Translates a sample sentence end-to-end.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function ai_test( WP_REST_Request $request ) {
		$targets = Languages::targets();
		$lang    = sanitize_key( $request['language'] );
		$lang    = $lang ? $lang : ( $targets ? $targets[0] : 'es' );
		$text    = sanitize_text_field( (string) $request['text'] );
		$text    = '' !== $text ? $text : __( 'Welcome to our website. We are glad you are here.', 'vernabridge' );
		$start   = microtime( true );
		$result  = ( new \Vernabridge\AI\AI_Adapter() )->translate( array( 's0' => $text ), $lang, Languages::default_language(), array( 'timeout' => 15, 'max_models' => 3 ) );
		if ( is_wp_error( $result ) ) {
			return new WP_Error( $result->get_error_code(), $result->get_error_message(), array( 'status' => 502 ) );
		}
		return array(
			'source'      => $text,
			'translation' => $result['s0'],
			'language'    => $lang,
			'ms'          => (int) round( ( microtime( true ) - $start ) * 1000 ),
		);
	}

	/**
	 * Clears translation memory.
	 *
	 * @return array
	 */
	public function clear_cache() {
		Translator::clear_cache();
		return array( 'cleared' => true );
	}
}
