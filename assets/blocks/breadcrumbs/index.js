/**
 * Ranklance Breadcrumbs — dynamic (server-rendered) block editor registration.
 *
 * Hand-written and build-free: it drives the wp.* globals directly (no JSX, no
 * bundler) so the block ships without an npm build step. The front-end markup is
 * produced in PHP by Breadcrumb_Trail::render(); the editor previews it through
 * ServerSideRender. The block saves nothing (save → null) because it is dynamic.
 */
( function ( blocks, element, serverSideRender, blockEditor, i18n ) {
	var el = element.createElement;
	var __ = i18n.__;

	blocks.registerBlockType( 'ranklance/breadcrumbs', {
		edit: function () {
			return el(
				'div',
				blockEditor.useBlockProps(),
				el( serverSideRender, {
					block: 'ranklance/breadcrumbs',
					EmptyResponsePlaceholder: function () {
						return el(
							'p',
							{ style: { opacity: 0.6, margin: 0 } },
							__(
								'Breadcrumbs appear here on the published page.',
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
