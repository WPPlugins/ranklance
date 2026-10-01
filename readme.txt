=== Ranklance — AI SEO and AEO Execution ===
Contributors: wisdmlabs
Tags: seo, schema, ai seo, structured data, aeo
Requires at least: 6.8
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI-assisted SEO & AEO — score pages for AI answer engines, run a technical audit, and manage meta, schema, sitemaps, and robots.

== Description ==

Ranklance is a WordPress plugin for SEO and Answer Engine Optimization (AEO). It scores your pages for AI answer engines, audits your site for technical SEO issues, and gives you full control over meta tags, schema, sitemaps, and robots directives — for both traditional search engines and AI-powered answer engines.

**What the free plugin does**

* On-site crawler + Technical SEO audit — finds broken links, redirect chains, missing tags, and on-page issues, ranked by impact. Findings appear as a read-only list of recommendations.
* AEO score — every page is scored across eight dimensions: Answer Readiness, Schema Coverage, Entity and Link Clarity, FAQ/HowTo Presence, Content Structure, E-E-A-T Signals, Snippet Readiness, and Freshness.
* AI-assisted analysis (optional) — add your own Anthropic (Claude) API key to enrich the AEO score and entity analysis with AI. Analysis only; no content is sent to Anthropic unless you provide a key and tick the consent box. Without a key, scoring runs rule-based.
* Meta title and description editor — per-post SEO title and meta description with a live search-result preview.
* Schema / JSON-LD engine — outputs clean structured data (Article, BreadcrumbList, Organization, and more) as a single @graph in the page head.
* XML sitemap — a fast sitemap that respects your noindex settings.
* Robots meta directives and Open Graph / Twitter Cards — control indexing and social preview tags.
* Meta tag conflict detection — warns when another SEO plugin is emitting competing tags.
* Google Search Console — connect your own GSC property (bring-your-own OAuth credentials) to see real search performance.
* Import — bring your existing SEO settings over from Yoast SEO, Rank Math, or All in One SEO.

**Ranklance Pro**

The free edition analyzes; Pro turns that analysis into automatic execution — an AI agent team that generates fixes and an approval queue that applies them to your live site with one click, plus:

* AI agents for schema, on-page optimization, internal linking, content refresh, and llms.txt.
* An approval queue that applies approved changes automatically.
* Third-party data: Ahrefs, Semrush, and Bing Webmaster Tools.
* AEO monitoring and AI-citation tracking, a redirect manager, IndexNow, scheduled PDF reports, and agency multi-site management.

