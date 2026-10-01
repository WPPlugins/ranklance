<?php
/**
 * Open Graph and Twitter Card meta tag output.
 *
 * Outputs OG and Twitter Card meta tags in wp_head for social
 * sharing previews. Includes conflict detection to strip duplicate
 * tags from other plugins/themes, and a settings toggle to disable
 * output when the theme handles Open Graph tags.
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
 * Class Open_Graph
 *
 * Handles Open Graph and Twitter Card meta tag generation with
 * conflict detection and configurable default image fallback.
 *
 * @since 1.0.0
 */
class Open_Graph {

	/**
	 * Per-post Open Graph title override meta key.
	 *
	 * @since 2.0.0
	 */
	const META_OG_TITLE = '_ranklance_og_title';

	/**
	 * Per-post Open Graph description override meta key.
	 *
	 * @since 2.0.0
	 */
	const META_OG_DESCRIPTION = '_ranklance_og_description';

	/**
	 * Per-post Open Graph image override meta key (stores an image URL).
	 *
	 * @since 2.0.0
	 */
	const META_OG_IMAGE = '_ranklance_og_image';

	/**
	 * Recommended minimum social image width in pixels.
	 *
	 * @since 2.0.0
	 */
	const RECOMMENDED_IMAGE_WIDTH = 1200;

	/**
	 * Recommended minimum social image height in pixels.
	 *
	 * @since 2.0.0
	 */
	const RECOMMENDED_IMAGE_HEIGHT = 630;

	/**
	 * Tracks whether the priority-99 dedupe output buffer is active.
	 *
	 * @since 2.0.0
	 * @var bool
	 */
	private bool $buffer_active = false;

	/**
	 * Settings instance for checking user preferences.
	 *
	 * @since 1.0.0
	 * @var \Ranklance\Settings
	 */
	private \Ranklance\Settings $settings;

	/**
	 * Constructs Open_Graph with the settings manager.
	 *
	 * @since 1.0.0
	 *
	 * @param \Ranklance\Settings $settings Plugin settings instance.
	 */
	public function __construct( \Ranklance\Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Registers frontend hooks for OG and Twitter Card output.
	 *
	 * Tags output at priority 5 (early). Conflict cleanup runs at
	 * priority 99 to strip duplicate tags from other sources.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		// Per-post override meta must be registered on both admin and frontend
		// so the block editor can read/write it via REST.
		add_action( 'init', array( $this, 'register_og_meta' ) );

		if ( is_admin() ) {
			return;
		}

		// Wrap our output and any later head tags in a buffer so duplicate
		// og:/twitter: tags from other plugins/themes can be stripped at
		// priority 99 (Ranklance's tags, emitted at priority 5, win).
		add_action( 'wp_head', array( $this, 'start_dedupe_buffer' ), 2 );
		add_action( 'wp_head', array( $this, 'output_open_graph_tags' ), 5 );
		add_action( 'wp_head', array( $this, 'output_twitter_card_tags' ), 5 );
		add_action( 'wp_head', array( $this, 'end_dedupe_buffer' ), 99 );
	}

