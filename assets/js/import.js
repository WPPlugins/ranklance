/**
 * Import SEO Data admin page interactions.
 *
 * Detects importable SEO plugins, starts an Action Scheduler import, polls
 * progress, shows a result summary, and offers an undo.
 *
 * @package Ranklance
 * @since   1.2.0
 */

/* global jQuery, ranklanceImport */
( function ( $ ) {
	'use strict';

	var $detectBtn    = $( '#ranklance-detect-btn' ),
		$importBtn    = $( '#ranklance-import-btn' ),
		$undoBtn      = $( '#ranklance-undo-btn' ),
		$status       = $( '#ranklance-import-status' ),
		$message      = $( '.ranklance-import-message' ),
		$progressFill = $( '.ranklance-progress-fill' ),
		$results      = $( '#ranklance-import-results' ),
		$resultsBody  = $( '#ranklance-import-results-body' ),
		pollTimer     = null;

	/**
	 * Formats a printf-style i18n string with positional %1$d / %2$d tokens.
	 *
	 * @param {string} template The translatable template.
	 * @param {number} a        First substitution.
	 * @param {number} b        Second substitution.
	 * @return {string} Formatted string.
	 */
	function format( template, a, b ) {
		return template.replace( '%1$d', a ).replace( '%2$d', b );
	}

	/**
	 * Detect which SEO plugins have importable data.
	 */
	$detectBtn.on( 'click', function () {
		$detectBtn.prop( 'disabled', true );

		$.post( ranklanceImport.ajaxUrl, {
			action: 'ranklance_detect_importers',
			nonce:  ranklanceImport.nonce
		} )
		.done( function ( response ) {
			if ( ! response.success || ! Array.isArray( response.data ) ) {
				$message.text( ranklanceImport.i18n.noPlugins ).show();
				$status.removeClass( 'hidden' );
				return;
			}

			if ( 0 === response.data.length ) {
				$message.text( ranklanceImport.i18n.noPlugins );
				$status.removeClass( 'hidden' );
				return;
			}

			// Enable matching radios and append item counts.
			response.data.forEach( function ( importer ) {
				var $radio = $( 'input[name="ranklance_import_source"][value="' + importer.slug + '"]' );
				$radio.prop( 'disabled', false );
				$radio.closest( 'label' ).find( '.ranklance-import-count' ).remove();
				$radio.closest( 'label' ).append(
					$( '<span class="description ranklance-import-count"></span>' ).text(
						' — ' + importer.count + ' ' + ranklanceImport.i18n.detecting.replace( /\.\.\.$/, '' )
					)
				);
			} );
		} )
		.fail( function () {
			$message.text( ranklanceImport.i18n.error );
			$status.removeClass( 'hidden' );
		} )
		.always( function () {
			$detectBtn.prop( 'disabled', false );
		} );
	} );

	/**
	 * Enable import button when a source is selected.
	 */
	$( 'input[name="ranklance_import_source"]' ).on( 'change', function () {
		$importBtn.prop( 'disabled', false );
	} );

	/**
	 * Polls import progress and updates the bar; stops when complete.
	 */
	function pollProgress() {
		$.post( ranklanceImport.ajaxUrl, {
			action: 'ranklance_import_progress',
			nonce:  ranklanceImport.nonce
		} )
		.done( function ( response ) {
			if ( ! response.success ) {
				return;
			}

			var data = response.data;

			if ( ! data.active ) {
				clearInterval( pollTimer );
				pollTimer = null;
				$progressFill.css( 'width', '100%' );
				$message.text(
					format( ranklanceImport.i18n.summary, data.imported || 0, data.skipped || 0 )
				);
				renderResults( data );
				$undoBtn.removeClass( 'hidden' ).prop( 'disabled', false );
				$importBtn.prop( 'disabled', false );
				return;
			}

			$progressFill.css( 'width', ( data.percent || 0 ) + '%' );
			$message.text(
				format( ranklanceImport.i18n.summary, data.imported || 0, data.skipped || 0 )
			);
		} );
	}

	/**
	 * Start the import process.
	 */
	$importBtn.on( 'click', function () {
		var source = $( 'input[name="ranklance_import_source"]:checked' ).val();

		if ( ! source ) {
			return;
		}

		if ( ! window.confirm( ranklanceImport.i18n.confirm ) ) {
			return;
		}

		$importBtn.prop( 'disabled', true );
		$undoBtn.addClass( 'hidden' );
		$status.removeClass( 'hidden' );
		$results.addClass( 'hidden' );
		$message.text( ranklanceImport.i18n.importing );
		$progressFill.css( 'width', '5%' );

		$.post( ranklanceImport.ajaxUrl, {
			action: 'ranklance_start_import',
			source: source,
			nonce:  ranklanceImport.nonce
		} )
		.done( function ( response ) {
			if ( ! response.success ) {
				$message.text( ( response.data && response.data.message ) || ranklanceImport.i18n.error );
				$importBtn.prop( 'disabled', false );
				return;
			}

			$message.text( response.data.message );
			// Poll progress until the Action Scheduler batches finish.
			pollTimer = setInterval( pollProgress, 1500 );
		} )
		.fail( function () {
			$message.text( ranklanceImport.i18n.error );
			$importBtn.prop( 'disabled', false );
		} );
	} );

	/**
	 * Undo the most recent import.
	 */
	$undoBtn.on( 'click', function () {
		$undoBtn.prop( 'disabled', true );

		$.post( ranklanceImport.ajaxUrl, {
			action: 'ranklance_rollback_import',
			nonce:  ranklanceImport.nonce
		} )
		.done( function ( response ) {
			if ( response.success ) {
				$message.text( ( response.data && response.data.message ) || ranklanceImport.i18n.undone );
				$results.addClass( 'hidden' );
				$undoBtn.addClass( 'hidden' );
			} else {
				$message.text( ( response.data && response.data.message ) || ranklanceImport.i18n.error );
				$undoBtn.prop( 'disabled', false );
			}
		} )
		.fail( function () {
			$message.text( ranklanceImport.i18n.error );
			$undoBtn.prop( 'disabled', false );
		} );
	} );

	/**
	 * Render the import summary into the results table.
	 *
	 * @param {Object} data Progress payload {total, imported, skipped}.
	 */
	function renderResults( data ) {
		$resultsBody.empty();
		$resultsBody.append(
			'<tr>' +
				'<td>' + parseInt( data.total || 0, 10 ) + '</td>' +
				'<td>' + parseInt( data.imported || 0, 10 ) + '</td>' +
				'<td>' + parseInt( data.skipped || 0, 10 ) + '</td>' +
			'</tr>'
		);
		$results.removeClass( 'hidden' );
	}

} )( jQuery );
