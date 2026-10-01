<?php
/**
 * FAQ article block pattern.
 *
 * AEO-optimized structure for FAQ content with question headings,
 * concise answer paragraphs, and schema-ready formatting.
 *
 * @package Ranklance
 * @since   1.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!-- wp:heading {"level":1} -->
<h1 class="wp-block-heading">[Topic]: Frequently Asked Questions</h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"ranklance-direct-answer"} -->
<p class="ranklance-direct-answer"><strong>Summary:</strong> This guide answers the most common questions about [topic]. Whether you're looking to understand [aspect 1], [aspect 2], or [aspect 3], you'll find clear, expert-backed answers below.</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2 class="wp-block-heading">What is [Topic]?</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>[Direct answer in 40-60 words providing a clear definition. Follow with 1-2 paragraphs of additional context, examples, and nuance.]</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2 class="wp-block-heading">How does [Topic] work?</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>[Direct answer in 40-60 words explaining the mechanism. Follow with detailed explanation.]</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2 class="wp-block-heading">Why is [Topic] important?</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>[Direct answer in 40-60 words stating the key benefits. Support with data or expert opinions.]</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2 class="wp-block-heading">How much does [Topic] cost?</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>[Direct answer with specific price ranges or "it depends" factors. Include a comparison table if applicable.]</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2 class="wp-block-heading">What are the best [Topic] options in [Year]?</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>[Direct answer naming top 3-5 options. Follow with brief explanation of each.]</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2 class="wp-block-heading">How do I get started with [Topic]?</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>[Direct answer with 3-5 actionable first steps. Keep each step concise.]</p>
<!-- /wp:paragraph -->

<!-- wp:list {"ordered":true} -->
<ol class="wp-block-list"><li>First step description</li><li>Second step description</li><li>Third step description</li></ol>
<!-- /wp:list -->

<!-- wp:heading -->
<h2 class="wp-block-heading">What are common [Topic] mistakes?</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>[Direct answer listing 3-5 common pitfalls. Explain each briefly and how to avoid it.]</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2 class="wp-block-heading">[Topic] vs [Alternative]: What's the difference?</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>[Direct answer comparing the two in 40-60 words. Follow with a detailed comparison.]</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2 class="wp-block-heading">Sources and References</h2>
<!-- /wp:heading -->

<!-- wp:list -->
<ul class="wp-block-list"><li><a href="#">Source 1 — Title and publication</a></li><li><a href="#">Source 2 — Title and publication</a></li><li><a href="#">Source 3 — Title and publication</a></li></ul>
<!-- /wp:list -->

<!-- wp:separator -->
<hr class="wp-block-separator has-alpha-channel-opacity"/>
<!-- /wp:separator -->

<!-- wp:paragraph {"className":"ranklance-author-bio"} -->
<p class="ranklance-author-bio"><strong>About the Author:</strong> [Author name] is a [credentials]. They have [experience]. Connect on [social link].</p>
<!-- /wp:paragraph -->
