<?php
/**
 * Readability scorer.
 *
 * Computes a 0–100 readability score and a per-check breakdown on post save,
 * stores them in post meta, exposes them via REST for the editor, and adds a
 * post-list column. Mirrors the AEO_Scorer lifecycle. English text is scored on
 * all checks (Flesch, passive voice, transitions); non-English locales receive
 * only the language-neutral checks (sentence/paragraph length, long sentences,
 * subheading distribution).
 *
 * @package Ranklance\SEO
 * @since   1.6.0
 */

declare( strict_types=1 );

namespace Ranklance\SEO;

use Ranklance\Shared\Text_Statistics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Readability_Scorer
 *
 * @since 1.6.0
 */
class Readability_Scorer {

	/**
	 * Post meta key for the overall readability score (0–100).
	 *
	 * @since 1.6.0
	 */
	const META_SCORE = '_ranklance_readability_score';

	/**
	 * Post meta key for the JSON-encoded per-check breakdown.
	 *
	 * @since 1.6.0
	 */
	const META_BREAKDOWN = '_ranklance_readability_breakdown';

	/**
	 * Minimum words before a post is scored.
	 *
	 * @since 1.6.0
	 */
	const MIN_WORDS = 100;

	/**
	 * Action that scores existing content in the background, one batch per run.
	 *
	 * @since 2.2.0
	 */
	const BACKFILL_HOOK = 'ranklance_readability_backfill';

	/**
	 * Option holding 'done' once existing content is scored, otherwise the
	 * time the last backfill batch was queued.
	 *
	 * @since 2.2.0
	 */
	const BACKFILL_OPTION = 'ranklance_readability_backfill';

	/**
	 * Posts scored per backfill batch. Each one renders `the_content`.
	 *
	 * @since 2.2.0
	 */
	const BACKFILL_BATCH = 20;

	/**
	 * Post statuses that are not scored: nothing a reader or writer works on.
	 *
	 * @since 2.2.0
	 * @var string[]
	 */
	const SKIP_STATUSES = array( 'auto-draft', 'trash', 'inherit' );

	/**
	 * Per-status score contributions.
	 *
	 * @since 1.6.0
	 */
	const STATUS_SCORE = array(
		'good' => 100,
		'ok'   => 60,
		'bad'  => 25,
	);

	/**
	 * Common English transition words/phrases (lowercase).
	 *
	 * @since 1.6.0
	 * @var string[]
	 */
	const TRANSITIONS = array(
		'accordingly',
		'additionally',
		'also',
		'although',
		'as a result',
		'besides',
		'consequently',
		'conversely',
		'finally',
		'first',
		'for example',
		'for instance',
		'furthermore',
		'hence',
		'however',
		'in addition',
		'in contrast',
		'in conclusion',
		'in fact',
		'indeed',
		'instead',
		'likewise',
		'meanwhile',
		'moreover',
		'nevertheless',
		'next',
		'nonetheless',
		'on the other hand',
		'otherwise',
		'similarly',
		'since',
		'so',
		'specifically',
		'still',
		'subsequently',
		'therefore',
		'thus',
		'ultimately',
		'whereas',
		'while',
		'yet',
	);

	/**
	 * Registers save, column, and REST-meta hooks.
	 *
	 * @since 1.6.0
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'save_post', array( $this, 'calculate_on_save' ), 20, 2 );

		add_filter( 'manage_post_posts_columns', array( $this, 'add_score_column' ) );
		add_action( 'manage_post_posts_custom_column', array( $this, 'render_score_column' ), 10, 2 );
		add_filter( 'manage_page_posts_columns', array( $this, 'add_score_column' ) );
		add_action( 'manage_page_posts_custom_column', array( $this, 'render_score_column' ), 10, 2 );

		add_action( 'init', array( $this, 'register_meta' ) );

		add_action( self::BACKFILL_HOOK, array( $this, 'backfill_batch' ) );
		add_action( 'admin_init', array( $this, 'maybe_start_backfill' ) );
	}

	/**
	 * Queues scoring of existing content that has no score yet.
	 *
	 * Scores are otherwise only written on save, so posts published before
	 * the plugin was installed would show no score until someone edits them.
	 * Runs once; re-queues if a batch was lost (nothing ran for an hour).
	 *
	 * @since 2.2.0
	 *
	 * @return void
	 */
	public function maybe_start_backfill(): void {
		$state = get_option( self::BACKFILL_OPTION, '' );

		if ( 'done' === $state || ( is_numeric( $state ) && time() - (int) $state < HOUR_IN_SECONDS ) ) {
			return;
		}

		$this->queue_backfill();
	}

