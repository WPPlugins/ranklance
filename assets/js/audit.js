/**
 * Audit page interactions.
 *
 * Handles the Run Audit button: starts a crawl, shows a live progress bar
 * while polling for completion, then reloads the page to display results.
 *
 * @package Ranklance
 * @since   1.1.0
 */

/* global jQuery, ranklanceAudit */
( function ( $ ) {
	'use strict';

	var $btn          = $( '#ranklance-run-audit' ),
		$cancelBtn    = $( '#ranklance-cancel-audit' ),
		$cancelled    = $( '#ranklance-crawl-cancelled' ),
		$status       = $( '#ranklance-crawl-status' ),
		$progressWrap = $( '#ranklance-crawl-progress' ),
		$progressFill = $progressWrap.find( '.ranklance-progress-fill' ),
		$progressText = $progressWrap.find( '.ranklance-progress-text' ),
		$progressPct  = $progressWrap.find( '.ranklance-progress-pct' ),
		pollTimer     = null;

	/**
	 * Swaps the Run Audit button for the animated "Crawling…" status pill.
	 */
	function showCrawlingPill() {
		$btn.attr( 'hidden', 'hidden' );
		$status.removeAttr( 'hidden' );
		$cancelBtn.removeAttr( 'hidden' );
		$cancelled.attr( 'hidden', 'hidden' );
	}

	/**
	 * Restores the Run Audit button, hiding the status pill.
	 */
	function hideCrawlingPill() {
		$status.attr( 'hidden', 'hidden' );
		$cancelBtn.attr( 'hidden', 'hidden' );
		$btn.removeAttr( 'hidden' );
	}

	/**
	 * Stops the progress-polling interval.
	 */
	function stopPolling() {
		if ( null !== pollTimer ) {
			clearInterval( pollTimer );
			pollTimer = null;
		}
	}

	/**
	 * Updates the progress bar width and label text.
	 *
	 * @param {number} percent    0-100 fill width.
	 * @param {string} text       Label shown below the bar.
	 */
	function setProgress( percent, text ) {
		var clamped = Math.min( 100, percent );
		$progressFill.css( 'width', clamped + '%' );
		$progressText.text( text );
		$progressPct.text( Math.round( clamped ) + '%' );
	}

	/**
	 * Polls the server for crawl progress and updates the UI.
	 * Stops polling and reloads when the crawl is complete.
	 */
	function pollProgress() {
		$.post( ranklanceAudit.ajaxUrl, {
			action: 'ranklance_crawl_progress',
			nonce:  ranklanceAudit.nonce
		} )
		.done( function ( response ) {
			if ( ! response.success ) {
				return;
			}

			var data = response.data;

			if ( data.cancelled ) {
				// Crawl was cancelled — show the partial-results banner with Resume / Start Over.
				stopPolling();
				hideCrawlingPill();
				$progressWrap.attr( 'hidden', 'hidden' );
				$cancelled.find( '.ranklance-cancelled-text' ).text(
					ranklanceAudit.i18n.cancelledPartial
						.replace( '%1$d', data.completed )
						.replace( '%2$d', data.total )
				);
				$cancelled.removeAttr( 'hidden' );
				return;
			}

			if ( ! data.crawling ) {
				// Crawl finished — fill bar to 100% and reload to show results.
				stopPolling();
				setProgress( 100, ranklanceAudit.i18n.complete );
				setTimeout( function () {
					window.location.reload();
				}, 800 );
				return;
			}

			setProgress(
				data.percent,
				ranklanceAudit.i18n.progress
					.replace( '%1$d', data.completed )
					.replace( '%2$d', data.total )
			);
		} )
		.fail( function () {
			// Network error — keep polling; transient failures are common on slow hosts.
		} );
	}

	/**
	 * Click handler for the Run Audit button.
	 */
	$btn.on( 'click', function () {
		// Optimistically swap to the crawling pill; revert if the start fails.
		showCrawlingPill();

		$.post( ranklanceAudit.ajaxUrl, {
			action: 'ranklance_start_crawl',
			nonce:  ranklanceAudit.nonce
		} )
		.done( function ( response ) {
			if ( ! response.success ) {
				hideCrawlingPill();
				alert( response.data.message || ranklanceAudit.i18n.error );
				return;
			}

			// Show progress bar and start polling.
			$progressWrap.removeAttr( 'hidden' );
			setProgress( 0, response.data.message );
			pollTimer = setInterval( pollProgress, 2000 );
		} )
		.fail( function () {
			hideCrawlingPill();
			alert( ranklanceAudit.i18n.error );
		} );
	} );

	/**
	 * Escapes a string for safe insertion into HTML.
	 *
	 * @param {string} str Untrusted string.
	 * @return {string} Escaped string.
	 */
	function escapeHtml( str ) {
		return $( '<div>' ).text( null === str || undefined === str ? '' : str ).html();
	}

	/**
	 * Builds the affected-pages markup from an AJAX response.
	 *
	 * @param {Array}  pages      Page objects {post_id, title, url, technical_score}.
	 * @param {number} totalCount Total affected pages reported for this issue.
	 * @return {string} HTML markup.
	 */
	function renderPages( pages, totalCount ) {
		if ( ! pages || 0 === pages.length ) {
			return '<p class="ranklance-issue-pages-empty">' + escapeHtml( ranklanceAudit.i18n.noPages ) + '</p>';
		}

		var rows = pages.map( function ( page ) {
			var editUrl = ranklanceAudit.editUrl + encodeURIComponent( page.post_id ) + '&action=edit';
			return '<tr>' +
				'<td><a class="ranklance-issue-page-link" href="' + escapeHtml( editUrl ) + '">' + escapeHtml( page.title ) + '</a>' +
				'<a class="ranklance-issue-page-view" href="' + escapeHtml( page.url ) + '" target="_blank" rel="noopener">' + escapeHtml( ranklanceAudit.i18n.viewPage ) + '</a></td>' +
				'<td class="ranklance-num">' + escapeHtml( String( page.technical_score ) ) + '</td>' +
				'</tr>';
		} ).join( '' );

		var html = '<table class="ranklance-table ranklance-issue-pages-table">' +
			'<thead><tr>' +
			'<th>' + escapeHtml( ranklanceAudit.i18n.pageColumn ) + '</th>' +
			'<th class="ranklance-num">' + escapeHtml( ranklanceAudit.i18n.scoreColumn ) + '</th>' +
			'</tr></thead><tbody>' + rows + '</tbody></table>';

		// Free-tier truncation note: more pages affected than were returned.
		if ( totalCount > pages.length ) {
			html += '<p class="ranklance-issue-pages-more description">' +
				escapeHtml(
					ranklanceAudit.i18n.morePages
						.replace( '%1$d', pages.length )
						.replace( '%2$d', totalCount )
				) + '</p>';
		}

		return html;
	}

	/**
	 * Lazy-loads the affected pages for an expanded issue row.
	 *
	 * @param {jQuery} $pages     The detail row's pages container.
	 * @param {string} issueType  Issue type identifier.
	 * @param {number} totalCount Total affected pages for this issue.
	 */
	function loadIssuePages( $pages, issueType, totalCount ) {
		$pages.html( '<p class="ranklance-issue-pages-loading">' + escapeHtml( ranklanceAudit.i18n.loading ) + '</p>' );

		$.get( ranklanceAudit.ajaxUrl, {
			action:     'ranklance_issue_pages',
			nonce:      ranklanceAudit.nonce,
			issue_type: issueType
		} )
		.done( function ( response ) {
			if ( ! response.success ) {
				$pages.html( '<p class="ranklance-issue-pages-empty">' + escapeHtml( ranklanceAudit.i18n.error ) + '</p>' );
				return;
			}
			$pages.html( renderPages( response.data, totalCount ) ).attr( 'data-loaded', '1' );
		} )
		.fail( function () {
			$pages.html( '<p class="ranklance-issue-pages-empty">' + escapeHtml( ranklanceAudit.i18n.error ) + '</p>' );
		} );
	}

	/**
	 * Toggles an issue row's detail panel, lazy-loading pages on first open.
	 *
	 * @param {jQuery} $row The clicked issue row.
	 */
	function toggleIssueRow( $row ) {
		var $detail   = $row.next( '.ranklance-issue-detail' ),
			expanded  = 'true' === $row.attr( 'aria-expanded' );

		if ( expanded ) {
			$detail.attr( 'hidden', 'hidden' );
			$row.attr( 'aria-expanded', 'false' ).removeClass( 'is-expanded' );
			return;
		}

		$detail.removeAttr( 'hidden' );
		$row.attr( 'aria-expanded', 'true' ).addClass( 'is-expanded' );

		var $pages = $detail.find( '.ranklance-issue-pages' );
		if ( '0' === $pages.attr( 'data-loaded' ) ) {
			loadIssuePages( $pages, $row.data( 'issue-type' ), parseInt( $row.data( 'issue-count' ), 10 ) || 0 );
		}
	}

	$( '.ranklance-issues-table' ).on( 'click', '.ranklance-issue-row', function () {
		toggleIssueRow( $( this ) );
	} );

	// Keyboard support: Enter or Space toggles the focused row.
	$( '.ranklance-issues-table' ).on( 'keydown', '.ranklance-issue-row', function ( e ) {
		if ( 13 === e.which || 32 === e.which ) {
			e.preventDefault();
			toggleIssueRow( $( this ) );
		}
	} );

	/**
	 * Starts a fresh crawl (used by the main, stale, and Start Over buttons).
	 */
	function startCrawl() {
		showCrawlingPill();
		$.post( ranklanceAudit.ajaxUrl, {
			action: 'ranklance_start_crawl',
			nonce:  ranklanceAudit.nonce
		} )
		.done( function ( response ) {
			if ( ! response.success ) {
				hideCrawlingPill();
				alert( response.data.message || ranklanceAudit.i18n.error );
				return;
			}
			$progressWrap.removeAttr( 'hidden' );
			setProgress( 0, response.data.message );
			stopPolling();
			pollTimer = setInterval( pollProgress, 2000 );
		} )
		.fail( function () {
			hideCrawlingPill();
			alert( ranklanceAudit.i18n.error );
		} );
	}

	// Cancel an in-progress audit.
	$cancelBtn.on( 'click', function () {
		$cancelBtn.prop( 'disabled', true );
		$.post( ranklanceAudit.ajaxUrl, {
			action: 'ranklance_cancel_crawl',
			nonce:  ranklanceAudit.nonce
		} )
		.always( function () {
			$cancelBtn.prop( 'disabled', false );
			// Let the next poll surface the cancelled banner.
			pollProgress();
		} );
	} );

	// Resume a cancelled audit from the last completed batch.
	$( '#ranklance-resume-audit' ).on( 'click', function () {
		$.post( ranklanceAudit.ajaxUrl, {
			action: 'ranklance_resume_crawl',
			nonce:  ranklanceAudit.nonce
		} )
		.done( function ( response ) {
			if ( ! response.success ) {
				alert( response.data.message || ranklanceAudit.i18n.error );
				return;
			}
			$cancelled.attr( 'hidden', 'hidden' );
			showCrawlingPill();
			$progressWrap.removeAttr( 'hidden' );
			stopPolling();
			pollTimer = setInterval( pollProgress, 2000 );
		} );
	} );

	// Start over: discard the cancelled run and crawl fresh.
	$( '#ranklance-startover-audit' ).on( 'click', function () {
		$cancelled.attr( 'hidden', 'hidden' );
		startCrawl();
	} );

	// Stale-data banner "Run New Audit" button.
	$( '#ranklance-run-audit-stale' ).on( 'click', startCrawl );

	// Severity filter tabs.
	$( '.ranklance-severity-tabs' ).on( 'click', '.ranklance-severity-tab', function () {
		var severity = $( this ).data( 'severity' );

		$( '.ranklance-severity-tab' ).removeClass( 'is-active' ).attr( 'aria-selected', 'false' );
		$( this ).addClass( 'is-active' ).attr( 'aria-selected', 'true' );

		$( '.ranklance-issue-row' ).each( function () {
			var $row    = $( this ),
				$detail = $row.next( '.ranklance-issue-detail' ),
				match   = 'all' === severity || $row.data( 'severity' ) === severity;

			$row.toggle( match );
			if ( ! match ) {
				// Collapse any open detail rows that are being hidden.
				$detail.attr( 'hidden', 'hidden' );
				$row.attr( 'aria-expanded', 'false' ).removeClass( 'is-expanded' );
			}
		} );
	} );

} )( jQuery );
