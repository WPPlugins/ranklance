<?php
/**
 * Text statistics primitives for readability analysis.
 *
 * Language-agnostic tokenizers (sentences, words) plus English-specific
 * measures (syllables, Flesch Reading Ease). Flesch and syllable counting are
 * English-only heuristics; callers gate those behind is_english_locale() and
 * fall back to the language-neutral checks for other locales.
 *
 * @package Ranklance\Shared
 * @since   1.6.0
 */

declare( strict_types=1 );

namespace Ranklance\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Text_Statistics
 *
 * @since 1.6.0
 */
class Text_Statistics {

	/**
	 * Converts rendered post HTML to plain text for readability analysis.
	 *
	 * Ends every block-level element (paragraph, heading, list item, table
	 * cell…) and `<br>` with a line break before stripping tags, so a heading
	 * or a list item never runs into the next sentence and adjacent words are
	 * never glued together ("Fast heat" + "Low cost" → "Fast heatLow cost").
	 * Entities are decoded so `&#8217;` is not counted as a word.
	 *
	 * @since 2.1.1
	 *
	 * @param string $html Rendered HTML.
	 * @return string Plain text, one block per line.
	 */
	public static function html_to_text( string $html ): string {
		$html = (string) preg_replace(
			'#<br\s*/?>|</(?:p|h[1-6]|li|dt|dd|div|blockquote|pre|td|th|tr|caption|figcaption|section|article|header|footer|aside|ul|ol|table)\s*>#i',
			"$0\n",
			$html
		);
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = (string) preg_replace( '/[^\S\n]+/u', ' ', $text );
		$text = (string) preg_replace( '/\s*\n\s*/u', "\n", $text );

		return trim( $text );
	}

	/**
	 * Splits plain text into sentences.
	 *
	 * Breaks on sentence-final punctuation (. ! ?) followed by whitespace, and
	 * on line breaks: in text from html_to_text() each heading, list item and
	 * paragraph is its own line even without a full stop. Empties are discarded.
	 *
	 * @since 1.6.0
	 *
	 * @param string $text Plain text.
	 * @return string[] Non-empty sentence strings.
	 */
	public static function sentences( string $text ): array {
		$parts = preg_split( '/(?<=[.!?])\s+|\n+/u', trim( $text ) );

		if ( false === $parts ) {
			return array();
		}

		return array_values(
			array_filter(
				array_map( 'trim', $parts ),
				static function ( $s ) {
					return '' !== $s;
				}
			)
		);
	}

	/**
	 * Splits plain text into word tokens.
	 *
	 * @since 1.6.0
	 *
	 * @param string $text Plain text.
	 * @return string[] Word tokens.
	 */
	public static function words( string $text ): array {
		if ( ! preg_match_all( "/[A-Za-z0-9'\x{2019}]+/u", $text, $matches ) ) {
			return array();
		}

		return $matches[0];
	}

	/**
	 * Estimates the syllable count of an English word.
	 *
	 * Heuristic: count contiguous vowel groups, drop a silent trailing "e", and
	 * guarantee at least one syllable. Not perfect, but accurate enough in
	 * aggregate for Flesch scoring.
	 *
	 * @since 1.6.0
	 *
	 * @param string $word A single word.
	 * @return int Estimated syllables (>= 1).
	 */
	public static function syllables( string $word ): int {
		$word = strtolower( preg_replace( '/[^a-z]/i', '', $word ) );

		if ( '' === $word ) {
			return 0;
		}

		if ( strlen( $word ) <= 3 ) {
			return 1;
		}

		// Drop a silent trailing "e", but keep consonant + "le" endings, which
		// are their own syllable ("ta-ble", "sim-ple", "peo-ple").
		if ( ! preg_match( '/[^aeiouy]le$/', $word ) ) {
			$word = (string) preg_replace( '/e$/', '', $word );
		}

		preg_match_all( '/[aeiouy]+/', $word, $groups );
		$count = count( $groups[0] );

		return max( 1, $count );
	}

	/**
	 * Computes the Flesch Reading Ease score for English text.
	 *
	 * 206.835 − 1.015 × (words/sentences) − 84.6 × (syllables/words). Higher is
	 * easier; ~60–70 is plain English. Returns 0 when the text is too short to
	 * measure.
	 *
	 * @since 1.6.0
	 *
	 * @param string $text Plain English text.
	 * @return float Flesch Reading Ease, clamped to 0–100.
	 */
	public static function flesch_reading_ease( string $text ): float {
		$sentences = self::sentences( $text );
		$words     = self::words( $text );

		$num_sentences = count( $sentences );
		$num_words     = count( $words );

		if ( 0 === $num_sentences || 0 === $num_words ) {
			return 0.0;
		}

		$num_syllables = 0;
		foreach ( $words as $word ) {
			$num_syllables += self::syllables( $word );
		}

		$score = 206.835
			- ( 1.015 * ( $num_words / $num_sentences ) )
			- ( 84.6 * ( $num_syllables / $num_words ) );

		return max( 0.0, min( 100.0, $score ) );
	}

	/**
	 * Reports whether the site locale is English.
	 *
	 * Flesch and passive/transition heuristics are English-only; other locales
	 * receive the language-neutral checks (sentence/paragraph length) instead.
	 *
	 * @since 1.6.0
	 *
	 * @return bool True when the locale starts with "en".
	 */
	public static function is_english_locale(): bool {
		return 0 === strpos( strtolower( (string) get_locale() ), 'en' );
	}
}
