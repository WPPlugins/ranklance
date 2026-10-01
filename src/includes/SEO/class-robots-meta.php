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
	 * Only applies on singular pages with per-post overrides set.
	 * Default behavior (no meta set) is index/follow per spec.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, bool|string> $robots Robots directives array.
	 * @return array<string, bool|string> Modified robots directives.
	 */
	public function filter_wp_robots( array $robots ): array {
		if ( ! is_singular() ) {
			return $robots;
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
}
