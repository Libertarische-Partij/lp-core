/**
 * LP-blokken in de editor (zonder bouwstap).
 * Elk blok toont een voorbeeld via de server en heeft zijn instellingen in de zijbalk.
 * De definities komen uit PHP (window.lpCoreEditor), zodat LP Core en LP Video één script delen.
 */
( function ( wp ) {
	if ( ! wp || ! wp.blocks || ! window.lpCoreEditor ) {
		return;
	}
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var be = wp.blockEditor;
	var c = wp.components;
	var SSR = wp.serverSideRender;
	var data = window.lpCoreEditor;

	/* ---- Koppeling "LP-pagina": knoppen die hun link uit LP instellingen halen ---- */
	if ( wp.blocks.registerBlockBindingsSource && ! ( wp.blocks.getBlockBindingsSource && wp.blocks.getBlockBindingsSource( 'lp-core/pagina' ) ) ) {
		var fields = Object.keys( data.pages ).map( function ( key ) {
			return { label: data.pages[ key ].label, type: 'string', args: { key: key } };
		} );
		wp.blocks.registerBlockBindingsSource( {
			name: 'lp-core/pagina',
			label: 'LP-pagina',
			getValues: function ( props ) {
				var out = {};
				Object.keys( props.bindings || {} ).forEach( function ( attr ) {
					var key = ( ( props.bindings[ attr ] || {} ).args || {} ).key;
					out[ attr ] = data.pages[ key ] ? data.pages[ key ].url : '';
				} );
				return out;
			},
			canUserEditValue: function () {
				return false;
			},
			getFieldsList: function () {
				return fields;
			},
		} );
	}

	/* ---- Blokken ---- */
	function control( name, field, attrs, setAttributes ) {
		var value = attrs[ name ];
		var onChange = function ( v ) {
			var next = {};
			next[ name ] = field.type === 'number' ? Number( v ) : v;
			setAttributes( next );
		};
		if ( field.type === 'number' ) {
			return el( c.RangeControl, { key: name, label: field.label, value: value, min: field.min || 0, max: field.max || 50, onChange: onChange } );
		}
		if ( field.type === 'select' ) {
			return el( c.SelectControl, {
				key: name,
				label: field.label,
				value: value,
				options: Object.keys( field.options ).map( function ( v ) {
					return { value: v, label: field.options[ v ] };
				} ),
				onChange: onChange,
			} );
		}
		return el( c.TextControl, { key: name, label: field.label, value: value || '', onChange: onChange } );
	}

	Object.keys( data.blocks ).forEach( function ( ns ) {
		Object.keys( data.blocks[ ns ] ).forEach( function ( slug ) {
			var def = data.blocks[ ns ][ slug ];
			var name = ns + '/' + slug;
			if ( wp.blocks.getBlockType( name ) && wp.blocks.getBlockType( name ).edit ) {
				return;
			}
			var placeholder = function () {
				return el(
					c.Placeholder,
					{ icon: def.icon, label: def.title, instructions: def.context || def.desc },
					null
				);
			};
			wp.blocks.registerBlockType( name, {
				apiVersion: 3,
				title: def.title,
				description: def.desc,
				category: 'libertaire-partij',
				icon: def.icon,
				edit: function ( props ) {
					var blockProps = be.useBlockProps();
					var controls = Object.keys( def.fields || {} ).map( function ( f ) {
						return control( f, def.fields[ f ], props.attributes, props.setAttributes );
					} );
					return el(
						Fragment,
						null,
						controls.length
							? el( be.InspectorControls, null, el( c.PanelBody, { title: 'Instellingen', initialOpen: true }, controls ) )
							: null,
						el(
							'div',
							blockProps,
							el( SSR, {
								block: name,
								attributes: props.attributes,
								EmptyResponsePlaceholder: placeholder,
								ErrorResponsePlaceholder: placeholder,
							} )
						)
					);
				},
				save: function () {
					return null;
				},
			} );
		} );
	} );
} )( window.wp );
