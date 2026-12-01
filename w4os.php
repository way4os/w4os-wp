<?php
/**
 * Plugin Name:       w4os - The Way for OpenSimulator
 * Plugin URI:        https://w4os.org/
 * Description:       WordPress interface for OpenSimulator (w4os 3 Charm).
 * Version:           3.0.0-dev
 * Requires at least: 6.5
 * Requires PHP:      8.2
 * Update URI:        https://packages.magiiic.com/
 * Author:            Speculoos World
 * Author URI:        https://speculoos.world/
 * License:           AGPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/agpl-3.0.html
 * Text Domain:       w4os
 * Domain Path:       /languages
 *
 * @package w4os
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'W4OS_PLUGIN_FILE' ) ) {
	return;
}

define( 'W4OS_PLUGIN_FILE', __FILE__ );
define( 'W4OS_VERSION', '3.0.0-dev' );

/**
 * Tells the administrators why the plugin does nothing.
 *
 * @param string $message the reason, already translated
 */
function w4os_cannot_start( string $message ): void {
	add_action(
		'admin_notices',
		static function () use ( $message ): void {
			if ( current_user_can( 'activate_plugins' ) ) {
				printf( '<div class="notice notice-error"><p><strong>w4os</strong>: %s</p></div>', esc_html( $message ) );
			}
		}
	);
}

if ( PHP_VERSION_ID < 80200 ) {
	/* translators: %s: the PHP version of the server */
	w4os_cannot_start( sprintf( __( 'PHP 8.2 or newer is required, this server runs PHP %s.', 'w4os' ), PHP_VERSION ) );
	return;
}

if ( ! is_file( __DIR__ . '/vendor/autoload.php' ) ) {
	w4os_cannot_start( __( 'The plugin has no vendor folder: install its release zip, or run composer install in its folder.', 'w4os' ) );
	return;
}

require_once __DIR__ . '/vendor/autoload.php';

W4OS\WP\Plugin::boot( __FILE__ );

// Its updates come from its own update server (updatepulse.json), not from wordpress.org
if ( file_exists( __DIR__ . '/lib/package-updater.php' ) ) {
	require_once __DIR__ . '/lib/package-updater.php';

	$w4os_updater = w4os_updater( __FILE__ );
}

/**
 * The updater of the plugin, null when it cannot start: never a failure of the site. It reads its settings through WordPress'
 * file access, which another plugin may have set up before it with a method that cannot read here (FTP without credentials,
 * for wp-cli run by another user): it then reads them directly, as WordPress does on this server.
 */
function w4os_updater( string $file ): ?object {
	try {
		return updatepulse_package_updater( $file );
	} catch ( \Throwable ) {
		global $wp_filesystem;
		$kept = $wp_filesystem;
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		$wp_filesystem = new WP_Filesystem_Direct( null );
		try {
			return updatepulse_package_updater( $file );
		} catch ( \Throwable ) {
			return null;
		} finally {
			$wp_filesystem = $kept;
		}
	}
}
