<?php
/**
 * Settings tab partial: Agents.
 *
 * Per-agent enable/disable, schedule, model selection, and token usage.
 *
 * @package Ranklance
 * @since   1.0.0
 *
 * @var \Ranklance\Settings $settings Plugin settings instance.
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template file; variables are passed in scope, not true globals.

// Human-readable labels keyed by each agent's get_type() identifier.
$ranklance_agent_labels = array(
	'technical_seo_auditor'    => __( 'Technical SEO Auditor', 'ranklance' ),
	'schema_executor'          => __( 'Schema & Structured Data Executor', 'ranklance' ),
	'woocommerce_schema'       => __( 'WooCommerce Schema Executor', 'ranklance' ),
	'onpage_advisor'           => __( 'On-Page Optimisation Advisor', 'ranklance' ),
	'llms_txt_manager'         => __( 'llms.txt Manager', 'ranklance' ),
	'ai_crawler_manager'       => __( 'AI Crawler Manager', 'ranklance' ),
	'internal_linking'         => __( 'Internal Linking Executor', 'ranklance' ),
	'aeo_monitor'              => __( 'AEO Monitoring & Reporting Agent', 'ranklance' ),
	'content_refresh_executor' => __( 'Content Refresh Executor', 'ranklance' ),
);

// Build the list from agents actually registered for the current tier so the
// keys match get_type() (Run Now lookups) and locked agents are not shown.
$ranklance_agent_types = array();
foreach ( array_keys( \Ranklance\Agents\Agent_Registry::get_all() ) as $ranklance_agent_type ) {
	$ranklance_agent_types[ $ranklance_agent_type ] = $ranklance_agent_labels[ $ranklance_agent_type ]
		?? ucwords( str_replace( '_', ' ', $ranklance_agent_type ) );
}
?>

<div class="ranklance-card">
	<h2><?php esc_html_e( 'Maintenance Window', 'ranklance' ); ?></h2>
	<table class="form-table">
		<tr>
			<th scope="row"><?php esc_html_e( 'Background Processing Window', 'ranklance' ); ?></th>
			<td>
				<input type="time" name="maintenance_window_start" value="<?php echo esc_attr( $settings->get( 'agents.maintenance_window_start', '02:00' ) ); ?>" />
				<?php esc_html_e( 'to', 'ranklance' ); ?>
				<input type="time" name="maintenance_window_end" value="<?php echo esc_attr( $settings->get( 'agents.maintenance_window_end', '05:00' ) ); ?>" />
				<p class="description"><?php esc_html_e( 'Scheduled agent runs are staggered within this window to prevent API conflicts.', 'ranklance' ); ?></p>
			</td>
		</tr>
	</table>
</div>

<div class="ranklance-card">
	<h2><?php esc_html_e( 'Usage This Month', 'ranklance' ); ?></h2>
	<?php
	global $wpdb;
	$table_name  = esc_sql( $wpdb->prefix . 'ranklance_agent_runs' );
	$month_start = gmdate( 'Y-m-01 00:00:00' );
	// harness-ignore: wp-sql-prepare
	$tokens_used = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(input_tokens + output_tokens), 0) FROM {$table_name} WHERE started_at >= %s", $month_start ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- Direct query; SQL prepared via $wpdb->prepare().
	?>

	<p class="ranklance-usage-label"><strong><?php esc_html_e( 'AI Tokens Used', 'ranklance' ); ?></strong></p>
	<p>
		<?php
		printf(
			/* translators: %s: number of AI tokens used this month. */
			esc_html__( '%s tokens used this month.', 'ranklance' ),
			esc_html( number_format( $tokens_used ) )
		);
		?>
	</p>
</div>

<?php foreach ( $ranklance_agent_types as $agent_key => $agent_label ) : ?>
	<div class="ranklance-card ranklance-agent-card">
		<h2><?php echo esc_html( $agent_label ); ?></h2>
		<table class="form-table">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enabled', 'ranklance' ); ?></th>
				<td>
					<label class="ranklance-toggle">
						<input type="checkbox" name="agent_<?php echo esc_attr( $agent_key ); ?>_enabled" value="1"
							<?php checked( $settings->get( 'agents.' . $agent_key . '.enabled', true ) ); ?> />
						<span class="ranklance-toggle-slider"></span>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="agent_<?php echo esc_attr( $agent_key ); ?>_schedule"><?php esc_html_e( 'Schedule', 'ranklance' ); ?></label></th>
				<td>
					<select id="agent_<?php echo esc_attr( $agent_key ); ?>_schedule" name="agent_<?php echo esc_attr( $agent_key ); ?>_schedule">
						<?php
						$schedules     = array(
							'daily'   => __( 'Daily', 'ranklance' ),
							'weekly'  => __( 'Weekly', 'ranklance' ),
							'monthly' => __( 'Monthly', 'ranklance' ),
						);
						$current_sched = $settings->get( 'agents.' . $agent_key . '.schedule', 'weekly' );
						foreach ( $schedules as $sval => $slabel ) :
							?>
							<option value="<?php echo esc_attr( $sval ); ?>" <?php selected( $current_sched, $sval ); ?>><?php echo esc_html( $slabel ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="agent_<?php echo esc_attr( $agent_key ); ?>_model"><?php esc_html_e( 'LLM Model', 'ranklance' ); ?></label></th>
				<td>
					<select id="agent_<?php echo esc_attr( $agent_key ); ?>_model" name="agent_<?php echo esc_attr( $agent_key ); ?>_model">
						<?php
						$agent_models  = array(
							'haiku'  => __( 'Haiku (fast, low cost)', 'ranklance' ),
							'sonnet' => __( 'Sonnet (balanced)', 'ranklance' ),
						);
						$current_model = $settings->get( 'agents.' . $agent_key . '.model', 'sonnet' );
						foreach ( $agent_models as $mval => $mlabel ) :
							?>
							<option value="<?php echo esc_attr( $mval ); ?>" <?php selected( $current_model, $mval ); ?>><?php echo esc_html( $mlabel ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<td colspan="2">
					<?php $ranklance_agent_enabled = (bool) $settings->get( 'agents.' . $agent_key . '.enabled', true ); ?>
					<button type="button" class="button ranklance-run-agent" data-agent="<?php echo esc_attr( $agent_key ); ?>"
						<?php disabled( ! $ranklance_agent_enabled ); ?>
						<?php echo $ranklance_agent_enabled ? '' : 'title="' . esc_attr__( 'Enable this agent first.', 'ranklance' ) . '"'; ?>>
						<?php esc_html_e( 'Run Now', 'ranklance' ); ?>
					</button>
				</td>
			</tr>
		</table>
	</div>
<?php endforeach; ?>
