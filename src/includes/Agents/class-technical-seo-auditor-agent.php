<?php
/**
 * Technical SEO Auditor Agent.
 *
 * Performs weekly site-wide technical SEO audits: crawl error detection,
 * Core Web Vitals regression checks, index coverage monitoring, redirect
 * chain scanning, duplicate meta detection, and sitemap validation.
 * Generates prioritised proposals for the approval queue so site owners
 * can fix issues before they impact rankings.
 *
 * @package Ranklance\Agents
 * @since   1.1.0
 */

declare( strict_types=1 );
namespace Ranklance\Agents;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Ranklance\Events\Event;
use Ranklance\Events\Event_Bus;
use Ranklance\Settings;

/**
 * Class Technical_SEO_Auditor_Agent
 *
 * @since 1.1.0
 */
class Technical_SEO_Auditor_Agent implements Agent {

	/**
	 * Plugin settings instance for API credentials and configuration.
	 *
	 * @since 1.1.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Maximum number of published URLs to sample for redirect chain checks.
	 *
	 * @since 1.1.0
	 * @var int
	 */
	private const REDIRECT_SAMPLE_SIZE = 100;

	/**
	 * Maximum redirect hops before flagging a chain.
	 *
	 * @since 1.1.0
	 * @var int
	 */
	private const MAX_REDIRECT_HOPS = 2;

	/**
	 * Constructs the Technical SEO Auditor Agent.
	 *
	 * @since 1.1.0
	 *
	 * @param Settings $settings Plugin settings for API access and thresholds.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Returns the unique agent type identifier.
	 *
	 * Used as the agent_type value in ranklance_agent_runs and for
	 * Action Scheduler hook naming.
	 *
	 * @since 1.1.0
	 *
	 * @return string
	 */
	public function get_type(): string {
		return 'technical_seo_auditor';
	}

	/**
	 * Returns the weekly cron schedule: Sunday 02:00.
	 *
	 * Runs early Sunday morning to give site owners the full week
	 * to review and act on technical findings.
	 *
	 * @since 1.1.0
	 *
	 * @return array{recurrence: string, day: string, time: string}
	 */
	public function get_schedule(): ?array {
		return array(
			'recurrence' => 'weekly',
			'day'        => 'sunday',
			'time'       => '02:00',
		);
	}

	/**
	 * Returns event types and hooks that trigger this agent.
	 *
	 * Supports both scheduled weekly runs and manual on-demand audits.
	 *
	 * @since 1.1.0
	 *
	 * @return string[]
	 */
	public function get_triggers(): array {
		return array( 'scheduled', 'manual' );
	}

	/**
	 * This agent supports standard public post types.
	 *
	 * @since 1.1.0
	 *
	 * @param string $post_type WordPress post type slug.
	 * @return bool
	 */
	public function supports_post_type( string $post_type ): bool {
		$supported = array( 'post', 'page', 'product' );

		return in_array( $post_type, $supported, true );
	}

	/**
	 * Executes the full technical SEO audit pipeline.
	 *
	 * Runs six independent checks in sequence, collects findings,
	 * generates proposals for each, and emits downstream events
	 * so other agents can react to critical issues.
	 *
	 * @since 1.1.0
	 *
	 * @param Agent_Context $context Execution context with settings.
	 * @return Agent_Result Result containing technical audit proposals.
	 */
	public function run( Agent_Context $context ): Agent_Result {
		$result   = new Agent_Result();
		$settings = $context->get_settings();

		// Step 1: Crawl error detection via GSC.
		$this->process_crawl_errors( $settings, $result );

		// Step 2: Core Web Vitals regression check.
		$this->process_cwv_regressions( $settings, $result );

		// Step 3: Index coverage week-over-week monitoring.
		$this->process_index_coverage( $settings, $result );

		// Step 4: Redirect chain scan on a sample of published URLs.
		$this->process_redirect_chains( $result );

		// Step 5: Duplicate meta title/description detection.
		$this->process_duplicate_meta( $result );

		// Step 6: Sitemap vs. published post validation.
		$this->process_sitemap_discrepancies( $result );

		// Emit summary event for downstream listeners.
		$this->emit_audit_complete_event( $result );

		return $result;
	}

