<?php
/**
 * Main plugin orchestrator.
 *
 * @package Vernabridge
 */

namespace Vernabridge;

defined( 'ABSPATH' ) || exit;

/**
 * Wires together every module. Each module registers its own hooks.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Returns the singleton.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	/**
	 * Boots all modules.
	 */
	private function boot() {
		Installer::maybe_upgrade();

		( new Queue\Queue() )->register();
		( new Engine\Change_Tracker() )->register();
		( new Rest\Rest_Controller() )->register();

		if ( is_admin() ) {
			( new Admin\Admin() )->register();
		}

		if ( Settings::get( 'enabled' ) ) {
			( new Frontend\Router() )->register();
			( new Frontend\Content_Filter() )->register();
			( new Frontend\Switcher() )->register();
			( new Frontend\Seo() )->register();
		}

		( new Compat\Elementor() )->register();
		( new Compat\Woocommerce() )->register();
		( new Compat\Seo_Plugins() )->register();

		/**
		 * Fires after Vernabridge has loaded all modules.
		 *
		 * @param Plugin $plugin Plugin instance.
		 */
		do_action( 'vernabridge_loaded', $this );
	}
}
