<?php

namespace W4OS\WP\Admin;

use W4OS\WP\Front\Shortcodes;
use W4OS\WP\Texts;

/**
 * The Shortcodes page: each shortcode of the plugin, what it shows (the words of the engine's catalog) and a preview.
 */
final class ShortcodesPage {

	/** The catalog key of the help of the block of each shortcode. */
	private const HELP = array(
		'grid-info'         => 'block_grid_info_help',
		'grid-status'       => 'block_grid_status_help',
		'avatar-profile'    => 'block_profile_help',
		'popular-places'    => 'block_popular_places_help',
		'web-search'        => 'block_search_help',
		'destination-guide' => 'block_destination_guide_help',
		'new-avatars'       => 'block_new_avatars_help',
		'directory-info'    => 'block_directory_info_help',
		'motd'              => 'block_motd_help',
		'grid-map'          => 'block_map_help',
	);

	public static function render(): void {
		printf( '<h1>%s</h1><p>%s</p>', esc_html__( 'Shortcodes', 'w4os' ), esc_html__( 'Each one is also a block of the editor, under the same name.', 'w4os' ) );
		echo '<table class="widefat striped w4os-shortcodes"><tbody>';
		foreach ( Shortcodes::LISTED as $tag ) {
			$help    = self::HELP[ $tag ] ?? '';
			$preview = in_array( $tag, array( 'web-search', 'grid-map', 'avatar-profile', 'destination-guide' ), true ) ? '' : Shortcodes::block(
				Shortcodes::BLOCKS[ $tag ],
				array(
					'level' => 'h3',
					'count' => 3,
				)
			);
			printf(
				'<tr><th scope="row"><code>[%s]</code>%s</th><td>%s</td></tr>',
				esc_html( $tag ),
				Texts::has( $help ) ? '<p class="description">' . esc_html( Texts::t( $help ) ) . '</p>' : '',
				$preview // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML of the helpers
			);
		}
		foreach ( array(
			'login-uri' => __( 'The login URI of the grid; with add-grid, a link that adds the grid to a viewer.', 'w4os' ),
			'grid-name' => __( 'The name of the grid.', 'w4os' ),
			'base_url'  => __( 'The address of the site.', 'w4os' ),
		) as $tag => $help ) {
			printf( '<tr><th scope="row"><code>[%s]</code><p class="description">%s</p></th><td>%s</td></tr>', esc_html( $tag ), esc_html( $help ), do_shortcode( "[$tag]" ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the shortcode
		}
		echo '</tbody></table>';
	}
}