	/**
	 * Registers the per-post Open Graph override meta keys for REST access.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public function register_og_meta(): void {
		$args = array(
			'show_in_rest'      => true,
			'single'            => true,
			'type'              => 'string',
			'default'           => '',
			'sanitize_callback' => 'sanitize_text_field',
			'auth_callback'     => static function () {
				return current_user_can( 'edit_posts' );
			},
		);

		register_post_meta( '', self::META_OG_TITLE, $args );
		register_post_meta( '', self::META_OG_DESCRIPTION, $args );

		$url_args                      = $args;
		$url_args['sanitize_callback'] = 'esc_url_raw';
		register_post_meta( '', self::META_OG_IMAGE, $url_args );
	}

	/**
	 * Opens an output buffer to capture head markup for duplicate stripping.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public function start_dedupe_buffer(): void {
		if ( $this->is_og_disabled() ) {
			return;
		}

		$this->buffer_active = true;
		ob_start();
	}

	/**
	 * Flushes the head buffer, removing duplicate og:/twitter: tags.
	 *
	 * Keeps the first occurrence of each property/name (Ranklance's, since it
	 * outputs at priority 5) and drops later duplicates from other plugins or
	 * wp_head-based theme output. Tags hard-coded in header.php cannot be
	 * captured and are flagged in the audit instead.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public function end_dedupe_buffer(): void {
		if ( ! $this->buffer_active ) {
			return;
		}

		$this->buffer_active = false;
		$html                = ob_get_clean();

		if ( false === $html || '' === $html ) {
			return;
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Re-emitting already-generated head HTML; only duplicate social tags are removed.
		echo $this->dedupe_social_tags( $html );
	}

	/**
	 * Removes duplicate Open Graph / Twitter meta tags from head HTML.
	 *
	 * @since 2.0.0
	 *
	 * @param string $html Buffered head HTML.
	 * @return string Head HTML with duplicate social tags removed.
	 */
	private function dedupe_social_tags( string $html ): string {
		$seen = array();

		$result = preg_replace_callback(
			'/<meta\b[^>]*?(?:property|name)=["\'](og:[^"\']+|twitter:[^"\']+)["\'][^>]*>\s*/i',
			static function ( $matches ) use ( &$seen ) {
				$key = strtolower( $matches[1] );

				if ( isset( $seen[ $key ] ) ) {
					return '';
				}

				$seen[ $key ] = true;
				return $matches[0];
			},
			$html
		);

		return is_string( $result ) ? $result : $html;
	}

	/**
	 * Outputs Open Graph meta tags for the current page.
	 *
	 * Generates og:title, og:description, og:url, og:type, og:image,
	 * og:site_name, and og:locale tags for social sharing on Facebook,
	 * LinkedIn, and other platforms that consume OG tags.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function output_open_graph_tags(): void {
		if ( $this->is_og_disabled() ) {
			return;
		}

		if ( ! is_singular() ) {
			return;
		}

		$post_id = get_queried_object_id();
		if ( 0 === $post_id ) {
			return;
		}

		$title       = $this->get_og_title( $post_id );
		$description = $this->get_og_description( $post_id );
		$url         = (string) get_permalink( $post_id );
		$type        = $this->get_og_type( $post_id );
		$image       = $this->get_og_image( $post_id );
		$site_name   = get_bloginfo( 'name' );
		$locale      = get_locale();

		echo "\n<!-- Ranklance Open Graph -->\n";
		printf( '<meta property="og:title" content="%s" />' . "\n", esc_attr( $title ) );
		printf( '<meta property="og:description" content="%s" />' . "\n", esc_attr( $description ) );
		printf( '<meta property="og:url" content="%s" />' . "\n", esc_url( $url ) );
		printf( '<meta property="og:type" content="%s" />' . "\n", esc_attr( $type ) );
		printf( '<meta property="og:site_name" content="%s" />' . "\n", esc_attr( $site_name ) );
		printf( '<meta property="og:locale" content="%s" />' . "\n", esc_attr( $locale ) );

		if ( '' !== $image ) {
			printf( '<meta property="og:image" content="%s" />' . "\n", esc_url( $image ) );
		}
	}

	/**
	 * Outputs Twitter Card meta tags for the current page.
	 *
	 * Generates twitter:card, twitter:title, twitter:description,
	 * and twitter:image for Twitter/X sharing previews.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function output_twitter_card_tags(): void {
		if ( $this->is_og_disabled() ) {
			return;
		}

		if ( ! is_singular() ) {
			return;
		}

		$post_id = get_queried_object_id();
		if ( 0 === $post_id ) {
			return;
		}

		$title       = $this->get_og_title( $post_id );
		$description = $this->get_og_description( $post_id );
		$image       = $this->get_og_image( $post_id );
		$card_type   = $this->get_twitter_card_type();
		$handle      = $this->get_twitter_handle();

		// The summary_large_image card requires an image; degrade gracefully.
		if ( 'summary_large_image' === $card_type && '' === $image ) {
			$card_type = 'summary';
		}

		echo "\n<!-- Ranklance Twitter Card -->\n";
		printf( '<meta name="twitter:card" content="%s" />' . "\n", esc_attr( $card_type ) );
		printf( '<meta name="twitter:title" content="%s" />' . "\n", esc_attr( $title ) );
		printf( '<meta name="twitter:description" content="%s" />' . "\n", esc_attr( $description ) );

		if ( '' !== $handle ) {
			printf( '<meta name="twitter:site" content="%s" />' . "\n", esc_attr( $handle ) );
		}

		if ( '' !== $image ) {
			printf( '<meta name="twitter:image" content="%s" />' . "\n", esc_url( $image ) );
		}
	}

	/**
	 * Returns the configured Twitter card type.
	 *
	 * @since 2.0.0
	 *
	 * @return string 'summary' or 'summary_large_image'.
	 */
	private function get_twitter_card_type(): string {
		$card = (string) $this->settings->get( 'social.twitter_card', 'summary_large_image' );

		return in_array( $card, array( 'summary', 'summary_large_image' ), true ) ? $card : 'summary_large_image';
	}

