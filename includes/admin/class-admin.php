<?php
/**
 * Admin screens, editor integration and list-table column.
 *
 * @package Vernabridge
 */

namespace Vernabridge\Admin;

use Vernabridge\AI\AI_Adapter;
use Vernabridge\Data\Translations;
use Vernabridge\Languages;
use Vernabridge\Queue\Queue;
use Vernabridge\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * The admin UI is a single vanilla-JS app (no build step) mounted on each
 * submenu page; data flows through the vernabridge/v1 REST API.
 */
class Admin {

	const SLUG = 'vernabridge';

	/**
	 * Screen hook suffixes of our pages.
	 *
	 * @var string[]
	 */
	private $hooks = array();

	/**
	 * Registers hooks.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'add_meta_boxes', array( $this, 'meta_box' ) );
		add_action( 'admin_init', array( $this, 'list_columns' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( VERNABRIDGE_FILE ), array( $this, 'action_links' ) );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
	}

	/**
	 * Views: slug suffix => label.
	 *
	 * @return array
	 */
	private function views() {
		return array(
			'dashboard' => __( 'Dashboard', 'vernabridge' ),
			'content'   => __( 'Content', 'vernabridge' ),
			'strings'   => __( 'Strings', 'vernabridge' ),
			'languages' => __( 'Languages', 'vernabridge' ),
			'settings'  => __( 'Settings', 'vernabridge' ),
			'activity'  => __( 'Activity', 'vernabridge' ),
		);
	}

	/**
	 * Admin menu.
	 */
	public function menu() {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="#a7aaad" d="M10 1.5a8.5 8.5 0 1 0 0 17 8.5 8.5 0 0 0 0-17Zm5.9 7.75h-2.6a13 13 0 0 0-1.1-4.86 6.77 6.77 0 0 1 3.7 4.86ZM10 3.3c.7.86 1.6 2.82 1.78 5.95H8.22C8.4 6.12 9.3 4.16 10 3.3ZM7.8 4.39A13 13 0 0 0 6.7 9.25H4.1a6.77 6.77 0 0 1 3.7-4.86ZM4.1 10.75h2.6a13 13 0 0 0 1.1 4.86 6.77 6.77 0 0 1-3.7-4.86ZM10 16.7c-.7-.86-1.6-2.82-1.78-5.95h3.56C11.6 13.88 10.7 15.84 10 16.7Zm2.2-1.09a13 13 0 0 0 1.1-4.86h2.6a6.77 6.77 0 0 1-3.7 4.86Z"/></svg>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode

		$this->hooks[] = add_menu_page( __( 'Vernabridge', 'vernabridge' ), __( 'Vernabridge', 'vernabridge' ), 'edit_posts', self::SLUG, array( $this, 'render' ), $icon, 58 );

		foreach ( $this->views() as $view => $label ) {
			$cap  = 'content' === $view ? 'edit_posts' : 'manage_options';
			$slug = 'dashboard' === $view ? self::SLUG : self::SLUG . '-' . $view;

			$this->hooks[] = add_submenu_page( self::SLUG, $label . ' ‹ Vernabridge', $label, $cap, $slug, array( $this, 'render' ) );
		}
	}

