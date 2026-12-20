<?php
/**
 * Plugin Name:       Vernabridge – AI Website Translation
 * Description:       Translate your entire WordPress website into multiple languages using the WordPress AI Client. Posts, pages, products, taxonomies, menus, widgets and SEO metadata — automatically or by hand.
 * Version:           1.0.0
 * Requires at least: 7.0
 * Requires PHP:      7.4
 * Author:            codersuraz
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       vernabridge
 *
 * @package Vernabridge
 */

defined( 'ABSPATH' ) || exit;

define( 'VERNABRIDGE_VERSION', '1.0.0' );
define( 'VERNABRIDGE_DB_VERSION', '1' );
define( 'VERNABRIDGE_FILE', __FILE__ );
define( 'VERNABRIDGE_DIR', plugin_dir_path( __FILE__ ) );
define( 'VERNABRIDGE_URL', plugin_dir_url( __FILE__ ) );

/*
 * PSR-4-ish autoloader following WordPress file naming:
 * Vernabridge\Engine\Post_Translator => includes/engine/class-post-translator.php
 */
spl_autoload_register(
	static function ( $class ) {
		$prefix = 'Vernabridge\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$parts = explode( '\\', substr( $class, strlen( $prefix ) ) );
		$name  = array_pop( $parts );
		$dir   = $parts ? strtolower( implode( '/', $parts ) ) . '/' : '';
		$file  = VERNABRIDGE_DIR . 'includes/' . $dir . 'class-' . strtolower( str_replace( '_', '-', $name ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

register_activation_hook( __FILE__, array( 'Vernabridge\\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Vernabridge\\Installer', 'deactivate' ) );

/*
 * The router must run before WordPress parses the request so that
 * language-prefixed URLs (/es/about/) resolve to the original content.
 */
Vernabridge\Frontend\Router::early_boot();

add_action( 'plugins_loaded', array( 'Vernabridge\\Plugin', 'instance' ), 5 );

/**
 * Public accessor for the plugin instance.
 *
 * @return Vernabridge\Plugin
 */
function vernabridge() {
	return Vernabridge\Plugin::instance();
}

/**
 * Asset version: the file's modification time, so every change busts caches.
 *
 * @param string $relative Path relative to the plugin folder.
 * @return string
 */
function vernabridge_asset_version( $relative ) {
	$mtime = @filemtime( VERNABRIDGE_DIR . $relative ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	return $mtime ? VERNABRIDGE_VERSION . '.' . $mtime : VERNABRIDGE_VERSION;
}

/**
 * Returns the language code of the current request.
 *
 * @return string
 */
function vernabridge_current_language() {
	return Vernabridge\Languages::current();
}

/**
 * Renders the language switcher.
 *
 * @param array $args Switcher arguments (style, show_flags, show_names).
 * @return string
 */
function vernabridge_switcher( $args = array() ) {
	return Vernabridge\Frontend\Switcher::render( $args );
}