Learn more at [https://ranklanceai.com/](https://ranklanceai.com/).

---

**External Services This Plugin Connects To**

Ranklance connects to external services to provide its features. All connections are initiated by the site administrator and require explicit setup. No data is transmitted without configuration.

*Google Search Console*
Service: https://search.google.com/search-console — OAuth 2.0 authentication. Data received: impressions, clicks, CTR, position per page, crawl errors. Connection occurs during OAuth setup and on scheduled syncs. Privacy policy: https://policies.google.com/privacy | Terms: https://developers.google.com/terms

*Google PageSpeed Insights API (optional)*
Service: https://pagespeed.web.dev/ — Public page URLs are submitted for performance analysis during a Technical SEO audit run. Privacy policy: https://policies.google.com/privacy | Terms: https://developers.google.com/terms

*Google Rich Results Test API (optional)*
Service: https://search.google.com/test/rich-results — JSON-LD markup is submitted for schema validation, on demand from the post editor. Privacy policy: https://policies.google.com/privacy | Terms: https://developers.google.com/terms

*Anthropic Claude API (optional, bring-your-own key)*
Service: https://www.anthropic.com — Used only for AI-assisted AEO analysis, and only when you supply your own Anthropic API key AND enable the data-sharing consent toggle in Settings → Integrations. When enabled, page content (titles and body text) is sent to Anthropic for analysis. Nothing is sent without both the key and explicit consent; with neither, the plugin uses rule-based analysis and contacts no AI service. Privacy policy: https://www.anthropic.com/legal/privacy | Terms: https://www.anthropic.com/legal/consumer-terms

== Installation ==

1. Upload the `ranklance` folder to the `/wp-content/plugins/` directory, or install directly through the WordPress plugin screen.
2. Activate the plugin through the "Plugins" screen in WordPress.
3. Navigate to "Ranklance" in your WordPress admin menu to access the dashboard.
4. Connect your Google Search Console account under Ranklance > Settings > Integrations.
5. Optionally configure an AI provider API key under Ranklance > Settings > Integrations to enable AI-powered agents.
6. Run your first site audit from the Ranklance dashboard.

== Frequently Asked Questions ==

= Does Ranklance make changes to my site automatically? =

No. Every change proposed by an AI agent is placed in the approval queue. You review, approve, or reject each change individually. Nothing is applied to your live site without your explicit consent.

= What PHP and WordPress versions are required? =

Ranklance requires PHP 8.2 or higher and WordPress 6.8 or higher.

= Can I use Ranklance alongside Yoast, Rank Math, or AIOSEO? =

Ranklance includes a migration tool to import settings from those plugins. Running multiple SEO plugins simultaneously is not recommended as they may produce conflicting meta tags and schema markup. Ranklance includes a coexistence mode that disables its meta/schema output so you can use its AEO scoring and llms.txt features alongside another SEO plugin.

= What AI provider does Ranklance use? =

Ranklance uses the Anthropic Claude API. You supply your own API key under Ranklance > Settings > Integrations. AI-powered features require an API key and an explicit consent toggle to be enabled.

= Is my content sent to external AI services? =

Only when you have enabled the AI consent toggle and triggered or scheduled an agent run. Relevant content excerpts (titles, body text, meta descriptions) are sent to the Anthropic Claude API using their zero-retention tier, meaning Anthropic does not retain or train on your data. API keys and credentials are encrypted at rest.

= Does Ranklance work with WooCommerce? =

Yes. Ranklance generates Product, Offer, AggregateRating, and Review schema markup for WooCommerce product pages, and supports batch processing for stores with hundreds of products.

= What is AEO and why does it matter? =

Answer Engine Optimization (AEO) is the practice of optimizing content so that AI-powered answer engines (such as Google AI Overviews and Bing AI) can accurately understand, cite, and surface your content. As more users get answers from AI rather than clicking through search results, AEO is becoming essential alongside traditional SEO.

= How do I get support? =

Free tier users can access the WordPress.org support forum. Paid tier subscribers receive priority support through the Ranklance website.

== Screenshots ==

1. Dashboard — site health, SEO score, and AEO score at a glance.
2. Technical SEO audit — the crawler's prioritized list of on-page issues.
3. AEO score breakdown across eight dimensions, in the post editor sidebar.
4. Meta title and description editor with a live search-result preview.
5. Settings — integrations and configuration.

== Changelog ==

= 1.0.0 =
* Initial WordPress.org release.
* AEO score for every page across eight dimensions (Answer Readiness, Schema Coverage, Entity & Link Clarity, FAQ/HowTo Presence, Content Structure, E-E-A-T Signals, Snippet Readiness, Freshness).
* On-site crawler and Technical SEO audit with a read-only recommendations list.
* Meta title and description editor with a live search-result preview.
* JSON-LD schema engine (single @graph in the page head), XML sitemap, robots meta directives, and Open Graph / Twitter Card tags.
* Meta-tag conflict detection with other SEO plugins.
* Google Search Console integration (bring-your-own OAuth credentials).
* Import from Yoast SEO, Rank Math, and All in One SEO.
* Optional AI-assisted AEO analysis with your own Anthropic (Claude) API key — analysis only, and no content is sent without an explicit consent toggle. Free sites make no external requests unless you connect an optional Google or Anthropic service.
* AI *execution* features (agent team, auto-applying approval queue, third-party data, AEO monitoring, redirects, reports, agency multi-site) are available in Ranklance Pro.

== Upgrade Notice ==

= 1.0.0 =
Initial release of the free edition of Ranklance.

== Development ==

Ranklance is open source (GPLv2+). The complete, human-readable source for every compiled asset is included in the plugin package, and the build is fully reproducible.

Build tooling: [@wordpress/scripts](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-scripts/) (webpack) for the block-editor bundles, and Terser / cssnano for the classic admin assets.

Compiled files and their sources:

* `assets/build/editorial-sidebar.js` is built from `assets/js/gutenberg/editorial-sidebar.js`
* `assets/build/meta-editor-sidebar.js` is built from `assets/js/gutenberg/meta-editor-sidebar.js`
* `assets/js/*.min.js` are minified from the matching `assets/js/*.js` sources
* `assets/css/*.min.css` are minified from the matching `assets/css/*.css` sources

To regenerate the compiled assets from source:

`npm install`
`npm run build`

The webpack entry points are defined in `webpack.config.js` and the build scripts in `package.json` (both included in the package), so the compiled assets can be regenerated directly from the included source.
