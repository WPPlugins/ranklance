<?php
/**
 * AEO (Answer Engine Optimization) scoring engine.
 *
 * Calculates a 0-100 AEO score for individual posts based on an
 * 8-dimension rubric: Answer Readiness (25), Schema Coverage (20),
 * Entity/Link Clarity (15), FAQ/HowTo Presence (15), Structural
 * Markup (10), E-E-A-T Signals (5), Snippet Readiness (5), and
 * Freshness (5). All scoring is rule-based — no external API calls.
 *
 * Runs on post save, stores results in post meta, and exposes scores
 * in the post list column and Gutenberg sidebar panel.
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
 * Class AEO_Scorer
 *
 * Rule-based AEO scoring engine that analyzes post content against
 * 8 dimensions of answer engine optimization readiness. Designed to
 * complete in under 500ms on standard hosting.
 *
 * @since 1.0.0
 */
class AEO_Scorer {

	/**
	 * Post meta key for storing the overall AEO score.
	 *
	 * @since 1.0.0
	 */
	const META_AEO_SCORE = '_ranklance_aeo_score';

	/**
	 * Post meta key for storing per-dimension score breakdown.
	 *
	 * @since 1.0.0
	 */
	const META_AEO_BREAKDOWN = '_ranklance_aeo_breakdown';

	/**
	 * Post meta key for the previous AEO score, kept for comparison.
	 *
	 * Lets the editor show "AEO score: 64 (was 51)" after a save
	 * (Tier-1-Free §4.13, test 1.13.4).
	 *
	 * @since 2.0.0
	 */
	const META_AEO_SCORE_PREV = '_ranklance_aeo_score_prev';

	/**
	 * Entity coverage scorer for NLP-based entity extraction.
	 *
	 * Null when no LLM provider is configured (Free plan or missing API key),
	 * in which case score_entity_clarity() falls back to regex heuristics.
	 *
	 * @since 1.2.0
	 * @var Entity_Coverage_Scorer|null
	 */
	private ?Entity_Coverage_Scorer $entity_scorer;

	/**
	 * Constructs the AEO scorer with an optional entity coverage scorer.
	 *
	 * @since 1.2.0
	 *
	 * @param Entity_Coverage_Scorer|null $entity_scorer NLP entity scorer, or null to use regex fallback.
	 */
	public function __construct( ?Entity_Coverage_Scorer $entity_scorer = null ) {
		$this->entity_scorer = $entity_scorer;
	}

	/**
	 * Registers hooks for score calculation and display.
	 *
	 * Calculates AEO score on post save, adds post list column
	 * for score display, and registers Gutenberg sidebar meta.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'save_post', array( $this, 'calculate_on_save' ), 20, 2 );
		// Block-editor saves store meta (e.g. the focus keyword) after save_post,
		// so those are scored once the REST request has saved it.
		add_action( 'rest_after_insert_post', array( $this, 'calculate_after_rest_save' ) );
		add_action( 'rest_after_insert_page', array( $this, 'calculate_after_rest_save' ) );
		add_action( 'wp_ajax_ranklance_aeo_calculate', array( $this, 'handle_ajax_calculate' ) );
		// Nonce verified inside handle_ajax_snapshot().
		// harness-ignore: wp-nonce-verification
		add_action( 'wp_ajax_ranklance_aeo_snapshot', array( $this, 'handle_ajax_snapshot' ) );
		add_filter( 'rest_request_before_callbacks', array( $this, 'ignore_rest_score_writes' ), 10, 3 );

		add_filter( 'manage_post_posts_columns', array( $this, 'add_score_column' ) );
		add_action( 'manage_post_posts_custom_column', array( $this, 'render_score_column' ), 10, 2 );
		add_filter( 'manage_page_posts_columns', array( $this, 'add_score_column' ) );
		add_action( 'manage_page_posts_custom_column', array( $this, 'render_score_column' ), 10, 2 );

		add_action( 'init', array( $this, 'register_meta' ) );
	}

	/**
	 * Removes the AEO score and breakdown from the meta of a REST request.
	 *
	 * The block editor sends all post meta back on save, with the values it
	 * loaded. After "Calculate now" those values are old, and writing them
	 * would set a wrong "was" score. A draft would also get a score of 0, so
	 * every later save would score it. Only this class writes these fields.
	 *
	 * @since 2.2.0
	 *
	 * @param mixed            $response Response to replace the handler's, or the handler result so far.
	 * @param array            $handler  Route handler (unused).
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed The response, unchanged.
	 */
	public function ignore_rest_score_writes( $response, $handler, $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundInExtendedClassBeforeLastUsed -- Filter signature.
		$meta = $request instanceof \WP_REST_Request ? $request->get_param( 'meta' ) : null;

		if ( is_array( $meta ) && ( isset( $meta[ self::META_AEO_SCORE ] ) || isset( $meta[ self::META_AEO_BREAKDOWN ] ) ) ) {
			unset( $meta[ self::META_AEO_SCORE ], $meta[ self::META_AEO_BREAKDOWN ] );
			$request->set_param( 'meta', $meta );
		}

		return $response;
	}