	/**
	 * Returns the configured Twitter handle, normalised with a leading "@".
	 *
	 * @since 2.0.0
	 *
	 * @return string Twitter handle (e.g. "@brand") or empty string.
	 */
	private function get_twitter_handle(): string {
		$handle = trim( (string) $this->settings->get( 'social.twitter_handle', '' ) );

		if ( '' === $handle ) {
			return '';
		}

		return '@' . ltrim( $handle, '@' );
	}

	/**
	 * Returns the OG title for a post, falling back to custom SEO title or post title.
	 *
	 * Priority: custom SEO title > post title. Truncated to 60 characters
	 * for optimal social sharing display.
	 *
	 * @since 1.0.0
	 *
	 * @param int $post_id Post ID.
	 * @return string OG title.
	 */
	private function get_og_title( int $post_id ): string {
		// Per-post OG override takes precedence.
		$og_title = (string) get_post_meta( $post_id, self::META_OG_TITLE, true );
		if ( '' !== $og_title ) {
			return $og_title;
		}

		$custom_title = (string) get_post_meta( $post_id, Meta_Editor::META_TITLE, true );
		if ( '' !== $custom_title ) {
			return $custom_title;
		}

		return (string) get_the_title( $post_id );
	}

	/**
	 * Returns the OG description for a post, falling back to excerpt or auto-generated.
	 *
	 * Priority: custom meta description > post excerpt > auto-generated
	 * from post content. Truncated to 160 characters for optimal display.
	 *
	 * @since 1.0.0
	 *
	 * @param int $post_id Post ID.
	 * @return string OG description.
	 */
	private function get_og_description( int $post_id ): string {
		// Per-post OG override takes precedence.
		$og_desc = (string) get_post_meta( $post_id, self::META_OG_DESCRIPTION, true );
		if ( '' !== $og_desc ) {
			return $og_desc;
		}

		$custom_desc = (string) get_post_meta( $post_id, Meta_Editor::META_DESCRIPTION, true );
		if ( '' !== $custom_desc ) {
			return $custom_desc;
		}

		$post = get_post( $post_id );
		if ( null === $post ) {
			return '';
		}

		// Use excerpt if available.
		if ( '' !== $post->post_excerpt ) {
			return wp_trim_words( $post->post_excerpt, 30, '…' );
		}

		// Auto-generate from content.
		$content = wp_strip_all_tags( $post->post_content );
		if ( '' === $content ) {
			return '';
		}

		return wp_trim_words( $content, 30, '…' );
	}

	/**
	 * Returns the OG type based on the post type.
	 *
	 * Maps WordPress post types to Open Graph types. Posts use "article",
	 * pages use "website", and custom post types default to "article".
	 *
	 * @since 1.0.0
	 *
	 * @param int $post_id Post ID.
	 * @return string OG type.
	 */
	private function get_og_type( int $post_id ): string {
		$post_type = get_post_type( $post_id );

		if ( 'page' === $post_type ) {
			return 'website';
		}

		return 'article';
	}