	/**
	 * Returns the maximum combined token budget for a single run.
	 *
	 * Technical audits are primarily API-driven with minimal LLM usage
	 * for summarisation of findings.
	 *
	 * @since 1.1.0
	 *
	 * @return int
	 */
	public function get_token_budget(): int {
		return 15000;
	}

	/**
	 * Returns the maximum wall-clock seconds for a single run.
	 *
	 * One hour allows for slow external API responses and redirect
	 * chain checks across many URLs.
	 *
	 * @since 1.1.0
	 *
	 * @return int
	 */
	public function get_timeout_seconds(): int {
		return 3600;
	}

	/**
	 * Runs crawl error detection and generates proposals for each error group.
	 *
	 * Groups 4xx and 5xx errors separately, assigns critical priority when
	 * more than 10% of indexed pages are affected.
	 *
	 * @since 1.1.0
	 *
	 * @param Settings     $settings Plugin settings for GSC API access.
	 * @param Agent_Result $result   Result accumulator.
	 * @return void
	 */
	private function process_crawl_errors( Settings $settings, Agent_Result $result ): void {
		$findings = Technical_Audit_Checks::check_crawl_errors( $settings );

		foreach ( $findings as $finding ) {
			$result->add_proposal(
				array(
					'action_type'   => 'fix_crawl_errors',
					'agent_type'    => $this->get_type(),
					'target_type'   => 'site',
					'target_id'     => 0,
					'payload'       => array(
						'error_category' => $finding['details']['category'],
						'total_errors'   => $finding['details']['total_errors'],
						'percentage'     => $finding['details']['percentage'],
						'sample_urls'    => array_slice( $finding['urls'], 0, 20 ),
					),
					'human_summary' => sprintf(
						'%d %s crawl errors detected (%s%% of indexed pages). Review and fix affected URLs.',
						$finding['details']['total_errors'],
						strtoupper( $finding['details']['category'] ),
						$finding['details']['percentage']
					),
					'priority'      => $finding['severity'],
				)
			);
		}
	}

	/**
	 * Runs Core Web Vitals regression check and generates proposals.
	 *
	 * Compares LCP, INP, and CLS against Google's thresholds. Critical
	 * when more than 10% of pages score "poor" on any metric.
	 *
	 * @since 1.1.0
	 *
	 * @param Settings     $settings Plugin settings for PageSpeed API access.
	 * @param Agent_Result $result   Result accumulator.
	 * @return void
	 */
	private function process_cwv_regressions( Settings $settings, Agent_Result $result ): void {
		$findings = Technical_Audit_Checks::check_cwv_regressions( $settings );

		foreach ( $findings as $finding ) {
			$metric = $finding['details']['metric'];

			$result->add_proposal(
				array(
					'action_type'   => 'fix_cwv_regression',
					'agent_type'    => $this->get_type(),
					'target_type'   => 'site',
					'target_id'     => 0,
					'payload'       => array(
						'metric'          => $metric,
						'poor_count'      => $finding['details']['poor_count'],
						'poor_percentage' => $finding['details']['poor_percentage'],
						'good_threshold'  => $finding['details']['good_threshold'],
						'poor_threshold'  => $finding['details']['poor_threshold'],
						'sample_urls'     => array_slice( $finding['urls'], 0, 20 ),
					),
					'human_summary' => sprintf(
						'%s regression: %d pages (%s%%) in "poor" range. Threshold: %s.',
						$metric,
						$finding['details']['poor_count'],
						$finding['details']['poor_percentage'],
						(string) $finding['details']['poor_threshold']
					),
					'priority'      => $finding['severity'],
				)
			);
		}
	}

