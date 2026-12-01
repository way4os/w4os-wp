<?php
/**
 * Loads the updater library, wires it, and adds the one thing it does not do
 * on its own: ask the server for a download URL at the moment of downloading.
 *
 * Imported code: identical in every package, nothing in it to rename. The main
 * file names the single variable, as upstream's own example does.
 *
 * @package MUM_Demo_Packages
 */

use Anyape\UpdatePulse\Updater\v2_0\UpdatePulse_Updater;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

if ( ! function_exists( 'updatepulse_package_updater' ) ) {
	/**
	 * Wire this package to its update server.
	 *
	 * @param string $package_file The package's main file: a plugin's own file,
	 *                             or a theme's functions.php.
	 * @return UpdatePulse_Updater
	 */
	function updatepulse_package_updater( $package_file ) {
		$package_dir = dirname( $package_file );
		$is_plugin   = 0 === strpos(
			wp_normalize_path( $package_dir ),
			wp_normalize_path( WP_PLUGIN_DIR )
		);

		require_once $package_dir . '/lib/updatepulse-updater/class-updatepulse-updater.php';

		$updater = new UpdatePulse_Updater(
			wp_normalize_path( $package_file ),
			$is_plugin ? wp_normalize_path( $package_dir ) : get_stylesheet_directory()
		);

		/**
		 * Ask the server for a download URL at the moment of downloading.
		 *
		 * UpdatePulse Server hands out a single-use download token with every
		 * metadata answer -- measured: the first request for that URL returns the
		 * package, the second returns 403. WordPress, meanwhile, stores that URL
		 * in the update transient and reads it back whenever somebody presses
		 * "update now", which is as good as never within the token's life. So the
		 * offer on display points at a token already spent, and installing it
		 * fails with "Download failed. Forbidden" -- unless a check happens to
		 * have just run, which is why pressing "Check for updates" first works.
		 *
		 * upgrader_pre_download is the seam WordPress provides for this: it runs
		 * with the package URL in hand and takes a downloaded file in return. So
		 * this asks for a fresh answer right then, and downloads what it names.
		 * The package no longer depends on how long the server's token lives.
		 *
		 * The same fix, for proxied packages, is Client::download() in
		 * mum-multi-package.
		 */
		add_filter(
			'upgrader_pre_download',
			function ( $reply, $package, $upgrader, $hook_extra ) use ( $updater, $package_dir, $package_file, $is_plugin ) {
				// Somebody else is already handling this download.
				if ( false !== $reply ) {
					return $reply;
				}

				$slug = basename( $package_dir );
				$mine = $is_plugin
					? ( ( $hook_extra['plugin'] ?? '' ) === $slug . '/' . basename( $package_file ) )
					: ( ( $hook_extra['theme'] ?? '' ) === $slug );

				if ( ! $mine ) {
					return $reply;
				}

				$settings = json_decode(
					(string) file_get_contents( $package_dir . '/updatepulse.json' ), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
					true
				);

				if ( empty( $settings['server'] ) ) {
					return $reply;
				}

				// What the library adds to its own metadata requests: the licence
				// key and signature where there is one.
				$query = $updater->filter_update_checks(
					array(
						'action'     => 'get_metadata',
						'package_id' => $slug,
					)
				);

				$answer = wp_remote_get(
					add_query_arg(
						$query,
						trailingslashit( $settings['server'] ) . 'updatepulse-server-update-api/'
					),
					array( 'timeout' => 20 )
				);

				// Having asked, the answer is the answer. Handing WordPress back to
				// the URL it had cached would install a package the server just
				// declined to name -- which is exactly what it does when a licence
				// is invalid, and the cached URL may still work.
				if ( is_wp_error( $answer ) ) {
					return new WP_Error(
						'updatepulse_no_answer',
						sprintf(
							/* translators: %s: why the server could not be reached */
							__( 'Could not ask the update server for this package: %s', 'updatepulse-updater' ),
							$answer->get_error_message()
						)
					);
				}

				$fresh = json_decode( wp_remote_retrieve_body( $answer ), true );

				if ( empty( $fresh['download_url'] ) ) {
					return new WP_Error(
						'updatepulse_no_package',
						isset( $fresh['license_error'] )
							? __( 'The update server did not offer this package: its licence was refused.', 'updatepulse-updater' )
							: __( 'The update server did not offer this package.', 'updatepulse-updater' )
					);
				}

				if ( ! function_exists( 'download_url' ) ) {
					require_once ABSPATH . 'wp-admin/includes/file.php';
				}

				return download_url( $fresh['download_url'] );
			},
			10,
			4
		);

		return $updater;
	}
}
