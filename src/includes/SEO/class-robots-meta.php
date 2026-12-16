<?php
/**
 * Robots meta directives for per-post noindex/nofollow control.
 *
 * Integrates with the wp_robots filter (WP 5.7+) to output
 * noindex and nofollow directives when set on individual posts.
 * Also registers the postmeta keys and handles saving from
 * both block and classic editors.
 *
 * @package Ranklance\SEO
 * @since   1.0.0
 */

declare( strict_types=1 );
namespace Ranklance\SEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Ranklance\Settings;

/**
 * Class Robots_Meta
 *
 * Provides per-post robots directives (noindex, nofollow) via
 * the wp_robots filter and editor UI controls in the Ranklance
 * SEO sidebar panel / classic metabox.
 *
 * @since 1.0.0
 */
class Robots_Meta {

	/**
	 * Meta key for the noindex directive.
	 *
	 * @since 1.0.0
	 */
	const META_NOINDEX = '_ranklance_noindex';

	/**
	 * Meta key for the nofollow directive.
	 *
	 * @since 1.0.0
	 */
	const META_NOFOLLOW = '_ranklance_nofollow';

	/**
	 * Combined robots directive meta key.
	 *
	 * Mirrors the noindex/nofollow booleans as a single human-readable
	 * directive string (e.g. "noindex, follow") for spec compliance
	 * (Tier-1-Free §4.8) and parity with the approval-queue applier,
	 * which already reads/writes this key. The booleans remain the
	 * authoritative source for output and sitemap queries; this key is
	 * kept in sync on every save.
	 *
	 * @since 2.0.0
	 */
	const META_ROBOTS = '_ranklance_robots';

	/**
	 * Term meta key marking a category or tag as a hub page.
	 *
	 * A hub is always indexed, even when it has fewer posts than the
	 * "near-empty archive" threshold, because it is meant to grow.
	 *
	 * @since 2.2.0
	 */
	const TERM_META_HUB = '_ranklance_hub_term';

	/**
	 * Nonce action for the hub checkbox on the term edit screen.
	 *
	 * @since 2.2.0
	 */
	const HUB_NONCE_ACTION = 'ranklance_term_hub';

	/**
	 * Plugin settings, resolved lazily when not injected.
	 *
	 * @since 2.2.0
	 * @var Settings|null
	 */
	private ?Settings $settings;

	/**
	 * Constructs the robots meta handler.
	 *
	 * @since 2.2.0
	 *
	 * @param Settings|null $settings Plugin settings; a fresh instance is used when null.
	 */
	public function __construct( ?Settings $settings = null ) {
		$this->settings = $settings;
	}

