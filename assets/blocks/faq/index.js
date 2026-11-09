/**
 * Ranklance FAQ — static container block (build-free).
 *
 * Holds one or more ranklance/faq-item children (each a locked question +
 * answer), so items can be added/duplicated/reordered as units. Seeds one
 * empty item. The markup is saved into post content and parsed back into
 * FAQPage JSON-LD by Content_Blocks (server side).
 */
( function ( blocks, element, blockEditor ) {
	var el = element.createElement;

	var TEMPLATE = [ [ 'ranklance/faq-item' ] ];

	blocks.registerBlockType( 'ranklance/faq', {
		edit: function () {
			return el(
				'div',
				blockEditor.useBlockProps( { className: 'ranklance-faq' } ),
				el( blockEditor.InnerBlocks, {
					allowedBlocks: [ 'ranklance/faq-item' ],
					template: TEMPLATE,
					templateInsertUpdatesSelection: false,
					// Visible "+" so users discover how to add more questions.
					renderAppender: blockEditor.InnerBlocks.ButtonBlockAppender,
				} )
			);
		},
		save: function () {
			return el(
				'div',
				blockEditor.useBlockProps.save( { className: 'ranklance-faq' } ),
				el( blockEditor.InnerBlocks.Content )
			);
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor );
