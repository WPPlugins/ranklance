<?php
/**
 * Meta title and description editor for posts.
 *
 * Registers a Gutenberg sidebar panel and classic editor metabox
 * for editing per-post SEO title and meta description. Handles
 * saving to postmeta and registering meta keys for REST API access.
 *
 * @package Ranklance\SEO
 * @since   1.0.0
 */

declare( strict_types=1 );
namespace Ranklance\SEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meta_Editor
 *
 * Provides the editor UI for SEO meta fields: a Gutenberg sidebar
 * panel with live SERP preview and a classic editor metabox fallback.
 *
 * @since 1.0.0
 */
class Meta_Editor {

	/**
	 * Meta key for the custom SEO title.
	 *
	 * @since 1.0.0
	 */
	const META_TITLE = '_ranklance_title';

	/**
	 * Meta key for the custom meta description.
	 *
	 * @since 1.0.0
	 */
	const META_DESCRIPTION = '_ranklance_description';

	/**
	 * Meta key for the focus keyword.
	 *
	 * The one key the AEO score reads and the importers write. Before 2.2.0
	 * the importers and the AEO score used `_ranklance_focus_keyphrase`;
	 * Lifecycle migrates those values.
	 *
	 * @since 2.2.0
	 */
	const META_FOCUS_KEYWORD = '_ranklance_focus_keyword';

	/**
	 * Nonce action name for the classic editor metabox.
	 *
	 * @since 1.0.0
	 */
	const NONCE_ACTION = 'ranklance_meta_editor_save';

	/**
	 * Nonce field name for the classic editor metabox.
	 *
	 * @since 1.0.0
	 */
	const NONCE_NAME = 'ranklance_meta_editor_nonce';

	/**
	 * Registers hooks for the meta editor on both block and classic editors.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'save_post', array( $this, 'save_meta_box' ), 10, 2 );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_gutenberg_assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_classic_assets' ) );
	}

	/**
	 * Registers SEO meta keys for the REST API so Gutenberg can read/write them.
	 *
	 * Uses register_post_meta with show_in_rest to expose the fields to the
	 * block editor without custom REST endpoints.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_post_meta(): void {
		$post_types = $this->get_supported_post_types();

		foreach ( $post_types as $post_type ) {
			register_post_meta(
				$post_type,
				self::META_TITLE,
				array(
					'show_in_rest'      => true,
					'single'            => true,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
					'auth_callback'     => function () {
						return current_user_can( 'edit_posts' );
					},
				)
			);

			register_post_meta(
				$post_type,
				self::META_DESCRIPTION,
				array(
					'show_in_rest'      => true,
					'single'            => true,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_textarea_field',
					'auth_callback'     => function () {
						return current_user_can( 'edit_posts' );
					},
				)
			);

			register_post_meta(
				$post_type,
				self::META_FOCUS_KEYWORD,
				array(
					'show_in_rest'      => true,
					'single'            => true,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
					'auth_callback'     => function () {
						return current_user_can( 'edit_posts' );
					},
				)
			);
		}
	}

	/**
	 * Returns post types that support the meta editor.
	 *
	 * Filters public post types and allows extensions via the
	 * ranklance_meta_editor_post_types filter.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string> Post type slugs.
	 */
	public function get_supported_post_types(): array {
		$post_types = get_post_types(
			array(
				'public' => true,
			),
			'names'
		);

		// Remove attachment — not useful for SEO meta.
		unset( $post_types['attachment'] );

		/**
		 * Filters the post types that show the Ranklance meta editor.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string> $post_types Post type slugs.
		 */
		return (array) apply_filters( 'ranklance_meta_editor_post_types', array_values( $post_types ) );
	}

	/**
	 * Adds the SEO meta box to the classic editor.
	 *
	 * Only adds the metabox when the block editor is not active for the
	 * current post, preventing duplicate UI.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function add_meta_box(): void {
		$post_types = $this->get_supported_post_types();

		foreach ( $post_types as $post_type ) {
			add_meta_box(
				'ranklance-meta-editor',
				__( 'Ranklance — SEO Title & Description', 'ranklance' ),
				array( $this, 'render_meta_box' ),
				$post_type,
				'normal',
				'high',
				// Classic editor only: the block editor has the sidebar, and the metabox's stale copy would overwrite its edits on save.
				array( '__back_compat_meta_box' => true )
			);
		}
	}

	/**
	 * Renders the classic editor metabox via template file.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_Post $post Current post object.
	 * @return void
	 */
	public function render_meta_box( \WP_Post $post ): void {
		$ranklance_meta_title       = (string) get_post_meta( $post->ID, self::META_TITLE, true );
		$ranklance_meta_description = (string) get_post_meta( $post->ID, self::META_DESCRIPTION, true );
		$ranklance_focus_keyword    = (string) get_post_meta( $post->ID, self::META_FOCUS_KEYWORD, true );
		$ranklance_post_title       = $post->post_title;
		$ranklance_site_name        = get_bloginfo( 'name' );

		$template_path = RANKLANCE_PLUGIN_DIR . 'templates/admin/metabox/meta-editor.php';
		if ( file_exists( $template_path ) ) {
			include $template_path;
		}
	}

	/**
	 * Saves the meta box fields when the classic editor form is submitted.
	 *
	 * Verifies nonce, checks capabilities, and skips autosave/revision
	 * saves before updating postmeta.
	 *
	 * @since 1.0.0
	 *
	 * @param int      $post_id Post ID being saved.
	 * @param \WP_Post $post    Post object.
	 * @return void
	 */
	public function save_meta_box( int $post_id, \WP_Post $post ): void {
		// Verify nonce.
		// harness-ignore: wp-input-sanitization
		if ( ! isset( $_POST[ self::NONCE_NAME ] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ), self::NONCE_ACTION )
		) {
			return;
		}

		// Skip autosave.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// Check capabilities.
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Skip revisions.
		if ( 'revision' === $post->post_type ) {
			return;
		}

		// Save title.
		// harness-ignore: wp-input-sanitization
		if ( isset( $_POST['ranklance_meta_title'] ) ) {
			$title = sanitize_text_field( wp_unslash( $_POST['ranklance_meta_title'] ) );
			if ( '' !== $title ) {
				update_post_meta( $post_id, self::META_TITLE, $title );
			} else {
				delete_post_meta( $post_id, self::META_TITLE );
			}
		}

		// Save description.
		// harness-ignore: wp-input-sanitization
		if ( isset( $_POST['ranklance_meta_description'] ) ) {
			$description = sanitize_textarea_field( wp_unslash( $_POST['ranklance_meta_description'] ) );
			if ( '' !== $description ) {
				update_post_meta( $post_id, self::META_DESCRIPTION, $description );
			} else {
				delete_post_meta( $post_id, self::META_DESCRIPTION );
			}
		}

		// Save focus keyword.
		// harness-ignore: wp-input-sanitization
		if ( isset( $_POST['ranklance_focus_keyword'] ) ) {
			$keyword = sanitize_text_field( wp_unslash( $_POST['ranklance_focus_keyword'] ) );
			if ( '' !== $keyword ) {
				update_post_meta( $post_id, self::META_FOCUS_KEYWORD, $keyword );
			} else {
				delete_post_meta( $post_id, self::META_FOCUS_KEYWORD );
			}
		}
	}

	/**
	 * Enqueues the Gutenberg sidebar panel script on the block editor.
	 *
	 * Uses WordPress globals (wp.plugins, wp.editPost, wp.components)
	 * to avoid a build step. The script registers a PluginDocumentSettingPanel
	 * with live SERP preview.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function enqueue_gutenberg_assets(): void {
		$screen = get_current_screen();

		if ( null === $screen || ! in_array( $screen->post_type, $this->get_supported_post_types(), true ) ) {
			return;
		}

		$suffix = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';

		wp_enqueue_style(
			'ranklance-meta-editor',
			RANKLANCE_PLUGIN_URL . 'assets/css/meta-editor' . $suffix . '.css',
			array(),
			RANKLANCE_VERSION
		);

		$sidebar_asset_file = RANKLANCE_PLUGIN_DIR . 'assets/build/meta-editor-sidebar.asset.php';
		$sidebar_asset      = file_exists( $sidebar_asset_file )
			? require $sidebar_asset_file
			: array(
				'dependencies' => array( 'wp-plugins', 'wp-edit-post', 'wp-components', 'wp-data', 'wp-element', 'wp-i18n' ),
				'version'      => RANKLANCE_VERSION,
			);

		$this->register_template_script( $suffix );

		wp_enqueue_script(
			'ranklance-meta-editor-sidebar',
			RANKLANCE_PLUGIN_URL . 'assets/build/meta-editor-sidebar.js',
			// wp-util provides wp.ajax, used by "Calculate now" and the refresh after save.
			array_unique( array_merge( (array) $sidebar_asset['dependencies'], array( 'wp-util', 'ranklance-meta-template' ) ) ),
			$sidebar_asset['version'],
			true
		);

		$ranklance_post = get_post();
		$post_id        = ( $ranklance_post instanceof \WP_Post ) ? (int) $ranklance_post->ID : 0;
		$post_object    = $ranklance_post instanceof \WP_Post ? $ranklance_post : null;

		wp_localize_script(
			'ranklance-meta-editor-sidebar',
			'ranklanceMetaEditor',
			array(
				'siteName'         => get_bloginfo( 'name' ),
				'titleMaxLength'   => 60,
				'titleAmberLength' => 55,
				'descMaxLength'    => 160,
				'descAmberLength'  => 150,
				'metaTitleKey'     => self::META_TITLE,
				'metaDescKey'      => self::META_DESCRIPTION,
				'focusKeywordKey'  => self::META_FOCUS_KEYWORD,
				'noindexKey'       => Robots_Meta::META_NOINDEX,
				'nofollowKey'      => Robots_Meta::META_NOFOLLOW,
				'ogTitleKey'       => Open_Graph::META_OG_TITLE,
				'ogDescKey'        => Open_Graph::META_OG_DESCRIPTION,
				'ogImageKey'       => Open_Graph::META_OG_IMAGE,
				'postId'           => $post_id,
				'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
				'nonce'            => wp_create_nonce( 'ranklance_admin_nonce' ),
				'ogImageSmall'     => $post_id > 0 ? Open_Graph::is_og_image_undersized( $post_id ) : false,
				'aeo'              => self::aeo_snapshot( $post_id ),
				'metaTemplate'     => Meta_Template_Resolver::editor_data( $post_object, $screen->post_type ),
				'i18n'             => array(
					'titleFromTemplate' => __( 'Using your template. Type to override.', 'ranklance' ),
					'descFromTemplate'  => __( 'Using your template. Type to override.', 'ranklance' ),
					'panelTitle'     => __( 'SEO Title & Description', 'ranklance' ),
					'titleLabel'     => __( 'SEO Title', 'ranklance' ),
					'titleHelp'      => __( 'Leave blank to use the post title.', 'ranklance' ),
					'descLabel'      => __( 'Meta Description', 'ranklance' ),
					'descHelp'       => __( 'Recommended: 120-160 characters.', 'ranklance' ),
					'focusLabel'     => __( 'Focus keyword', 'ranklance' ),
					'focusHelp'      => __( 'The main search phrase this page should rank for. Used by the AEO score.', 'ranklance' ),
					'serpPreview'    => __( 'SERP Preview', 'ranklance' ),
					'desktop'        => __( 'Desktop', 'ranklance' ),
					'mobile'         => __( 'Mobile', 'ranklance' ),
					'charsRemaining' => __( 'characters remaining', 'ranklance' ),
					'tooLong'        => __( 'Too long — may be truncated in search results.', 'ranklance' ),
					'autoGenerated'  => __( 'Auto-generated from post title', 'ranklance' ),
					'robotsTitle'    => __( 'Search Engine Directives', 'ranklance' ),
					'noindexLabel'   => __( 'Discourage search engines from indexing this page', 'ranklance' ),
					'nofollowLabel'  => __( 'Tell search engines not to follow links on this page', 'ranklance' ),
					'noindexWarning' => __( 'This page will have a noindex directive — it will be excluded from search results.', 'ranklance' ),
					'aeoTitle'       => __( 'AEO Score', 'ranklance' ),
					'aeoWas'         => __( 'was', 'ranklance' ),
					'socialTitle'    => __( 'Social Preview', 'ranklance' ),
					'ogTitleLabel'   => __( 'Social Title', 'ranklance' ),
					'ogDescLabel'    => __( 'Social Description', 'ranklance' ),
					'ogImageLabel'   => __( 'Social Image URL', 'ranklance' ),
					'resetDefault'   => __( 'Reset to default', 'ranklance' ),
					'smallImageWarn' => __( 'Image may be too small for optimal social sharing. Recommended minimum: 1200×630px.', 'ranklance' ),
					'aeoNone'        => __( 'No AEO score yet. It is calculated when you publish or update — or calculate it now from the last saved version.', 'ranklance' ),
					'aeoCalculate'   => __( 'Calculate now', 'ranklance' ),
					'aeoCalculating' => __( 'Calculating…', 'ranklance' ),
					'aeoCalcError'   => __( 'Could not calculate the score. Save the post and try again.', 'ranklance' ),
				),
			)
		);
	}

	/**
	 * Builds the AEO score snapshot for the editor sidebar breakdown.
	 *
	 * Reads the stored per-post AEO score and dimension breakdown and maps
	 * each dimension to its label and maximum points (the 8-dimension rubric
	 * from Tier-1-Free §4.13). Includes the previous score for comparison and
	 * a note explaining why short/empty posts score low. When no score is
	 * saved yet, `scorable` tells the editor whether to offer "Calculate now".
	 *
	 * @since 2.0.0
	 * @since 2.2.0 Public and static (also used by the AEO AJAX actions); adds `scorable`.
	 *
	 * @param int $post_id Current post ID.
	 * @return array{available: bool, scorable?: bool, score?: int, previous?: int|null, color?: string, note?: string, dimensions?: array<int, array{key: string, label: string, score: int, max: int}>}
	 */
	public static function aeo_snapshot( int $post_id ): array {
		if ( $post_id <= 0 ) {
			return array(
				'available' => false,
				'scorable'  => false,
			);
		}

		$raw_score = get_post_meta( $post_id, AEO_Scorer::META_AEO_SCORE, true );
		if ( '' === $raw_score ) {
			// No score saved yet (for example, the post predates the plugin, or it is a draft).
			$post = get_post( $post_id );
			return array(
				'available' => false,
				'scorable'  => $post instanceof \WP_Post && AEO_Scorer::supports( $post ),
			);
		}

		$score    = (int) $raw_score;
		$prev_raw = get_post_meta( $post_id, AEO_Scorer::META_AEO_SCORE_PREV, true );
		$previous = ( '' === $prev_raw ) ? null : (int) $prev_raw;

		$breakdown = get_post_meta( $post_id, AEO_Scorer::META_AEO_BREAKDOWN, true );
		$breakdown = is_string( $breakdown ) ? json_decode( $breakdown, true ) : array();
		if ( ! is_array( $breakdown ) ) {
			$breakdown = array();
		}

		// Dimension key => [label, max points] per the AEO rubric.
		$rubric = array(
			'answer_readiness'  => array( __( 'Answer Readiness', 'ranklance' ), 25 ),
			'schema_coverage'   => array( __( 'Schema', 'ranklance' ), 20 ),
			'entity_clarity'    => array( __( 'Entity / Link Clarity', 'ranklance' ), 15 ),
			'faq_howto'         => array( __( 'FAQ / HowTo', 'ranklance' ), 15 ),
			'structural_markup' => array( __( 'Content Structure', 'ranklance' ), 10 ),
			'eeat_signals'      => array( __( 'E-E-A-T Signals', 'ranklance' ), 5 ),
			'snippet_readiness' => array( __( 'Snippet Readiness', 'ranklance' ), 5 ),
			'freshness'         => array( __( 'Freshness', 'ranklance' ), 5 ),
		);

		$dimensions = array();
		foreach ( $rubric as $key => $meta ) {
			$dimensions[] = array(
				'key'   => $key,
				'label' => $meta[0],
				'score' => isset( $breakdown[ $key ] ) ? (int) $breakdown[ $key ] : 0,
				'max'   => $meta[1],
			);
		}

		// Explain low/zero scores for thin content.
		$note       = '';
		$post       = get_post( $post_id );
		$word_count = ( $post instanceof \WP_Post ) ? str_word_count( wp_strip_all_tags( $post->post_content ) ) : 0;
		if ( 0 === $word_count ) {
			$note = __( 'This post has no content to analyze.', 'ranklance' );
		} elseif ( $word_count < 100 ) {
			$note = __( 'Content is too short for meaningful AEO analysis.', 'ranklance' );
		}

		return array(
			'available'  => true,
			'score'      => $score,
			'previous'   => $previous,
			'color'      => AEO_Scorer::get_score_color_class( $score ),
			'note'       => $note,
			'dimensions' => $dimensions,
		);
	}

	/**
	 * Registers the shared template resolver used by both editor scripts.
	 *
	 * @since 2.1.1
	 *
	 * @param string $suffix '.min' in production, '' with SCRIPT_DEBUG.
	 * @return void
	 */
	private function register_template_script( string $suffix ): void {
		wp_register_script(
			'ranklance-meta-template',
			RANKLANCE_PLUGIN_URL . 'assets/js/meta-template' . $suffix . '.js',
			array(),
			RANKLANCE_VERSION,
			true
		);
	}

	/**
	 * Enqueues classic editor metabox assets on post edit screens.
	 *
	 * Only loads when the classic editor is active (block editor not in use)
	 * to avoid duplicate SERP preview UI.
	 *
	 * @since 1.0.0
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_classic_assets( string $hook_suffix ): void {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( null === $screen || ! in_array( $screen->post_type, $this->get_supported_post_types(), true ) ) {
			return;
		}

		// Skip if block editor is active — the Gutenberg sidebar handles this.
		if ( $screen->is_block_editor() ) {
			return;
		}

		$suffix = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';

		wp_enqueue_style(
			'ranklance-meta-editor',
			RANKLANCE_PLUGIN_URL . 'assets/css/meta-editor' . $suffix . '.css',
			array(),
			RANKLANCE_VERSION
		);

		$this->register_template_script( $suffix );

		wp_enqueue_script(
			'ranklance-meta-editor-classic',
			RANKLANCE_PLUGIN_URL . 'assets/js/meta-editor-classic' . $suffix . '.js',
			array( 'jquery', 'ranklance-meta-template' ),
			RANKLANCE_VERSION,
			true
		);

		$ranklance_post = get_post();

		wp_localize_script(
			'ranklance-meta-editor-classic',
			'ranklanceMetaEditor',
			array(
				'siteName'       => get_bloginfo( 'name' ),
				'titleMaxLength' => 60,
				'descMaxLength'  => 160,
				'metaTemplate'   => Meta_Template_Resolver::editor_data( $ranklance_post instanceof \WP_Post ? $ranklance_post : null, $screen->post_type ),
				'i18n'           => array(
					'charsRemaining' => __( 'characters remaining', 'ranklance' ),
					'tooLong'        => __( 'Too long — may be truncated in search results.', 'ranklance' ),
				),
			)
		);
	}
}
