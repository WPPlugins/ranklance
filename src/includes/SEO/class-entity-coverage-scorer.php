<?php
/**
 * Entity Coverage Scorer — NLP-based entity extraction and density analysis.
 *
 * Extracts named entities from post content using the Claude API when an API
 * key is configured, and falls back to enhanced regex heuristics otherwise.
 * Computes entity density (entities per 1,000 words), detects whether entities
 * are defined on first use, and persists the entity list to post meta for
 * downstream use (reports, internal linking recommendations).
 *
 * Entity density target per spec (P3-02): 15+ recognized entities per 1,000 words.
 * Definition detection looks for "X is a/an/the/means/refers to" patterns within
 * 200 characters of the entity's first occurrence.
 *
 * @package Ranklance\SEO
 * @since   1.2.0
 */

declare( strict_types=1 );
namespace Ranklance\SEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Ranklance\LLM\LLM_Provider;
use Ranklance\LLM\LLM_Request;

/**
 * Class Entity_Coverage_Scorer
 *
 * Scores entity coverage for a post. When an LLM provider is available,
 * extracts entities via Claude and caches the result; otherwise falls back
 * to regex-based proper noun and anchor-text detection.
 *
 * @since 1.2.0
 */
class Entity_Coverage_Scorer {

	/**
	 * Post meta key for the extracted entity list (JSON-encoded string array).
	 *
	 * @since 1.2.0
	 */
	const META_ENTITY_LIST = '_ranklance_entity_list';

	/**
	 * Transient TTL for cached entity extractions (1 hour).
	 *
	 * @since 1.2.0
	 */
	const CACHE_TTL = HOUR_IN_SECONDS;

	/**
	 * Maximum characters of post text sent to the LLM (~4,000 tokens at 4 chars/token).
	 *
	 * @since 1.2.0
	 */
	const LLM_CHAR_LIMIT = 16000;

	/**
	 * Common English words that look capitalized but are not named entities.
	 *
	 * Used to filter false positives from the regex fallback.
	 *
	 * @since 1.2.0
	 * @var string[]
	 */
	private const COMMON_WORDS = array(
		'The',
		'This',
		'That',
		'These',
		'Those',
		'They',
		'There',
		'When',
		'Where',
		'What',
		'Which',
		'How',
		'But',
		'And',
		'For',
		'Not',
		'With',
		'From',
		'Into',
		'Each',
		'Every',
		'Just',
		'Also',
		'Most',
		'Some',
		'Many',
		'More',
		'Other',
		'Such',
		'Only',
		'Both',
		'Then',
		'Than',
		'After',
		'Before',
		'Here',
		'Now',
		'Today',
		'While',
	);

	/**
	 * LLM provider for NLP-based extraction, or null to use regex fallback.
	 *
	 * @since 1.2.0
	 * @var LLM_Provider|null
	 */
	private ?LLM_Provider $provider;

	/**
	 * Constructs the scorer with an optional LLM provider.
	 *
	 * When $provider is null the scorer uses regex-based heuristics only,
	 * which is appropriate for Free plan sites without an API key.
	 *
	 * @since 1.2.0
	 *
	 * @param LLM_Provider|null $provider LLM provider for NLP extraction, or null.
	 */
	public function __construct( ?LLM_Provider $provider = null ) {
		$this->provider = $provider;
	}

	/**
	 * Scores entity coverage for a post and persists the entity list to meta.
	 *
	 * Extracts entities, computes density per 1,000 words, and measures what
	 * fraction of those entities are defined on first mention. The result array
	 * is consumed by AEO_Scorer::score_entity_clarity() for scoring.
	 *
	 * @since 1.2.0
	 *
	 * @param int    $post_id      WordPress post ID (used for meta storage and cache key).
	 * @param string $content_text Plain-text post content (HTML stripped).
	 * @param string $content_html Raw HTML post content (for anchor-text extraction).
	 * @param int    $word_count   Pre-computed word count of the post.
	 * @return array{entities: string[], entity_count: int, density: float, defined_ratio: float}
	 */
	public function score( int $post_id, string $content_text, string $content_html, int $word_count ): array {
		$entities      = $this->extract_entities( $post_id, $content_text, $content_html );
		$entity_count  = count( $entities );
		$density       = ( $entity_count / max( 1, $word_count ) ) * 1000;
		$defined_ratio = $this->compute_defined_ratio( $entities, $content_text );

		update_post_meta( $post_id, self::META_ENTITY_LIST, wp_json_encode( $entities ) );

		return array(
			'entities'      => $entities,
			'entity_count'  => $entity_count,
			'density'       => round( $density, 2 ),
			'defined_ratio' => $defined_ratio,
		);
	}

	/**
	 * Extracts named entities, using a transient cache to avoid redundant LLM calls.
	 *
	 * Cache key encodes post ID and a truncated MD5 of the content so that edits
	 * automatically invalidate the cached result.
	 *
	 * @since 1.2.0
	 *
	 * @param int    $post_id      Post ID for the transient cache key.
	 * @param string $content_text Plain-text content.
	 * @param string $content_html HTML content for anchor-text extraction.
	 * @return string[] Unique entity strings.
	 */
	private function extract_entities( int $post_id, string $content_text, string $content_html ): array {
		$cache_key = 'ranklance_ent_' . $post_id . '_' . substr( md5( $content_text ), 0, 8 );
		$cached    = get_transient( $cache_key );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		if ( null !== $this->provider ) {
			$entities = $this->extract_via_llm( $content_text );
		} else {
			$entities = array();
		}

		if ( empty( $entities ) ) {
			$entities = $this->extract_via_regex( $content_text, $content_html );
		}

		set_transient( $cache_key, $entities, self::CACHE_TTL );

		return $entities;
	}