	/**
	 * Current view from the page slug.
	 *
	 * @return string
	 */
	private function current_view() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : self::SLUG; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$view = self::SLUG === $page ? 'dashboard' : str_replace( self::SLUG . '-', '', $page );
		if ( ! array_key_exists( $view, $this->views() ) ) {
			$view = 'dashboard';
		}
		if ( 'content' !== $view && ! current_user_can( 'manage_options' ) ) {
			return 'content';
		}
		return $view;
	}

	/**
	 * Page body: the app mounts here; noscript fallback for accessibility.
	 */
	public function render() {
		echo '<div class="wrap vb-wrap"><h1 class="screen-reader-text">' . esc_html__( 'Vernabridge', 'vernabridge' ) . '</h1>';
		echo '<div id="vernabridge-app" data-view="' . esc_attr( $this->current_view() ) . '" aria-live="polite"><div class="vb-boot"><span class="vb-spinner" aria-hidden="true"></span>' . esc_html__( 'Loading Vernabridge…', 'vernabridge' ) . '</div></div>';
		echo '<noscript><p>' . esc_html__( 'Vernabridge requires JavaScript.', 'vernabridge' ) . '</p></noscript></div>';
	}

	/**
	 * Body class for full-bleed styling.
	 *
	 * @param string $classes Classes.
	 * @return string
	 */
	public function body_class( $classes ) {
		$screen = get_current_screen();
		if ( $screen && in_array( $screen->id, $this->hooks, true ) ) {
			$classes .= ' vernabridge-admin';
		}
		return $classes;
	}

	/**
	 * Assets for our pages and the post editor.
	 *
	 * @param string $hook Hook suffix.
	 */
	public function assets( $hook ) {
		if ( in_array( $hook, $this->hooks, true ) ) {
			wp_enqueue_style( 'vernabridge-admin', VERNABRIDGE_URL . 'assets/css/admin.css', array(), vernabridge_asset_version( 'assets/css/admin.css' ) );
			wp_enqueue_script( 'vernabridge-admin', VERNABRIDGE_URL . 'assets/js/admin.js', array( 'wp-api-fetch', 'wp-i18n', 'wp-url' ), vernabridge_asset_version( 'assets/js/admin.js' ), true );
			wp_set_script_translations( 'vernabridge-admin', 'vernabridge' );
			wp_localize_script( 'vernabridge-admin', 'vernabridgeAdmin', $this->boot_data() );
			return;
		}

		if ( in_array( $hook, array( 'post.php', 'post-new.php', 'edit.php' ), true ) ) {
			wp_enqueue_style( 'vernabridge-editor', VERNABRIDGE_URL . 'assets/css/editor.css', array(), vernabridge_asset_version( 'assets/css/editor.css' ) );
			wp_enqueue_script( 'vernabridge-editor', VERNABRIDGE_URL . 'assets/js/editor.js', array( 'wp-api-fetch', 'wp-i18n' ), vernabridge_asset_version( 'assets/js/editor.js' ), true );
			wp_set_script_translations( 'vernabridge-editor', 'vernabridge' );
			wp_localize_script(
				'vernabridge-editor',
				'vernabridgeEditor',
				array(
					'contentUrl' => admin_url( 'admin.php?page=vernabridge-content' ),
					'aiReady'    => AI_Adapter::status()['ready'],
				)
			);
		}
	}

	/**
	 * Initial data passed to the app.
	 *
	 * @return array
	 */
	private function boot_data() {
		$languages = array();
		foreach ( Languages::catalog() as $code => $lang ) {
			$languages[ $code ] = array(
				'name'   => $lang['name'],
				'native' => $lang['native'],
				'flag'   => $lang['flag'],
				'rtl'    => (bool) $lang['rtl'],
			);
		}
		$pages = array();
		foreach ( array_keys( $this->views() ) as $view ) {
			$pages[ $view ] = admin_url( 'admin.php?page=' . ( 'dashboard' === $view ? self::SLUG : self::SLUG . '-' . $view ) );
		}
		return array(
			'view'          => $this->current_view(),
			'pages'         => $pages,
			'catalog'       => $languages,
			'defaultLang'   => Languages::default_language(),
			'targets'       => Languages::targets(),
			'connectorsUrl' => admin_url( 'options-connectors.php' ),
			'homeUrl'       => home_url( '/' ),
			'canManage'     => current_user_can( 'manage_options' ),
			'version'       => VERNABRIDGE_VERSION,
		);
	}

	/**
	 * Adds the "Translations" box to translatable post types.
	 */
	public function meta_box() {
		foreach ( (array) Settings::get( 'post_types' ) as $type ) {
			add_meta_box( 'vernabridge-translations', __( 'Translations', 'vernabridge' ), array( $this, 'render_meta_box' ), $type, 'side', 'default' );
		}
	}

	/**
	 * Meta box: per-language status with one-click actions.
	 *
	 * @param \WP_Post $post Post.
	 */
	public function render_meta_box( $post ) {
		$targets = Languages::targets();
		if ( ! $targets ) {
			if ( current_user_can( 'manage_options' ) ) {
				printf(
					'<p class="vb-mb-empty">%s <a href="%s">%s</a></p>',
					esc_html__( 'No languages yet.', 'vernabridge' ),
					esc_url( admin_url( 'admin.php?page=vernabridge-languages' ) ),
					esc_html__( 'Add a language', 'vernabridge' )
				);
			} else {
				echo '<p class="vb-mb-empty">' . esc_html__( 'No languages yet.', 'vernabridge' ) . '</p>';
			}
			return;
		}
		$stat = Translations::statuses( 'post', array( $post->ID ) );
		$stat = isset( $stat[ $post->ID ] ) ? $stat[ $post->ID ] : array();
		$jobs = Queue::active_for( 'post', array( $post->ID ) );
		$jobs = isset( $jobs[ $post->ID ] ) ? $jobs[ $post->ID ] : array();

		$labels = array(
			'translated' => __( 'Translated', 'vernabridge' ),
			'outdated'   => __( 'Outdated', 'vernabridge' ),
			'missing'    => __( 'Not translated', 'vernabridge' ),
			'queued'     => __( 'Queued', 'vernabridge' ),
			'processing' => __( 'Translating…', 'vernabridge' ),
			'failed'     => __( 'Failed', 'vernabridge' ),
		);

		echo '<div class="vb-mb" data-post="' . esc_attr( $post->ID ) . '"><ul class="vb-mb__list">';
		foreach ( $targets as $code ) {
			$lang  = Languages::get( $code );
			$state = isset( $stat[ $code ] ) ? $stat[ $code ]['status'] : 'missing';
			if ( isset( $jobs[ $code ] ) ) {
				$state = $jobs[ $code ]['status'];
			}
			printf(
				'<li class="vb-mb__row"><span class="vb-mb__flag" aria-hidden="true">%1$s</span><span class="vb-mb__name">%2$s</span><span class="vb-mb__badge vb-mb__badge--%3$s" data-lang="%5$s">%4$s</span><a class="vb-mb__edit" href="%6$s" aria-label="%7$s">%8$s</a></li>',
				esc_html( $lang['flag'] ),
				esc_html( $lang['name'] ),
				esc_attr( $state ),
				esc_html( $labels[ $state ] ),
				esc_attr( $code ),
				esc_url( admin_url( 'admin.php?page=vernabridge-content&edit=post:' . $post->ID . '&lang=' . $code ) ),
				/* translators: %s: language */
				esc_attr( sprintf( __( 'Edit %s translation', 'vernabridge' ), $lang['name'] ) ),
				esc_html__( 'Edit', 'vernabridge' )
			);
		}
		echo '</ul>';
		if ( 'publish' !== $post->post_status ) {
			echo '<p class="vb-mb__hint">' . esc_html__( 'Publish to translate automatically, or translate now.', 'vernabridge' ) . '</p>';
		}
		echo '<button type="button" class="button vb-mb__translate">' . esc_html__( 'Translate now', 'vernabridge' ) . '</button>';
		echo '<p class="vb-mb__msg" role="status"></p></div>';
	}

	/**
	 * Registers a compact "Languages" column on list tables.
	 */
	public function list_columns() {
		if ( ! Languages::targets() ) {
			return;
		}
		foreach ( (array) Settings::get( 'post_types' ) as $type ) {
			add_filter(
				"manage_{$type}_posts_columns",
				static function ( $cols ) {
					$cols['vernabridge'] = '<span class="dashicons dashicons-translation" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html__( 'Translations', 'vernabridge' ) . '</span>';
					return $cols;
				}
			);
			add_action( "manage_{$type}_posts_custom_column", array( $this, 'column' ), 10, 2 );
		}
	}

	/**
	 * Column cell.
	 *
	 * @param string $col     Column.
	 * @param int    $post_id Post ID.
	 */
	public function column( $col, $post_id ) {
		if ( 'vernabridge' !== $col ) {
			return;
		}
		static $stats = null;
		if ( null === $stats ) {
			global $wp_query;
			$ids   = $wp_query && $wp_query->posts ? wp_list_pluck( $wp_query->posts, 'ID' ) : array( $post_id );
			$stats = Translations::statuses( 'post', $ids );
		}
		echo '<span class="vb-col">';
		foreach ( Languages::targets() as $code ) {
			$state = isset( $stats[ $post_id ][ $code ] ) ? $stats[ $post_id ][ $code ]['status'] : 'missing';
			printf(
				'<span class="vb-col__dot vb-col__dot--%1$s" title="%2$s">%3$s</span>',
				esc_attr( $state ),
				esc_attr( Languages::name( $code ) . ' — ' . $state ),
				esc_html( strtoupper( $code ) )
			);
		}
		echo '</span>';
	}

	/**
	 * Plugins screen links.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=vernabridge' ) ) . '">' . esc_html__( 'Dashboard', 'vernabridge' ) . '</a>' );
		return $links;
	}
}