	/**
	 * Runs index coverage check and generates a proposal on significant drops.
	 *
	 * Compares week-over-week indexed page counts from GSC. Critical
	 * when the drop exceeds 10%.
	 *
	 * @since 1.1.0
	 *
	 * @param Settings     $settings Plugin settings for GSC API access.
	 * @param Agent_Result $result   Result accumulator.
	 * @return void
	 */
	private function process_index_coverage( Settings $settings, Agent_Result $result ): void {
		$findings = Technical_Audit_Checks::check_index_coverage( $settings );

		foreach ( $findings as $finding ) {
			$result->add_proposal(
				array(
					'action_type'   => 'investigate_index_drop',
					'agent_type'    => $this->get_type(),
					'target_type'   => 'site',
					'target_id'     => 0,
					'payload'       => array(
						'current_indexed'   => $finding['details']['current_indexed'],
						'previous_indexed'  => $finding['details']['previous_indexed'],
						'drop_percentage'   => $finding['details']['drop_percentage'],
						'exclusion_reasons' => $finding['details']['exclusion_reasons'],
						'sample_urls'       => array_slice( $finding['urls'], 0, 20 ),
					),
					'human_summary' => sprintf(
						'Index coverage dropped %s%% (%d to %d pages). Investigate exclusion reasons.',
						$finding['details']['drop_percentage'],
						$finding['details']['previous_indexed'],
						$finding['details']['current_indexed']
					),
					'priority'      => $finding['severity'],
				)
			);
		}
	}

	/**
	 * Scans a sample of published URLs for redirect chains and generates proposals.
	 *
	 * Selects a random sample of published post/page/product URLs and
	 * follows redirects to detect chains exceeding the maximum hop count.
	 *
	 * @since 1.1.0
	 *
	 * @param Agent_Result $result Result accumulator.
	 * @return void
	 */
	private function process_redirect_chains( Agent_Result $result ): void {
		$sample_urls = $this->get_published_url_sample();

		if ( empty( $sample_urls ) ) {
			return;
		}

		$findings = Technical_Audit_Checks::check_redirect_chains( $sample_urls, self::MAX_REDIRECT_HOPS );

		foreach ( $findings as $finding ) {
			$chains = $finding['details']['chains'] ?? array();

			$result->add_proposal(
				array(
					'action_type'   => 'fix_redirect_chains',
					'agent_type'    => $this->get_type(),
					'target_type'   => 'site',
					'target_id'     => 0,
					'payload'       => array(
						'chains_found' => count( $chains ),
						'max_hops'     => self::MAX_REDIRECT_HOPS,
						'chains'       => array_slice( $chains, 0, 20 ),
					),
					'human_summary' => sprintf(
						'%d redirect chains exceed %d hops. Shorten chains to improve crawl efficiency.',
						count( $chains ),
						self::MAX_REDIRECT_HOPS
					),
					'priority'      => $finding['severity'],
				)
			);
		}
	}

	/**
	 * Runs duplicate meta detection and generates proposals for each type.
	 *
	 * Checks for duplicate _ranklance_title and _ranklance_description
	 * values across published posts. Medium priority.
	 *
	 * @since 1.1.0
	 *
	 * @param Agent_Result $result Result accumulator.
	 * @return void
	 */
	private function process_duplicate_meta( Agent_Result $result ): void {
		$findings = Technical_Audit_Checks::check_duplicate_meta();

		foreach ( $findings as $finding ) {
			$meta_key   = $finding['details']['meta_key'];
			$label      = '_ranklance_title' === $meta_key ? 'title' : 'description';
			$dupe_count = $finding['count'];
			$post_ids   = $finding['post_ids'] ?? array();

			$result->add_proposal(
				array(
					'action_type'   => 'fix_duplicate_meta',
					'agent_type'    => $this->get_type(),
					'target_type'   => 'site',
					'target_id'     => 0,
					'payload'       => array(
						'meta_type'      => $label,
						'duplicate_sets' => $dupe_count,
						'affected_posts' => count( $post_ids ),
						'duplicates'     => $finding['details']['duplicates'],
					),
					'human_summary' => sprintf(
						'%d duplicate meta %s sets found across %d posts. Unique meta tags improve CTR.',
						$dupe_count,
						$label,
						count( $post_ids )
					),
					'priority'      => $finding['severity'],
				)
			);
		}
	}

