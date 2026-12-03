<?php

namespace W4OS\WP;

/**
 * The libraries of the browser the plugin serves of its own (Tabler Icons, the set the engine names its icons in): npm releases
 * pinned in composer.json (package repositories, with their checksum), installed in vendor/npm-asset/. Of each, only the files
 * the plugin serves are kept, and its license.
 */
final class Assets {

	/** What the plugin serves of each release, from its folder (a pattern takes the matching files of a folder). */
	public const KEEP = array(
		'npm-asset/tabler-icons-webfont' => array( 'LICENSE', 'dist/tabler-icons.min.css', 'dist/fonts/tabler-icons.*.woff2' ),
	);

	/** composer's post-install-cmd and post-update-cmd: the vendor folder pruned. */
	public static function composer( object $event ): void {
		self::prune( (string) $event->getComposer()->getConfig()->get( 'vendor-dir' ) );
	}

	/** Removes from each release in a vendor folder what the plugin does not serve. */
	public static function prune( string $vendor ): void {
		foreach ( self::KEEP as $package => $patterns ) {
			$root = "$vendor/$package";
			if ( ! is_dir( $root ) ) {
				continue;
			}
			$keep = array();
			foreach ( $patterns as $pattern ) {
				foreach ( glob( "$root/$pattern" ) ?: array() as $file ) {
					$keep[ realpath( $file ) ] = true;
				}
			}
			$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::CHILD_FIRST );
			foreach ( $files as $file ) {
				if ( $file->isDir() ) {
					// A folder emptied of what is not kept
					( new \FilesystemIterator( $file->getPathname() ) )->valid() || rmdir( $file->getPathname() );
				} elseif ( ! isset( $keep[ realpath( $file->getPathname() ) ] ) ) {
					unlink( $file->getPathname() );
				}
			}
		}
	}

	/** The address of the style sheet of Tabler Icons. */
	public static function iconsUrl(): string {
		return plugins_url( 'vendor/npm-asset/tabler-icons-webfont/dist/tabler-icons.min.css', W4OS_PLUGIN_FILE );
	}
}
