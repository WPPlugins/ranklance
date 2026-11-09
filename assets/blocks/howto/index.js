/**
 * Ranklance How-To — static container block (build-free).
 *
 * Holds one or more ranklance/howto-item children (each a locked step name +
 * details), so steps can be added/duplicated/reordered as units. Seeds one
 * empty step. The markup is saved into post content and parsed back into HowTo
 * JSON-LD by Content_Blocks (server side).
 */
( function ( blocks, element, blockEditor ) {
	var el = element.createElement;

	var TEMPLATE = [ [ 'ranklance/howto-item' ] ];

	blocks.registerBlockType( 'ranklance/howto', {
		edit: function () {
			return el(
				'div',
				blockEditor.useBlockProps( { className: 'ranklance-howto' } ),
				el( blockEditor.InnerBlocks, {
					allowedBlocks: [ 'ranklance/howto-item' ],
					template: TEMPLATE,
					templateInsertUpdatesSelection: false,
				} )
			);
		},
		save: function () {
			return el(
				'div',
				blockEditor.useBlockProps.save( { className: 'ranklance-howto' } ),
				el( blockEditor.InnerBlocks.Content )
			);
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor );
