<?php
/**
 * Onboarding wizard template.
 *
 * Four-step setup wizard: site type, integrations, agents, notifications.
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
?>
<div class="ranklance-onboarding-wrap">
	<div class="ranklance-onboarding-header">
		<h1><?php esc_html_e( 'Welcome to Ranklance', 'ranklance' ); ?></h1>
		<p><?php esc_html_e( "Let's get your site optimized in just a few steps.", 'ranklance' ); ?></p>
	</div>

	<div class="ranklance-onboarding-progress">
		<div class="ranklance-progress-bar">
			<div class="ranklance-progress-fill" id="ranklance-progress-fill" style="width: 25%;"></div>
		</div>
		<div class="ranklance-steps-indicator">
			<span class="ranklance-step-dot active" data-step="1">1</span>
			<span class="ranklance-step-dot" data-step="2">2</span>
			<span class="ranklance-step-dot" data-step="3">3</span>
			<span class="ranklance-step-dot" data-step="4">4</span>
		</div>
	</div>

	<?php wp_nonce_field( 'ranklance_onboarding_nonce', 'ranklance_onboarding_nonce' ); ?>

	<div class="ranklance-onboarding-step active" data-step="1">
		<h2><?php esc_html_e( 'About Your Site', 'ranklance' ); ?></h2>
		<p><?php esc_html_e( 'Help us tailor recommendations to your site type.', 'ranklance' ); ?></p>

		<div class="ranklance-site-type-grid">
			<label class="ranklance-site-type-card">
				<input type="radio" name="site_type" value="blog" />
				<span class="ranklance-site-type-icon">&#9998;</span>
				<strong><?php esc_html_e( 'Blog / Content Site', 'ranklance' ); ?></strong>
				<span><?php esc_html_e( 'Articles, tutorials, news', 'ranklance' ); ?></span>
			</label>
			<label class="ranklance-site-type-card">
				<input type="radio" name="site_type" value="ecommerce" />
				<span class="ranklance-site-type-icon">&#128722;</span>
				<strong><?php esc_html_e( 'E-Commerce', 'ranklance' ); ?></strong>
				<span><?php esc_html_e( 'WooCommerce or product pages', 'ranklance' ); ?></span>
			</label>
			<label class="ranklance-site-type-card">
				<input type="radio" name="site_type" value="business" />
				<span class="ranklance-site-type-icon">&#127970;</span>
				<strong><?php esc_html_e( 'Business / Corporate', 'ranklance' ); ?></strong>
				<span><?php esc_html_e( 'Company site, services, landing pages', 'ranklance' ); ?></span>
			</label>
			<label class="ranklance-site-type-card">
				<input type="radio" name="site_type" value="agency" />
				<span class="ranklance-site-type-icon">&#128188;</span>
				<strong><?php esc_html_e( 'Agency / Multi-Site', 'ranklance' ); ?></strong>
				<span><?php esc_html_e( 'Managing SEO for multiple clients', 'ranklance' ); ?></span>
			</label>
		</div>

		<div class="ranklance-site-identity">
			<h3><?php esc_html_e( 'Site Identity', 'ranklance' ); ?></h3>
			<p class="ranklance-field">
				<label for="ranklance-brand-name"><?php esc_html_e( 'Site / Brand Name', 'ranklance' ); ?></label>
				<input type="text" id="ranklance-brand-name" name="brand_name" class="regular-text"
					value="<?php echo esc_attr( (string) $settings->get( 'general.brand_name', get_bloginfo( 'name' ) ) ); ?>" />
			</p>
			<p class="ranklance-field">
				<span class="ranklance-field-label"><?php esc_html_e( 'This site represents', 'ranklance' ); ?></span>
				<?php $ranklance_entity = (string) $settings->get( 'general.entity_type', 'organization' ); ?>
				<label><input type="radio" name="entity_type" value="organization" <?php checked( 'person' !== $ranklance_entity ); ?> /> <?php esc_html_e( 'An organisation', 'ranklance' ); ?></label>
				<label><input type="radio" name="entity_type" value="person" <?php checked( 'person' === $ranklance_entity ); ?> /> <?php esc_html_e( 'A person', 'ranklance' ); ?></label>
			</p>
			<p class="ranklance-field">
				<label for="ranklance-brand-logo"><?php esc_html_e( 'Logo URL', 'ranklance' ); ?></label>
				<input type="url" id="ranklance-brand-logo" name="brand_logo" class="regular-text"
					value="<?php echo esc_url( (string) $settings->get( 'general.brand_logo', '' ) ); ?>"
					placeholder="https://example.com/logo.png" />
			</p>
		</div>
	</div>

	<div class="ranklance-onboarding-step" data-step="2">
		<h2><?php esc_html_e( 'Connect Your Data', 'ranklance' ); ?></h2>
		<p><?php esc_html_e( 'Connect Google Search Console to power your technical SEO audit and AEO insights.', 'ranklance' ); ?></p>

		<div class="ranklance-integration-cards">
			<div class="ranklance-integration-card">
				<div class="ranklance-integration-header">
					<strong><?php esc_html_e( 'Google Search Console', 'ranklance' ); ?></strong>
					<span class="ranklance-badge ranklance-badge-critical"><?php esc_html_e( 'Required', 'ranklance' ); ?></span>
				</div>
				<p>
					<?php esc_html_e( 'Enter your Google OAuth credentials below.', 'ranklance' ); ?>
					<button type="button" class="button-link ranklance-gsc-guide-open"><?php esc_html_e( 'How do I get these keys?', 'ranklance' ); ?></button>
				</p>
				<div class="ranklance-credential-fields">
					<input type="text" id="ranklance-gsc-client-id" class="regular-text"
						placeholder="<?php esc_attr_e( 'Google OAuth Client ID', 'ranklance' ); ?>"
						data-integration="gsc" />
					<input type="password" id="ranklance-gsc-client-secret" class="regular-text"
						placeholder="<?php esc_attr_e( 'Google OAuth Client Secret', 'ranklance' ); ?>"
						data-integration="gsc" />
				</div>
				<button type="button" class="button button-primary ranklance-connect-btn" data-integration="gsc" id="ranklance-connect-gsc" disabled>
					<?php esc_html_e( 'Connect GSC', 'ranklance' ); ?>
				</button>
				<span class="ranklance-connect-status" data-integration="gsc"></span>
			</div>

			<div class="ranklance-integration-card">
				<div class="ranklance-integration-header">
					<strong><?php esc_html_e( 'Google Analytics 4', 'ranklance' ); ?></strong>
					<span class="ranklance-badge ranklance-badge-medium"><?php esc_html_e( 'Optional', 'ranklance' ); ?></span>
				</div>
				<p><?php esc_html_e( 'Create a Google OAuth app, then enter your credentials below.', 'ranklance' ); ?></p>
				<div class="ranklance-credential-fields">
					<input type="text" id="ranklance-ga4-client-id" class="regular-text"
						placeholder="<?php esc_attr_e( 'Google OAuth Client ID', 'ranklance' ); ?>"
						data-integration="ga4" />
					<input type="password" id="ranklance-ga4-client-secret" class="regular-text"
						placeholder="<?php esc_attr_e( 'Google OAuth Client Secret', 'ranklance' ); ?>"
						data-integration="ga4" />
				</div>
				<button type="button" class="button ranklance-connect-btn" data-integration="ga4" id="ranklance-connect-ga4" disabled>
					<?php esc_html_e( 'Connect GA4', 'ranklance' ); ?>
				</button>
				<span class="ranklance-connect-status" data-integration="ga4"></span>
			</div>

			<div class="ranklance-integration-card">
				<div class="ranklance-integration-header">
					<strong><?php esc_html_e( 'Claude AI (LLM)', 'ranklance' ); ?></strong>
					<span class="ranklance-badge ranklance-badge-critical"><?php esc_html_e( 'Required', 'ranklance' ); ?></span>
				</div>
				<p><?php esc_html_e( 'Powers all AI agents for content optimization and analysis.', 'ranklance' ); ?></p>
				<input type="password" id="ranklance-onboard-claude-key" class="regular-text"
					placeholder="<?php esc_attr_e( 'sk-ant-...', 'ranklance' ); ?>" />
			</div>
		</div>
	</div>

	<div class="ranklance-onboarding-step" data-step="3">
		<h2><?php esc_html_e( 'Configure Agents', 'ranklance' ); ?></h2>
		<p><?php esc_html_e( 'Choose which AI agents to activate. All changes require your approval.', 'ranklance' ); ?></p>

		<div class="ranklance-agent-checklist">
			<?php
			$agents = array(
				'technical_auditor' => __( 'Technical SEO Auditor — Finds crawl errors, broken links, missing tags', 'ranklance' ),
				'schema_executor'   => __( 'Schema Executor — Generates and applies structured data', 'ranklance' ),
				'onpage_advisor'    => __( 'On-Page Advisor — Optimizes titles, meta, headings, content', 'ranklance' ),
				'aeo_scorer'        => __( 'AEO Scorer — Scores content for AI answer engines', 'ranklance' ),
				'llms_txt_manager'  => __( 'llms.txt Manager — Manages AI crawler permissions', 'ranklance' ),
				'internal_linking'  => __( 'Internal Linking — Suggests link opportunities', 'ranklance' ),
				'aeo_monitor'       => __( 'AEO Monitor — Tracks AI citation appearances', 'ranklance' ),
			);
			foreach ( $agents as $slug => $label ) :
				?>
				<label class="ranklance-agent-check">
					<input type="checkbox" name="agents[]" value="<?php echo esc_attr( $slug ); ?>" checked />
					<?php echo esc_html( $label ); ?>
				</label>
			<?php endforeach; ?>
		</div>
	</div>

	<div class="ranklance-onboarding-step" data-step="4">
		<h2><?php esc_html_e( 'Notification Preferences', 'ranklance' ); ?></h2>
		<p><?php esc_html_e( 'How would you like to be notified about agent activity?', 'ranklance' ); ?></p>

		<table class="form-table">
			<tr>
				<th scope="row"><?php esc_html_e( 'Digest Frequency', 'ranklance' ); ?></th>
				<td>
					<select id="ranklance-onboard-digest">
						<option value="daily"><?php esc_html_e( 'Daily', 'ranklance' ); ?></option>
						<option value="weekly"><?php esc_html_e( 'Weekly', 'ranklance' ); ?></option>
						<option value="instant"><?php esc_html_e( 'Instant', 'ranklance' ); ?></option>
						<option value="never"><?php esc_html_e( 'Never', 'ranklance' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Email', 'ranklance' ); ?></th>
				<td>
					<input type="email" id="ranklance-onboard-email" class="regular-text"
						value="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" />
				</td>
			</tr>
		</table>
	</div>

	<div class="ranklance-onboarding-nav">
		<button type="button" class="button" id="ranklance-onboard-back" style="display:none;">
			<?php esc_html_e( '&larr; Back', 'ranklance' ); ?>
		</button>
		<button type="button" class="button button-primary" id="ranklance-onboard-next">
			<?php esc_html_e( 'Continue &rarr;', 'ranklance' ); ?>
		</button>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=ranklance' ) ); ?>" class="ranklance-skip-link">
			<?php esc_html_e( 'Skip setup', 'ranklance' ); ?>
		</a>
	</div>
</div>

<?php require RANKLANCE_PLUGIN_DIR . 'templates/admin/partials/gsc-setup-guide.php'; ?>
