const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

module.exports = {
	...defaultConfig,
	entry: {
		// Blocks found under src/ by --blocks-manifest.
		...defaultConfig.entry(),
		admin: './src/admin/index.js',
		'editor-preview': './src/editor-preview/index.js',
	},
};
