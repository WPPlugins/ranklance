/**
 * Ranklance onboarding wizard JavaScript.
 *
 * Handles step navigation, data collection, AJAX saves,
 * and OAuth connection flows during initial setup.
 *
 * @package Ranklance
 * @since   1.0.0
 */

/* global jQuery, ranklanceOnboarding */

( function( $ ) {
	'use strict';

	var currentStep = 1;
	var totalSteps  = 4;

	/**
	 * Shows the specified step and updates progress.
	 *
	 * @param {number} step Step number (1-4).
	 */
	function showStep( step ) {
		currentStep = step;

		$( '.ranklance-onboarding-step' ).removeClass( 'active' );
		$( '.ranklance-onboarding-step[data-step="' + step + '"]' ).addClass( 'active' );

		$( '.ranklance-step-dot' ).removeClass( 'active completed' );
		$( '.ranklance-step-dot' ).each( function() {
			var dotStep = parseInt( $( this ).data( 'step' ), 10 );
			if ( dotStep < step ) {
				$( this ).addClass( 'completed' );
			} else if ( dotStep === step ) {
				$( this ).addClass( 'active' );
			}
		} );

		$( '#ranklance-progress-fill' ).css( 'width', ( step / totalSteps * 100 ) + '%' );

		$( '#ranklance-onboard-back' ).toggle( step > 1 );

		if ( step === totalSteps ) {
			$( '#ranklance-onboard-next' ).text( ranklanceOnboarding.i18n.finish );
		} else {
			$( '#ranklance-onboard-next' ).text( ranklanceOnboarding.i18n.next );
		}
	}

	/**
	 * Collects data for the current step.
	 *
	 * @return {Object} Step data keyed by field name.
	 */
	function getStepData() {
		var data = {};

		if ( 1 === currentStep ) {
			data.site_type   = $( 'input[name="site_type"]:checked' ).val() || '';
			data.brand_name  = $( '#ranklance-brand-name' ).val() || '';
			data.entity_type = $( 'input[name="entity_type"]:checked' ).val() || 'organization';
			data.brand_logo  = $( '#ranklance-brand-logo' ).val() || '';
		} else if ( 2 === currentStep ) {
			data.claude_api_key = $( '#ranklance-onboard-claude-key' ).val();
			data.gsc_connected  = $( '.ranklance-connect-status[data-integration="gsc"]' ).hasClass( 'connected' );
			data.ga4_connected  = $( '.ranklance-connect-status[data-integration="ga4"]' ).hasClass( 'connected' );
		} else if ( 3 === currentStep ) {
			data.agents = [];
			$( 'input[name="agents[]"]:checked' ).each( function() {
				data.agents.push( $( this ).val() );
			} );
		} else if ( 4 === currentStep ) {
			data.digest_frequency = $( '#ranklance-onboard-digest' ).val();
			data.email            = $( '#ranklance-onboard-email' ).val();
		}

		return data;
	}

	/**
	 * Saves the current step data via AJAX.
	 *
	 * @param {Function} callback Called on success.
	 */
	function saveStep( callback ) {
		var $btn = $( '#ranklance-onboard-next' );
		$btn.prop( 'disabled', true );

		$.post( ranklanceOnboarding.ajaxUrl, {
			action:    'ranklance_onboarding_save',
			nonce:     $( '#ranklance_onboarding_nonce' ).val(),
			step:      currentStep,
			step_data: getStepData()
		}, function( response ) {
			if ( response.success ) {
				if ( callback ) {
					callback();
				}
			} else {
				window.alert( response.data.message || ranklanceOnboarding.i18n.error );
			}
		} ).fail( function() {
			window.alert( ranklanceOnboarding.i18n.error );
		} ).always( function() {
			$btn.prop( 'disabled', false );
		} );
	}

	/**
	 * Completes onboarding and redirects to dashboard.
	 */
	function completeOnboarding() {
		$.post( ranklanceOnboarding.ajaxUrl, {
			action: 'ranklance_onboarding_complete',
			nonce:  $( '#ranklance_onboarding_nonce' ).val()
		}, function( response ) {
			if ( response.success && response.data.redirect_url ) {
				window.location.href = response.data.redirect_url;
			}
		} );
	}

	$( document ).ready( function() {

		// ── Next / Finish button ────────────────────────────────────
		$( '#ranklance-onboard-next' ).on( 'click', function() {
			saveStep( function() {
				if ( currentStep < totalSteps ) {
					showStep( currentStep + 1 );
				} else {
					completeOnboarding();
				}
			} );
		} );

		// ── Back button ─────────────────────────────────────────────
		$( '#ranklance-onboard-back' ).on( 'click', function() {
			if ( currentStep > 1 ) {
				showStep( currentStep - 1 );
			}
		} );

		// ── Site type card selection ────────────────────────────────
		$( '.ranklance-site-type-card' ).on( 'click', function() {
			$( '.ranklance-site-type-card' ).removeClass( 'selected' );
			$( this ).addClass( 'selected' );
			$( this ).find( 'input[type="radio"]' ).prop( 'checked', true );
		} );

		// ── Credential field validation ────────────────────────────
		function validateCredentialFields() {
			$( '[data-integration]' ).each( function() {
				var integration = $( this ).data( 'integration' );
				var $clientId = $( '#ranklance-' + integration + '-client-id' );
				var $clientSecret = $( '#ranklance-' + integration + '-client-secret' );
				var $connectBtn = $( '#ranklance-connect-' + integration );

				// Enable button only if both fields have values
				if ( $clientId.val() && $clientSecret.val() ) {
					$connectBtn.prop( 'disabled', false );
				} else {
					$connectBtn.prop( 'disabled', true );
				}
			} );
		}

		// Validate on page load
		validateCredentialFields();

		// Validate on input/change
		$( '.ranklance-credential-fields input' ).on( 'input change', function() {
			validateCredentialFields();
		} );

		// ── OAuth connect buttons ───────────────────────────────────
		$( '.ranklance-connect-btn' ).on( 'click', function() {
			var $btn        = $( this );
			var integration = $btn.data( 'integration' );
			var $clientId = $( '#ranklance-' + integration + '-client-id' );
			var $clientSecret = $( '#ranklance-' + integration + '-client-secret' );
			var originalText = $btn.text();

			$btn.prop( 'disabled', true ).text( ranklanceOnboarding.i18n.connecting );

			$.post( ranklanceOnboarding.ajaxUrl, {
				action:         'ranklance_start_oauth',
				nonce:          ranklanceOnboarding.nonce,
				integration:    integration,
				client_id:      $clientId.val(),
				client_secret:  $clientSecret.val()
			}, function( response ) {
				if ( response.success && response.data.auth_url ) {
					var authWindow = window.open( response.data.auth_url, 'ranklance_oauth', 'width=600,height=700' );

					var checkInterval = setInterval( function() {
						if ( authWindow && authWindow.closed ) {
							clearInterval( checkInterval );
							$( '.ranklance-connect-status[data-integration="' + integration + '"]' )
								.addClass( 'connected' )
								.text( ranklanceOnboarding.i18n.connected );
							$btn.text( ranklanceOnboarding.i18n.connected ).addClass( 'button-disabled' );
						}
					}, 500 );
				} else {
					window.alert( response.data.message || ranklanceOnboarding.i18n.error );
					$btn.prop( 'disabled', false ).text( originalText );
				}
			} ).fail( function() {
				window.alert( ranklanceOnboarding.i18n.error );
				$btn.prop( 'disabled', false ).text( originalText );
			} );
		} );

		// ── GSC setup-guide modal ───────────────────────────────────
		$( document ).on( 'click', '.ranklance-gsc-guide-open', function ( e ) {
			e.preventDefault();
			$( '#ranklance-gsc-guide' ).removeAttr( 'hidden' );
		} );

		$( document ).on( 'click', '.ranklance-gsc-guide-close', function ( e ) {
			e.preventDefault();
			$( '#ranklance-gsc-guide' ).attr( 'hidden', 'hidden' );
		} );

		$( document ).on( 'click', '.ranklance-copy-btn', function () {
			var $btn   = $( this );
			var target = document.getElementById( $btn.data( 'copy-target' ) );
			if ( ! target || ! navigator.clipboard ) {
				return;
			}
			navigator.clipboard.writeText( target.textContent ).then( function () {
				var original = $btn.text();
				$btn.text( original + ' ✓' );
				setTimeout( function () {
					$btn.text( original );
				}, 1500 );
			} );
		} );

		showStep( 1 );
	} );
}( jQuery ) );