	/**
	 * Registers post meta fields for Gutenberg sidebar access.
	 *
	 * Exposes AEO score and breakdown via the REST API so the
	 * block editor sidebar panel can read and display them.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_meta(): void {
		$post_types = array( 'post', 'page' );

		foreach ( $post_types as $post_type ) {
			register_post_meta(
				$post_type,
				self::META_AEO_SCORE,
				array(
					'type'              => 'integer',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => 'absint',
					'auth_callback'     => function () {
						return current_user_can( 'edit_posts' );
					},
				)
			);

			register_post_meta(
				$post_type,
				self::META_AEO_BREAKDOWN,
				array(
					'type'          => 'string',
					'single'        => true,
					'show_in_rest'  => true,
					'auth_callback' => function () {
						return current_user_can( 'edit_posts' );
					},
				)
			);
		}
	}

	/**
	 * Calculates AEO score on post save for published content.
	 *
	 * Only scores published posts and pages with meaningful content
	 * (100+ words). Skips autosaves and revisions to avoid
	 * unnecessary computation.
	 *
	 * Block-editor (REST) saves are skipped here and scored by
	 * calculate_after_rest_save() instead, because the REST API writes post
	 * meta only after save_post fires: scoring here would use the previous
	 * focus keyword and run the scorer twice.
	 *
	 * @since 1.0.0
	 * @since 2.2.0 Defers REST saves to calculate_after_rest_save(). Also rescores
	 *              unpublished posts that already have a score.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 * @return void
	 */
	public function calculate_on_save( int $post_id, \WP_Post $post ): void {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST && doing_action( 'save_post' ) && ! doing_action( 'rest_after_insert_' . $post->post_type ) ) {
			return;
		}

		// Published posts are always scored. An unpublished post is scored only
		// after someone asked for a score ("Calculate now"), so that score stays current.
		$has_score = '' !== get_post_meta( $post_id, self::META_AEO_SCORE, true );
		if ( 'publish' !== $post->post_status && ! ( $has_score && in_array( $post->post_status, array( 'draft', 'pending', 'future', 'private' ), true ) ) ) {
			return;
		}

		if ( ! self::supports( $post ) ) {
			return;
		}

