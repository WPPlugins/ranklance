<?php
/**
 * Centralized settings manager.
 *
 * Reads and writes the single serialized option (ranklance_settings).
 * One get_option() call retrieves everything; autoloaded for zero
 * additional DB queries on page load.
 *
 * @package Ranklance
 * @since   1.0.0
 */

declare( strict_types=1 );
namespace Ranklance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Settings
 *
 * Provides typed accessors for plugin settings stored in a single
 * autoloaded WordPress option. Caches the option value for the
 * duration of the request to avoid redundant get_option() calls.
 *
 * @since 1.0.0
 */
class Settings {

	/**
	 * Option key for all plugin settings.
	 *
	 * @since 1.0.0
	 */
	const OPTION_KEY = 'ranklance_settings';

	/**
	 * Cached settings array.
	 *
	 * @since 1.0.0
	 * @var array<string, mixed>|null
	 */
	private ?array $cache = null;

	/**
	 * Retrieves a settings value using dot notation.
	 *
	 * Supports nested keys like 'crawler.batch_size' which maps to
	 * $settings['crawler']['batch_size']. Returns the default if the
	 * key path doesn't exist.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key     Dot-notated settings path.
	 * @param mixed  $default Value to return if key doesn't exist.
	 * @return mixed The settings value or default.
	 */
	public function get( string $key, mixed $default_value = null ): mixed {
		$settings = $this->get_all();
		$segments = explode( '.', $key );
		$value    = $settings;

		foreach ( $segments as $segment ) {
			if ( ! is_array( $value ) || ! array_key_exists( $segment, $value ) ) {
				return $default_value;
			}
			$value = $value[ $segment ];
		}

		return $value;
	}

	/**
	 * Updates a settings value using dot notation.
	 *
	 * Modifies the nested value and persists the entire option.
	 * Clears the internal cache after write.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key   Dot-notated settings path.
	 * @param mixed  $value The value to store.
	 * @return bool True if the option was updated, false otherwise.
	 */
	public function set( string $key, mixed $value ): bool {
		$settings = $this->get_all();
		$segments = explode( '.', $key );
		$current  = &$settings;

		foreach ( $segments as $i => $segment ) {
			if ( count( $segments ) - 1 === $i ) {
				$current[ $segment ] = $value;
			} else {
				if ( ! isset( $current[ $segment ] ) || ! is_array( $current[ $segment ] ) ) {
					$current[ $segment ] = array();
				}
				$current = &$current[ $segment ];
			}
		}

		$this->cache = null;
		return update_option( self::OPTION_KEY, $settings, true );
	}

	/**
	 * Returns the entire settings array.
	 *
	 * Uses internal cache to avoid multiple get_option() calls
	 * within the same request.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed> All plugin settings.
	 */
	public function get_all(): array {
		if ( null === $this->cache ) {
			$this->cache = get_option( self::OPTION_KEY, array() );
			if ( ! is_array( $this->cache ) ) {
				$this->cache = array();
			}
		}
		return $this->cache;
	}

	/**
	 * Replaces the entire settings array and persists to the database.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $settings The complete settings array.
	 * @return bool True if the option was updated.
	 */
	public function set_all( array $settings ): bool {
		$this->cache = null;
		return update_option( self::OPTION_KEY, $settings, true );
	}

	/**
	 * Clears the internal cache, forcing a fresh DB read on next access.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function flush_cache(): void {
		$this->cache = null;
	}

	/**
	 * Reports whether the site owner has consented to sending content to Anthropic.
	 *
	 * Static so the LLM provider and other low-level callers can enforce the
	 * consent gate without holding a Settings instance. Reads the option
	 * directly (it is autoloaded, so this is cheap). Consent is required before
	 * any page content is transmitted to the Claude API.
	 *
	 * @since 1.4.0
	 *
	 * @return bool True when consent has been granted.
	 */
	public static function anthropic_consent_granted(): bool {
		$settings = get_option( self::OPTION_KEY, array() );
		return is_array( $settings ) && ! empty( $settings['privacy']['anthropic_consent'] );
	}
}
