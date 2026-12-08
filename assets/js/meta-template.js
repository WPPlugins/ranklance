/**
 * Ranklance — resolves meta title/description templates in the editor.
 *
 * Mirrors Meta_Template_Resolver::resolve() (PHP) so the editor can show
 * what a post-type template will produce for the post being edited: as
 * the field placeholder, in the SERP preview and in the character count.
 * %title% and %excerpt% come from the live editor; every other token is
 * resolved on the server for this post and passed in.
 *
 * @package Ranklance
 * @since   2.1.1
 */

( function( window ) {
	'use strict';

	var TOKEN_PATTERN = /%(title|sitename|tagline|sep|category|excerpt|author|currentyear)%/g;

	/**
	 * Escapes a string for use inside a regular expression.
	 *
	 * @param {string} text Raw text.
	 * @return {string} Escaped text.
	 */
	function escapeRegExp( text ) {
		return text.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
	}

	/**
	 * Resolves a template string.
	 *
	 * @param {string} template Template, e.g. "%title% %sep% %sitename%".
	 * @param {Object} tokens   Server-resolved tokens: sitename, tagline, sep, category, author, currentyear.
	 * @param {Object} live     Live editor values: title, excerpt.
	 * @return {string} Resolved text, or '' when there is no template.
	 */
	function resolve( template, tokens, live ) {
		if ( ! template ) {
			return '';
		}

		var values = {
			title: live.title || '',
			excerpt: live.excerpt || '',
			sitename: tokens.sitename || '',
			tagline: tokens.tagline || '',
			sep: tokens.sep || ' | ',
			category: tokens.category || '',
			author: tokens.author || '',
			currentyear: tokens.currentyear || ''
		};

		// Single pass, like PHP strtr(): replaced text is never re-scanned.
		var output = template.replace( TOKEN_PATTERN, function( _match, name ) {
			return values[ name ];
		} );

		output = output.replace( /\s+/g, ' ' );

		// Drop separators left dangling by empty tokens ("| My title").
		var sepTrim = values.sep.trim();
		if ( sepTrim ) {
			var quoted = escapeRegExp( sepTrim );
			output = output.replace( new RegExp( '^(?:\\s*' + quoted + '\\s*)+|(?:\\s*' + quoted + '\\s*)+$', 'g' ), '' );
		}

		return output.trim();
	}

	/**
	 * Approximates WordPress's automatic excerpt from post content.
	 *
	 * shortcut: plain 55-word cut of the stripped HTML; WordPress also runs
	 * excerpt filters and strips shortcodes. Close enough for a preview.
	 *
	 * @param {string} excerpt Explicit excerpt, used as-is when set.
	 * @param {string} content Post content (HTML).
	 * @return {string} Excerpt text.
	 */
	function excerptFrom( excerpt, content ) {
		if ( excerpt && excerpt.trim() ) {
			return excerpt.replace( /<[^>]+>/g, ' ' ).replace( /\s+/g, ' ' ).trim();
		}

		var words = ( content || '' )
			.replace( /<!--[\s\S]*?-->/g, ' ' )
			.replace( /<[^>]+>/g, ' ' )
			.replace( /\s+/g, ' ' )
			.trim()
			.split( ' ' )
			.filter( Boolean );

		return words.length > 55 ? words.slice( 0, 55 ).join( ' ' ) + ' […]' : words.join( ' ' );
	}

	window.ranklanceMetaTemplate = {
		resolve: resolve,
		excerptFrom: excerptFrom
	};
}( window ) );
