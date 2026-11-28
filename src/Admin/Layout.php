<?php

namespace W4OS\WP\Admin;

/**
 * How the admin is laid out: its pages, their tabs, what each shows. The one place that says it, until the contract of the engine
 * does: nothing else in the plugin places a page or a setting.
 */
final class Layout {

	/**
	 * The pages, in the order of the menu: a list of the engine (`list`: its type), a settings form (`settings`: its group), or a
	 * page of the plugin; its label a key of the catalog of the engine.
	 */
	public const PAGES = array(
		'w4os'            => array(
			'kind'  => 'status',
			'label' => 'dashboard_title',
		),
		'w4os-settings'   => array( 'kind' => 'settings' ),
		'w4os-avatars'    => array(
			'list'  => 'avatars',
			'label' => 'manage_title',
		),
		'w4os-regions'    => array(
			'list'  => 'regions',
			'label' => 'regions_title',
		),
		'w4os-simulators' => array(
			'list'  => 'simulators',
			'label' => 'simulators_title',
		),
		'w4os-search'     => array(
			'settings' => 'search',
			'label'    => 'settings_menu_search',
		),
		'w4os-guide'      => array(
			'settings' => 'guide',
			'label'    => 'settings_menu_guide',
		),
		'w4os-economy'    => array(
			'settings' => 'economy',
			'label'    => 'settings_menu_economy',
		),
		'w4os-offline'    => array(
			'settings' => 'offline',
			'label'    => 'settings_menu_offline',
		),
		'w4os-assets'     => array(
			'settings' => 'assets',
			'label'    => 'settings_menu_assets',
		),
		'w4os-shortcodes' => array( 'kind' => 'shortcodes' ),
		'w4os-health'     => array( 'kind' => 'health' ),
	);

	/**
	 * The tabs of a page, in their order: each its label (a key of the catalog; none: Connection) and its parts, as SettingsPage
	 * takes them. A list page has its list as its first tab. The layout is the one of the engine: the grid, how it is reached
	 * (with its Robust), its services; what is about the avatars with the avatars, the map with the regions.
	 */
	public const TABS = array(
		'w4os-settings' => array(
			'grid'       => array(
				'label' => 'settings_menu_grid',
				'parts' => array(
					array(
						'settings' => 'grid',
						'only'     => array( 'grid', 'links' ),
					),
				),
			),
			'connection' => array(
				'label' => null,
				'parts' => array(
					array( 'own' => 'connection' ),
					array(
						'settings' => 'grid',
						'only'     => array( 'robust' ),
						'title'    => 'group_robust',
					),
				),
			),
			'services'   => array(
				'label' => 'group_services',
				'parts' => array(
					array( 'own' => 'helpers' ),
					array(
						'settings' => 'grid',
						'only'     => array( 'services' ),
					),
				),
			),
		),
		'w4os-avatars'  => array(
			'models'   => array(
				'label' => 'settings_models',
				'parts' => array( array( 'settings' => 'models' ) ),
			),
			'settings' => array(
				'label' => 'settings_avatars',
				'parts' => array(
					array( 'settings' => 'avatars' ),
					array(
						'settings' => 'grid',
						'only'     => array( 'avatars' ),
					),
					array( 'own' => 'avatars' ),
				),
			),
		),
		'w4os-regions'  => array(
			'map' => array(
				'label' => 'settings_menu_map',
				'parts' => array( array( 'settings' => 'map' ) ),
			),
		),
	);

	/**
	 * The title of a group of the health report, by its file: in plain words.
	 *
	 * @return array<string,string>
	 */
	public static function healthTitles(): array {
		return array(
			'get_grid_info' => __( 'Grid info', 'w4os' ),
			'pages'         => __( 'Pages', 'w4os' ),
			'guide'         => __( 'Destination guide', 'w4os' ),
			'options'       => __( 'Grid options', 'w4os' ),
			'modules'       => __( 'Modules', 'w4os' ),
			'runtime'       => __( 'Runtime', 'w4os' ),
			'files'         => __( 'Files', 'w4os' ),
			'cache'         => __( 'Cache', 'w4os' ),
		);
	}
}