	/**
	 * Returns the best available image URL for OG/Twitter tags.
	 *
	 * Fallback chain: per-post OG override > featured image > first content
	 * image > configured default OG image > site logo. Returns empty string
	 * if no image is available.
	 *
	 * @since 1.0.0
	 *
	 * @param int $post_id Post ID.
	 * @return string Image URL or empty string.
	 */
	private function get_og_image( int $post_id ): string {
		// 0. Per-post OG image override.
		$og_image = (string) get_post_meta( $post_id, self::META_OG_IMAGE, true );
		if ( '' !== $og_image ) {
			return $og_image;
		}

		// 1. Featured image.
		if ( has_post_thumbnail( $post_id ) ) {
			$image = wp_get_attachment_image_url( get_post_thumbnail_id( $post_id ), 'large' );
			if ( false !== $image ) {
				return $image;
			}
		}

		// 2. First image in content.
		$post = get_post( $post_id );
		if ( null !== $post ) {
			$first_image = $this->get_first_content_image( $post->post_content );
			if ( '' !== $first_image ) {
				return $first_image;
			}
		}

		// 3. Configured default OG image (Settings → Social).
		$default_image = (string) $this->settings->get( 'social.default_og_image', '' );
		if ( '' !== $default_image ) {
			return $default_image;
		}

		// 4. Site logo as a last resort.
		$custom_logo_id = get_theme_mod( 'custom_logo' );
		if ( $custom_logo_id ) {
			$logo_url = wp_get_attachment_image_url( (int) $custom_logo_id, 'full' );
			if ( false !== $logo_url ) {
				return $logo_url;
			}
		}

		return '';
	}

	/**
	 * Determines whether a post's effective OG image is below the recommended size.
	 *
	 * Used by the editor UI to warn that an image may render poorly in social
	 * shares (recommended minimum 1200×630). Only checks images in the media
	 * library; external/content image URLs are not measured.
	 *
	 * @since 2.0.0
	 *
	 * @param int $post_id Post ID.
	 * @return bool True when a local image is known to be smaller than recommended.
	 */
	public static function is_og_image_undersized( int $post_id ): bool {
		$attachment_id = 0;

		$og_image = (string) get_post_meta( $post_id, self::META_OG_IMAGE, true );
		if ( '' !== $og_image ) {
			$attachment_id = attachment_url_to_postid( $og_image );
		} elseif ( has_post_thumbnail( $post_id ) ) {
			$attachment_id = get_post_thumbnail_id( $post_id );
		}

		if ( $attachment_id <= 0 ) {
			return false;
		}

		$meta = wp_get_attachment_metadata( $attachment_id );
		if ( ! is_array( $meta ) || empty( $meta['width'] ) || empty( $meta['height'] ) ) {
			return false;
		}

		return (int) $meta['width'] < self::RECOMMENDED_IMAGE_WIDTH
			|| (int) $meta['height'] < self::RECOMMENDED_IMAGE_HEIGHT;
	}

	/**
	 * Extracts the first image URL from post content HTML.
	 *
	 * Parses the content for img tags and returns the src attribute
	 * of the first one found. Returns empty string if no image exists.
	 *
	 * @since 1.0.0
	 *
	 * @param string $content Post content HTML.
	 * @return string Image URL or empty string.
	 */
	private function get_first_content_image( string $content ): string {
		if ( '' === $content ) {
			return '';
		}

		if ( preg_match( '/<img[^>]+src=["\']([^"\']+)["\']/', $content, $matches ) ) {
			return $matches[1];
		}

		return '';
	}

	/**
	 * Checks whether OG tag output is disabled by user settings.
	 *
	 * Users can disable OG output via the "Let my theme handle Open Graph
	 * tags" toggle in settings to avoid conflicts with themes that already
	 * output OG tags.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if OG output is disabled.
	 */
	private function is_og_disabled(): bool {
		// AEO-only coexistence mode defers all OG/Twitter output to the other plugin.
		if ( Conflict_Detector::aeo_only_active() ) {
			return true;
		}

		// "Let my theme handle Open Graph tags" toggle (Settings → Social).
		if ( $this->settings->get( 'social.disable_og_tags', null ) !== null ) {
			return (bool) $this->settings->get( 'social.disable_og_tags', false );
		}

		// Legacy top-level key fallback.
		$all_settings = $this->settings->get_all();

		return ! empty( $all_settings['disable_og_tags'] );
	}
}
