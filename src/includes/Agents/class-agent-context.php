<?php
/**
 * Execution context passed to agents at runtime.
 *
 * Carries input data, settings, and metadata that agents need to
 * perform analysis. Immutable after construction.
 *
 * @package Ranklance\Agents
 * @since   1.1.0
 */

declare( strict_types=1 );
namespace Ranklance\Agents;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Ranklance\Settings;

/**
 * Class Agent_Context
 *
 * @since 1.1.0
 */
class Agent_Context {

	/**
	 * How this run was triggered.
	 *
	 * @since 1.1.0
	 * @var string One of 'manual', 'scheduled', 'on_save', 'bulk'.
	 */
	private string $trigger_type;

	/**
	 * WordPress user ID who initiated the run, or null for scheduled.
	 *
	 * @since 1.1.0
	 * @var int|null
	 */
	private ?int $triggered_by;

	/**
	 * Specific post IDs to process, or empty for full-site runs.
	 *
	 * @since 1.1.0
	 * @var int[]
	 */
	private array $post_ids;

	/**
	 * Plugin settings instance for reading configuration.
	 *
	 * @since 1.1.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Arbitrary key-value data specific to the trigger.
	 *
	 * @since 1.1.0
	 * @var array<string, mixed>
	 */
	private array $extra;

	/**
	 * Constructs an agent execution context.
	 *
	 * @since 1.1.0
	 *
	 * @param string               $trigger_type How the run was triggered.
	 * @param int|null             $triggered_by WordPress user ID or null.
	 * @param int[]                $post_ids     Specific posts to process.
	 * @param Settings             $settings     Plugin settings instance.
	 * @param array<string, mixed> $extra        Additional trigger-specific data.
	 */
	public function __construct(
		string $trigger_type,
		?int $triggered_by,
		array $post_ids,
		Settings $settings,
		array $extra = array()
	) {
		$this->trigger_type = $trigger_type;
		$this->triggered_by = $triggered_by;
		$this->post_ids     = array_map( 'absint', $post_ids );
		$this->settings     = $settings;
		$this->extra        = $extra;
	}

	/**
	 * Returns the trigger type.
	 *
	 * @since 1.1.0
	 *
	 * @return string
	 */
	public function get_trigger_type(): string {
		return $this->trigger_type;
	}

	/**
	 * Returns the user who triggered the run.
	 *
	 * @since 1.1.0
	 *
	 * @return int|null
	 */
	public function get_triggered_by(): ?int {
		return $this->triggered_by;
	}

	/**
	 * Returns post IDs to process, or empty for full-site.
	 *
	 * @since 1.1.0
	 *
	 * @return int[]
	 */
	public function get_post_ids(): array {
		return $this->post_ids;
	}

	/**
	 * Returns the settings instance.
	 *
	 * @since 1.1.0
	 *
	 * @return Settings
	 */
	public function get_settings(): Settings {
		return $this->settings;
	}

	/**
	 * Returns a value from the extra data bag.
	 *
	 * @since 1.1.0
	 *
	 * @param string $key     Extra data key.
	 * @param mixed  $default Fallback if key absent.
	 * @return mixed
	 */
	public function get_extra( string $key, mixed $default_value = null ): mixed {
		return $this->extra[ $key ] ?? $default_value;
	}

	/**
	 * Computes a SHA-256 hash of the context's input for deduplication.
	 *
	 * Agents with identical input_hash can skip re-processing unchanged content.
	 *
	 * @since 1.1.0
	 *
	 * @return string 64-character hex SHA-256 hash.
	 */
	public function compute_input_hash(): string {
		$data = array(
			'post_ids' => $this->post_ids,
			'extra'    => $this->extra,
		);
		return hash( 'sha256', wp_json_encode( $data ) );
	}
}
