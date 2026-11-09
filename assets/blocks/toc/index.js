/**
 * Ranklance Table of Contents — dynamic (server-rendered) block.
 *
 * Build-free: drives the wp.* globals directly (no JSX/bundler). The list is
 * produced in PHP by Content_Blocks::render_toc() from the page's headings;
 * the editor previews it through ServerSideRender. Saves nothing (dynamic).
 */
( function ( blocks, element, serverSideRender, blockEditor, i18n ) {
	var el = element.createElement;
	var __ = i18n.__;

	blocks.registerBlockType( 'ranklance/toc', {
		edit: function () {
			return el(
				'div',
				blockEditor.useBlockProps(),
				el( serverSideRender, {
					block: 'ranklance/toc',
					EmptyResponsePlaceholder: function () {
						return el(
							'p',
							{ style: { opacity: 0.6, margin: 0 } },
							__(
								'Table of contents appears here once the page has at least two headings.',
								'ranklance'
							)
						);
					},
				} )
			);
		},
		save: function () {
			return null;
		},
	} );
} )(
	window.wp.blocks,
	window.wp.element,
	window.wp.serverSideRender,
	window.wp.blockEditor,
	window.wp.i18n
);
