/* The blocks of the plugin in the editor: each is rendered by the site (the helpers of the grid), its options in the sidebar. */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var components = wp.components;
	var editor = wp.blockEditor;

	// The menu of the visitor, an item of the Navigation block of WordPress: drawn by the site for who looks at the page; in the
	// editor, what the one editing would see
	var menu = window.w4osUserMenu;
	if ( menu ) {
		wp.hooks.addFilter( 'blocks.registerBlockType', 'w4os/user-menu-in-navigation', function ( settings, name ) {
			if ( name === 'core/navigation' && Array.isArray( settings.allowedBlocks ) && settings.allowedBlocks.indexOf( menu.name ) < 0 ) {
				settings = Object.assign( {}, settings, { allowedBlocks: settings.allowedBlocks.concat( [ menu.name ] ) } );
			}
			return settings;
		} );
		// A link placed in the menu may be shown on conditions: kept with the link, the choices are the contract's
		wp.hooks.addFilter( 'blocks.registerBlockType', 'w4os/user-menu-conditions', function ( settings, name ) {
			if ( name === 'core/navigation-link' ) {
				var attributes = {};
				attributes[ menu.when ] = { type: 'object' };
				settings = Object.assign( {}, settings, { attributes: Object.assign( {}, settings.attributes, attributes ) } );
			}
			return settings;
		} );
		wp.hooks.addFilter( 'editor.BlockEdit', 'w4os/user-menu-conditions', wp.compose.createHigherOrderComponent( function ( BlockEdit ) {
			return function ( props ) {
				var inMenu = wp.data.useSelect( function ( select ) {
					return props.name === 'core/navigation-link' && select( 'core/block-editor' ).getBlockParentsByBlockName( props.clientId, menu.name ).length > 0;
				}, [ props.clientId, props.name ] );
				if ( ! inMenu || ! menu.conditions.length ) {
					return el( BlockEdit, props );
				}
				var when = props.attributes[ menu.when ] || {};
				return el(
					wp.element.Fragment,
					null,
					el( BlockEdit, props ),
					el( editor.InspectorControls, null, el( components.PanelBody, { title: menu.title }, menu.conditions.map( function ( condition ) {
						// The values keep their type (yes or no, a level): chosen by their place in the list
						var chosen = condition.values.findIndex( function ( value ) {
							return value.value === when[ condition.name ];
						} );
						return el( components.SelectControl, {
							key: condition.name,
							label: condition.label,
							value: chosen < 0 ? '' : String( chosen ),
							options: [ { label: '', value: '' } ].concat( condition.values.map( function ( value, index ) {
								return { label: value.label, value: String( index ) };
							} ) ),
							onChange: function ( index ) {
								var next = Object.assign( {}, when );
								if ( index === '' ) {
									delete next[ condition.name ];
								} else {
									next[ condition.name ] = condition.values[ parseInt( index, 10 ) ].value;
								}
								var change = {};
								change[ menu.when ] = Object.keys( next ).length ? next : undefined;
								props.setAttributes( change );
							},
						} );
					} ) ) )
				);
			};
		}, 'w4osUserMenuConditions' ) );
		wp.blocks.registerBlockType( menu.name, {
			apiVersion: 3,
			title: menu.title,
			icon: 'admin-users',
			category: 'theme',
			parent: [ 'core/navigation' ],
			supports: { html: false, reusable: false },
			edit: function () {
				// The entry the one editing would see, then the links the site adds under it
				return el(
					'div',
					editor.useBlockProps( { className: 'wp-block-navigation-item' } ),
					el( 'span', { className: 'wp-block-navigation-item__content' }, el( 'span', { className: 'wp-block-navigation-item__label' }, menu.label ) ),
					el( editor.InnerBlocks, { allowedBlocks: [ 'core/navigation-link' ], renderAppender: editor.InnerBlocks.ButtonBlockAppender } )
				);
			},
			save: function () {
				return el( editor.InnerBlocks.Content );
			},
		} );
	}

	( window.w4osBlocks || [] ).forEach( function ( block ) {
		wp.blocks.registerBlockType( block.name, {
			apiVersion: 3,
			title: block.title,
			description: block.description,
			icon: block.icon,
			category: 'widgets',
			attributes: block.attributes,
			supports: { html: false, align: [ 'wide', 'full' ] },
			edit: function ( props ) {
				var controls = block.options.map( function ( option ) {
					var common = {
						key: option.name,
						label: option.label,
						onChange: function ( value ) {
							var change = {};
							change[ option.name ] = option.type === 'number' ? ( value === '' ? undefined : parseInt( value, 10 ) ) : value;
							props.setAttributes( change );
						},
					};
					if ( option.type === 'boolean' ) {
						return el( components.ToggleControl, Object.assign( { checked: !! props.attributes[ option.name ] }, common ) );
					}
					if ( option.choices && option.choices.length ) {
						return el( components.SelectControl, Object.assign( {
							value: props.attributes[ option.name ] === undefined ? '' : props.attributes[ option.name ],
							options: ( option.preset ? [] : [ { label: '', value: '' } ] ).concat( option.choices.map( function ( choice ) {
								return { label: choice, value: choice };
							} ) ),
						}, common ) );
					}
					return el( components.TextControl, Object.assign( {
						type: option.type === 'number' ? 'number' : 'text',
						value: props.attributes[ option.name ] === undefined ? '' : props.attributes[ option.name ],
					}, common ) );
				} );
				// What the site draws for it; a block its script draws on the page (a map) shows nothing here: a still
				// placeholder then says which block it is, in the words of its description
				var drawn = wp.element.useRef( null );
				var state = wp.element.useState( false );
				wp.element.useEffect( function () {
					var box = drawn.current;
					if ( ! box ) {
						return;
					}
					var measure = function () {
						var loading = box.querySelector( '.components-spinner, .components-placeholder' );
						// Something drawn besides its title: an element with nothing under it that takes room
						var shown = Array.prototype.some.call( box.querySelectorAll( '*' ), function ( part ) {
							return ! part.closest( 'h1, h2, h3, h4, h5, h6' ) && part.childElementCount === 0 && part.offsetHeight >= 8 && part.offsetWidth >= 8;
						} );
						state[ 1 ]( ! loading && box.childElementCount > 0 && ! shown );
					};
					var watcher = new ( box.ownerDocument.defaultView.MutationObserver )( measure );
					watcher.observe( box, { childList: true, subtree: true } );
					measure();
					return function () {
						watcher.disconnect();
					};
				}, [] );
				return el(
					'div',
					editor.useBlockProps(),
					el( editor.InspectorControls, null, el( components.PanelBody, { title: block.title }, controls ) ),
					el( 'div', { ref: drawn, className: 'w4os-drawn' }, el( wp.serverSideRender, { block: block.name, attributes: props.attributes } ) ),
					state[ 0 ] ? el( components.Placeholder, { icon: block.icon, label: props.attributes.title || block.title, instructions: block.description } ) : null
				);
			},
			save: function () {
				return null;
			},
		} );
	} );
}( window.wp ) );