	/**
	 * Registers hooks for robots meta on both editor and frontend.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register_post_meta' ) );
		add_filter( 'wp_robots', array( $this, 'filter_wp_robots' ) );
		add_action( 'save_post', array( $this, 'save_robots_meta' ), 10, 2 );
		// Priority 20 runs after both the classic form handler (10) and
		// REST/Gutenberg meta writes, so the combined key reflects the
		// final boolean state regardless of which editor saved the post.
		add_action( 'save_post', array( $this, 'sync_combined_robots' ), 20, 2 );

		// "Hub page" checkbox on category and tag edit screens.
		foreach ( array( 'category', 'post_tag' ) as $taxonomy ) {
			add_action( $taxonomy . '_edit_form_fields', array( $this, 'render_hub_field' ), 10, 1 );
			add_action( 'edited_' . $taxonomy, array( $this, 'save_hub_field' ), 10, 1 );
		}
	}

	/**
	 * Registers robots meta keys for REST API access in the block editor.
	 *
	 * Boolean meta stored as '1' or '' in the database, exposed as
	 * boolean in the REST API via show_in_rest.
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
				self::META_NOINDEX,
				array(
					'show_in_rest'      => true,
					'single'            => true,
					'type'              => 'boolean',
					'default'           => false,
					'sanitize_callback' => 'rest_sanitize_boolean',
					'auth_callback'     => function () {
						return current_user_can( 'edit_posts' );
					},
				)
			);

			register_post_meta(
				$post_type,
				self::META_NOFOLLOW,
				array(
					'show_in_rest'      => true,
					'single'            => true,
					'type'              => 'boolean',
					'default'           => false,
					'sanitize_callback' => 'rest_sanitize_boolean',
					'auth_callback'     => function () {
						return current_user_can( 'edit_posts' );
					},
				)
			);
		}
	}

	/**
	 * Returns post types that support robots meta controls.
	 *
	 * Reuses the same filter as Meta_Editor for consistency.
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

		unset( $post_types['attachment'] );

		/** This filter is documented in class-meta-editor.php */
		return (array) apply_filters( 'ranklance_meta_editor_post_types', array_values( $post_types ) );
	}

	/**
	 * Filters the wp_robots output to add noindex/nofollow directives.
	 *
	 * On singular pages, applies per-post overrides. On date, category,
	 * tag and author archives, applies the Robots Defaults from the General
	 * settings tab (see filter_archive_robots()). Default behavior (nothing
	 * set) is index/follow per spec.
	 *
	 * @since 1.0.0
	 * @since 2.2.0 Applies archive defaults on non-singular views.
	 *
	 * @param array<string, bool|string> $robots Robots directives array.
	 * @return array<string, bool|string> Modified robots directives.
	 */
	public function filter_wp_robots( array $robots ): array {
		if ( ! is_singular() ) {
			return $this->filter_archive_robots( $robots );
		}

		$post_id = get_queried_object_id();
		if ( 0 === $post_id ) {
			return $robots;
		}

		$noindex  = (bool) get_post_meta( $post_id, self::META_NOINDEX, true );
		$nofollow = (bool) get_post_meta( $post_id, self::META_NOFOLLOW, true );

		if ( $noindex ) {
			$robots['noindex'] = true;
			// Remove conflicting index directive.
			unset( $robots['index'] );
		}

		if ( $nofollow ) {
			$robots['nofollow'] = true;
			// Remove conflicting follow directive.
			unset( $robots['follow'] );
		}

		return $robots;
	}

	/**
	 * Saves robots meta fields from the classic editor form submission.
	 *
	 * Reuses the nonce from Meta_Editor since they share the same metabox.
	 * Checkboxes submit '1' when checked; absence means unchecked.
	 *
	 * @since 1.0.0
	 *
	 * @param int      $post_id Post ID being saved.
	 * @param \WP_Post $post    Post object.
	 * @return void
	 */
	public function save_robots_meta( int $post_id, \WP_Post $post ): void {
		// Verify nonce (shared with Meta_Editor).
		// harness-ignore: wp-input-sanitization
		if ( ! isset( $_POST[ Meta_Editor::NONCE_NAME ] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ Meta_Editor::NONCE_NAME ] ) ), Meta_Editor::NONCE_ACTION )
		) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( 'revision' === $post->post_type ) {
			return;
		}

		// Checkbox: present = checked (noindex), absent = unchecked (index).
		// harness-ignore: wp-input-sanitization
		$noindex = ! empty( $_POST['ranklance_noindex'] );
		update_post_meta( $post_id, self::META_NOINDEX, $noindex ? '1' : '' );

		// harness-ignore: wp-input-sanitization
		$nofollow = ! empty( $_POST['ranklance_nofollow'] );
		update_post_meta( $post_id, self::META_NOFOLLOW, $nofollow ? '1' : '' );
	}

	/**
	 * Synchronises the combined _ranklance_robots directive string from the
	 * authoritative noindex/nofollow booleans after a post is saved.
	 *
	 * Runs on save_post at priority 20 so it captures the final state whether
	 * the post was saved via the classic metabox form or the Gutenberg/REST
	 * meta endpoint. Keeps the spec-facing key (Tier-1-Free §4.8) in sync
	 * without making it a competing source of truth.
	 *
	 * @since 2.0.0
	 *
	 * @param int      $post_id Post ID being saved.
	 * @param \WP_Post $post    Post object.
	 * @return void
	 */
	public function sync_combined_robots( int $post_id, \WP_Post $post ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( 'revision' === $post->post_type ) {
			return;
		}

		$noindex  = (bool) get_post_meta( $post_id, self::META_NOINDEX, true );
		$nofollow = (bool) get_post_meta( $post_id, self::META_NOFOLLOW, true );

		update_post_meta( $post_id, self::META_ROBOTS, self::build_directive_string( $noindex, $nofollow ) );
	}

	/**
	 * Builds a human-readable robots directive string from boolean flags.
	 *
	 * @since 2.0.0
	 *
	 * @param bool $noindex  Whether the page should be noindexed.
	 * @param bool $nofollow Whether links should be nofollowed.
	 * @return string Directive string, e.g. "noindex, follow".
	 */
	public static function build_directive_string( bool $noindex, bool $nofollow ): string {
		return sprintf(
			'%s, %s',
			$noindex ? 'noindex' : 'index',
			$nofollow ? 'nofollow' : 'follow'
		);
	}

	/**
	 * Applies the archive Robots Defaults to the current archive view.
	 *
	 * Reads the General tab settings (noindex date / category / tag / author
	 * archives, and the near-empty category and tag threshold) and the
	 * current query. Does nothing in AEO-only mode, where another SEO plugin
	 * owns robots output.
	 *
	 * @since 2.2.0
	 *
	 * @param array<string, bool|string> $robots Robots directives array.
	 * @return array<string, bool|string> Modified robots directives.
	 */
	private function filter_archive_robots( array $robots ): array {
		if ( Conflict_Detector::aeo_only_active() ) {
			return $robots;
		}

		$type       = '';
		$term_count = 0;
		$is_hub     = false;

		if ( is_category() || is_tag() ) {
			$type = is_category() ? 'category' : 'tag';
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				$term_count = (int) $term->count;
				$is_hub     = (bool) get_term_meta( $term->term_id, self::TERM_META_HUB, true );

				// A category archive also lists its sub-categories' posts, which
				// the term's own count leaves out. Only worth adding up when the
				// near-empty rule could otherwise noindex it.
				$threshold = (int) ( $this->settings ?? new Settings() )->get( 'general.noindex_thin_terms', 0 );
				if ( $threshold > 0 && $term_count < $threshold && is_taxonomy_hierarchical( $term->taxonomy ) ) {
					$term_count += self::descendant_post_count( $term );
				}
			}
		} elseif ( is_date() ) {
			$type = 'date';
		} elseif ( is_author() ) {
			$type = 'author';
		}

		if ( '' === $type ) {
			return $robots;
		}

		$settings = $this->settings ?? new Settings();

		return self::archive_robots(
			$robots,
			$type,
			$term_count,
			$is_hub,
			array(
				'date'           => (bool) $settings->get( 'general.noindex_archives', false ),
				'category'       => (bool) $settings->get( 'general.noindex_categories', false ),
				'tag'            => (bool) $settings->get( 'general.noindex_tags', false ),
				'author'         => (bool) $settings->get( 'general.noindex_author', false ),
				'thin_threshold' => (int) $settings->get( 'general.noindex_thin_terms', 0 ),
			)
		);
	}

	/**
	 * Adds up the published posts in a term's sub-terms, at every depth.
	 *
	 * A post filed in two sub-terms is counted twice. That only ever makes
	 * an archive look fuller than it is, which errs on the side of keeping
	 * it indexed.
	 *
	 * @since 2.2.0
	 *
	 * @param \WP_Term $term Parent term.
	 * @return int Total of the descendants' post counts; 0 when it has none.
	 */
	private static function descendant_post_count( \WP_Term $term ): int {
		$children = get_terms(
			array(
				'taxonomy'   => $term->taxonomy,
				'child_of'   => $term->term_id,
				'hide_empty' => false,
			)
		);

		if ( ! is_array( $children ) ) {
			return 0;
		}

		$total = 0;
		foreach ( $children as $child ) {
			if ( $child instanceof \WP_Term ) {
				$total += (int) $child->count;
			}
		}

		return $total;
	}

	/**
	 * Decides the robots directives for one archive view.
	 *
	 * Pure logic, kept separate from WordPress conditionals so it can be
	 * tested. A category or tag marked as a hub is always left indexable.
	 * Any other archive is noindexed when its type is ticked in the Robots
	 * Defaults, or when it is a category or tag with fewer posts than
	 * `thin_threshold` (0 = rule off). Noindexed
	 * archives get `follow` so the posts they link to are still crawled,
	 * unless another source has already set `nofollow`.
	 *
	 * @since 2.2.0
	 *
	 * @param array<string, bool|string> $robots       Robots directives array.
	 * @param string                     $archive_type One of 'date', 'category', 'tag', 'author'.
	 * @param int                        $term_count   Published posts in the term, including sub-categories (category/tag only).
	 * @param bool                       $is_hub       Whether the term is marked as a hub page.
	 * @param array<string, bool|int>    $options      Keys: date, category, tag, author (bool), thin_threshold (int).
	 * @return array<string, bool|string> Modified robots directives.
	 */
	public static function archive_robots( array $robots, string $archive_type, int $term_count, bool $is_hub, array $options ): array {
		$is_term = in_array( $archive_type, array( 'category', 'tag' ), true );

		// A hub is a topic page the site owner wants found, so it overrides both rules below.
		if ( $is_term && $is_hub ) {
			return $robots;
		}

		$noindex = ! empty( $options[ $archive_type ] );

		$threshold = (int) ( $options['thin_threshold'] ?? 0 );
		if ( ! $noindex && $is_term && $threshold > 0 && $term_count < $threshold ) {
			$noindex = true;
		}

		if ( ! $noindex ) {
			return $robots;
		}

		unset( $robots['index'] );
		$robots['noindex'] = true;
		// Keep links crawlable, unless something else (e.g. "Discourage search
		// engines") has already asked for nofollow — never loosen that.
		if ( empty( $robots['nofollow'] ) ) {
			$robots['follow'] = true;
		}

		return $robots;
	}

	/**
	 * Renders the "Hub page" checkbox on the category and tag edit screens.
	 *
	 * @since 2.2.0
	 *
	 * @param \WP_Term $term Term being edited.
	 * @return void
	 */
	public function render_hub_field( $term ): void {
		if ( ! $term instanceof \WP_Term ) {
			return;
		}

		$is_hub = (bool) get_term_meta( $term->term_id, self::TERM_META_HUB, true );
		include RANKLANCE_PLUGIN_DIR . 'templates/admin/term-hub-field.php';
	}

	/**
	 * Saves the "Hub page" checkbox for a category or tag.
	 *
	 * @since 2.2.0
	 *
	 * @param int $term_id Term ID.
	 * @return void
	 */
	public function save_hub_field( int $term_id ): void {
		$nonce = sanitize_text_field( wp_unslash( $_POST['ranklance_term_hub_nonce'] ?? '' ) );
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::HUB_NONCE_ACTION ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_categories' ) ) {
			return;
		}

		$is_hub = rest_sanitize_boolean( sanitize_text_field( wp_unslash( $_POST['ranklance_hub_term'] ?? '' ) ) );
		if ( $is_hub ) {
			update_term_meta( $term_id, self::TERM_META_HUB, '1' );
		} else {
			delete_term_meta( $term_id, self::TERM_META_HUB );
		}
	}
}
