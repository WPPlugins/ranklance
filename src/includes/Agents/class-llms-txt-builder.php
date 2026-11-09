<?php
/**
 * Rule-based llms.txt builder (free build).
 *
 * The paid build generates llms.txt through the Llms_Txt_Manager_Agent and the
 * approval queue. The free build has no agent/queue layer, so this class is the
 * rule-based driver: it collects published posts/pages, formats them with the
 * shared Llms_Txt_Generator, and writes the result straight to the options that
 * Llms_Txt_Server serves at /llms.txt and /llms-full.txt. The rebuild is
 * debounced onto a single background job so content saves stay fast.
 *
 * @package Ranklance\Agents
 * @since   2.1.0
 */

declare( strict_types=1 );

namespace Ranklance\Agents;

use Ranklance\Settings;
use Ranklance\SEO\Meta_Editor;
use Ranklance\SEO\Robots_Meta;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Llms_Txt_Builder
 *
 * @since 2.1.0
 */
class Llms_Txt_Builder {

	/**
	 * Background hook that regenerates the llms.txt options.
	 *
	 * @since 2.1.0
	 */
	const REBUILD_HOOK = 'ranklance_llms_txt_rebuild';

	/**
	 * Option key storing the current llms.txt content (served by Llms_Txt_Server).
	 *
	 * @since 2.1.0
	 */
	const OPTION_LLMS_TXT = 'ranklance_llms_txt_content';

	/**
	 * Option key storing the current llms-full.txt content.
	 *
	 * @since 2.1.0
	 */
	const OPTION_LLMS_FULL_TXT = 'ranklance_llms_full_txt_content';

	/**
	 * Post types included by default when no setting is configured.
	 *
	 * @since 2.1.0
	 * @var string[]
	 */
	const DEFAULT_POST_TYPES = array( 'post', 'page' );

	/**
	 * Debounce window, in seconds, before a queued rebuild runs.
	 *
	 * @since 2.1.0
	 */
	const DEBOUNCE = 60;

	/**
	 * Hard cap on entries, to bound option size and rebuild cost.
	 *
	 * @since 2.1.0
	 */
	const MAX_ENTRIES_CEILING = 500;

	/**
	 * Plugin settings instance.
	 *
	 * @since 2.1.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @since 2.1.0
	 *
	 * @param Settings $settings Plugin settings instance.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Registers the rebuild job and the content-change triggers.
	 *
	 * Registered in every context (via init_frontend) so the cron callback binds
	 * for background runs and the save/delete triggers bind in admin.
	 *
	 * @since 2.1.0
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( self::REBUILD_HOOK, array( $this, 'rebuild' ) );
		add_action( 'save_post', array( $this, 'schedule_rebuild' ), 20, 2 );
		add_action( 'deleted_post', array( $this, 'schedule_rebuild' ) );

		// Populate once after activation/upgrade so /llms.txt never 404s.
		add_action( 'init', array( $this, 'maybe_bootstrap' ), 30 );
	}

	/**
	 * Queues a single debounced rebuild, coalescing bursts of edits.
	 *
	 * @since 2.1.0
	 *
	 * @param int           $post_id Saved/deleted post ID (unused; signature match).
	 * @param \WP_Post|null $post    Post object on save_post, null otherwise.
	 * @return void
	 */
	public function schedule_rebuild( $post_id = 0, $post = null ): void {
		// Autosaves and revisions do not change published content.
		if ( $post instanceof \WP_Post && ( wp_is_post_autosave( $post ) || wp_is_post_revision( $post ) ) ) {
			return;
		}

		if ( function_exists( 'as_schedule_single_action' ) && function_exists( 'as_next_scheduled_action' ) ) {
			if ( false === as_next_scheduled_action( self::REBUILD_HOOK ) ) {
				as_schedule_single_action( time() + self::DEBOUNCE, self::REBUILD_HOOK );
			}
			return;
		}

		// Fallback to WP-Cron when Action Scheduler is unavailable.
		if ( ! wp_next_scheduled( self::REBUILD_HOOK ) ) {
			wp_schedule_single_event( time() + self::DEBOUNCE, self::REBUILD_HOOK );
		}
	}

	/**
	 * Schedules the first build when the file has never been generated.
	 *
	 * @since 2.1.0
	 *
	 * @return void
	 */
	public function maybe_bootstrap(): void {
		if ( false === get_option( self::OPTION_LLMS_TXT, false ) ) {
			$this->schedule_rebuild();
		}
	}

	/**
	 * Regenerates both llms.txt options from current published content.
	 *
	 * Writes even when there is no content, so the served file is a valid (if
	 * minimal) document rather than a 404.
	 *
	 * @since 2.1.0
	 *
	 * @return void
	 */
	public function rebuild(): void {
		$types = (array) $this->settings->get( 'llms_txt.post_types', self::DEFAULT_POST_TYPES );
		$max   = (int) $this->settings->get( 'llms_txt.max_entries', self::MAX_ENTRIES_CEILING );

		$site_name = (string) get_bloginfo( 'name' );
		$site_desc = (string) get_bloginfo( 'description' );

		$entries = $this->collect_entries( $types, $max );

		// autoload=false: these can be large and are only read when the file is
		// requested, so they must not bloat the autoloaded options cache.
		update_option(
			self::OPTION_LLMS_TXT,
			Llms_Txt_Generator::generate_llms_txt( $entries, $site_name, $site_desc ),
			false
		);
		update_option(
			self::OPTION_LLMS_FULL_TXT,
			Llms_Txt_Generator::generate_llms_full_txt( $entries, $site_name, $site_desc ),
			false
		);
	}

	/**
	 * Collects published, indexable entries ordered newest-first.
	 *
	 * Skips posts flagged noindex so llms.txt never advertises content the site
	 * has asked engines to ignore. No dependency on analytical tables — plain
	 * WP_Query by date, suitable for the free tier.
	 *
	 * @since 2.1.0
	 *
	 * @param string[] $types Requested post types.
	 * @param int      $max   Requested maximum entries.
	 * @return array<int, array{id:int, title:string, url:string, type:string, description:string, content:string}>
	 */
	private function collect_entries( array $types, int $max ): array {
		$types = array_values( array_filter( array_map( 'sanitize_key', $types ) ) );
		$limit = max( 1, min( $max, self::MAX_ENTRIES_CEILING ) );

		if ( empty( $types ) ) {
			return array();
		}

		$query = new \WP_Query(
			array(
				'post_type'           => $types,
				'post_status'         => 'publish',
				'posts_per_page'      => $limit,
				'orderby'             => 'date',
				'order'               => 'DESC',
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Runs in a debounced background job, not on page loads.
				'meta_query'          => array(
					'relation' => 'OR',
					array(
						'key'     => Robots_Meta::META_NOINDEX,
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => Robots_Meta::META_NOINDEX,
						'value'   => '1',
						'compare' => '!=',
					),
				),
			)
		);

		$entries = array();

		foreach ( $query->posts as $post ) {
			$url = get_permalink( $post );

			if ( ! $url ) {
				continue;
			}

			$description = (string) get_post_meta( $post->ID, Meta_Editor::META_DESCRIPTION, true );
			if ( '' === $description ) {
				$description = wp_trim_words( wp_strip_all_tags( $post->post_content ), 20 );
			}

			$entries[] = array(
				'id'          => (int) $post->ID,
				'title'       => get_the_title( $post ),
				'url'         => $url,
				'type'        => $post->post_type,
				'description' => $description,
				'content'     => $post->post_content,
			);
		}

		return $entries;
	}
}
