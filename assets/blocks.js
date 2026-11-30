/* The blocks of the plugin in the editor: each is rendered by the site (the helpers of the grid), its options in the sidebar. */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var components = wp.components;
	var editor = wp.blockEditor;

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
				return el(
					'div',
					editor.useBlockProps(),
					el( editor.InspectorControls, null, el( components.PanelBody, { title: block.title }, controls ) ),
					el( wp.serverSideRender, { block: block.name, attributes: props.attributes } )
				);
			},
			save: function () {
				return null;
			},
		} );
	} );
}( window.wp ) );
