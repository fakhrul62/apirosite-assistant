<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$settings = APIRAS_Settings::get_for_admin();
?>
<div class="apiras-admin" data-page="ai-config">
	<?php APIRAS_Admin::dashboard_header( __( 'AI Configuration', 'apirosite-assistant' ), __( 'Choose which AI providers to use for generating responses.', 'apirosite-assistant' ) ); ?>
	<form id="apiras-settings-form">
		<section class="apiras-card">
			<h2><?php esc_html_e( 'AI Providers', 'apirosite-assistant' ); ?></h2>
			<p class="apiras-note"><?php esc_html_e( 'Enable one or more providers. They will be tried in order: Custom API → Google Gemini → Free fallback. At least one must be active.', 'apirosite-assistant' ); ?></p>

			<!-- Google Gemini Card -->
			<div class="apiras-provider-card" data-provider="google">
				<label class="apiras-provider-header">
					<input type="checkbox" name="provider_google" <?php checked( $settings['provider_google'] ); ?>>
					<span class="apiras-provider-toggle"></span>
					<span class="apiras-provider-name">Google Gemini</span>
					<span class="apiras-provider-status" id="google-status">
						<?php if ( $settings['provider_google'] && ! empty( $settings['google_api_key_masked'] ) ) : ?>
							<span class="apiras-badge apiras-badge-green">Active</span>
						<?php elseif ( $settings['provider_google'] ) : ?>
							<span class="apiras-badge apiras-badge-yellow">No key set</span>
						<?php else : ?>
							<span class="apiras-badge">Disabled</span>
						<?php endif; ?>
					</span>
				</label>
				<div class="apiras-provider-body" <?php echo $settings['provider_google'] ? '' : 'style="display:none"'; ?>>
					<?php if ( ! empty( $settings['google_api_key_masked'] ) ) : ?>
						<p class="apiras-note" style="margin-top:0;"><?php echo esc_html( sprintf( __( 'Saved key: %s', 'apirosite-assistant' ), $settings['google_api_key_masked'] ) ); ?></p>
					<?php endif; ?>
					<label><?php esc_html_e( 'API Key', 'apirosite-assistant' ); ?><span class="apiras-password-row"><input type="password" name="google_api_key" value="" autocomplete="new-password" placeholder="<?php esc_attr_e( 'Paste your Gemini API key', 'apirosite-assistant' ); ?>"><button type="button" class="apiras-icon-button" data-toggle-password><?php echo wp_kses( APIRAS_Admin::icon_eye(), array( 'svg' => array( 'viewBox' => true, 'aria-hidden' => true ), 'path' => array( 'd' => true ), 'circle' => array( 'cx' => true, 'cy' => true, 'r' => true ) ) ); ?></button></span></label>
					<label><?php esc_html_e( 'Model', 'apirosite-assistant' ); ?><input type="text" name="google_model" value="<?php echo esc_attr( $settings['google_model'] ?: 'gemini-2.5-flash' ); ?>"></label>
					<button type="button" class="apiras-button apiras-button-secondary apiras-test-key" data-provider="google"><?php esc_html_e( 'Test Key', 'apirosite-assistant' ); ?></button>
					<span class="apiras-inline-status apiras-key-status" id="google-key-status"></span>
					<details class="apiras-guide">
						<summary><?php esc_html_e( 'How to get a free Google Gemini API key', 'apirosite-assistant' ); ?></summary>
						<ol>
							<li>Go to <a href="https://aistudio.google.com/apikey" target="_blank">Google AI Studio</a>.</li>
							<li>Sign in with your Google account.</li>
							<li>Click <strong>Get API key</strong> → <strong>Create API key</strong>.</li>
							<li>Select <strong>Create API key in new project</strong>.</li>
							<li>Copy the key and paste it above.</li>
						</ol>
						<p>Use model: <code>gemini-2.5-flash</code> — no billing needed for the free tier.</p>
					</details>
				</div>
			</div>

			<!-- Custom API Card -->
			<div class="apiras-provider-card" data-provider="custom">
				<label class="apiras-provider-header">
					<input type="checkbox" name="provider_custom" <?php checked( $settings['provider_custom'] ); ?>>
					<span class="apiras-provider-toggle"></span>
					<span class="apiras-provider-name">Custom API (OpenAI-compatible)</span>
					<span class="apiras-provider-status" id="custom-status">
						<?php if ( $settings['provider_custom'] && ! empty( $settings['custom_api_key_masked'] ) && ! empty( $settings['custom_api_url'] ) ) : ?>
							<span class="apiras-badge apiras-badge-green">Active</span>
						<?php elseif ( $settings['provider_custom'] ) : ?>
							<span class="apiras-badge apiras-badge-yellow">Incomplete</span>
						<?php else : ?>
							<span class="apiras-badge">Disabled</span>
						<?php endif; ?>
					</span>
				</label>
				<div class="apiras-provider-body" <?php echo $settings['provider_custom'] ? '' : 'style="display:none"'; ?>>
					<?php if ( ! empty( $settings['custom_api_key_masked'] ) ) : ?>
						<p class="apiras-note" style="margin-top:0;"><?php echo esc_html( sprintf( __( 'Saved key: %s', 'apirosite-assistant' ), $settings['custom_api_key_masked'] ) ); ?></p>
					<?php endif; ?>
					<label><?php esc_html_e( 'API Key', 'apirosite-assistant' ); ?><span class="apiras-password-row"><input type="password" name="custom_api_key" value="" autocomplete="new-password" placeholder="<?php esc_attr_e( 'Enter your API key', 'apirosite-assistant' ); ?>"><button type="button" class="apiras-icon-button" data-toggle-password><?php echo wp_kses( APIRAS_Admin::icon_eye(), array( 'svg' => array( 'viewBox' => true, 'aria-hidden' => true ), 'path' => array( 'd' => true ), 'circle' => array( 'cx' => true, 'cy' => true, 'r' => true ) ) ); ?></button></span></label>
					<label><?php esc_html_e( 'API Base URL', 'apirosite-assistant' ); ?><input type="url" name="custom_api_url" value="<?php echo esc_attr( $settings['custom_api_url'] ); ?>" placeholder="https://api.openai.com/v1"></label>
					<label><?php esc_html_e( 'Model', 'apirosite-assistant' ); ?><input type="text" name="custom_api_model" value="<?php echo esc_attr( $settings['custom_api_model'] ); ?>" placeholder="gpt-4o-mini"></label>
					<button type="button" class="apiras-button apiras-button-secondary apiras-test-key" data-provider="custom"><?php esc_html_e( 'Test Key', 'apirosite-assistant' ); ?></button>
					<span class="apiras-inline-status apiras-key-status" id="custom-key-status"></span>
					<p class="apiras-note" style="margin-top:8px;"><?php esc_html_e( 'Works with any OpenAI-compatible API endpoint (OpenAI, Anthropic via proxy, local LLM servers, etc.). The URL should point to the base path without /chat/completions.', 'apirosite-assistant' ); ?></p>
				</div>
			</div>

			<!-- Free Fallback Card -->
			<div class="apiras-provider-card" data-provider="free">
				<label class="apiras-provider-header">
					<input type="checkbox" name="provider_free" <?php checked( $settings['provider_free'] ); ?>>
					<span class="apiras-provider-toggle"></span>
					<span class="apiras-provider-name">Free AI (Pollinations.AI, then OVHcloud)</span>
					<span class="apiras-provider-status" id="free-status">
						<?php if ( $settings['provider_free'] ) : ?>
							<span class="apiras-badge apiras-badge-green">Active</span>
						<?php else : ?>
							<span class="apiras-badge">Disabled</span>
						<?php endif; ?>
					</span>
				</label>
				<div class="apiras-provider-body" <?php echo $settings['provider_free'] ? '' : 'style="display:none"'; ?>>
					<label><?php esc_html_e( 'Free model', 'apirosite-assistant' ); ?><input type="text" name="ai_model" value="<?php echo esc_attr( $settings['ai_model'] ); ?>" placeholder="openai-fast"></label>
					<p class="apiras-note"><?php esc_html_e( 'On by default and needs no key. Visitor messages are sent to these services. They are free and shared, so they can be slow or unavailable; add your own key above for a busy site.', 'apirosite-assistant' ); ?></p>
				</div>
			</div>

			<div class="apiras-card-actions">
				<button type="submit" class="apiras-button apiras-button-primary"><?php esc_html_e( 'Save Configuration', 'apirosite-assistant' ); ?></button>
				<div class="apiras-inline-status" id="apiras-save-status"></div>
			</div>
		</section>

		<section class="apiras-card">
			<h2><?php esc_html_e( 'Behavior', 'apirosite-assistant' ); ?></h2>
			<label><?php esc_html_e( 'Language', 'apirosite-assistant' ); ?><input type="text" name="language" value="<?php echo esc_attr( $settings['language'] ); ?>"></label>
			<label><?php esc_html_e( 'Tone', 'apirosite-assistant' ); ?><select name="tone"><option value="friendly"><?php esc_html_e( 'Friendly', 'apirosite-assistant' ); ?></option><option value="professional"><?php esc_html_e( 'Professional', 'apirosite-assistant' ); ?></option><option value="formal"><?php esc_html_e( 'Formal', 'apirosite-assistant' ); ?></option><option value="concise"><?php esc_html_e( 'Concise', 'apirosite-assistant' ); ?></option></select></label>
			<label class="apiras-toggle"><input type="checkbox" name="cache_enabled" <?php checked( $settings['cache_enabled'] ); ?>><span></span><?php esc_html_e( 'Cache responses', 'apirosite-assistant' ); ?></label>
			<label data-cache-ttl><?php esc_html_e( 'Cache TTL in hours', 'apirosite-assistant' ); ?><input type="number" min="1" name="cache_ttl_hours" value="<?php echo esc_attr( $settings['cache_ttl_hours'] ); ?>"></label>
		</section>

		<section class="apiras-card">
			<h2><?php esc_html_e( 'Content Rules', 'apirosite-assistant' ); ?></h2>
			<label><?php esc_html_e( 'Allowed topics (leave blank for no restriction)', 'apirosite-assistant' ); ?><textarea name="whitelist" rows="4"><?php echo esc_textarea( $settings['whitelist'] ); ?></textarea></label>
			<label><?php esc_html_e( 'Blocked topics', 'apirosite-assistant' ); ?><textarea name="blacklist" rows="4"><?php echo esc_textarea( $settings['blacklist'] ); ?></textarea></label>
			<label><?php esc_html_e( 'Custom Instructions', 'apirosite-assistant' ); ?><textarea name="custom_instructions" rows="5"><?php echo esc_textarea( $settings['custom_instructions'] ); ?></textarea></label>
		</section>

		<section class="apiras-card">
			<h2><?php esc_html_e( 'System Prompt Preview', 'apirosite-assistant' ); ?></h2>
			<label class="apiras-toggle"><input type="checkbox" id="apiras-override-toggle" <?php checked( '' !== $settings['system_prompt_override'] ); ?>><span></span><?php esc_html_e( 'Override system prompt', 'apirosite-assistant' ); ?></label>
			<textarea name="system_prompt_override" id="apiras-prompt-preview" rows="12"><?php echo esc_textarea( '' !== $settings['system_prompt_override'] ? $settings['system_prompt_override'] : APIRAS_Prompt_Builder::preview( $settings ) ); ?></textarea>
			<p class="apiras-note"><?php esc_html_e( 'This is sent to the selected AI provider on every conversation. If override is enabled, use {{knowledge}} where site knowledge should be inserted.', 'apirosite-assistant' ); ?></p>
			<button type="submit" class="apiras-button apiras-button-primary"><?php esc_html_e( 'Save Configuration', 'apirosite-assistant' ); ?></button>
			<div class="apiras-inline-status" id="apiras-save-status-bottom"></div>
		</section>
	</form>
</div>
