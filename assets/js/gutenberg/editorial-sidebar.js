/**
 * Editorial Workflow Sidebar for Gutenberg.
 *
 * Renders an AEO readiness checklist in the Gutenberg document sidebar
 * that updates in real-time as the writer edits content. Each checklist
 * item is computed from the post content within the editor.
 *
 * @package Ranklance
 * @since   1.1.0
 */

/* global wp */
( function() {
	'use strict';

	var el             = wp.element.createElement;

	/**
	 * The Ranklance logo (as on ranklanceai.com): a white "R" on an indigo
	 * rounded square. Used for the Editorial Checklist toolbar button,
	 * sidebar header and the editor's plugin menu.
	 */
	var ranklanceIcon = el( 'svg', { xmlns: 'http://www.w3.org/2000/svg', viewBox: '0 0 64 64', width: 24, height: 24, 'aria-hidden': true, focusable: false },
		el( 'rect', { width: 64, height: 64, rx: 16, fill: '#6366f1' } ),
		el( 'text', { x: 32, y: 45, textAnchor: 'middle', fontFamily: 'Inter, Arial, Helvetica, sans-serif', fontSize: 38, fontWeight: 800, fill: '#fff' }, 'R' )
	);
	var Fragment       = wp.element.Fragment;
	var PluginSidebar  = wp.editPost.PluginSidebar;
	var PluginSidebarMoreMenuItem = wp.editPost.PluginSidebarMoreMenuItem;
	var PanelBody      = wp.components.PanelBody;
	var Button         = wp.components.Button;
	var useSelect      = wp.data.useSelect;
	var useState       = wp.element.useState;
	var useEffect      = wp.element.useEffect;
	var useRef         = wp.element.useRef;
	var registerPlugin = wp.plugins.registerPlugin;
	var __             = wp.i18n.__;

	/**
	 * Name the editor uses for the "SEO Title & Description" document panel
	 * (registered by meta-editor-sidebar.js as plugin "ranklance-meta-editor").
	 * Core names a plugin document panel "<plugin name>/<panel name>".
	 */
	var SEO_PANEL = 'ranklance-meta-editor/ranklance-meta-editor';

	/**
	 * Shows the SEO panel: switches the sidebar to the Post/Page settings
	 * tab, turns the panel on and expands it if needed, then scrolls it
	 * into view.
	 *
	 * Panel state lives in core/editor from WordPress 6.5 and in
	 * core/edit-post before that, so whichever store has it is used.
	 */
	function openSeoPanel() {
		var editPost = wp.data.dispatch( 'core/edit-post' );
		if ( editPost && editPost.openGeneralSidebar ) {
			editPost.openGeneralSidebar( 'edit-post/document' );
		}

		var storeName = wp.data.select( 'core/editor' ) && wp.data.select( 'core/editor' ).isEditorPanelOpened ? 'core/editor' : 'core/edit-post';
		var panels    = wp.data.select( storeName );
		var actions   = wp.data.dispatch( storeName );

		if ( panels && actions ) {
			if ( panels.isEditorPanelEnabled && ! panels.isEditorPanelEnabled( SEO_PANEL ) && actions.toggleEditorPanelEnabled ) {
				actions.toggleEditorPanelEnabled( SEO_PANEL );
			}
			if ( panels.isEditorPanelOpened && ! panels.isEditorPanelOpened( SEO_PANEL ) && actions.toggleEditorPanelOpened ) {
				actions.toggleEditorPanelOpened( SEO_PANEL );
			}
		}

		// Wait for the sidebar to render the panel before scrolling to it.
		window.setTimeout( function() {
			var panel = document.querySelector( '.ranklance-meta-editor-panel' );
			if ( panel && panel.scrollIntoView ) {
				panel.scrollIntoView( { behavior: 'smooth', block: 'start' } );
			}
		}, 150 );
	}

	/**
	 * Count words in plain text.
	 *
	 * @param {string} text Plain text content.
	 * @return {number} Word count.
	 */
	function countWords( text ) {
		var trimmed = text.trim();
		if ( ! trimmed ) {
			return 0;
		}
		return trimmed.split( /\s+/ ).length;
	}

	/**
	 * Strip HTML tags from a string using regex replacement.
	 *
	 * Uses regex-based tag stripping to avoid innerHTML-based approaches
	 * and potential XSS vectors.
	 *
	 * @param {string} html HTML string.
	 * @return {string} Plain text.
	 */
	function stripTags( html ) {
		return html
			.replace( /<[^>]*>/g, '' )
			.replace( /&amp;/g, '&' )
			.replace( /&lt;/g, '<' )
			.replace( /&gt;/g, '>' )
			.replace( /&quot;/g, '"' )
			.replace( /&#039;/g, "'" );
	}

	/**
	 * Analyze content and return checklist results.
	 *
	 * @param {string} content    Raw block content.
	 * @param {number} targetWords Target word count from settings.
	 * @return {Array} Checklist items with status.
	 */
	function analyzeContent( content, targetWords ) {
		var plainText    = stripTags( content );
		var wordCount    = countWords( plainText );
		var lowerContent = content.toLowerCase();
		var items        = [];

		// 1. FAQ section present.
		var hasFaq = lowerContent.indexOf( 'faq' ) !== -1 ||
			lowerContent.indexOf( 'frequently asked' ) !== -1 ||
			lowerContent.indexOf( '<!-- wp:yoast/faq-block' ) !== -1;
		items.push( {
			label:  __( 'FAQ section present', 'ranklance' ),
			status: hasFaq ? 'pass' : 'fail',
		} );

		// 2. Direct answer in first paragraph (30-80 words).
		var firstParagraphMatch = content.match( /<!-- wp:paragraph[^>]*-->\s*<p[^>]*>([\s\S]*?)<\/p>/i );
		var firstParaWords      = firstParagraphMatch ? countWords( stripTags( firstParagraphMatch[1] ) ) : 0;
		var hasDirectAnswer     = firstParaWords >= 30 && firstParaWords <= 80;
		items.push( {
			label:  __( 'Direct answer in first paragraph (30-80 words)', 'ranklance' ),
			status: hasDirectAnswer ? 'pass' : 'fail',
		} );

		// 3. Author bio present.
		var hasAuthorBio = lowerContent.indexOf( 'about the author' ) !== -1 ||
			lowerContent.indexOf( 'author-bio' ) !== -1 ||
			lowerContent.indexOf( 'byline' ) !== -1;
		items.push( {
			label:  __( 'Author bio / byline present', 'ranklance' ),
			status: hasAuthorBio ? 'pass' : 'fail',
		} );

		// 4. External sources cited (3+).
		var externalLinks = ( content.match( /<a\s+[^>]*href=["']https?:\/\//gi ) || [] ).length;
		items.push( {
			label:  __( '3+ external sources cited', 'ranklance' ),
			status: externalLinks >= 3 ? 'pass' : 'fail',
			detail: externalLinks + ' ' + __( 'found', 'ranklance' ),
		} );

		// 5. Schema markup assigned.
		var hasSchema = lowerContent.indexOf( 'wp:yoast' ) !== -1 ||
			lowerContent.indexOf( 'schema' ) !== -1 ||
			lowerContent.indexOf( 'application/ld+json' ) !== -1;
		items.push( {
			label:  __( 'Schema markup assigned', 'ranklance' ),
			status: hasSchema ? 'pass' : 'na',
		} );

		// 6. Internal links >= 3.
		var allLinks = ( content.match( /<a\s+[^>]*href=["'][^"']+["']/gi ) || [] );
		var internalLinks = 0;
		var siteUrl = ( window.ranklanceEditorial && window.ranklanceEditorial.siteUrl ) || window.location.origin;
		allLinks.forEach( function( link ) {
			var hrefMatch = link.match( /href=["']([^"']+)["']/i );
			if ( hrefMatch && hrefMatch[1].indexOf( siteUrl ) === 0 ) {
				internalLinks++;
			}
		} );
		items.push( {
			label:  __( 'Internal links >= 3', 'ranklance' ),
			status: internalLinks >= 3 ? 'pass' : 'fail',
			detail: internalLinks + ' ' + __( 'found', 'ranklance' ),
		} );

		// 7. Word count meets target.
		var meetTarget = wordCount >= targetWords;
		items.push( {
			label:  __( 'Word count >= ', 'ranklance' ) + targetWords,
			status: meetTarget ? 'pass' : 'fail',
			detail: wordCount + ' ' + __( 'words', 'ranklance' ),
		} );

		// 8. H2 headings >= 3.
		var h2Count = ( content.match( /<h2[\s>]/gi ) || [] ).length;
		items.push( {
			label:  __( 'H2 headings >= 3', 'ranklance' ),
			status: h2Count >= 3 ? 'pass' : 'fail',
			detail: h2Count + ' ' + __( 'found', 'ranklance' ),
		} );

		return items;
	}

	/**
	 * Analyze content and return passage-level optimization hints.
	 *
	 * Parses paragraph blocks from raw block content, counts words per
	 * paragraph, and categorizes each as a direct answer (40-60 words),
	 * supporting passage (134-167 words), or needing adjustment.
	 *
	 * @param {string} content Raw block content.
	 * @return {Array} Passage items with status and hint.
	 */
	function analyzePassages( content ) {
		var passages = [];
		var regex    = /<!-- wp:paragraph[^>]*-->\s*<p[^>]*>([\s\S]*?)<\/p>\s*<!-- \/wp:paragraph -->/gi;
		var match;
		var index    = 0;

		while ( ( match = regex.exec( content ) ) !== null ) {
			index++;
			var text  = stripTags( match[1] );
			var words = countWords( text );

			if ( words < 5 ) {
				continue;
			}

			var excerpt = text.length > 48 ? text.substring( 0, 48 ).trim() + '…' : text;
			var status, hint;

			if ( words >= 40 && words <= 60 ) {
				status = 'direct';
				hint   = null;
			} else if ( words >= 134 && words <= 167 ) {
				status = 'supporting';
				hint   = null;
			} else if ( words < 40 ) {
				status = 'short';
				hint   = __( 'Expand to 40–60 words for a direct answer', 'ranklance' );
			} else if ( words > 167 ) {
				status = 'long';
				hint   = __( 'Trim to under 167 words', 'ranklance' );
			} else {
				status = 'mid';
				hint   = __( 'Trim to 40–60 or expand to 134–167 words', 'ranklance' );
			}

			passages.push( {
				index:   index,
				excerpt: excerpt,
				words:   words,
				status:  status,
				hint:    hint,
			} );
		}

		return passages;
	}

	/**
	 * Checklist Item component.
	 *
	 * @param {Object} props Component props.
	 * @return {Object} React element.
	 */
	function ChecklistItem( props ) {
		var icons = {
			pass: '\u2705',
			fail: '\u274C',
			na:   '\u2796',
		};

		return el( 'div', {
			className: 'ranklance-checklist-item ranklance-checklist-' + props.status,
			style: {
				display: 'flex',
				alignItems: 'center',
				padding: '6px 0',
				borderBottom: '1px solid #f0f0f0',
				gap: '8px',
			},
		},
		el( 'span', { style: { fontSize: '14px', flexShrink: 0 } }, icons[ props.status ] || icons.na ),
		el( 'span', { style: { flex: 1, fontSize: '13px' } }, props.label ),
		props.detail ? el( 'span', {
			style: { fontSize: '11px', color: '#757575', flexShrink: 0 },
		}, props.detail ) : null
		);
	}

	/**
	 * Passage Item component — renders one paragraph's word count and hint.
	 *
	 * @param {Object} props Component props.
	 * @return {Object} React element.
	 */
	function PassageItem( props ) {
		var icons = {
			direct:     '✅',
			supporting: '🔵',
			short:      '⚠️',
			mid:        '⚠️',
			long:       '⚠️',
		};
		var hintColors = {
			direct:     '#155724',
			supporting: '#004085',
			short:      '#856404',
			mid:        '#856404',
			long:       '#856404',
		};

		return el( 'div', {
			className: 'ranklance-passage-item ranklance-passage-' + props.status,
			style: { padding: '6px 0', borderBottom: '1px solid #f0f0f0' },
		},
		el( 'div', {
			style: { display: 'flex', alignItems: 'center', gap: '6px' },
		},
		el( 'span', { style: { fontSize: '13px', flexShrink: 0 } }, icons[ props.status ] || '⚠️' ),
		el( 'span', {
			style: {
				flex: 1,
				fontSize: '12px',
				color: '#333',
				overflow: 'hidden',
				textOverflow: 'ellipsis',
				whiteSpace: 'nowrap',
			},
		}, 'P' + props.index + ': ' + props.excerpt ),
		el( 'span', {
			style: { fontSize: '11px', color: '#757575', flexShrink: 0 },
		}, props.words + ' ' + __( 'w', 'ranklance' ) )
		),
		props.hint ? el( 'div', {
			style: {
				fontSize: '11px',
				color: hintColors[ props.status ] || '#856404',
				marginTop: '2px',
				paddingLeft: '20px',
			},
		}, props.hint ) : null
		);
	}

	/**
	 * Main Editorial Sidebar component.
	 *
	 * @return {Object} React element.
	 */
	function EditorialSidebar() {
		var targetWords = ( window.ranklanceEditorial && window.ranklanceEditorial.targetWords ) || 1000;

		var content = useSelect( function( select ) {
			return select( 'core/editor' ).getEditedPostContent();
		}, [] );

		var updateTimerRef = useRef( null );

		var checklist = useState( [] );
		var items = checklist[0];
		var setItems = checklist[1];

		var passageState = useState( [] );
		var passages     = passageState[0];
		var setPassages  = passageState[1];

		useEffect( function() {
			if ( updateTimerRef.current ) {
				clearTimeout( updateTimerRef.current );
			}
			updateTimerRef.current = setTimeout( function() {
				var newItems    = analyzeContent( content || '', targetWords );
				var newPassages = analyzePassages( content || '' );
				setItems( newItems );
				setPassages( newPassages );
			}, 500 );

			return function() {
				if ( updateTimerRef.current ) {
					clearTimeout( updateTimerRef.current );
				}
			};
		}, [ content, targetWords ] );

		var passCount = items.filter( function( item ) {
			return item.status === 'pass';
		} ).length;
		var totalCount = items.filter( function( item ) {
			return item.status !== 'na';
		} ).length;

		return el( Fragment, {},
			el( PluginSidebarMoreMenuItem, {
				target: 'ranklance-editorial-sidebar',
			}, __( 'Ranklance Editorial Checklist', 'ranklance' ) ),
			el( PluginSidebar, {
				name: 'ranklance-editorial-sidebar',
				title: __( 'Editorial Checklist', 'ranklance' ),
				icon: ranklanceIcon,
			},
			el( 'div', {
				className: 'ranklance-editorial-seo-link',
				style: { padding: '12px 16px', borderBottom: '1px solid #e0e0e0', fontSize: '13px' },
			},
			el( 'p', { style: { margin: '0 0 4px', color: '#757575' } },
				__( 'SEO title, description and scores are in the Post settings.', 'ranklance' ) ),
			el( Button, { variant: 'link', onClick: openSeoPanel },
				__( 'Open SEO & AEO panel →', 'ranklance' ) )
			),
			el( PanelBody, {
				title: __( 'AEO Readiness', 'ranklance' ) + ' — ' + passCount + '/' + totalCount,
				initialOpen: true,
			},
			el( 'div', {
				style: {
					marginBottom: '12px',
					padding: '8px 12px',
					borderRadius: '4px',
					backgroundColor: passCount === totalCount ? '#d4edda' : ( passCount >= totalCount / 2 ? '#fff3cd' : '#f8d7da' ),
					fontSize: '13px',
					fontWeight: 600,
				},
			}, passCount + ' ' + __( 'of', 'ranklance' ) + ' ' + totalCount + ' ' + __( 'checks passing', 'ranklance' ) ),
			items.map( function( item, index ) {
				return el( ChecklistItem, {
					key: index,
					label: item.label,
					status: item.status,
					detail: item.detail || null,
				} );
			} )
			),
			el( PanelBody, {
				title: __( 'Passage Optimization', 'ranklance' ),
				initialOpen: false,
			},
			passages.length === 0
				? el( 'p', { style: { fontSize: '13px', color: '#757575', margin: 0 } },
					__( 'No paragraphs detected yet.', 'ranklance' ) )
				: el( 'div', { style: { maxHeight: '300px', overflowY: 'auto' } },
					passages.map( function( passage ) {
						return el( PassageItem, {
							key: passage.index,
							index: passage.index,
							excerpt: passage.excerpt,
							words: passage.words,
							status: passage.status,
							hint: passage.hint,
						} );
					} )
				)
			)
			)
		);
	}

	registerPlugin( 'ranklance-editorial', {
		render: EditorialSidebar,
		icon: ranklanceIcon,
	} );
} )();