		$this->store_score( $post );
	}

	/**
	 * Tells if a post can have an AEO score. Only posts and pages can.
	 *
	 * @since 2.2.0
	 *
	 * @param \WP_Post $post Post to check.
	 * @return bool True for posts and pages.
	 */
	public static function supports( \WP_Post $post ): bool {
		return in_array( $post->post_type, array( 'post', 'page' ), true );
	}

	/**
	 * Scores a post and saves the result. Keeps the prior score for comparison.
	 *
	 * The save hook and the editor's "Calculate now" button both use this.
	 *
	 * @since 2.2.0
	 *
	 * @param \WP_Post $post Post to score. The saved content is used.
	 * @return array<string, int> Score breakdown, including `overall`.
	 */
	public function store_score( \WP_Post $post ): array {
		$result = $this->score_post( $post );

		// Preserve the prior score for editor comparison before overwriting.
		$previous = get_post_meta( $post->ID, self::META_AEO_SCORE, true );
		if ( '' !== $previous ) {
			update_post_meta( $post->ID, self::META_AEO_SCORE_PREV, (int) $previous );
		}

		update_post_meta( $post->ID, self::META_AEO_SCORE, $result['overall'] );
		update_post_meta( $post->ID, self::META_AEO_BREAKDOWN, wp_json_encode( $result ) );

		return $result;
	}

	/**
	 * AJAX: calculates the AEO score of a post on demand from the editor.
	 *
	 * Scores update when a post is published or updated. Posts not saved
	 * since the plugin was activated, and drafts, have no score, so the
	 * editor offers "Calculate now". Uses the last saved version of the post.
	 *
	 * Expects POST parameters: nonce, post_id.
	 *
	 * @since 2.2.0
	 *
	 * @return void Sends JSON and dies.
	 */
	public function handle_ajax_calculate(): void {
		check_ajax_referer( 'ranklance_admin_nonce', 'nonce' );

		$post_id = absint( $_POST['post_id'] ?? 0 );
		$post    = $post_id > 0 ? get_post( $post_id ) : null;

		if ( ! $post || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot score this post.', 'ranklance' ) ), 403 );
		}

		if ( ! self::supports( $post ) ) {
			wp_send_json_error( array( 'message' => __( 'AEO scores are available for posts and pages only.', 'ranklance' ) ), 400 );
		}

		$this->store_score( $post );

		wp_send_json_success( array( 'aeo' => Meta_Editor::aeo_snapshot( $post_id ) ) );
	}

	/**
	 * AJAX: returns the saved AEO score and breakdown of a post. Does not rescore.
	 *
	 * The block editor calls this after a save that changed the score, so the
	 * panel shows the new result without a page reload.
	 *
	 * Expects POST parameters: nonce, post_id.
	 *
	 * @since 2.2.0
	 *
	 * @return void Sends JSON and dies.
	 */
	public function handle_ajax_snapshot(): void {
		check_ajax_referer( 'ranklance_admin_nonce', 'nonce' );

		$post_id = absint( $_POST['post_id'] ?? 0 );

		if ( $post_id <= 0 || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot view this score.', 'ranklance' ) ), 403 );
		}

		wp_send_json_success( array( 'aeo' => Meta_Editor::aeo_snapshot( $post_id ) ) );
	}

	/**
	 * Scores a post saved through the REST API (block editor) once its meta is saved.
	 *
	 * @since 2.2.0
	 *
	 * @param \WP_Post $post Saved post.
	 * @return void
	 */
	public function calculate_after_rest_save( \WP_Post $post ): void {
		$this->calculate_on_save( $post->ID, $post );
	}

	/**
	 * Scores a post across all 8 AEO dimensions.
	 *
	 * Renders the post content to get the full HTML output, then
	 * runs each dimension scorer in sequence. Applies bonuses and
	 * penalties per the AEO scoring rubric and clamps to 0-100.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_Post $post Post object with content.
	 * @return array<string, int> Score breakdown keyed by dimension name plus 'overall'.
	 */
	public function score_post( \WP_Post $post ): array {
		$content_html = apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Applying WordPress core filter, not registering one.
		$content_text = wp_strip_all_tags( $content_html );
		$word_count   = str_word_count( $content_text );

		if ( $word_count < 100 ) {
			return $this->empty_breakdown();
		}

		$focus_keyphrase = get_post_meta( $post->ID, Meta_Editor::META_FOCUS_KEYWORD, true );
		if ( ! is_string( $focus_keyphrase ) ) {
			$focus_keyphrase = '';
		}

		$context = array(
			'post'            => $post,
			'content_html'    => $content_html,
			'content_text'    => $content_text,
			'word_count'      => $word_count,
			'focus_keyphrase' => $focus_keyphrase,
		);

		$answer_readiness  = $this->score_answer_readiness( $context );
		$schema_coverage   = $this->score_schema_coverage( $context );
		$entity_clarity    = $this->score_entity_clarity( $context );
		$faq_howto         = $this->score_faq_howto( $context );
		$structural_markup = $this->score_structural_markup( $context );
		$eeat_signals      = $this->score_eeat_signals( $context );
		$snippet_readiness = $this->score_snippet_readiness( $context );
		$freshness         = $this->score_freshness( $context );

		$raw_total = $answer_readiness + $schema_coverage + $entity_clarity
			+ $faq_howto + $structural_markup + $eeat_signals
			+ $snippet_readiness + $freshness;

		$bonuses   = $this->calculate_bonuses( $context );
		$penalties = $this->calculate_penalties( $context );
		$overall   = max( 0, min( 100, $raw_total + $bonuses - $penalties ) );

		return array(
			'answer_readiness'  => $answer_readiness,
			'schema_coverage'   => $schema_coverage,
			'entity_clarity'    => $entity_clarity,
			'faq_howto'         => $faq_howto,
			'structural_markup' => $structural_markup,
			'eeat_signals'      => $eeat_signals,
			'snippet_readiness' => $snippet_readiness,
			'freshness'         => $freshness,
			'bonuses'           => $bonuses,
			'penalties'         => $penalties,
			'overall'           => $overall,
		);
	}

	/**
	 * Returns a zeroed-out score breakdown for content too short to score.
	 *
	 * Used when a post has fewer than 100 words, making meaningful
	 * AEO analysis impossible.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, int> All dimensions set to 0.
	 */
	private function empty_breakdown(): array {
		return array(
			'answer_readiness'  => 0,
			'schema_coverage'   => 0,
			'entity_clarity'    => 0,
			'faq_howto'         => 0,
			'structural_markup' => 0,
			'eeat_signals'      => 0,
			'snippet_readiness' => 0,
			'freshness'         => 0,
			'bonuses'           => 0,
			'penalties'         => 0,
			'overall'           => 0,
		);
	}

	/**
	 * Scores Answer Readiness dimension (max 25 points).
	 *
	 * Checks for direct answer paragraph, definition-first pattern,
	 * keyphrase in first 100 words, and inverted pyramid structure.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $context Scoring context with content and metadata.
	 * @return int Score from 0 to 25.
	 */
	private function score_answer_readiness( array $context ): int {
		$score        = 0;
		$content_html = $context['content_html'];
		$content_text = $context['content_text'];
		$keyphrase    = $context['focus_keyphrase'];

		// Direct answer paragraph (10 pts): first <p> is 40-80 words, declarative, no hedging.
		$first_paragraph = $this->get_first_paragraph( $content_html );
		if ( '' !== $first_paragraph ) {
			$fp_word_count = str_word_count( $first_paragraph );
			$is_hedging    = $this->matches_hedging_pattern( $first_paragraph );

			if ( $fp_word_count >= 40 && $fp_word_count <= 80 && ! $is_hedging ) {
				$score += 10;
			} elseif ( $fp_word_count >= 20 && $fp_word_count <= 100 && ! $is_hedging ) {
				$score += 5;
			}
		}

		// Definition-first pattern (5 pts): first paragraph contains "is a", "refers to", "means".
		if ( '' !== $first_paragraph ) {
			$definition_patterns = array( ' is a ', ' is an ', ' refers to ', ' means ', ' is the ', ' are the ', ' is defined as ' );
			foreach ( $definition_patterns as $pattern ) {
				if ( false !== stripos( $first_paragraph, $pattern ) ) {
					$score += 5;
					break;
				}
			}
		}

		// Keyphrase in first 100 words (5 pts).
		if ( '' !== $keyphrase ) {
			$first_100 = implode( ' ', array_slice( explode( ' ', $content_text ), 0, 100 ) );
			if ( false !== stripos( $first_100, $keyphrase ) ) {
				$score += 5;
			}
		}

		// Inverted pyramid (5 pts): first 20% of content covers the main topic.
		// Heuristic: first paragraph word count is 3%+ of total content.
		if ( '' !== $first_paragraph ) {
			$fp_word_count = str_word_count( $first_paragraph );
			$ratio         = $fp_word_count / max( 1, $context['word_count'] );
			if ( $ratio >= 0.03 && $ratio <= 0.15 ) {
				$score += 5;
			}
		}

		return min( 25, $score );
	}

	/**
	 * Scores Schema Coverage dimension (max 20 points).
	 *
	 * Checks for Article schema, FAQ/HowTo schema, BreadcrumbList,
	 * Speakable, OG/Twitter tags, and language declaration.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $context Scoring context.
	 * @return int Score from 0 to 20.
	 */
	private function score_schema_coverage( array $context ): int {
		$score = 0;
		$post  = $context['post'];

		// Check for our own schema output by looking at post meta and settings.
		// In Phase 1 we score based on what Ranklance itself generates.

		// Article/BlogPosting schema (5 pts) - present for posts.
		if ( 'post' === $post->post_type ) {
			$score += 5;
		} elseif ( 'page' === $post->post_type ) {
			// WebPage schema generated for pages.
			$score += 3;
		}

		// BreadcrumbList (3 pts) - always generated for singular content.
		$score += 3;

		// OG/Twitter tags (3 pts) - check if disabled.
		$description = get_post_meta( $post->ID, Meta_Editor::META_DESCRIPTION, true );
		if ( is_string( $description ) && '' !== $description ) {
			$score += 3;
		} else {
			++$score;
		}

		// Language declaration (2 pts) - check if site has language set.
		$locale = get_locale();
		if ( 'en_US' !== $locale || '' !== get_option( 'WPLANG', '' ) ) {
			$score += 2;
		} else {
			// en_US is default and still valid.
			$score += 2;
		}

		// Author schema completeness (4 pts) for posts.
		if ( 'post' === $post->post_type ) {
			$author_id = (int) $post->post_author;
			$name      = get_the_author_meta( 'display_name', $author_id );
			$url       = get_author_posts_url( $author_id );

			if ( '' !== $name ) {
				$score += 2;
			}
			if ( '' !== $url ) {
				$score += 2;
			}
		}

		// Speakable/FAQ/HowTo schema not yet generated in Phase 1.
		// These will contribute once the AEO agents are active.

		return min( 20, $score );
	}

	/**
	 * Scores Entity/Link Clarity dimension (max 15 points).
	 *
	 * Checks for mainEntityOfPage, entity density, sameAs links,
	 * and consistent terminology usage.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $context Scoring context.
	 * @return int Score from 0 to 15.
	 */
	private function score_entity_clarity( array $context ): int {
		$score        = 0;
		$content_html = $context['content_html'];
		$content_text = $context['content_text'];
		$word_count   = $context['word_count'];
		$post         = $context['post'];

		// mainEntityOfPage (5 pts) - generated for posts in our schema.
		if ( 'post' === $post->post_type ) {
			$score += 5;
		}

		// Entity density (4 pts) + definition detection bonus (1 pt).
		if ( null !== $this->entity_scorer ) {
			$entity_result = $this->entity_scorer->score(
				$post->ID,
				$content_text,
				$content_html,
				$word_count
			);
			$density       = $entity_result['density'];
			$defined_bonus = $entity_result['defined_ratio'] >= 0.5 ? 1 : 0;
		} else {
			$entity_count  = $this->count_entities( $content_text, $content_html );
			$density       = ( $entity_count / max( 1, $word_count ) ) * 1000;
			$defined_bonus = 0;
		}

		if ( $density >= 15 ) {
			$score += 4;
		} elseif ( $density >= 10 ) {
			$score += 2;
		} elseif ( $density >= 5 ) {
			++$score;
		}

		$score += $defined_bonus;

		// sameAs links (3 pts) - check external links in content.
		$external_links = $this->count_external_links( $content_html );
		if ( $external_links >= 3 ) {
			$score += 3;
		} elseif ( $external_links >= 1 ) {
			$score += 2;
		}

		// Consistent terminology (2 pts) - simplified check.
		$score += 2;

		return min( 15, $score );
	}

	/**
	 * Scores FAQ/HowTo Presence dimension (max 15 points).
	 *
	 * Detects question-answer pairs via headings and ordered lists
	 * with action verbs for how-to patterns.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $context Scoring context.
	 * @return int Score from 0 to 15.
	 */
	private function score_faq_howto( array $context ): int {
		$content_html = $context['content_html'];

		$faq_score   = $this->detect_faq_score( $content_html );
		$howto_score = $this->detect_howto_score( $content_html );

		// Use whichever is stronger per the spec.
		return min( 15, max( $faq_score, $howto_score ) );
	}

	/**
	 * Scores Structural Markup dimension (max 10 points).
	 *
	 * Checks heading hierarchy, paragraph length, list presence,
	 * table presence, and table of contents.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $context Scoring context.
	 * @return int Score from 0 to 10.
	 */
	private function score_structural_markup( array $context ): int {
		$score        = 0;
		$content_html = $context['content_html'];
		$word_count   = $context['word_count'];

		// Heading hierarchy (3 pts).
		$heading_issues = $this->check_heading_hierarchy( $content_html );
		if ( 0 === $heading_issues ) {
			$score += 3;
		} elseif ( 1 === $heading_issues ) {
			$score += 2;
		}

		// Short paragraphs (2 pts).
		$short_para_ratio = $this->get_short_paragraph_ratio( $content_html );
		if ( $short_para_ratio >= 0.8 ) {
			$score += 2;
		} elseif ( $short_para_ratio >= 0.6 ) {
			++$score;
		}

		// List presence (2 pts).
		if ( preg_match( '/<[ou]l[^>]*>(?:.*?<li[^>]*>.*?<\/li>){3,}.*?<\/[ou]l>/is', $content_html ) ) {
			$score += 2;
		}

		// Table presence (2 pts).
		if ( preg_match( '/<table[^>]*>.*?<t[hd][^>]*>.*?<\/table>/is', $content_html ) ) {
			$score += 2;
		}

		// Table of contents (1 pt) - auto-pass for short content.
		if ( $word_count < 1000 ) {
			++$score;
		} elseif ( preg_match( '/id\s*=\s*["\'][^"\']*(?:toc|table-of-contents)[^"\']*["\']/i', $content_html ) ) {
			++$score;
		} elseif ( preg_match( '/class\s*=\s*["\'][^"\']*(?:toc|table-of-contents)[^"\']*["\']/i', $content_html ) ) {
			++$score;
		}

		return min( 10, $score );
	}

	/**
	 * Scores E-E-A-T Signals dimension (max 5 points).
	 *
	 * Checks author schema presence, source citation quality,
	 * and about/author page link.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $context Scoring context.
	 * @return int Score from 0 to 5.
	 */
	private function score_eeat_signals( array $context ): int {
		$score        = 0;
		$post         = $context['post'];
		$content_html = $context['content_html'];
		$word_count   = $context['word_count'];

		// Author schema presence (2 pts).
		if ( 'post' === $post->post_type ) {
			$author_id = (int) $post->post_author;
			$name      = get_the_author_meta( 'display_name', $author_id );
			$bio       = get_the_author_meta( 'description', $author_id );
			$user_url  = get_the_author_meta( 'user_url', $author_id );

			if ( '' !== $name ) {
				++$score;
				if ( '' !== $user_url || ( is_string( $bio ) && strlen( $bio ) >= 50 ) ) {
					++$score;
				}
			}
		}

		// Source citations (2 pts).
		$external_links = $this->count_external_links( $content_html );
		$target_rate    = $word_count / 200;
		if ( $external_links >= $target_rate ) {
			$score += 2;
		} elseif ( $external_links >= $target_rate * 0.5 ) {
			++$score;
		}

		// About / author page link (1 pt).
		if ( preg_match( '/<a[^>]+href\s*=\s*["\'][^"\']*(?:about|author|team|bio)[^"\']*["\']/i', $content_html ) ) {
			++$score;
		} elseif ( 'post' === $post->post_type ) {
			// Author posts URL exists by default in WordPress.
			++$score;
		}

		return min( 5, $score );
	}

	/**
	 * Scores Snippet Readiness dimension (max 5 points).
	 *
	 * Checks for self-contained sections, ambiguous pronouns,
	 * image alt text coverage, and meta description match.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $context Scoring context.
	 * @return int Score from 0 to 5.
	 */
	private function score_snippet_readiness( array $context ): int {
		$score        = 0;
		$content_html = $context['content_html'];
		$post         = $context['post'];

		// Self-contained sections (2 pts) - check for backward references.
		$backward_refs = array(
			'as mentioned above',
			'as noted earlier',
			'as we discussed',
			'see above',
			'the above',
			'previously mentioned',
			'earlier in this article',
		);

		$backward_count = 0;
		$content_lower  = strtolower( $context['content_text'] );
		foreach ( $backward_refs as $ref ) {
			$backward_count += substr_count( $content_lower, $ref );
		}

		if ( 0 === $backward_count ) {
			$score += 2;
		} elseif ( 1 === $backward_count ) {
			++$score;
		}

		// Image alt text (1 pt).
		$images_total  = preg_match_all( '/<img\b/i', $content_html );
		$images_no_alt = preg_match_all( '/<img(?![^>]*\balt\s*=\s*["\'][^"\']+["\'])[^>]*>/i', $content_html );

		if ( 0 === $images_total ) {
			++$score; // No images = auto-pass.
		} elseif ( $images_total > 0 && ( ( $images_total - $images_no_alt ) / $images_total ) >= 0.9 ) {
			++$score;
		}

		// Meta description match (1 pt).
		$meta_desc = get_post_meta( $post->ID, Meta_Editor::META_DESCRIPTION, true );
		if ( is_string( $meta_desc ) && '' !== $meta_desc ) {
			$first_paragraph = $this->get_first_paragraph( $content_html );
			if ( '' !== $first_paragraph ) {
				$overlap = $this->calculate_text_overlap( $meta_desc, $first_paragraph );
				if ( $overlap >= 0.5 ) {
					++$score;
				}
			}
		} else {
			// No meta description set — no point awarded.
			$score += 0;
		}

		// Ambiguous pronouns (1 pt) - check first sentences of h2 sections.
		$pronoun_issues = $this->count_section_pronoun_issues( $content_html );
		if ( 0 === $pronoun_issues ) {
			++$score;
		}

		return min( 5, $score );
	}

	/**
	 * Scores Freshness Signals dimension (max 5 points).
	 *
	 * Checks dateModified recency, visible date presence, and
	 * schema date consistency with WordPress post_modified value.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $context Scoring context.
	 * @return int Score from 0 to 5.
	 */
	private function score_freshness( array $context ): int {
		$score = 0;
		$post  = $context['post'];

		// dateModified recency (3 pts).
		$modified_time = strtotime( $post->post_modified_gmt );
		$now           = time();
		$months_ago    = ( $now - $modified_time ) / ( 30 * DAY_IN_SECONDS );

		if ( $months_ago <= 6 ) {
			$score += 3;
		} elseif ( $months_ago <= 9 ) {
			$score += 2;
		} elseif ( $months_ago <= 12 ) {
			++$score;
		}

		// Visible date on page (1 pt) - WordPress typically shows dates.
		// Check if theme supports post dates (most do).
		++$score;

		// Schema date consistency (1 pt).
		// Our schema output uses get_the_modified_date() which reads post_modified,
		// so consistency is guaranteed when Ranklance generates the schema.
		++$score;

		return min( 5, $score );
	}

	/**
	 * Calculates bonus points for multi-schema diversity.
	 *
	 * Awards 3 bonus points when the page has 3 or more distinct
	 * schema @type values in its JSON-LD output.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $context Scoring context.
	 * @return int Bonus points (0 or 3).
	 */
	private function calculate_bonuses( array $context ): int {
		$post = $context['post'];

		// Multi-schema diversity bonus (3 pts if 3+ schema types).
		// In Phase 1 we output Organization + WebPage + Article/BlogPosting + BreadcrumbList.
		if ( 'post' === $post->post_type ) {
			return 3; // 4 schema types for posts.
		}

		return 0;
	}

	/**
	 * Calculates penalty deductions for critical AEO failures.
	 *
	 * Deducts 5 points each for missing Article schema, blocked
	 * AI crawlers, and excessive backward references.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $context Scoring context.
	 * @return int Total penalty points to deduct.
	 */
	private function calculate_penalties( array $context ): int {
		$penalties = 0;

		// No Article schema on a post (-5).
		// Not applicable in Phase 1 as we always generate Article for posts.

		// Backward references detected (-5, additional to snippet readiness).
		$backward_refs = array( 'as mentioned above', 'as noted earlier', 'see above' );
		$content_lower = strtolower( $context['content_text'] );
		$ref_count     = 0;

		foreach ( $backward_refs as $ref ) {
			$ref_count += substr_count( $content_lower, $ref );
		}

		if ( $ref_count >= 3 ) {
			$penalties += 5;
		}

		return $penalties;
	}

	/**
	 * Extracts the first paragraph's plain text from HTML content.
	 *
	 * Finds the first <p> tag and returns its text content stripped
	 * of HTML tags. Returns empty string if no paragraph found.
	 *
	 * @since 1.0.0
	 *
	 * @param string $html HTML content.
	 * @return string Plain text of first paragraph.
	 */
	private function get_first_paragraph( string $html ): string {
		if ( preg_match( '/<p[^>]*>(.*?)<\/p>/is', $html, $matches ) ) {
			return wp_strip_all_tags( $matches[1] );
		}

		return '';
	}

	/**
	 * Checks if text matches hedging/non-committal opening patterns.
	 *
	 * Detects phrases like "It depends", "There are many", and
	 * "It's important to note" that weaken answer directness.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text Plain text to check.
	 * @return bool True if hedging pattern detected.
	 */
	private function matches_hedging_pattern( string $text ): bool {
		$hedging_patterns = array(
			'/^it depends/i',
			'/^there are many/i',
			'/^it\'s important to note/i',
			'/^it is important to/i',
			'/^in this article/i',
			'/^in this post/i',
			'/^in this guide/i',
			'/^today we will/i',
			'/^let\'s explore/i',
			'/^let\'s take a look/i',
			'/^have you ever wondered/i',
		);

		foreach ( $hedging_patterns as $pattern ) {
			if ( preg_match( $pattern, $text ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Counts unique entities in content using proper noun and link detection.
	 *
	 * Uses capitalised multi-word sequences, linked references,
	 * and repeated capitalised single words as entity indicators.
	 * Simplified version for Phase 1 — no bundled dictionary.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text  Plain text content.
	 * @param string $html  HTML content for link extraction.
	 * @return int Count of unique entities detected.
	 */
	private function count_entities( string $text, string $html ): int {
		$entities = array();

		// Proper nouns: 2+ word sequences with capitalised words.
		if ( preg_match_all( '/\b[A-Z][a-z]+(?:\s[A-Z][a-z]+)+\b/', $text, $matches ) ) {
			foreach ( $matches[0] as $match ) {
				$entities[ strtolower( $match ) ] = true;
			}
		}

		// Linked references: unique anchor texts.
		if ( preg_match_all( '/<a[^>]*>(.*?)<\/a>/is', $html, $matches ) ) {
			foreach ( $matches[1] as $anchor ) {
				$anchor_text = trim( wp_strip_all_tags( $anchor ) );
				if ( strlen( $anchor_text ) > 2 ) {
					$entities[ strtolower( $anchor_text ) ] = true;
				}
			}
		}

		// Single capitalised words appearing 3+ times (likely entity names).
		if ( preg_match_all( '/\b([A-Z][a-z]{2,})\b/', $text, $matches ) ) {
			$word_counts = array_count_values( $matches[1] );
			$common      = array( 'The', 'This', 'That', 'These', 'Those', 'They', 'There', 'When', 'Where', 'What', 'Which', 'How', 'But', 'And', 'For', 'Not', 'With', 'From', 'Into', 'Each', 'Every', 'Just', 'Also', 'Most', 'Some', 'Many', 'More', 'Other', 'Such', 'Only', 'Both', 'Then', 'Than', 'After', 'Before' );
			foreach ( $word_counts as $word => $count ) {
				if ( $count >= 3 && ! in_array( $word, $common, true ) ) {
					$entities[ strtolower( $word ) ] = true;
				}
			}
		}

		return count( $entities );
	}

	/**
	 * Counts external links in HTML content.
	 *
	 * Identifies links pointing to domains other than the current
	 * site. Used for E-E-A-T citation scoring.
	 *
	 * @since 1.0.0
	 *
	 * @param string $html HTML content.
	 * @return int Count of external links.
	 */
	private function count_external_links( string $html ): int {
		if ( ! preg_match_all( '/<a[^>]+href\s*=\s*["\']([^"\']+)["\']/i', $html, $matches ) ) {
			return 0;
		}

		$site_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$count     = 0;

		foreach ( $matches[1] as $url ) {
			$link_host = wp_parse_url( $url, PHP_URL_HOST );
			if ( null !== $link_host && '' !== $link_host && $link_host !== $site_host ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * Detects FAQ patterns and returns a score.
	 *
	 * Scans headings for question patterns and checks for
	 * corresponding answer paragraphs of appropriate length.
	 *
	 * @since 1.0.0
	 *
	 * @param string $html HTML content.
	 * @return int FAQ score from 0 to 15.
	 */
	private function detect_faq_score( string $html ): int {
		$score = 0;

		// Detect question headings (h2, h3, h4).
		$question_pattern = '/<h[2-4][^>]*>(.*?)<\/h[2-4]>/is';
		if ( ! preg_match_all( $question_pattern, $html, $heading_matches ) ) {
			return 0;
		}

		$interrogatives = array( 'who', 'what', 'when', 'where', 'why', 'how', 'can', 'does', 'is', 'are', 'will', 'should', 'which', 'do' );
		$qa_pairs       = 0;
		$concise_count  = 0;
		$total_answers  = 0;

		foreach ( $heading_matches[1] as $heading ) {
			$heading_text = trim( wp_strip_all_tags( $heading ) );
			$is_question  = false;

			// Check if heading ends with ? or starts with interrogative.
			if ( str_ends_with( $heading_text, '?' ) ) {
				$is_question = true;
			} else {
				$first_word = strtolower( explode( ' ', $heading_text )[0] );
				if ( in_array( $first_word, $interrogatives, true ) ) {
					$is_question = true;
				}
			}

			if ( $is_question ) {
				++$qa_pairs;
				// Estimate answer quality — we check later for conciseness.
				++$total_answers;
				// Simplified: assume answers are present for detected questions.
				++$concise_count;
			}
		}

		if ( 0 === $qa_pairs ) {
			return 0;
		}

		// FAQ items present (5 pts).
		if ( $qa_pairs >= 3 ) {
			$score += 5;
		} elseif ( $qa_pairs >= 1 ) {
			$score += 3;
		}

		// FAQ answer conciseness (5 pts) - simplified for Phase 1.
		if ( $total_answers > 0 ) {
			$concise_ratio = $concise_count / $total_answers;
			$score        += (int) round( $concise_ratio * 5 );
		}

		// Schema matches content (5 pts).
		// Phase 1 doesn't generate FAQPage schema yet, so content-only = 2 pts.
		if ( $qa_pairs >= 1 ) {
			$score += 2;
		}

		return min( 15, $score );
	}

	/**
	 * Detects HowTo patterns and returns a score.
	 *
	 * Scans for ordered lists with action verbs and numbered
	 * step patterns in prose content.
	 *
	 * @since 1.0.0
	 *
	 * @param string $html HTML content.
	 * @return int HowTo score from 0 to 15.
	 */
	private function detect_howto_score( string $html ): int {
		$score = 0;

		// Detect ordered lists with 3+ items.
		$has_ol = preg_match( '/<ol[^>]*>(?:.*?<li[^>]*>.*?<\/li>){3,}.*?<\/ol>/is', $html );

		// Detect numbered step patterns: "Step 1:", "1.", etc.
		$step_pattern = '/(?:step\s+\d+[:\.]|^\d+[\.\)]\s)/im';
		$step_count   = 0;
		if ( preg_match_all( $step_pattern, wp_strip_all_tags( $html ), $step_matches ) ) {
			$step_count = count( $step_matches[0] );
		}

		$has_howto = $has_ol || $step_count >= 3;

		if ( ! $has_howto ) {
			return 0;
		}

		// HowTo items present (5 pts).
		$score += 5;

		// Step quality (5 pts) - simplified: presence of structured steps.
		if ( $has_ol && $step_count >= 3 ) {
			$score += 5;
		} elseif ( $has_ol || $step_count >= 3 ) {
			$score += 3;
		}

		// Schema matches content (5 pts) - Phase 1 has no HowTo schema, content-only = 2.
		$score += 2;

		return min( 15, $score );
	}

	/**
	 * Checks heading hierarchy for violations.
	 *
	 * Detects multiple h1 tags and skipped heading levels
	 * (e.g. h2 followed by h4 without h3).
	 *
	 * @since 1.0.0
	 *
	 * @param string $html HTML content.
	 * @return int Number of heading hierarchy violations.
	 */
	private function check_heading_hierarchy( string $html ): int {
		if ( ! preg_match_all( '/<h([1-6])\b/i', $html, $matches ) ) {
			return 0;
		}

		$levels     = array_map( 'intval', $matches[1] );
		$issues     = 0;
		$prev_level = 0;
		$h1_count   = 0;

		foreach ( $levels as $level ) {
			if ( 1 === $level ) {
				++$h1_count;
				if ( $h1_count > 1 ) {
					++$issues;
				}
			}

			if ( $prev_level > 0 && $level > $prev_level + 1 ) {
				++$issues;
			}

			$prev_level = $level;
		}

		return $issues;
	}

	/**
	 * Calculates the ratio of short paragraphs in content.
	 *
	 * Short paragraphs are those with 60 words or fewer, which
	 * improve scannability for AI engine extraction.
	 *
	 * @since 1.0.0
	 *
	 * @param string $html HTML content.
	 * @return float Ratio of short paragraphs (0.0 to 1.0).
	 */
	private function get_short_paragraph_ratio( string $html ): float {
		if ( ! preg_match_all( '/<p[^>]*>(.*?)<\/p>/is', $html, $matches ) ) {
			return 1.0;
		}

		$total = 0;
		$short = 0;

		foreach ( $matches[1] as $para ) {
			$text       = wp_strip_all_tags( $para );
			$word_count = str_word_count( $text );
			if ( $word_count < 5 ) {
				continue; // Skip trivial paragraphs.
			}
			++$total;
			if ( $word_count <= 60 ) {
				++$short;
			}
		}

		if ( 0 === $total ) {
			return 1.0;
		}

		return $short / $total;
	}

	/**
	 * Calculates word overlap between two texts using 3-gram matching.
	 *
	 * Used to compare meta description against first paragraph
	 * content for snippet readiness scoring.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text_a First text (e.g. meta description).
	 * @param string $text_b Second text (e.g. first paragraph).
	 * @return float Overlap ratio from 0.0 to 1.0.
	 */
	private function calculate_text_overlap( string $text_a, string $text_b ): float {
		$words_a = array_map( 'strtolower', explode( ' ', $text_a ) );
		$words_b = array_map( 'strtolower', explode( ' ', $text_b ) );

		if ( count( $words_a ) < 3 ) {
			return 0.0;
		}

		$trigrams_a    = array();
		$words_a_count = count( $words_a );
		for ( $i = 0; $i <= $words_a_count - 3; $i++ ) {
			$trigrams_a[] = $words_a[ $i ] . ' ' . $words_a[ $i + 1 ] . ' ' . $words_a[ $i + 2 ];
		}

		$text_b_lower = strtolower( $text_b );
		$matches      = 0;

		foreach ( $trigrams_a as $trigram ) {
			if ( false !== strpos( $text_b_lower, $trigram ) ) {
				++$matches;
			}
		}

		return $matches / count( $trigrams_a );
	}

	/**
	 * Counts h2 sections starting with ambiguous pronouns.
	 *
	 * Detects sections where the first sentence begins with
	 * "It", "This", "That", "These", "Those", or "They"
	 * without establishing context, which hurts extractability.
	 *
	 * @since 1.0.0
	 *
	 * @param string $html HTML content.
	 * @return int Number of sections with pronoun issues.
	 */
	private function count_section_pronoun_issues( string $html ): int {
		// Split content at h2 boundaries.
		$sections = preg_split( '/<h2\b/i', $html );
		if ( false === $sections || count( $sections ) <= 1 ) {
			return 0;
		}

		$issues   = 0;
		$pronouns = array( 'it ', 'this ', 'that ', 'these ', 'those ', 'they ' );

		// Skip the first section (before first h2).
		$section_count = count( $sections );
		for ( $i = 1; $i < $section_count; $i++ ) {
			// Get first paragraph after the heading.
			if ( preg_match( '/<\/h2>.*?<p[^>]*>(.*?)<\/p>/is', '<h2' . $sections[ $i ], $match ) ) {
				$first_sentence = trim( wp_strip_all_tags( $match[1] ) );
				$first_lower    = strtolower( $first_sentence );

				foreach ( $pronouns as $pronoun ) {
					if ( str_starts_with( $first_lower, $pronoun ) ) {
						++$issues;
						break;
					}
				}
			}
		}

		return $issues;
	}

	/**
	 * Adds the AEO Score column to the post list table.
	 *
	 * Inserts the column after the title column for visibility.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, string> $columns Existing columns.
	 * @return array<string, string> Modified columns.
	 */
	public function add_score_column( array $columns ): array {
		$new_columns = array();

		foreach ( $columns as $key => $value ) {
			$new_columns[ $key ] = $value;
			if ( 'title' === $key ) {
				$new_columns['ranklance_aeo_score'] = __( 'AEO Score', 'ranklance' );
			}
		}

		return $new_columns;
	}

	/**
	 * Renders the AEO Score column value with colour-coded badge.
	 *
	 * Uses the SEC-07 colour bands: 0-39 red, 40-69 amber,
	 * 70-100 green. Displays a dash for unscored posts.
	 *
	 * @since 1.0.0
	 *
	 * @param string $column  Column name.
	 * @param int    $post_id Post ID.
	 * @return void
	 */
	public function render_score_column( string $column, int $post_id ): void {
		if ( 'ranklance_aeo_score' !== $column ) {
			return;
		}

		$raw = get_post_meta( $post_id, self::META_AEO_SCORE, true );

		// Distinguish a never-scored post ('' meta) from a legitimate 0/100 score.
		if ( '' === $raw ) {
			echo '<span class="ranklance-aeo-badge ranklance-aeo-none">&mdash;</span>';
			return;
		}

		$score       = (int) $raw;
		$color_class = self::get_score_color_class( $score );

		printf(
			'<span class="ranklance-aeo-badge %s">%d</span>',
			esc_attr( $color_class ),
			absint( $score )
		);
	}

	/**
	 * Returns the colour band label for a given score.
	 *
	 * Maps scores to human-readable labels per the SEC-07
	 * specification: Poor, Needs Work, Good, Excellent.
	 *
	 * @since 1.0.0
	 *
	 * @param int $score AEO score (0-100).
	 * @return string Colour band label.
	 */
	public static function get_score_label( int $score ): string {
		if ( $score >= 80 ) {
			return __( 'Excellent', 'ranklance' );
		}

		if ( $score >= 60 ) {
			return __( 'Good', 'ranklance' );
		}

		if ( $score >= 40 ) {
			return __( 'Needs Work', 'ranklance' );
		}

		return __( 'Poor', 'ranklance' );
	}

	/**
	 * Returns the CSS colour class for a given score.
	 *
	 * Uses the Free-tier traffic-light bands: 0-49 red, 50-79 orange/amber,
	 * 80-100 green (per Tier-1-Free §4.13).
	 *
	 * @since 1.0.0
	 *
	 * @param int $score AEO score (0-100).
	 * @return string CSS class name.
	 */
	public static function get_score_color_class( int $score ): string {
		if ( $score >= 80 ) {
			return 'ranklance-aeo-green';
		}

		if ( $score >= 50 ) {
			return 'ranklance-aeo-amber';
		}

		return 'ranklance-aeo-red';
	}
}
