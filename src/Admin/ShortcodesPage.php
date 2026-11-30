<?php

namespace W4OS\WP\Admin;

use W4OS\WP\Front\Shortcodes;
use W4OS\WP\Texts;

/**
 * The Shortcodes page: each shortcode of the contract as it is written, what it shows, its parameters, and its preview when
 * the contract gives one.
 */
final class ShortcodesPage {

	public static function render(): void {
		printf( '<p>%s</p>', esc_html__( 'Each shortcode is also available as a block in the editor.', 'w4os' ) );
		echo '<table class="widefat striped w4os-shortcodes"><tbody>';
		foreach ( array_filter( Shortcodes::all(), array( Shortcodes::class, 'drawn' ) ) as $shortcode ) {
			$parameters = '';
			foreach ( (array) ( $shortcode['parameters'] ?? array() ) as $parameter ) {
				$written     = (string) $parameter['name'] . ( 'boolean' === ( $parameter['type'] ?? '' ) ? '' : '=' . ( isset( $parameter['options'] ) ? implode( '|', array_map( 'strval', (array) $parameter['options'] ) ) : '…' ) );
				$parameters .= sprintf( '<li><code>%s</code> %s</li>', esc_html( $written ), esc_html( Texts::t( (string) ( $parameter['label'] ?? '' ) ) ) );
			}
			// A value is shown as it is; a block, when the contract says with which arguments
			$preview = isset( $shortcode['block'] ) ? ( is_array( $shortcode['preview'] ?? null ) ? Shortcodes::block( (string) $shortcode['block'], $shortcode['preview'] ) : '' ) : Shortcodes::render( $shortcode );
			printf(
				'<tr><th scope="row"><code>[%s]</code><p class="description">%s</p>%s</th><td>%s</td></tr>',
				esc_html( (string) $shortcode['name'] ),
				esc_html( Texts::t( (string) ( $shortcode['description'] ?? '' ) ) ),
				'' === $parameters ? '' : '<ul class="w4os-parameters">' . $parameters . '</ul>', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above
				$preview // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML of the helpers
			);
		}
		echo '</tbody></table>';
	}
}
