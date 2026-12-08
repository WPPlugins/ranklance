/**
 * Ranklance — Classic editor SERP preview for meta title and description.
 *
 * Updates the live SERP preview as users type in the SEO title and
 * meta description fields within the classic editor metabox.
 *
 * @package Ranklance
 * @since   1.0.0
 */

/* global jQuery, ranklanceMetaEditor */

( function( $ ) {
	'use strict';

	var config = ranklanceMetaEditor;
	var i18n = config.i18n;

	/**
	 * Truncates text to a max length and appends an ellipsis.
	 *
	 * @param {string} text     Text to truncate.
	 * @param {number} maxLen   Maximum length.
	 * @return {string} Truncated text.
	 */
	function truncate( text, maxLen ) {
		if ( text.length <= maxLen ) {
			return text;
		}
		return text.substring( 0, maxLen ) + '…';
	}

	/**
	 * Updates the character counter element.
	 *
	 * @param {jQuery}  $counter  Counter element.
	 * @param {number}  length    Current text length.
	 * @param {number}  maxLen    Maximum recommended length.
	 */
	function updateCounter( $counter, length, amberFrom, maxLen ) {
		var remaining = maxLen - length;

		$counter.removeClass( 'ranklance-char-ok ranklance-char-warn ranklance-char-over' );

		if ( 0 === length ) {
			$counter.text( '' );
			return;
		}

		if ( length > maxLen ) {
			$counter.text( i18n.tooLong ).addClass( 'ranklance-char-over' );
		} else if ( length >= amberFrom ) {
			$counter.text( remaining + ' ' + i18n.charsRemaining ).addClass( 'ranklance-char-warn' );
		} else {
			$counter.text( remaining + ' ' + i18n.charsRemaining ).addClass( 'ranklance-char-ok' );
		}
	}

	/**
	 * Updates the SERP preview with current field values.
	 */
	function updatePreview() {
		var seoTitle = $( '#ranklance-meta-title' ).val() || '';
		var seoDesc = $( '#ranklance-meta-description' ).val() || '';
		var postTitle = $( '#title' ).val() || '';

		// What the frontend uses when a field is empty: the post-type template.
		var metaTemplate = config.metaTemplate || { templates: {}, tokens: {} };
		var resolver = window.ranklanceMetaTemplate;
		var templateTitle = '';
		var templateDesc = '';
		if ( resolver ) {
			var live = {
				title: postTitle,
				excerpt: resolver.excerptFrom( $( '#excerpt' ).val() || '', $( '#content' ).val() || '' )
			};
			templateTitle = resolver.resolve( metaTemplate.templates.title, metaTemplate.tokens, live );
			templateDesc = resolver.resolve( metaTemplate.templates.description, metaTemplate.tokens, live );
		}
		$( '#ranklance-meta-title' ).attr( 'placeholder', templateTitle || postTitle );
		$( '#ranklance-meta-description' ).attr( 'placeholder', templateDesc );

		seoTitle = seoTitle || templateTitle;
		seoDesc = seoDesc || templateDesc;

		var displayTitle = seoTitle || postTitle || '';
		var titleWithSite = displayTitle + ' — ' + config.siteName;

		var viewMode = $( '.ranklance-serp-toggle-btn.active' ).data( 'mode' ) || 'desktop';
		var maxTitleLen = 'mobile' === viewMode ? 55 : 60;
		var maxDescLen = 'mobile' === viewMode ? 120 : 160;

		$( '.ranklance-serp-title' ).text( truncate( titleWithSite, maxTitleLen ) );

		if ( seoDesc ) {
			$( '.ranklance-serp-description' ).text( truncate( seoDesc, maxDescLen ) );
		} else {
			$( '.ranklance-serp-description' ).text( 'No meta description set. Search engines will use content from your page.' );
		}

		// Update counters.
		updateCounter(
			$( '#ranklance-title-counter' ),
			seoTitle.length,
			config.titleAmberLength || 55,
			config.titleMaxLength
		);
		updateCounter(
			$( '#ranklance-desc-counter' ),
			seoDesc.length,
			config.descAmberLength || 150,
			config.descMaxLength
		);
	}

	$( document ).ready( function() {
		// Bind input events.
		$( '#ranklance-meta-title, #ranklance-meta-description, #title, #excerpt' ).on( 'input keyup', updatePreview );

		// SERP view mode toggle.
		$( '.ranklance-serp-toggle-btn' ).on( 'click', function() {
			var $btn = $( this );
			$( '.ranklance-serp-toggle-btn' ).removeClass( 'active' );
			$btn.addClass( 'active' );

			var mode = $btn.data( 'mode' );
			$( '.ranklance-serp-preview' )
				.removeClass( 'ranklance-serp-desktop ranklance-serp-mobile' )
				.addClass( 'ranklance-serp-' + mode );

			updatePreview();
		});

		// Initial render.
		updatePreview();
	});
}( jQuery ) );
