<?php

namespace W4OS\WP\Front;

use W4OS\WP\Texts;

/**
 * The blocks of the editor: one for each shortcode of the contract that shows a block of the helpers, under the same name, with
 * the same parameters. Only their icons are the plugin's.
 */
final class BlockTypes {

	/** The dashicon of the editor block of a shortcode, by its name. */
	private const ICONS = array(
		'grid-info'         => 'info-outline',
		'grid-status'       => 'chart-bar',
		'avatar-profile'    => 'admin-users',
		'popular-places'    => 'location',
		'web-search'        => 'search',
		'destination-guide' => 'location-alt',
		'new-avatars'       => 'groups',
		'grid-map'          => 'admin-site-alt3',
	);

	/** The type of an attribute of the editor for each type of parameter. */
	private const TYPES = array(
		'integer' => 'number',
		'boolean' => 'boolean',
	);

	/** The name of the attribute of a parameter (`include-hypergrid`: `include_hypergrid`). */
	private static function attribute( string $parameter ): string {
		return str_replace( '-', '_', $parameter );
	}

	public static function register(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script( 'w4os-blocks', plugins_url( 'assets/blocks.js', W4OS_PLUGIN_FILE ), array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-hooks', 'wp-compose', 'wp-data' ), \W4OS\WP\Routes::version( 'assets/blocks.js' ), true );
		$editor = array();
		foreach ( Shortcodes::all() as $shortcode ) {
			if ( ! isset( $shortcode['block'] ) ) {
				continue;
			}
			$name       = (string) $shortcode['name'];
			$icon       = self::ICONS[ $name ] ?? 'screenoptions';
			$attributes = array();
			$options    = array();
			foreach ( (array) ( $shortcode['parameters'] ?? array() ) as $parameter ) {
				$type                     = self::TYPES[ (string) ( $parameter['type'] ?? '' ) ] ?? 'string';
				$attribute                = self::attribute( (string) $parameter['name'] );
				$attributes[ $attribute ] = array( 'type' => $type ) + self::preset( $parameter, $type );
				$options[]                = array(
					'name'    => $attribute,
					'type'    => $type,
					'label'   => Texts::t( (string) ( $parameter['label'] ?? $parameter['name'] ) ),
					'choices' => array_values( array_map( 'strval', (array) ( $parameter['options'] ?? array() ) ) ),
					// A choice that has a default always has a value: no empty choice then
					'preset'  => isset( $parameter['default'] ),
				);
			}
			register_block_type(
				"w4os/$name",
				array(
					'api_version'     => 3,
					'title'           => Texts::t( (string) $shortcode['title'] ),
					'category'        => 'widgets',
					'icon'            => $icon,
					'attributes'      => $attributes,
					// As wide as the editor says, as any block of WordPress (in a group that keeps its content narrow)
					'supports'        => array(
						'html'  => false,
						'align' => array( 'wide', 'full' ),
					),
					'editor_script'   => 'w4os-blocks',
					// Drawn in the editor as on the page: the same styles, loaded by WordPress in both
					'style_handles'   => Shortcodes::styles( \W4OS\Views\Blocks::name( (string) $shortcode['block'] ) ),
					'render_callback' => static fn ( array $given ): string => self::aligned( Shortcodes::render( $shortcode, self::given( array_diff_key( $given, array( 'align' => 1 ) ), $shortcode ) ), (string) ( $given['align'] ?? '' ) ),
				)
			);
			$editor[] = array(
				'name'        => "w4os/$name",
				'title'       => Texts::t( (string) $shortcode['title'] ),
				'description' => Texts::t( (string) ( $shortcode['description'] ?? '' ) ),
				'icon'        => $icon,
				'attributes'  => $attributes,
				'options'     => $options,
			);
		}
		wp_add_inline_script( 'w4os-blocks', 'window.w4osBlocks = ' . wp_json_encode( $editor ) . ';', 'before' );
		// The menu of the visitor in the editor: its name, and the entry the one editing would see
		wp_add_inline_script(
			'w4os-blocks',
			'window.w4osUserMenu = ' . wp_json_encode(
				array(
					'name'  => UserMenu::BLOCK,
					'title'      => UserMenu::title(),
					'label'      => (string) ( UserMenu::items()[0]['label'] ?? UserMenu::title() ),
					'when'       => UserMenu::WHEN,
					'conditions' => UserMenu::conditions(),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * What a block is inserted with for a parameter, as the contract says (its `default`): a box on or off, a number, a choice,
	 * a text in the language of the site (a title). Kept with the block by WordPress once it differs: a title erased stays empty.
	 *
	 * @param array<string,mixed> $parameter
	 * @return array{default?: mixed}
	 */
	public static function preset( array $parameter, string $type ): array {
		if ( 'boolean' === $type ) {
			return array( 'default' => ! empty( $parameter['default'] ) );
		}
		if ( ! isset( $parameter['default'] ) ) {
			return array();
		}

		return array(
			'default' => match ( true ) {
				'number' === $type || 'integer' === $type => (int) $parameter['default'],
				'string' === ( $parameter['type'] ?? '' ) => Texts::t( (string) $parameter['default'] ),
				default => (string) $parameter['default'],
			},
		);
	}

	/** The HTML of a block with the alignment the editor gave it (wide, full) on its wrapper, as WordPress names it. */
	public static function aligned( string $html, string $align ): string {
		return in_array( $align, array( 'wide', 'full' ), true ) ? (string) preg_replace( '/^(\s*<div class=")/', '$1align' . $align . ' ', $html, 1 ) : $html;
	}

	/**
	 * The attributes of a block as the parameters of its shortcode: a box left unchecked is no parameter, unless it is on
	 * by default (then it says no).
	 *
	 * @param array<string,mixed> $attributes
	 * @param array<string,mixed> $shortcode  the shortcode of the block, as the contract describes it
	 * @return array<string,mixed>
	 */
	public static function given( array $attributes, array $shortcode = array() ): array {
		$off = array();
		foreach ( (array) ( $shortcode['parameters'] ?? array() ) as $parameter ) {
			$name = self::attribute( (string) $parameter['name'] );
			if ( 'boolean' === ( $parameter['type'] ?? '' ) && ! empty( $parameter['default'] ) && false === ( $attributes[ $name ] ?? null ) ) {
				$off[ $name ] = '0';
			}
		}

		return $off + array_map( static fn ( $value ) => true === $value ? '1' : $value, array_filter( $attributes, static fn ( $value ) => false !== $value && null !== $value && '' !== $value ) );
	}
}
