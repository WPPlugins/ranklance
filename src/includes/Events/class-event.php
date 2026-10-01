<?php
/**
 * Typed event object emitted by agents and system components.
 *
 * Events are the communication mechanism between decoupled agents.
 * The Orchestrator routes events to appropriate listeners without
 * creating direct agent-to-agent dependencies.
 *
 * @package Ranklance\Events
 * @since   1.1.0
 */

declare( strict_types=1 );
namespace Ranklance\Events;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Event
 *
 * @since 1.1.0
 */
class Event {

	/**
	 * Event type identifier.
	 *
	 * @since 1.1.0
	 * @var string
	 */
	private string $type;

	/**
	 * Agent type that emitted this event, or 'system' for WordPress hooks.
	 *
	 * @since 1.1.0
	 * @var string
	 */
	private string $source_agent;

	/**
	 * Event-specific payload data.
	 *
	 * @since 1.1.0
	 * @var array<string, mixed>
	 */
	private array $payload;

	/**
	 * Unix timestamp when the event was created.
	 *
	 * @since 1.1.0
	 * @var float
	 */
	private float $timestamp;

	/**
	 * Constructs an event.
	 *
	 * @since 1.1.0
	 *
	 * @param string               $type         Event type identifier.
	 * @param string               $source_agent Agent type that emitted this event.
	 * @param array<string, mixed> $payload      Event-specific data.
	 */
	public function __construct( string $type, string $source_agent, array $payload = array() ) {
		$this->type         = $type;
		$this->source_agent = $source_agent;
		$this->payload      = $payload;
		$this->timestamp    = microtime( true );
	}

	/**
	 * Returns the event type.
	 *
	 * @since 1.1.0
	 *
	 * @return string
	 */
	public function get_type(): string {
		return $this->type;
	}

	/**
	 * Returns the source agent type.
	 *
	 * @since 1.1.0
	 *
	 * @return string
	 */
	public function get_source_agent(): string {
		return $this->source_agent;
	}

	/**
	 * Returns the event payload.
	 *
	 * @since 1.1.0
	 *
	 * @return array<string, mixed>
	 */
	public function get_payload(): array {
		return $this->payload;
	}

	/**
	 * Returns a specific payload value.
	 *
	 * @since 1.1.0
	 *
	 * @param string $key     Payload key.
	 * @param mixed  $default Fallback value.
	 * @return mixed
	 */
	public function get( string $key, mixed $default_value = null ): mixed {
		return $this->payload[ $key ] ?? $default_value;
	}

	/**
	 * Returns the event creation timestamp.
	 *
	 * @since 1.1.0
	 *
	 * @return float Unix timestamp with microseconds.
	 */
	public function get_timestamp(): float {
		return $this->timestamp;
	}

	/**
	 * Serializes the event for logging or persistence.
	 *
	 * @since 1.1.0
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'type'         => $this->type,
			'source_agent' => $this->source_agent,
			'payload'      => $this->payload,
			'timestamp'    => $this->timestamp,
		);
	}
}
