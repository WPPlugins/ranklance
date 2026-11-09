/**
 * Ranklance Custom Schema — JSON-LD input block (build-free).
 *
 * Stores raw JSON-LD in the `json` attribute (persisted in the block comment).
 * It saves no visible markup; Content_Blocks decodes the attribute server-side
 * and merges valid JSON-LD (must be an object with an @type) into the @graph.
 */
( function ( blocks, element, blockEditor, i18n ) {
	var el = element.createElement;
	var __ = i18n.__;

	blocks.registerBlockType( 'ranklance/schema', {
		edit: function ( props ) {
			return el(
				'div',
				blockEditor.useBlockProps( { className: 'ranklance-schema-block' } ),
				el(
					'label',
					{ style: { display: 'block', fontWeight: 600, marginBottom: '4px' } },
					__( 'Custom JSON-LD schema', 'ranklance' )
				),
				el( 'textarea', {
					value: props.attributes.json || '',
					onChange: function ( e ) {
						props.setAttributes( { json: e.target.value } );
					},
					rows: 8,
					spellCheck: false,
					style: { width: '100%', fontFamily: 'monospace' },
					placeholder: '{ "@type": "Recipe", "name": "..." }',
				} )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.i18n );
