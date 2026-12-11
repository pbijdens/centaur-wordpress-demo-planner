/**
 * Editor voor de blokken "Komende demo's" en "Hulp gezocht".
 * Geen bouwstap nodig: alleen de globale wp.*-pakketten. Titel, attributen en standaardwaarden komen uit block.json.
 */
( function ( wp ) {
	var el = wp.element.createElement;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var RangeControl = wp.components.RangeControl;
	var ToggleControl = wp.components.ToggleControl;
	var Disabled = wp.components.Disabled;
	var ServerSideRender = wp.serverSideRender;

	var MAX_WEKEN = 20;

	function bewerk( naam ) {
		return function ( props ) {
			var a = props.attributes;
			var zet = props.setAttributes;

			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: 'Instellingen' },
						el( RangeControl, {
							label: 'Aantal weken vooruit',
							help: 'Vanaf vandaag; maximaal ' + MAX_WEKEN + ' weken.',
							value: a.weken,
							min: 1,
							max: MAX_WEKEN,
							onChange: function ( v ) {
								zet( { weken: Math.max( 1, Math.min( MAX_WEKEN, parseInt( v, 10 ) || 6 ) ) } );
							},
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
						} ),
						el( ToggleControl, {
							label: 'Kop tonen',
							checked: !! a.toonKop,
							onChange: function ( v ) {
								zet( { toonKop: v } );
							},
							__nextHasNoMarginBottom: true,
						} ),
						el( ToggleControl, {
							label: 'Namen van begeleiders tonen',
							checked: !! a.toonBegeleiders,
							onChange: function ( v ) {
								zet( { toonBegeleiders: v } );
							},
							__nextHasNoMarginBottom: true,
						} )
					)
				),
				// Voorbeeld met echte gegevens, zoals bezoekers het zien.
				el( Disabled, null, el( ServerSideRender, { block: naam, attributes: a, skipBlockSupportAttributes: true } ) )
			);
		};
	}

	[ 'centaur/komende-demos', 'centaur/hulp-gezocht' ].forEach( function ( naam ) {
		wp.blocks.registerBlockType( naam, {
			edit: bewerk( naam ),
			save: function () {
				return null;
			},
		} );
	} );
} )( window.wp );
