<?php
/**
 * Computes LLM API costs from token counts and model identifiers.
 *
 * Stateless utility used by Agent_Runner to record cost in ranklance_agent_runs
 * and by the dashboard to display monthly spend.
 *
 * @package Ranklance\LLM
 * @since   1.1.0
 */

declare( strict_types=1 );
namespace Ranklance\LLM;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LLM_Cost_Calculator
 *
 * @since 1.1.0
 */
class LLM_Cost_Calculator {

	/**
	 * Pricing per 1K tokens (USD) keyed by model prefix.
	 *
	 * Mirrors Claude_Provider::PRICING but accessible without instantiation.
	 *
	 * @since 1.1.0
	 * @var array<string, array{input: float, output: float}>
	 */
	const PRICING = array(
		'claude-opus'   => array(
			'input'  => 0.015,
			'output' => 0.075,
		),
		'claude-sonnet' => array(
			'input'  => 0.003,
			'output' => 0.015,
		),
		'claude-haiku'  => array(
			'input'  => 0.00025,
			'output' => 0.00125,
		),
	);

	/**
	 * Computes the USD cost for a given token usage.
	 *
	 * @since 1.1.0
	 *
	 * @param int         $input_tokens  Number of input tokens.
	 * @param int         $output_tokens Number of output tokens.
	 * @param string|null $model_id      Model identifier for pricing lookup.
	 * @return float Cost in USD.
	 */
	public static function compute( int $input_tokens, int $output_tokens, ?string $model_id = null ): float {
		$pricing = self::get_pricing_for_model( $model_id ?? 'claude-sonnet' );

		$input_cost  = ( $input_tokens / 1000.0 ) * $pricing['input'];
		$output_cost = ( $output_tokens / 1000.0 ) * $pricing['output'];

		return round( $input_cost + $output_cost, 6 );
	}

	/**
	 * Returns the monthly LLM spend for the current site.
	 *
	 * Sums api_cost_usd from ranklance_agent_runs for the current calendar month.
	 *
	 * @since 1.1.0
	 *
	 * @return float Monthly spend in USD.
	 */
	public static function get_monthly_spend(): float {
		global $wpdb;

		$table       = esc_sql( $wpdb->prefix . 'ranklance_agent_runs' );
		$month_start = gmdate( 'Y-m-01 00:00:00' );

		$sql = $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is a hardcoded prefix.
			"SELECT COALESCE(SUM(api_cost_usd), 0) FROM {$table} WHERE started_at >= %s",
			$month_start
		);

		// harness-ignore: wp-sql-prepare
		$spend = $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.

		return (float) $spend;
	}

	/**
	 * Checks whether the monthly budget has been exceeded.
	 *
	 * @since 1.1.0
	 *
	 * @param float $budget_usd Monthly budget limit in USD.
	 * @return bool True if spend exceeds budget.
	 */
	public static function is_budget_exceeded( float $budget_usd ): bool {
		return self::get_monthly_spend() >= $budget_usd;
	}

	/**
	 * Resolves pricing for a model identifier.
	 *
	 * @since 1.1.0
	 *
	 * @param string $model_id Model identifier.
	 * @return array{input: float, output: float}
	 */
	private static function get_pricing_for_model( string $model_id ): array {
		foreach ( self::PRICING as $prefix => $pricing ) {
			if ( str_starts_with( $model_id, $prefix ) ) {
				return $pricing;
			}
		}

		return self::PRICING['claude-sonnet'];
	}
}
