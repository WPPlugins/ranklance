/**
 * Ranklance — Gutenberg sidebar panel for SEO title, description, robots,
 * Open Graph overrides, and the read-only AEO score breakdown.
 *
 * Registers a PluginDocumentSettingPanel with text fields for the custom
 * SEO title and meta description, a live SERP preview, robots toggles, a
 * per-post Social Preview override, and the 8-dimension AEO breakdown.
 *
 * @package Ranklance
 * @since   1.0.0
 */

/* global ranklanceMetaEditor */

( function() {
	'use strict';

	var registerPlugin = wp.plugins.registerPlugin;
	var PluginDocumentSettingPanel = wp.editPost.PluginDocumentSettingPanel;
	var TextControl = wp.components.TextControl;
	var TextareaControl = wp.components.TextareaControl;
	var ToggleControl = wp.components.ToggleControl;
	var Button = wp.components.Button;
	var ButtonGroup = wp.components.ButtonGroup;
	var useSelect = wp.data.useSelect;
	var useDispatch = wp.data.useDispatch;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var useRef = wp.element.useRef;
	var createElement = wp.element.createElement;
	var __ = wp.i18n.__;

	var config = ranklanceMetaEditor;
	var i18n = config.i18n;

	// Post-type meta templates, previewed live (see assets/js/meta-template.js).
	var metaTemplate = config.metaTemplate || { templates: {}, tokens: {} };
	var templateResolver = window.ranklanceMetaTemplate || {
		resolve: function() { return ''; },
		excerptFrom: function() { return ''; }
	};
	var templateUsesExcerpt = -1 !== String( metaTemplate.templates.description || '' ).indexOf( '%excerpt%' ) ||
		-1 !== String( metaTemplate.templates.title || '' ).indexOf( '%excerpt%' );

	/**
	 * Truncates a string to a pixel-approximate character limit.
	 *
	 * @param {string} text      Text to truncate.
	 * @param {number} maxChars  Maximum character count.
	 * @return {string} Truncated text with ellipsis if needed.
	 */
	function truncateText( text, maxChars ) {
		if ( text.length <= maxChars ) {
			return text;
		}
		return text.substring( 0, maxChars ) + '…';
	}

	/**
	 * Returns a CSS class name based on a 3-tier character count status.
	 *
	 * Green when comfortably within the limit, amber in the warning band
	 * just below the maximum, red when over the maximum.
	 *
	 * @param {number} length    Current string length.
	 * @param {number} amberFrom  Length at which the amber warning band begins.
	 * @param {number} maxLen     Maximum recommended length.
	 * @return {string} CSS class suffix.
	 */
	function getCharClass( length, amberFrom, maxLen ) {
		if ( 0 === length ) {
			return '';
		}
		if ( length > maxLen ) {
			return 'ranklance-char-over';
		}
		if ( length >= amberFrom ) {
			return 'ranklance-char-warn';
		}
		return 'ranklance-char-ok';
	}

	/**
	 * SERP Preview component showing desktop or mobile Google result.
	 */
	function SerpPreview( props ) {
		var title = props.title;
		var description = props.description;
		var url = props.url;
		var viewMode = props.viewMode;

		var maxTitleLen = 'mobile' === viewMode ? 55 : 60;
		var maxDescLen = 'mobile' === viewMode ? 120 : 160;

		var displayTitle = truncateText( title || __( 'Post Title', 'ranklance' ), maxTitleLen );
		var displayDesc = truncateText( description || __( 'Google will auto-generate a snippet from your content.', 'ranklance' ), maxDescLen );

		var wrapperClass = 'ranklance-serp-preview ranklance-serp-' + viewMode;

		return createElement( 'div', { className: wrapperClass },
			createElement( 'div', { className: 'ranklance-serp-url' }, url ),
			createElement( 'div', { className: 'ranklance-serp-title' }, displayTitle ),
			createElement( 'div', { className: 'ranklance-serp-description' }, displayDesc )
		);
	}

	/**
	 * Character counter component with a 3-tier (green/amber/red) status.
	 */
	function CharCounter( props ) {
		var length = props.length;
		var amberFrom = props.amberFrom;
		var maxLength = props.maxLength;
		var remaining = maxLength - length;
		var charClass = getCharClass( length, amberFrom, maxLength );

		if ( 0 === length ) {
			return null;
		}

		var text = remaining >= 0
			? remaining + ' ' + i18n.charsRemaining
			: i18n.tooLong;

		return createElement( 'span', { className: 'ranklance-char-count ' + charClass }, text );
	}

	/**
	 * Renders a single AEO dimension bar with score / max.
	 */
	function AeoDimension( props ) {
		var dim = props.dimension;
		var pct = dim.max > 0 ? Math.round( ( dim.score / dim.max ) * 100 ) : 0;

		return createElement( 'div', { className: 'ranklance-aeo-dimension' },
			createElement( 'div', { className: 'ranklance-aeo-dimension-head' },
				createElement( 'span', { className: 'ranklance-aeo-dimension-label' }, dim.label ),
				createElement( 'span', { className: 'ranklance-aeo-dimension-score' }, dim.score + ' / ' + dim.max )
			),
			createElement( 'div', { className: 'ranklance-aeo-bar' },
				createElement( 'div', {
					className: 'ranklance-aeo-bar-fill',
					style: { width: pct + '%' }
				} )
			)
		);
	}

	/**
	 * After a save rescored the post (its saved AEO breakdown changed),
	 * fetches the new snapshot so the panel shows it without a reload.
	 *
	 * @param {Function} setAeo Setter for the panel's AEO snapshot.
	 */
	function useAeoRefreshOnSave( setAeo ) {
		var savedBreakdown = useSelect( function( select ) {
			var meta = select( 'core/editor' ).getCurrentPostAttribute( 'meta' ) || {};
			return meta._ranklance_aeo_breakdown || '';
		}, [] );
		var last = useRef( savedBreakdown );

		useEffect( function() {
			if ( savedBreakdown === last.current ) {
				return;
			}
			last.current = savedBreakdown;

			wp.ajax.post( 'ranklance_aeo_snapshot', {
				nonce:   config.nonce,
				post_id: config.postId
			} ).then( function( data ) {
				if ( data && data.aeo ) {
					setAeo( data.aeo );
				}
			} );
		}, [ savedBreakdown ] );
	}

	/**
	 * AEO score breakdown section: total badge, optional previous-score
	 * comparison, an explanatory note for thin content, and 8 dimension bars.
	 * With no saved score, offers "Calculate now".
	 */
	function AeoBreakdown() {
		var aeoState = useState( config.aeo );
		var aeo = aeoState[0];
		var setAeo = aeoState[1];

		var calcState = useState( 'idle' );
		var calcStatus = calcState[0];
		var setCalcStatus = calcState[1];

		useAeoRefreshOnSave( setAeo );

		if ( ! aeo ) {
			return null;
		}

		// No score saved yet: explain why and offer to calculate it now.
		if ( ! aeo.available ) {
			if ( ! aeo.scorable ) {
				return null;
			}

			return createElement( 'div', { className: 'ranklance-aeo-section ranklance-aeo-empty' },
				createElement( 'div', { className: 'ranklance-aeo-header' },
					createElement( 'strong', null, i18n.aeoTitle )
				),
				createElement( 'p', { className: 'ranklance-aeo-note' },
					'error' === calcStatus ? i18n.aeoCalcError : i18n.aeoNone
				),
				createElement( Button, {
					variant:  'secondary',
					isBusy:   'calculating' === calcStatus,
					disabled: 'calculating' === calcStatus,
					onClick:  function() {
						setCalcStatus( 'calculating' );
						// wp.ajax.post resolves with the JSON `data` of a success response.
						wp.ajax.post( 'ranklance_aeo_calculate', {
							nonce:   config.nonce,
							post_id: config.postId
						} ).then( function( data ) {
							if ( data && data.aeo ) {
								setAeo( data.aeo );
								setCalcStatus( 'idle' );
							} else {
								setCalcStatus( 'error' );
							}
						} ).fail( function() {
							setCalcStatus( 'error' );
						} );
					}
				}, 'calculating' === calcStatus ? i18n.aeoCalculating : i18n.aeoCalculate )
			);
		}

		var children = [];

		var badgeText = String( aeo.score );
		if ( null !== aeo.previous && undefined !== aeo.previous ) {
			badgeText += ' (' + i18n.aeoWas + ' ' + aeo.previous + ')';
		}

		children.push(
			createElement( 'div', { className: 'ranklance-aeo-header', key: 'head' },
				createElement( 'strong', null, i18n.aeoTitle ),
				createElement( 'span', { className: 'ranklance-aeo-total ' + ( aeo.color || '' ) }, badgeText )
			)
		);

		if ( aeo.note ) {
			children.push( createElement( 'p', { className: 'ranklance-aeo-note', key: 'note' }, aeo.note ) );
		}

		( aeo.dimensions || [] ).forEach( function( dim, index ) {
			children.push( createElement( AeoDimension, { dimension: dim, key: 'dim-' + index } ) );
		} );

		return createElement( 'div', { className: 'ranklance-aeo-section' }, children );
	}

	/**
	 * Main sidebar panel component.
	 */
	function RanklanceMetaPanel() {
		var meta = useSelect( function( select ) {
			return select( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {};
		}, [] );

		var postTitle = useSelect( function( select ) {
			return select( 'core/editor' ).getEditedPostAttribute( 'title' ) || '';
		}, [] );

		var permalink = useSelect( function( select ) {
			return select( 'core/editor' ).getPermalink() || '';
		}, [] );

		// Only read (and serialize) the content when a template needs %excerpt%.
		var liveExcerpt = useSelect( function( select ) {
			if ( ! templateUsesExcerpt ) {
				return '';
			}
			var editor = select( 'core/editor' );
			return templateResolver.excerptFrom( editor.getEditedPostAttribute( 'excerpt' ) || '', editor.getEditedPostContent() || '' );
		}, [] );

		var editPost = useDispatch( 'core/editor' ).editPost;

		var seoTitle = meta[ config.metaTitleKey ] || '';
		var seoDesc = meta[ config.metaDescKey ] || '';
		var noindex = !! meta[ config.noindexKey ];
		var nofollow = !! meta[ config.nofollowKey ];
		var ogTitle = meta[ config.ogTitleKey ] || '';
		var ogDesc = meta[ config.ogDescKey ] || '';
		var ogImage = meta[ config.ogImageKey ] || '';
		var focusKeyword = meta[ config.focusKeywordKey ] || '';

		var viewModeState = useState( 'desktop' );
		var viewMode = viewModeState[0];
		var setViewMode = viewModeState[1];

		// What the frontend will use when the field is empty: the template, if set.
		var liveValues = { title: postTitle, excerpt: liveExcerpt };
		var templateTitle = templateResolver.resolve( metaTemplate.templates.title, metaTemplate.tokens, liveValues );
		var templateDesc = templateResolver.resolve( metaTemplate.templates.description, metaTemplate.tokens, liveValues );

		var displayTitle = seoTitle || templateTitle || postTitle;
		var displayTitleWithSite = displayTitle + ' — ' + config.siteName;
		var displayDesc = seoDesc || templateDesc;

		function updateMeta( key, value ) {
			var newMeta = {};
			newMeta[ key ] = value;
			editPost( { meta: newMeta } );
		}

		// Title fallback hint (shown when no custom SEO title is set).
		var titleHelp = i18n.titleHelp;
		if ( '' === seoTitle ) {
			titleHelp = templateTitle ? i18n.titleFromTemplate : i18n.autoGenerated;
		}
		var descHelp = '' === seoDesc && templateDesc ? i18n.descFromTemplate : i18n.descHelp;

		var children = [
			createElement( TextControl, {
				key: 'title',
				label: i18n.titleLabel,
				help: titleHelp,
				value: seoTitle,
				onChange: function( value ) {
					updateMeta( config.metaTitleKey, value );
				},
				placeholder: templateTitle || postTitle
			} ),
			createElement( CharCounter, {
				key: 'title-count',
				length: ( seoTitle || templateTitle ).length,
				amberFrom: config.titleAmberLength,
				maxLength: config.titleMaxLength
			} ),
			createElement( TextareaControl, {
				key: 'desc',
				label: i18n.descLabel,
				help: descHelp,
				value: seoDesc,
				onChange: function( value ) {
					updateMeta( config.metaDescKey, value );
				},
				placeholder: templateDesc,
				rows: 3
			} ),
			createElement( CharCounter, {
				key: 'desc-count',
				length: displayDesc.length,
				amberFrom: config.descAmberLength,
				maxLength: config.descMaxLength
			} ),
			createElement( TextControl, {
				key: 'focus',
				label: i18n.focusLabel,
				help: i18n.focusHelp,
				value: focusKeyword,
				onChange: function( value ) {
					updateMeta( config.focusKeywordKey, value );
				}
			} ),
			createElement( 'div', { className: 'ranklance-serp-section', key: 'serp' },
				createElement( 'div', { className: 'ranklance-serp-header' },
					createElement( 'strong', null, i18n.serpPreview ),
					createElement( ButtonGroup, { className: 'ranklance-serp-toggle' },
						createElement( Button, {
							variant: 'desktop' === viewMode ? 'primary' : 'secondary',
							size: 'small',
							onClick: function() { setViewMode( 'desktop' ); }
						}, i18n.desktop ),
						createElement( Button, {
							variant: 'mobile' === viewMode ? 'primary' : 'secondary',
							size: 'small',
							onClick: function() { setViewMode( 'mobile' ); }
						}, i18n.mobile )
					)
				),
				createElement( SerpPreview, {
					title: displayTitleWithSite,
					description: displayDesc,
					url: permalink,
					viewMode: viewMode
				} )
			),
			createElement( AeoBreakdown, { key: 'aeo' } ),
			createElement( 'div', { className: 'ranklance-robots-section', key: 'robots' },
				createElement( 'strong', null, i18n.robotsTitle ),
				createElement( ToggleControl, {
					label: i18n.noindexLabel,
					checked: noindex,
					onChange: function( value ) {
						updateMeta( config.noindexKey, value );
					}
				} ),
				noindex ? createElement( 'p', { className: 'ranklance-robots-warning' }, i18n.noindexWarning ) : null,
				createElement( ToggleControl, {
					label: i18n.nofollowLabel,
					checked: nofollow,
					onChange: function( value ) {
						updateMeta( config.nofollowKey, value );
					}
				} )
			),
			createElement( 'div', { className: 'ranklance-social-section', key: 'social' },
				createElement( 'strong', null, i18n.socialTitle ),
				createElement( TextControl, {
					label: i18n.ogTitleLabel,
					value: ogTitle,
					onChange: function( value ) {
						updateMeta( config.ogTitleKey, value );
					},
					placeholder: displayTitle
				} ),
				createElement( TextareaControl, {
					label: i18n.ogDescLabel,
					value: ogDesc,
					onChange: function( value ) {
						updateMeta( config.ogDescKey, value );
					},
					rows: 2
				} ),
				createElement( TextControl, {
					label: i18n.ogImageLabel,
					value: ogImage,
					type: 'url',
					onChange: function( value ) {
						updateMeta( config.ogImageKey, value );
					}
				} ),
				config.ogImageSmall && '' === ogImage
					? createElement( 'p', { className: 'ranklance-social-warning' }, i18n.smallImageWarn )
					: null,
				( '' !== ogTitle || '' !== ogDesc || '' !== ogImage )
					? createElement( Button, {
						variant: 'link',
						size: 'small',
						onClick: function() {
							updateMeta( config.ogTitleKey, '' );
							updateMeta( config.ogDescKey, '' );
							updateMeta( config.ogImageKey, '' );
						}
					}, i18n.resetDefault )
					: null
			)
		];

		return createElement( PluginDocumentSettingPanel, {
			name: 'ranklance-meta-editor',
			title: i18n.panelTitle,
			icon: 'search',
			className: 'ranklance-meta-editor-panel'
		}, children );
	}

	registerPlugin( 'ranklance-meta-editor', {
		render: RanklanceMetaPanel,
		icon: null
	} );
}() );
