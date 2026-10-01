/**
 * Ranklance admin JavaScript.
 *
 * Handles settings form AJAX submission, OAuth connection handlers,
 * integration test connections, cache clearing, import/export,
 * and toast notifications across all admin pages.
 *
 * @package Ranklance
 * @since   1.0.0
 */

/* global jQuery, ranklanceAdmin */

( function( $ ) {
	'use strict';

	/**
	 * Shows a dismissible admin notice.
	 *
	 * @param {string} message Notice text.
	 * @param {string} type    Notice type: success, error, warning, info.
	 */
	function showNotice( message, type ) {
		var $notice = $( '#ranklance-settings-notice' );
		if ( ! $notice.length ) {
			$notice = $( '<div id="ranklance-settings-notice" class="notice" style="display:none;"></div>' );
			$( '.ranklance-wrap h1' ).first().after( $notice );
		}
		$notice
			.removeClass( 'notice-success notice-error notice-warning notice-info' )
			.addClass( 'notice-' + type )
			.html( '<p>' + message + '</p>' )
			.slideDown( 200 );

		if ( 'error' !== type ) {
			setTimeout( function() {
				$notice.slideUp( 200 );
			}, 4000 );
		}
	}

	/**
	 * Serializes form data including unchecked checkboxes.
	 *
	 * @param {jQuery} $form The form element.
	 * @return {string} Serialized form data.
	 */
	function serializeForm( $form ) {
		return $form.serialize();
	}

	$( document ).ready( function() {

		// ── Settings form AJAX submission ────────────────────────────
		$( '#ranklance-settings-form' ).on( 'submit', function( e ) {
			e.preventDefault();

			var $form   = $( this );
			var $submit = $form.find( ':submit' );

			$submit.prop( 'disabled', true ).val( ranklanceAdmin.i18n.saving );

			$.post( ranklanceAdmin.ajaxUrl, {
				action: 'ranklance_save_settings',
				nonce:  $form.find( '[name="nonce"]' ).val(),
				tab:    $form.find( '[name="tab"]' ).val(),
				data:   serializeForm( $form )
			}, function( response ) {
				if ( response.success ) {
					showNotice( ranklanceAdmin.i18n.saved, 'success' );
					syncAgentRunButtons();
				} else {
					showNotice( response.data.message || ranklanceAdmin.i18n.error, 'error' );
				}
			} ).fail( function() {
				showNotice( ranklanceAdmin.i18n.error, 'error' );
			} ).always( function() {
				$submit.prop( 'disabled', false ).val( ranklanceAdmin.i18n.saved );
				setTimeout( function() {
					$submit.val( $form.find( '[name="tab"]' ).val() === 'integrations'
						? 'Save API Keys'
						: 'Save Settings'
					);
				}, 1500 );
			} );
		} );

		// ── Test connection buttons ─────────────────────────────────
		$( '.ranklance-test-connection' ).on( 'click', function() {
			var $btn         = $( this );
			var integration  = $btn.data( 'integration' );
			var $result      = $( '.ranklance-test-result[data-integration="' + integration + '"]' );

			// Read the key from the adjacent input field (if user hasn't saved yet).
			var $keyField  = $btn.closest( 'td' ).find( 'input[type="password"], input[type="text"]' );
			var fieldValue = $keyField.val();
			// If the field shows the masked placeholder, it means the saved key is being used — don't override.
			var liveKey    = ( fieldValue && '••••••••' !== fieldValue ) ? fieldValue : '';

			$btn.prop( 'disabled', true );
			$result.text( '...' ).removeClass( 'ranklance-test-ok ranklance-test-fail' );

			$.post( ranklanceAdmin.ajaxUrl, {
				action:      'ranklance_test_connection',
				nonce:       ranklanceAdmin.nonce,
				integration: integration,
				api_key:     liveKey
			}, function( response ) {
				if ( response.success ) {
					$result.text( response.data.message ).addClass( 'ranklance-test-ok' );
				} else {
					$result.text( response.data.message || 'Connection failed' ).addClass( 'ranklance-test-fail' );
				}
			} ).fail( function() {
				$result.text( 'Request failed' ).addClass( 'ranklance-test-fail' );
			} ).always( function() {
				$btn.prop( 'disabled', false );
			} );
		} );

		// ── Run agent button ────────────────────────────────────────
		$( '.ranklance-run-agent' ).on( 'click', function() {
			var $btn  = $( this );
			var agent = $btn.data( 'agent' );

			$btn.prop( 'disabled', true ).text( 'Scheduling...' );

			$.post( ranklanceAdmin.ajaxUrl, {
				action: 'ranklance_run_agent',
				nonce:  ranklanceAdmin.nonce,
				agent:  agent
			}, function( response ) {
				if ( response.success ) {
					showNotice( response.data.message, 'success' );
				} else {
					showNotice( response.data.message || 'Failed to schedule agent', 'error' );
				}
			} ).fail( function() {
				showNotice( 'Request failed', 'error' );
			} ).always( function() {
				var stillEnabled = isAgentEnabled( agent );
				$btn.prop( 'disabled', ! stillEnabled ).text( 'Run Now' );
			} );
		} );

		// ── Keep each "Run Now" button in sync with its Enabled toggle ──
		// The Agents tab saves over AJAX without a page reload, so the
		// server-rendered `disabled` attribute would otherwise stay stale
		// after toggling an agent on/off (T3-LINKING-002).
		function isAgentEnabled( agent ) {
			var $toggle = $( 'input[name="agent_' + agent + '_enabled"]' );
			return ! $toggle.length || $toggle.is( ':checked' );
		}

		function syncAgentRunButtons() {
			$( '.ranklance-run-agent' ).each( function() {
				var $btn    = $( this );
				var enabled = isAgentEnabled( $btn.data( 'agent' ) );
				$btn.prop( 'disabled', ! enabled );
				if ( enabled ) {
					$btn.removeAttr( 'title' );
				} else {
					$btn.attr( 'title', ranklanceAdmin.i18n.enableAgentFirst || 'Enable this agent first.' );
				}
			} );
		}

		$( document ).on( 'change', 'input[name^="agent_"][name$="_enabled"]', syncAgentRunButtons );

		// ── GSC per-query drill-down modal (2.12.3) ─────────────────
		var $gscModal = $( '#ranklance-gsc-modal' );

		function renderGscModal( data ) {
			var query = data.query || '';
			var trend = data.trend || [];
			var pages = data.pages || [];
			var html  = '<p><strong>' + query + '</strong> &mdash; last 28 days</p>';

			if ( trend.length ) {
				html += '<h3 style="margin-top:12px">' + ( ranklanceAdmin.i18n.gscTrend || 'Daily trend' ) + '</h3>';
				html += '<table class="wp-list-table widefat striped" style="font-size:12px">';
				html += '<thead><tr><th>Date</th><th>Impressions</th><th>Clicks</th><th>CTR%</th><th>Position</th></tr></thead><tbody>';
				trend.forEach( function( row ) {
					html += '<tr>'
						+ '<td>' + row.data_date + '</td>'
						+ '<td>' + row.impressions + '</td>'
						+ '<td>' + row.clicks + '</td>'
						+ '<td>' + row.ctr + '%</td>'
						+ '<td>' + row.position + '</td>'
						+ '</tr>';
				} );
				html += '</tbody></table>';
			}

			if ( pages.length ) {
				html += '<h3 style="margin-top:12px">' + ( ranklanceAdmin.i18n.gscTopPages || 'Top pages' ) + '</h3>';
				html += '<table class="wp-list-table widefat striped" style="font-size:12px">';
				html += '<thead><tr><th>URL</th><th>Impressions</th><th>Clicks</th><th>Position</th></tr></thead><tbody>';
				pages.forEach( function( row ) {
					html += '<tr>'
						+ '<td style="word-break:break-all">' + $( '<div>' ).text( row.url ).html() + '</td>'
						+ '<td>' + row.impressions + '</td>'
						+ '<td>' + row.clicks + '</td>'
						+ '<td>' + row.position + '</td>'
						+ '</tr>';
				} );
				html += '</tbody></table>';
			}

			if ( ! trend.length && ! pages.length ) {
				html += '<p>' + ( ranklanceAdmin.i18n.gscNoData || 'No data for this query in the last 28 days.' ) + '</p>';
			}

			$gscModal.find( '#ranklance-gsc-modal-body' ).html( html );
		}

		$( document ).on( 'click', '.ranklance-gsc-drilldown', function() {
			var query = $( this ).data( 'query' );
			$gscModal.find( '#ranklance-gsc-modal-body' ).html( '<p>' + ( ranklanceAdmin.i18n.gscLoading || 'Loading…' ) + '</p>' );
			$gscModal.show();

			$.post( ranklanceAdmin.ajaxUrl, {
				action: 'ranklance_gsc_query_detail',
				nonce:  ranklanceAdmin.nonce,
				query:  query
			}, function( response ) {
				if ( response.success ) {
					renderGscModal( response.data );
				} else {
					$gscModal.find( '#ranklance-gsc-modal-body' ).html(
						'<p class="ranklance-test-fail">' + ( response.data && response.data.message ? response.data.message : 'Error loading data.' ) + '</p>'
					);
				}
			} ).fail( function() {
				$gscModal.find( '#ranklance-gsc-modal-body' ).html( '<p class="ranklance-test-fail">Request failed.</p>' );
			} );
		} );

		$( document ).on( 'click', '#ranklance-gsc-modal-close', function() {
			$gscModal.hide();
		} );

		$( document ).on( 'click', '#ranklance-gsc-modal', function( e ) {
			if ( e.target === this ) {
				$gscModal.hide();
			}
		} );

		// ── Clear cache button ──────────────────────────────────────
		$( '#ranklance-clear-cache' ).on( 'click', function() {
			var $btn = $( this );
			$btn.prop( 'disabled', true );

			$.post( ranklanceAdmin.ajaxUrl, {
				action: 'ranklance_clear_cache',
				nonce:  ranklanceAdmin.nonce
			}, function( response ) {
				if ( response.success ) {
					showNotice( response.data.message, 'success' );
				} else {
					showNotice( 'Cache clear failed', 'error' );
				}
			} ).always( function() {
				$btn.prop( 'disabled', false );
			} );
		} );

		// ── Export settings ──────────────────────────────────────────
		$( '#ranklance-export-settings' ).on( 'click', function() {
			$.post( ranklanceAdmin.ajaxUrl, {
				action: 'ranklance_export_settings',
				nonce:  ranklanceAdmin.nonce
			}, function( response ) {
				if ( response.success ) {
					var blob = new Blob( [ JSON.stringify( response.data, null, 2 ) ], { type: 'application/json' } );
					var url  = URL.createObjectURL( blob );
					var a    = document.createElement( 'a' );
					a.href     = url;
					a.download = 'ranklance-settings.json';
					a.click();
					URL.revokeObjectURL( url );
				}
			} );
		} );

		// ── Import settings ───────────────────────────────���─────────
		$( '#ranklance-import-file' ).on( 'change', function( e ) {
			var file = e.target.files[ 0 ];
			if ( ! file ) {
				return;
			}

			var reader = new FileReader();
			reader.onload = function( ev ) {
				if ( ! window.confirm( 'Import settings from this file? Current settings will be overwritten.' ) ) {
					return;
				}
				$.post( ranklanceAdmin.ajaxUrl, {
					action:   'ranklance_import_settings',
					nonce:    ranklanceAdmin.nonce,
					settings: ev.target.result
				}, function( response ) {
					if ( response.success ) {
						showNotice( 'Settings imported. Reloading...', 'success' );
						setTimeout( function() {
							window.location.reload();
						}, 1000 );
					} else {
						showNotice( response.data.message || 'Import failed', 'error' );
					}
				} );
			};
			reader.readAsText( file );
		} );

		// ── Reset all settings ──────────────────────────────────────
		$( '#ranklance-reset-settings' ).on( 'click', function() {
			if ( ! window.confirm( 'Are you sure? This will delete ALL Ranklance settings.' ) ) {
				return;
			}
			if ( ! window.confirm( 'This cannot be undone. Are you really sure?' ) ) {
				return;
			}

			$.post( ranklanceAdmin.ajaxUrl, {
				action: 'ranklance_reset_settings',
				nonce:  ranklanceAdmin.nonce
			}, function( response ) {
				if ( response.success ) {
					showNotice( 'Settings reset. Reloading...', 'success' );
					setTimeout( function() {
						window.location.reload();
					}, 1000 );
				}
			} );
		} );

		// ── Connect GSC / GA4 from Settings page ──────────────────
		$( '#ranklance-connect-gsc-btn, #ranklance-connect-ga4-btn, #ranklance-connect-gsc-retry' ).on( 'click', function() {
			var $btn        = $( this );
			var integration = $btn.data( 'integration' );
			var $clientId     = $( '#' + integration + '_client_id' );
			var $clientSecret = $( '#' + integration + '_client_secret' );
			var originalText  = $btn.text();

			if ( ! $clientId.val() ) {
				showNotice( 'Enter your OAuth Client ID first.', 'error' );
				return;
			}
			if ( ! $clientSecret.val() || '••••••••' === $clientSecret.val() ) {
				showNotice( 'Enter your OAuth Client Secret first.', 'error' );
				return;
			}

			$btn.prop( 'disabled', true ).text( ranklanceAdmin.i18n.saving );

			$.post( ranklanceAdmin.ajaxUrl, {
				action:        'ranklance_start_oauth',
				nonce:         ranklanceAdmin.nonce,
				integration:   integration,
				client_id:     $clientId.val(),
				client_secret: $clientSecret.val()
			}, function( response ) {
				if ( response.success && response.data.auth_url ) {
					// Full-page redirect so the callback lands on the settings page.
					window.location.href = response.data.auth_url;
				} else {
					showNotice( response.data.message || ranklanceAdmin.i18n.error, 'error' );
					$btn.prop( 'disabled', false ).text( originalText );
				}
			} ).fail( function() {
				showNotice( ranklanceAdmin.i18n.error, 'error' );
				$btn.prop( 'disabled', false ).text( originalText );
			} );
		} );

		// ── Disconnect integration ────────────────────────────��─────
		$( '.ranklance-disconnect-btn' ).on( 'click', function() {
			var integration = $( this ).data( 'integration' );
			if ( ! window.confirm( 'Disconnect ' + integration.toUpperCase() + '?' ) ) {
				return;
			}

			$.post( ranklanceAdmin.ajaxUrl, {
				action:      'ranklance_disconnect_integration',
				nonce:       ranklanceAdmin.nonce,
				integration: integration
			}, function( response ) {
				if ( response.success ) {
					window.location.reload();
				}
			} );
		} );

		// ── GSC setup-guide modal ───────────────────────────────────
		$( document ).on( 'click', '.ranklance-gsc-guide-open', function( e ) {
			e.preventDefault();
			$( '#ranklance-gsc-guide' ).removeAttr( 'hidden' );
		} );

		$( document ).on( 'click', '.ranklance-gsc-guide-close', function( e ) {
			e.preventDefault();
			$( '#ranklance-gsc-guide' ).attr( 'hidden', 'hidden' );
		} );

		$( document ).on( 'click', '.ranklance-copy-btn', function() {
			var $btn   = $( this );
			var target = document.getElementById( $btn.data( 'copy-target' ) );
			if ( ! target || ! navigator.clipboard ) {
				return;
			}
			navigator.clipboard.writeText( target.textContent ).then( function() {
				var original = $btn.text();
				$btn.text( original + ' ✓' );
				setTimeout( function() {
					$btn.text( original );
				}, 1500 );
			} );
		} );
	} );
}( jQuery ) );