	/**
	 * Queues the next backfill batch (Action Scheduler, or WP-Cron without it).
	 *
	 * @since 2.2.0
	 *
	 * @return void
	 */
	private function queue_backfill(): void {
		update_option( self::BACKFILL_OPTION, (string) time(), true );

		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::BACKFILL_HOOK, array(), 'ranklance' );
		} elseif ( ! wp_next_scheduled( self::BACKFILL_HOOK ) ) {
			wp_schedule_single_event( time(), self::BACKFILL_HOOK );
		}
	}

	/**
	 * Scores one batch of posts and pages that have no score, then queues
	 * the next batch until none are left.
	 *
	 * Every post handled gets a score (0 when too short or when rendering
	 * fails), so a post is never picked up twice and the loop always ends.
	 *
	 * @since 2.2.0
	 *
	 * @return void
	 */
	public function backfill_batch(): void {
		$ids = get_posts(
			array(
				'post_type'        => array( 'post', 'page' ),
				'post_status'      => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'posts_per_page'   => self::BACKFILL_BATCH,
				'fields'           => 'ids',
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'no_found_rows'    => true,
				'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One-off background job.
					array(
						'key'     => self::META_SCORE,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);

		$previous = $GLOBALS['post'] ?? null;

		foreach ( $ids as $post_id ) {
			$post = get_post( (int) $post_id );
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}

			// Content filters (shortcodes, embeds) expect the global post.
			$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored below.
			try {
				$result = $this->score_post( $post );
			} catch ( \Throwable $e ) {
				$result = $this->empty_breakdown();
			}
			$this->store( $post->ID, $result );
		}
		$GLOBALS['post'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restoring the original.

		if ( count( $ids ) < self::BACKFILL_BATCH ) {
			update_option( self::BACKFILL_OPTION, 'done', true );
			return;
		}

		$this->queue_backfill();
	}

	/**
	 * Saves a score and its breakdown to post meta.
	 *
	 * @since 2.2.0
	 *
	 * @param int                  $post_id Post ID.
	 * @param array<string, mixed> $result  Result of score_post().
	 * @return void
	 */
	private function store( int $post_id, array $result ): void {
		update_post_meta( $post_id, self::META_SCORE, (int) $result['overall'] );
		// update_post_meta() unslashes its value: without wp_slash(), the
		// backslashes of \uXXXX escapes (non-English check text) are stripped.
		update_post_meta( $post_id, self::META_BREAKDOWN, wp_slash( (string) wp_json_encode( $result ) ) );
	}

	/**
	 * Registers score + breakdown post meta for REST (editor) access.
	 *
	 * @since 1.6.0
	 *
	 * @return void
	 */
	public function register_meta(): void {
		foreach ( array( 'post', 'page' ) as $post_type ) {
			register_post_meta(
				$post_type,
				self::META_SCORE,
				array(
					'type'              => 'integer',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => 'absint',
					'auth_callback'     => static function () {
						return current_user_can( 'edit_posts' );
					},
				)
			);

			register_post_meta(
				$post_type,
				self::META_BREAKDOWN,
				array(
					'type'          => 'string',
					'single'        => true,
					'show_in_rest'  => true,
					'auth_callback' => static function () {
						return current_user_can( 'edit_posts' );
					},
				)
			);
		}
	}

	/**
	 * Computes and stores the readability score on save.
	 *
	 * Skips autosaves and revisions. Drafts are scored too, so the post list
	 * shows a score while the post is being written.
	 *
	 * @since 1.6.0
	 * @since 2.2.0 Scores drafts, pending and scheduled posts too.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 * @return void
	 */
	public function calculate_on_save( int $post_id, \WP_Post $post ): void {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( in_array( $post->post_status, self::SKIP_STATUSES, true ) ) {
			return;
		}

		if ( ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
			return;
		}

		$this->store( $post_id, $this->score_post( $post ) );
	}

	/**
	 * Scores a post's readability.
	 *
	 * @since 1.6.0
	 *
	 * @param \WP_Post $post Post object.
	 * @return array{overall: int, english: bool, checks: array<string, array<string, mixed>>}
	 */
	public function score_post( \WP_Post $post ): array {
		$html = apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Applying a core filter.
		$text = Text_Statistics::html_to_text( (string) $html );

		if ( str_word_count( $text ) < self::MIN_WORDS ) {
			return array(
				'overall' => 0,
				'english' => Text_Statistics::is_english_locale(),
				'checks'  => array(),
			);
		}

		$english   = Text_Statistics::is_english_locale();
		$sentences = Text_Statistics::sentences( $text );

		$checks = array();

		if ( $english ) {
			$checks['flesch'] = $this->check_flesch( $text );
		}

		$checks['sentence_length'] = $this->check_sentence_length( $sentences );
		$checks['long_sentences']  = $this->check_long_sentences( $sentences );

		if ( $english ) {
			$checks['passive_voice'] = $this->check_passive_voice( $sentences );
			$checks['transitions']   = $this->check_transitions( $sentences );
		}

		$checks['paragraph_length'] = $this->check_paragraph_length( $html );
		$checks['subheadings']      = $this->check_subheadings( $html, str_word_count( $text ) );

		$total = 0;
		foreach ( $checks as $check ) {
			$total += (int) $check['score'];
		}
		$overall = empty( $checks ) ? 0 : (int) round( $total / count( $checks ) );

		return array(
			'overall' => $overall,
			'english' => $english,
			'checks'  => $checks,
		);
	}

	/**
	 * Builds a single check result.
	 *
	 * @since 1.6.0
	 *
	 * @param string $label  Human label.
	 * @param string $value  Display value.
	 * @param string $status 'good' | 'ok' | 'bad'.
	 * @param string $hint   Improvement hint.
	 * @return array{label: string, value: string, status: string, score: int, hint: string}
	 */
	private function result( string $label, string $value, string $status, string $hint ): array {
		return array(
			'label'  => $label,
			'value'  => $value,
			'status' => $status,
			'score'  => self::STATUS_SCORE[ $status ] ?? 0,
			'hint'   => $hint,
		);
	}

	/**
	 * Flesch Reading Ease check (English only).
	 *
	 * @since 1.6.0
	 *
	 * @param string $text Plain text.
	 * @return array<string, mixed>
	 */
	private function check_flesch( string $text ): array {
		$flesch = Text_Statistics::flesch_reading_ease( $text );
		$status = $flesch >= 60 ? 'good' : ( $flesch >= 40 ? 'ok' : 'bad' );

		return $this->result(
			__( 'Reading ease (Flesch)', 'ranklance' ),
			number_format_i18n( $flesch, 1 ),
			$status,
			__( 'Aim for 60+ (plain English). Shorten sentences and prefer simpler words.', 'ranklance' )
		);
	}

	/**
	 * Average sentence length check.
	 *
	 * @since 1.6.0
	 *
	 * @param string[] $sentences Sentences.
	 * @return array<string, mixed>
	 */
	private function check_sentence_length( array $sentences ): array {
		$count = count( $sentences );
		$words = 0;

		foreach ( $sentences as $sentence ) {
			$words += count( Text_Statistics::words( $sentence ) );
		}

		$avg    = $count > 0 ? $words / $count : 0;
		$status = $avg <= 20 ? 'good' : ( $avg <= 25 ? 'ok' : 'bad' );

		return $this->result(
			__( 'Average sentence length', 'ranklance' ),
			/* translators: %s: average words per sentence. */
			sprintf( __( '%s words', 'ranklance' ), number_format_i18n( $avg, 1 ) ),
			$status,
			__( 'Keep sentences under 20 words on average.', 'ranklance' )
		);
	}

	/**
	 * Percentage of overly long sentences (> 20 words).
	 *
	 * @since 1.6.0
	 *
	 * @param string[] $sentences Sentences.
	 * @return array<string, mixed>
	 */
	private function check_long_sentences( array $sentences ): array {
		$count = count( $sentences );
		$long  = 0;

		foreach ( $sentences as $sentence ) {
			if ( count( Text_Statistics::words( $sentence ) ) > 20 ) {
				++$long;
			}
		}

		$pct    = $count > 0 ? ( $long / $count ) * 100 : 0;
		$status = $pct <= 25 ? 'good' : ( $pct <= 35 ? 'ok' : 'bad' );

		return $this->result(
			__( 'Long sentences', 'ranklance' ),
			/* translators: %s: percentage of long sentences. */
			sprintf( __( '%s%%', 'ranklance' ), number_format_i18n( $pct, 0 ) ),
			$status,
			__( 'Keep under 25% of sentences over 20 words.', 'ranklance' )
		);
	}

	/**
	 * Passive-voice percentage check (English heuristic).
	 *
	 * @since 1.6.0
	 *
	 * @param string[] $sentences Sentences.
	 * @return array<string, mixed>
	 */
	private function check_passive_voice( array $sentences ): array {
		$count   = count( $sentences );
		$passive = 0;

		foreach ( $sentences as $sentence ) {
			if ( $this->is_passive( $sentence ) ) {
				++$passive;
			}
		}

		$pct    = $count > 0 ? ( $passive / $count ) * 100 : 0;
		$status = $pct <= 10 ? 'good' : ( $pct <= 15 ? 'ok' : 'bad' );

		return $this->result(
			__( 'Passive voice', 'ranklance' ),
			/* translators: %s: percentage of passive sentences. */
			sprintf( __( '%s%%', 'ranklance' ), number_format_i18n( $pct, 0 ) ),
			$status,
			__( 'Keep passive voice under 10% of sentences.', 'ranklance' )
		);
	}

	/**
	 * Transition-word coverage check (English heuristic).
	 *
	 * @since 1.6.0
	 *
	 * @param string[] $sentences Sentences.
	 * @return array<string, mixed>
	 */
	private function check_transitions( array $sentences ): array {
		$count = count( $sentences );
		$with  = 0;

		foreach ( $sentences as $sentence ) {
			// Compare word by word so "However," and "For example," match.
			$lower = ' ' . strtolower( implode( ' ', Text_Statistics::words( $sentence ) ) ) . ' ';
			foreach ( self::TRANSITIONS as $word ) {
				if ( false !== strpos( $lower, ' ' . $word . ' ' ) ) {
					++$with;
					break;
				}
			}
		}

		$pct    = $count > 0 ? ( $with / $count ) * 100 : 0;
		$status = $pct >= 30 ? 'good' : ( $pct >= 20 ? 'ok' : 'bad' );

		return $this->result(
			__( 'Transition words', 'ranklance' ),
			/* translators: %s: percentage of sentences with transition words. */
			sprintf( __( '%s%%', 'ranklance' ), number_format_i18n( $pct, 0 ) ),
			$status,
			__( 'Use transition words in at least 30% of sentences.', 'ranklance' )
		);
	}

	/**
	 * Average paragraph length check.
	 *
	 * @since 1.6.0
	 *
	 * @param string $html Rendered post HTML.
	 * @return array<string, mixed>
	 */
	private function check_paragraph_length( string $html ): array {
		$paragraphs = array();

		if ( preg_match_all( '/<p\b[^>]*>(.*?)<\/p>/is', $html, $matches ) ) {
			foreach ( $matches[1] as $para ) {
				$words = str_word_count( Text_Statistics::html_to_text( (string) $para ) );
				if ( $words > 0 ) {
					$paragraphs[] = $words;
				}
			}
		}

		$avg = ! empty( $paragraphs ) ? array_sum( $paragraphs ) / count( $paragraphs ) : 0;

		// Without <p> structure we cannot assess paragraphs; treat as neutral-good.
		$status = empty( $paragraphs ) ? 'ok' : ( $avg <= 150 ? 'good' : ( $avg <= 200 ? 'ok' : 'bad' ) );

		return $this->result(
			__( 'Average paragraph length', 'ranklance' ),
			/* translators: %s: average words per paragraph. */
			sprintf( __( '%s words', 'ranklance' ), number_format_i18n( $avg, 0 ) ),
			$status,
			__( 'Keep paragraphs under 150 words; break up long blocks.', 'ranklance' )
		);
	}

	/**
	 * Subheading distribution check — words in the longest un-subheaded section.
	 *
	 * @since 1.6.0
	 *
	 * @param string $html       Rendered post HTML.
	 * @param int    $word_count Total word count.
	 * @return array<string, mixed>
	 */
	private function check_subheadings( string $html, int $word_count ): array {
		// Split on H2–H6 boundaries; the first chunk is the intro before any heading.
		$sections = preg_split( '/<h[2-6]\b[^>]*>.*?<\/h[2-6]>/is', $html );
		$max      = 0;

		if ( is_array( $sections ) ) {
			foreach ( $sections as $section ) {
				$words = str_word_count( Text_Statistics::html_to_text( (string) $section ) );
				$max   = max( $max, $words );
			}
		} else {
			$max = $word_count;
		}

		$status = $max <= 300 ? 'good' : ( $max <= 350 ? 'ok' : 'bad' );

		return $this->result(
			__( 'Subheading distribution', 'ranklance' ),
			/* translators: %s: words in the longest section without a subheading. */
			sprintf( __( '%s words', 'ranklance' ), number_format_i18n( $max, 0 ) ),
			$status,
			__( 'Add a subheading at least every 300 words.', 'ranklance' )
		);
	}

	/**
	 * Heuristic passive-voice detection for a single sentence.
	 *
	 * Flags a "to be" verb followed within three words by a likely past
	 * participle (regular "-ed" or a common irregular). Directional, not exact.
	 *
	 * @since 1.6.0
	 *
	 * @param string $sentence Sentence text.
	 * @return bool True when the sentence looks passive.
	 */
	private function is_passive( string $sentence ): bool {
		$be         = array( 'is', 'are', 'was', 'were', 'be', 'been', 'being', "isn't", "aren't", "wasn't", "weren't" );
		$irregulars = array(
			'made',
			'done',
			'seen',
			'given',
			'taken',
			'known',
			'shown',
			'written',
			'built',
			'found',
			'held',
			'kept',
			'left',
			'told',
			'sent',
			'set',
			'put',
			'read',
			'paid',
			'said',
			'used',
			'based',
			'called',
			'considered',
			'created',
			'developed',
		);

		$words = array_map( 'strtolower', Text_Statistics::words( $sentence ) );
		$total = count( $words );

		foreach ( $words as $i => $word ) {
			if ( ! in_array( $word, $be, true ) ) {
				continue;
			}

			for ( $j = $i + 1; $j <= $i + 3 && $j < $total; $j++ ) {
				$candidate = $words[ $j ];
				if ( ( strlen( $candidate ) > 3 && 'ed' === substr( $candidate, -2 ) )
					|| in_array( $candidate, $irregulars, true ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Returns an empty score when content is too short — reused by the editor.
	 *
	 * @since 1.6.0
	 *
	 * @return array{overall: int, english: bool, checks: array<string, mixed>}
	 */
	public function empty_breakdown(): array {
		return array(
			'overall' => 0,
			'english' => Text_Statistics::is_english_locale(),
			'checks'  => array(),
		);
	}

	/**
	 * Adds the Readability column to the posts/pages list table.
	 *
	 * @since 1.6.0
	 *
	 * @param array<string, string> $columns Existing columns.
	 * @return array<string, string> Columns with the readability column inserted.
	 */
	public function add_score_column( array $columns ): array {
		$new_columns = array();

		foreach ( $columns as $key => $value ) {
			$new_columns[ $key ] = $value;
			if ( 'title' === $key ) {
				$new_columns['ranklance_readability'] = __( 'Readability', 'ranklance' );
			}
		}

		return $new_columns;
	}

	/**
	 * Renders the readability score badge in the list column.
	 *
	 * @since 1.6.0
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 * @return void
	 */
	public function render_score_column( string $column, int $post_id ): void {
		if ( 'ranklance_readability' !== $column ) {
			return;
		}

		$raw = get_post_meta( $post_id, self::META_SCORE, true );

		if ( '' === $raw ) {
			echo '<span class="ranklance-readability-badge ranklance-readability-none">&mdash;</span>';
			return;
		}

		$score = (int) $raw;

		printf(
			'<span class="ranklance-readability-badge %s">%d</span>',
			esc_attr( self::get_score_color_class( $score ) ),
			absint( $score )
		);
	}

	/**
	 * Maps a score to a traffic-light CSS class.
	 *
	 * @since 1.6.0
	 *
	 * @param int $score Overall score 0–100.
	 * @return string CSS class suffix (good/ok/bad).
	 */
	public static function get_score_color_class( int $score ): string {
		if ( $score >= 70 ) {
			return 'ranklance-readability-good';
		}

		if ( $score >= 45 ) {
			return 'ranklance-readability-ok';
		}

		return 'ranklance-readability-bad';
	}
}
