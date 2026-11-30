<?php

namespace W4OS\WP;

/**
 * The feeds of the site the grid may announce (its status feed). A category "Grid Status" is made when the plugin is first
 * installed on a site, never on an update: its manager may rename it or remove it, and it never comes back.
 */
final class Feeds {

	/** The option that says the plugin was installed here once (when), whatever was made then. */
	public const INSTALLED = 'w4os_installed';

	/** The option that keeps the category made at the installation, 0 when none was. */
	public const CATEGORY = 'w4os_grid_status_category';

	/**
	 * What is done once, on a site that never had the plugin: the category of the status of the grid. A site that had it (its
	 * settings, or the options of w4os 2.x) is an update: nothing is made.
	 *
	 * @param bool $had whether the site had the plugin before
	 */
	public static function install( bool $had ): void {
		if ( false !== get_option( self::INSTALLED, false ) ) {
			return;
		}
		update_option( self::INSTALLED, time(), false );
		if ( $had ) {
			return;
		}
		$name  = __( 'Grid Status', 'w4os' );
		$found = term_exists( $name, 'category' );
		$term  = $found ? $found : wp_insert_term( $name, 'category' );
		update_option( self::CATEGORY, is_array( $term ) ? (int) $term['term_id'] : 0, false );
	}

	/** The category made at the installation while it is still there, 0 otherwise. */
	public static function category(): int {
		$id = (int) get_option( self::CATEGORY, 0 );

		return $id > 0 && term_exists( $id, 'category' ) ? $id : 0;
	}

	/**
	 * The feeds of the site a grid may announce as its status feed, in the language of the site: the one of the category made
	 * at the installation first, then the one of all its posts, then the ones of its other categories.
	 *
	 * @return array<string,string> address => name
	 */
	public static function offered(): array {
		$feeds = array();
		$first = self::category();
		$first > 0 && $feeds[ (string) get_category_feed_link( $first ) ] = (string) get_cat_name( $first );
		$feeds[ (string) get_feed_link() ] = (string) get_bloginfo( 'name' );
		foreach ( get_categories( array( 'hide_empty' => false, 'lang' => Languages::original() ) ) as $category ) {
			$feeds += array( (string) get_category_feed_link( (int) $category->term_id ) => (string) $category->name );
		}
		unset( $feeds[''] );

		return $feeds;
	}
}
