<?php
/**
 * Product review block pattern.
 *
 * AEO-optimized structure for product reviews with verdict summary,
 * pros/cons list, detailed criteria scoring, and FAQ section.
 *
 * @package Ranklance
 * @since   1.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!-- wp:heading {"level":1} -->
<h1 class="wp-block-heading">[Product Name] Review [Year]: Is It Worth It?</h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"ranklance-direct-answer"} -->
<p class="ranklance-direct-answer"><strong>Bottom Line:</strong> [Product] is a [category] that excels at [strength 1] and [strength 2], but falls short on [weakness]. At $[price], it's best suited for [target user]. Our overall rating: [X/10].</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2 class="wp-block-heading">Quick Verdict</h2>
<!-- /wp:heading -->

<!-- wp:columns -->
<div class="wp-block-columns">
<!-- wp:column -->
<div class="wp-block-column">
<!-- wp:heading {"level":3} -->
<h3 class="wp-block-heading">Pros</h3>
<!-- /wp:heading -->
<!-- wp:list -->
<ul class="wp-block-list"><li>Pro 1: Brief explanation</li><li>Pro 2: Brief explanation</li><li>Pro 3: Brief explanation</li></ul>
<!-- /wp:list -->
</div>
<!-- /wp:column -->
<!-- wp:column -->
<div class="wp-block-column">
<!-- wp:heading {"level":3} -->
<h3 class="wp-block-heading">Cons</h3>
<!-- /wp:heading -->
<!-- wp:list -->
<ul class="wp-block-list"><li>Con 1: Brief explanation</li><li>Con 2: Brief explanation</li><li>Con 3: Brief explanation</li></ul>
<!-- /wp:list -->
</div>
<!-- /wp:column -->
</div>
<!-- /wp:columns -->

<!-- wp:heading -->
<h2 class="wp-block-heading">Who is [Product] for?</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>[Describe the ideal user in 2-3 sentences. Be specific about use cases and experience level.]</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2 class="wp-block-heading">Key Features</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>[Overview of the product's main capabilities. List 4-6 features with brief descriptions.]</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2 class="wp-block-heading">[Feature 1] — How well does it work?</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>[Detailed review of this feature. Include specific examples from testing. Score: X/10]</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2 class="wp-block-heading">[Feature 2] — Performance and reliability</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>[Detailed review with benchmarks or real-world testing results. Score: X/10]</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2 class="wp-block-heading">[Feature 3] — User experience</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>[Detailed review of UX, learning curve, and daily usability. Score: X/10]</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2 class="wp-block-heading">Pricing: Is [Product] worth the cost?</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>[Direct answer about value proposition. Include pricing tiers and what each includes.]</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2 class="wp-block-heading">[Product] vs Alternatives</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>[Brief comparison with 2-3 top alternatives. State when each is the better choice.]</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2 class="wp-block-heading">Frequently Asked Questions</h2>
<!-- /wp:heading -->

<!-- wp:heading {"level":3} -->
<h3 class="wp-block-heading">Does [Product] offer a free trial?</h3>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>[Direct answer with trial details, duration, and limitations.]</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":3} -->
<h3 class="wp-block-heading">Is [Product] suitable for beginners?</h3>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>[Direct answer about learning curve and onboarding experience.]</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":3} -->
<h3 class="wp-block-heading">What's the refund policy?</h3>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>[Direct answer with specific refund terms and process.]</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2 class="wp-block-heading">Final Score and Recommendation</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p><strong>Overall Rating: [X/10]</strong> — [2-3 sentence final recommendation restating who should buy and who should look elsewhere.]</p>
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
<p class="ranklance-author-bio"><strong>About the Author:</strong> [Author name] has been reviewing [category] products for [X years]. They test each product hands-on for a minimum of [timeframe]. Connect on [social link].</p>
<!-- /wp:paragraph -->