	/**
	 * Calls the LLM to extract named entities from the post text.
	 *
	 * Sends up to LLM_CHAR_LIMIT characters of plain text and parses the
	 * JSON array the model returns. Returns an empty array on any failure so
	 * the caller can fall through to the regex path.
	 *
	 * @since 1.2.0
	 *
	 * @param string $content_text Plain-text content.
	 * @return string[] Entities parsed from the LLM response, or [] on failure.
	 */
	private function extract_via_llm( string $content_text ): array {
		$truncated = mb_substr( $content_text, 0, self::LLM_CHAR_LIMIT );

		$system = 'You are a precise NLP entity extractor. Given text, identify all named entities: people, organizations, locations, products, technologies, and significant named concepts. Return ONLY a valid JSON array of unique entity name strings. Example: ["Google", "Marie Curie", "JavaScript"]. No explanation, no markdown fences.';

		$request = new LLM_Request(
			$system,
			array(
				array(
					'role'    => 'user',
					'content' => "Extract all named entities from this text:\n\n" . $truncated,
				),
			),
			512,
			0.0
		);

		try {
			$response = $this->provider->complete( $request );
			$raw      = trim( $response->get_content() );

			$json_start = strpos( $raw, '[' );
			$json_end   = strrpos( $raw, ']' );

			if ( false === $json_start || false === $json_end || $json_end <= $json_start ) {
				return array();
			}

			$json_str = substr( $raw, $json_start, $json_end - $json_start + 1 );
			$parsed   = json_decode( $json_str, true );

			if ( ! is_array( $parsed ) ) {
				return array();
			}

			return array_values(
				array_unique(
					array_filter( $parsed, 'is_string' )
				)
			);
		} catch ( \Throwable $e ) {
			return array();
		}
	}

	/**
	 * Extracts entity candidates using regex heuristics.
	 *
	 * Combines three signals: multi-word proper nouns (Title Case sequences),
	 * anchor link texts that begin with a capital letter, and single capitalized
	 * words that appear three or more times in the text.
	 *
	 * @since 1.2.0
	 *
	 * @param string $content_text Plain-text content.
	 * @param string $content_html HTML content for anchor-text detection.
	 * @return string[] Unique entity strings.
	 */
	private function extract_via_regex( string $content_text, string $content_html ): array {
		$entities = array();

		// Multi-word proper nouns: two or more Title Case words in sequence.
		if ( preg_match_all( '/\b[A-Z][a-z]+(?:\s[A-Z][a-z]+)+\b/', $content_text, $matches ) ) {
			foreach ( $matches[0] as $match ) {
				$entities[ strtolower( $match ) ] = $match;
			}
		}

		// Anchor link texts starting with a capital letter.
		if ( preg_match_all( '/<a[^>]*>(.*?)<\/a>/is', $content_html, $matches ) ) {
			foreach ( $matches[1] as $anchor ) {
				$anchor_text = trim( wp_strip_all_tags( $anchor ) );
				if ( strlen( $anchor_text ) > 2 && preg_match( '/^[A-Z]/', $anchor_text ) ) {
					$entities[ strtolower( $anchor_text ) ] = $anchor_text;
				}
			}
		}

		// Single capitalized words appearing three or more times (likely brand names / proper nouns).
		if ( preg_match_all( '/\b([A-Z][a-z]{2,})\b/', $content_text, $matches ) ) {
			$word_counts = array_count_values( $matches[1] );
			foreach ( $word_counts as $word => $count ) {
				if ( $count >= 3 && ! in_array( $word, self::COMMON_WORDS, true ) ) {
					$lower = strtolower( $word );
					if ( ! isset( $entities[ $lower ] ) ) {
						$entities[ $lower ] = $word;
					}
				}
			}
		}

		return array_values( $entities );
	}

	/**
	 * Computes the fraction of entities that are defined on first mention.
	 *
	 * Searches for common definition patterns — "X is a/an", "X means", "X refers to",
	 * "X known as" — within 200 characters after the entity's first occurrence in the text.
	 * A ratio of 1.0 means every entity is explicitly defined; 0.0 means none are.
	 *
	 * @since 1.2.0
	 *
	 * @param string[] $entities     Entities to check.
	 * @param string   $content_text Full plain-text content.
	 * @return float Ratio of defined entities in [0.0, 1.0], rounded to 2 decimal places.
	 */
	private function compute_defined_ratio( array $entities, string $content_text ): float {
		if ( empty( $entities ) ) {
			return 0.0;
		}

		$defined = 0;

		foreach ( $entities as $entity ) {
			$pos = stripos( $content_text, $entity );
			if ( false === $pos ) {
				continue;
			}

			$window = substr( $content_text, $pos + strlen( $entity ), 200 );

			if ( preg_match( '/^\s*(?:is|are|was|were|refers?\s+to|means?|defined\s+as|known\s+as|also\s+called)\b/i', $window ) ) {
				++$defined;
			}
		}

		return round( $defined / count( $entities ), 2 );
	}
}
