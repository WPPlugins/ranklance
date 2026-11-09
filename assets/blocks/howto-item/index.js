/**
 * Ranklance How-To Step — a single step unit inside the How-To block.
 *
 * Build-free. Locks to exactly one heading (step name) + one paragraph (step
 * details) via a templateLock'd InnerBlocks, so each step is a clean,
 * duplicatable unit. Only insertable inside ranklance/howto (see block.json).
 */
( function ( blocks, element, blockEditor, i18n ) {
	var el = element.createElement;
	var __ = i18n.__;

	var TEMPLATE = [
		[ 'core/heading', { level: 3, placeholder: __( 'Step name', 'ranklance' ) } ],
		[ 'core/paragraph', { placeholder: __( 'Step details', 'ranklance' ) } ],
	];

	blocks.registerBlockType( 'ranklance/howto-item', {
		edit: function () {
			return el(
				'div',
				blockEditor.useBlockProps( { className: 'ranklance-howto-item' } ),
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
				blockEditor.useBlockProps.save( { className: 'ranklance-howto-item' } ),
				el( blockEditor.InnerBlocks.Content )
			);
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.i18n );
