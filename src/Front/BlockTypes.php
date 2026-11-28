<?php

namespace W4OS\WP\Front;

use W4OS\Bridge\Blocks;
use W4OS\WP\Texts;

/**
 * The blocks of the editor, by the names of w4os 2.x (a page made with them keeps working): each shows a block of the helpers, as
 * its shortcode does, with the same options.
 */
final class BlockTypes {

	/** Each block of the editor: the block of the helpers it shows, its icon, its options. */
	public const BLOCKS = array(
		'grid-info'         => array(
			'block'   => 'grid-info',
			'icon'    => 'info-outline',
			'options' => array( 'title', 'level' ),
		),
		'grid-status'       => array(
			'block'   => 'grid-status',
			'icon'    => 'chart-bar',
			'options' => array( 'title', 'level' ),
		),
		'avatar-profile'    => array(
			'block'   => 'profile',
			'icon'    => 'admin-users',
			'options' => array( 'title', 'level', 'name' ),
		),
		'popular-places'    => array(
			'block'   => 'popular_places',
			'icon'    => 'location',
			'options' => array( 'title', 'level', 'max', 'include_hypergrid', 'include_landsales' ),
		),
		'web-search'        => array(
			'block'   => 'search',
			'icon'    => 'search',
			'options' => array( 'title', 'level' ),
		),
		'destination-guide' => array(
			'block'   => 'destination_guide',
			'icon'    => 'location-alt',
			'options' => array( 'title', 'level' ),
		),
		'new-avatars'       => array(
			'block'   => 'new_users',
			'icon'    => 'groups',
			'options' => array( 'title', 'level' ),
		),
	);

	/** The options of the blocks: their type in the editor, the catalog key of their label. */
	private const OPTIONS = array(
		'title'             => array( 'string', 'shortcode_option_title' ),
		'level'             => array( 'string', 'shortcode_option_level' ),
		'name'              => array( 'string', 'shortcode_option_name' ),
		'max'               => array( 'number', 'shortcode_option_count' ),
		'include_hypergrid' => array( 'boolean', 'shortcode_option_include_hypergrid' ),
		'include_landsales' => array( 'boolean', 'shortcode_option_include_landsales' ),
	);

	/** The title of each block in the editor. */
	private static function titles(): array {
		return array(
			'grid-info'         => __( 'Grid info', 'w4os' ),
			'grid-status'       => __( 'Grid status', 'w4os' ),
			'avatar-profile'    => __( 'Avatar profile', 'w4os' ),
			'popular-places'    => __( 'Popular places', 'w4os' ),
			'web-search'        => __( 'Web search', 'w4os' ),
			'destination-guide' => __( 'Destinations guide', 'w4os' ),
			'new-avatars'       => __( 'New avatars', 'w4os' ),
		);
	}

	public static function register(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script( 'w4os-blocks', plugins_url( 'assets/blocks.js', W4OS_PLUGIN_FILE ), array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render' ), W4OS_VERSION, true );
		$titles = self::titles();
		$editor = array();
		foreach ( self::BLOCKS as $name => $block ) {
			$attributes = array();
			$options    = array();
			foreach ( $block['options'] as $option ) {
				[ $type, $label ]      = self::OPTIONS[ $option ];
				$attributes[ $option ] = array( 'type' => $type ) + ( 'boolean' === $type ? array( 'default' => false ) : array() );
				$options[]             = array(
					'name'  => $option,
					'type'  => $type,
					'label' => Texts::t( $label ),
				);
			}
			register_block_type(
				"w4os/$name",
				array(
					'api_version'     => 3,
					'title'           => $titles[ $name ],
					'category'        => 'widgets',
					'icon'            => $block['icon'],
					'attributes'      => $attributes,
					'supports'        => array( 'html' => false ),
					'editor_script'   => 'w4os-blocks',
					'render_callback' => static fn ( array $given ): string => 'profile' === $block['block'] ? Profile::render( Blocks::shortcodeArgs( self::given( $given ) ) ) : Shortcodes::block( $block['block'], Blocks::shortcodeArgs( self::given( $given ) ) ),
				)
			);
			$help     = 'block_' . ( 'new_users' === $block['block'] ? 'new_avatars' : str_replace( '-', '_', $block['block'] ) ) . '_help';
			$editor[] = array(
				'name'        => "w4os/$name",
				'title'       => $titles[ $name ],
				'description' => Texts::has( $help ) ? Texts::t( $help ) : '',
				'icon'        => $block['icon'],
				'attributes'  => $attributes,
				'options'     => $options,
			);
		}
		wp_add_inline_script( 'w4os-blocks', 'window.w4osBlocks = ' . wp_json_encode( $editor ) . ';', 'before' );
	}

	/**
	 * The attributes of a block as the options of its shortcode: a box left unchecked is no option.
	 *
	 * @param array<string,mixed> $attributes
	 * @return array<string,mixed>
	 */
	public static function given( array $attributes ): array {
		return array_map( static fn ( $value ) => true === $value ? '1' : $value, array_filter( $attributes, static fn ( $value ) => false !== $value && null !== $value && '' !== $value ) );
	}
}
