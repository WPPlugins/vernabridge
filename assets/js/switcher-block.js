/* Language Switcher block (server-rendered, no build step). */
( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var c = wp.components;

	wp.blocks.registerBlockType( 'vernabridge/language-switcher', {
		apiVersion: 3,
		title: __( 'Language Switcher', 'vernabridge' ),
		description: __( 'Let visitors switch between your site languages.', 'vernabridge' ),
		category: 'widgets',
		icon: 'translation',
		keywords: [ 'language', 'translate', 'vernabridge' ],
		edit: function ( props ) {
			var a = props.attributes;
			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el(
						c.PanelBody,
						{ title: __( 'Switcher', 'vernabridge' ) },
						el( c.SelectControl, {
							label: __( 'Style', 'vernabridge' ),
							value: a.style,
							options: [
								{ label: __( 'Dropdown', 'vernabridge' ), value: 'dropdown' },
								{ label: __( 'Inline list', 'vernabridge' ), value: 'list' },
								{ label: __( 'Pills', 'vernabridge' ), value: 'pills' },
							],
							onChange: function ( v ) { props.setAttributes( { style: v } ); },
							__nextHasNoMarginBottom: true,
						} ),
						el( c.SelectControl, {
							label: __( 'Language names', 'vernabridge' ),
							value: a.names,
							options: [
								{ label: __( 'Native (Español)', 'vernabridge' ), value: 'native' },
								{ label: __( 'English (Spanish)', 'vernabridge' ), value: 'english' },
								{ label: __( 'Code (ES)', 'vernabridge' ), value: 'code' },
								{ label: __( 'Hidden', 'vernabridge' ), value: 'none' },
							],
							onChange: function ( v ) { props.setAttributes( { names: v } ); },
							__nextHasNoMarginBottom: true,
						} ),
						el( c.ToggleControl, {
							label: __( 'Show flags', 'vernabridge' ),
							checked: a.flags,
							onChange: function ( v ) { props.setAttributes( { flags: v } ); },
							__nextHasNoMarginBottom: true,
						} )
					)
				),
				el( wp.serverSideRender, { block: 'vernabridge/language-switcher', attributes: a } )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
