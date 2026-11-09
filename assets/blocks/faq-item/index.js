/**
 * Ranklance FAQ Item — a single question/answer unit inside the FAQ block.
 *
 * Build-free. Locks to exactly one heading (question) + one paragraph (answer)
 * via a templateLock'd InnerBlocks, so each item is a clean, duplicatable unit.
 * Only insertable inside ranklance/faq (see block.json "parent").
 */
( function ( blocks, element, blockEditor, i18n ) {
	var el = element.createElement;
	var __ = i18n.__;

	var TEMPLATE = [
		[ 'core/heading', { level: 3, placeholder: __( 'Question', 'ranklance' ) } ],
		[ 'core/paragraph', { placeholder: __( 'Answer', 'ranklance' ) } ],
	];

	blocks.registerBlockType( 'ranklance/faq-item', {
		edit: function () {
			return el(
				'div',
				blockEditor.useBlockProps( { className: 'ranklance-faq-item' } ),
				el( blockEditor.InnerBlocks, {
					allowedBlocks: [ 'core/heading', 'core/paragraph' ],
					template: TEMPLATE,
					templateLock: 'all',
				} )
			);
		},
		save: function () {
			return el(
				'div',
				blockEditor.useBlockProps.save( { className: 'ranklance-faq-item' } ),
				el( blockEditor.InnerBlocks.Content )
			);
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.i18n );
