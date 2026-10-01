/**
 * Webpack configuration for Ranklance Gutenberg scripts.
 *
 * Extends the @wordpress/scripts default config to compile the two
 * Gutenberg sidebar scripts into assets/build/ with auto-generated
 * dependency files (.asset.php).
 *
 * @package Ranklance
 * @since   1.0.0
 */

const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );
const path = require( 'path' );

module.exports = {
	...defaultConfig,
	entry: {
		'editorial-sidebar': path.resolve(
			__dirname,
			'assets/js/gutenberg/editorial-sidebar.js'
		),
		'meta-editor-sidebar': path.resolve(
			__dirname,
			'assets/js/gutenberg/meta-editor-sidebar.js'
		),
	},
	output: {
		...defaultConfig.output,
		path: path.resolve( __dirname, 'assets/build' ),
	},
};