	/**
	 * Runs sitemap validation and generates proposals for discrepancies.
	 *
	 * Compares XML sitemap URLs against published posts to find stale
	 * sitemap entries and missing pages.
	 *
	 * @since 1.1.0
	 *
	 * @param Agent_Result $result Result accumulator.
	 * @return void
	 */
	private function process_sitemap_discrepancies( Agent_Result $result ): void {
		$findings = Technical_Audit_Checks::check_sitemap_vs_published();

		foreach ( $findings as $finding ) {
			$is_stale = 'sitemap_stale_urls' === $finding['type'];

			$result->add_proposal(
				array(
					'action_type'   => $is_stale ? 'remove_stale_sitemap_urls' : 'add_missing_sitemap_urls',
					'agent_type'    => $this->get_type(),
					'target_type'   => 'site',
					'target_id'     => 0,
					'payload'       => array(
						'issue_type'  => $finding['type'],
						'url_count'   => $finding['count'],
						'sample_urls' => array_slice( $finding['urls'], 0, 20 ),
					),
					'human_summary' => $is_stale
						? sprintf( '%d stale URLs in sitemap no longer resolve to published content.', $finding['count'] )
						: sprintf( '%d published posts are missing from the XML sitemap.', $finding['count'] ),
					'priority'      => $finding['severity'],
				)
			);
		}
	}

	/**
	 * Retrieves a random sample of published post URLs for redirect scanning.
	 *
	 * Queries published posts, pages, and products, then selects a
	 * random subset up to the configured sample size.
	 *
	 * @since 1.1.0
	 *
	 * @return string[] Array of permalink URLs.
	 */
	private function get_published_url_sample(): array {
		$query = new \WP_Query(
			array(
				'post_type'      => array( 'post', 'page', 'product' ),
				'post_status'    => 'publish',
				'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Bounded audit sample; ids-only + no_found_rows keeps the query light.
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'orderby'        => 'rand',
			)
		);

		$urls = array();
		foreach ( $query->posts as $post_id ) {
			$permalink = get_permalink( (int) $post_id );
			if ( $permalink ) {
				$urls[] = $permalink;
			}
		}

		// Limit to sample size.
		if ( count( $urls ) > self::REDIRECT_SAMPLE_SIZE ) {
			$urls = array_slice( $urls, 0, self::REDIRECT_SAMPLE_SIZE );
		}

		return $urls;
	}

	/**
	 * Emits a summary event after the audit completes.
	 *
	 * Allows downstream agents and listeners to react to the audit
	 * results, e.g. triggering targeted fixes for critical findings.
	 *
	 * @since 1.1.0
	 *
	 * @param Agent_Result $result The completed audit result.
	 * @return void
	 */
	private function emit_audit_complete_event( Agent_Result $result ): void {
		$proposals      = $result->get_proposals();
		$critical_count = 0;
		$high_count     = 0;

		foreach ( $proposals as $proposal ) {
			$priority = $proposal['priority'] ?? 'low';
			if ( 'critical' === $priority ) {
				++$critical_count;
			} elseif ( 'high' === $priority ) {
				++$high_count;
			}
		}

		$event = new Event(
			'technical_audit_complete',
			$this->get_type(),
			array(
				'total_findings' => $result->get_proposal_count(),
				'critical_count' => $critical_count,
				'high_count'     => $high_count,
				'run_date'       => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		Event_Bus::emit( $event );
	}
}
