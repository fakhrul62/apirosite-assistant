<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$progress = APIRAS_Settings::get_setup_progress();
$steps = array(
	'ai-config'   => array( 'label' => __( 'AI Configuration', 'apirosite-assistant' ), 'desc' => APIRAS_Settings::is_step_complete( 'ai-config' ) ? APIRAS_Settings::active_provider_label() : __( 'Connect your AI provider and test the connection.', 'apirosite-assistant' ), 'page' => 'apiras-ai-config', 'icon' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v4M12 17v4M3 12h4M17 12h4"/><circle cx="12" cy="12" r="5"/></svg>' ),
	'knowledge'   => array( 'label' => __( 'Knowledge Base', 'apirosite-assistant' ), 'desc' => APIRAS_Settings::is_step_complete( 'knowledge' ) ? sprintf( __( '%d item(s) indexed and ready.', 'apirosite-assistant' ), APIRAS_Knowledge::indexed_count() ) : __( 'Crawl your site and add custom knowledge for the AI to use.', 'apirosite-assistant' ), 'page' => 'apiras-knowledge', 'icon' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4h10a3 3 0 0 1 3 3v13H8a3 3 0 0 1-3-3V4Z"/><path d="M5 17a3 3 0 0 1 3-3h10M9 8h5"/></svg>' ),
	'widget'      => array( 'label' => __( 'Widget Design', 'apirosite-assistant' ), 'desc' => __( 'Customize the chat widget appearance and preview it live.', 'apirosite-assistant' ), 'page' => 'apiras-widget-designer', 'icon' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m4 20 1-4L16 5l3 3L8 19l-4 1Z"/><path d="m14 7 3 3"/></svg>' ),
	'placement'   => array( 'label' => __( 'Placement', 'apirosite-assistant' ), 'desc' => __( 'Choose where the widget appears on your site.', 'apirosite-assistant' ), 'page' => 'apiras-placement', 'icon' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s7-6 7-11a7 7 0 0 0-14 0c0 5 7 11 7 11Z"/><circle cx="12" cy="10" r="2.5"/></svg>' ),
);
$all_complete = $progress['can_publish'];
?>
<div class="apiras-admin" data-page="setup">
	<?php APIRAS_Admin::dashboard_header( __( 'Set up your assistant', 'apirosite-assistant' ), __( 'Four steps, then publish. Visitors see nothing until you do.', 'apirosite-assistant' ) ); ?>

	<section class="apiras-card">
		<div class="apiras-card-head">
			<h2><?php esc_html_e( 'Setup progress', 'apirosite-assistant' ); ?></h2>
			<span class="apiras-steps-done"><?php echo esc_html( sprintf( /* translators: 1: finished steps, 2: all steps */ __( '%1$d of %2$d done', 'apirosite-assistant' ), count( array_filter( $progress['steps'] ) ), count( $steps ) ) ); ?></span>
		</div>
		<div class="apiras-setup-steps">
			<?php $step_keys = array_keys( $steps ); ?>
			<?php foreach ( $steps as $step_key => $step ) : ?>
				<?php
				$step_index = array_search( $step_key, $step_keys, true );
				$complete = $progress['steps'][ $step_key ];
				$is_current = $progress['current_step'] === $step_key;
				$prev_key = $step_index > 0 ? $step_keys[ $step_index - 1 ] : null;
				$can_access = $step_index === 0 || ( $prev_key !== null && $progress['steps'][ $prev_key ] );
				$step_url = admin_url( 'admin.php?page=' . $step['page'] );
				?>
				<div class="apiras-setup-step <?php echo $complete ? 'is-complete' : ''; ?> <?php echo $is_current ? 'is-current' : ''; ?>">
					<div class="apiras-setup-step-icon">
						<?php if ( $complete ) : ?>
							<span class="apiras-step-check">✓</span>
						<?php else : ?>
							<span class="apiras-step-number"><?php echo wp_kses( $step['icon'], array( 'svg' => array( 'viewbox' => true, 'aria-hidden' => true ), 'path' => array( 'd' => true ), 'circle' => array( 'cx' => true, 'cy' => true, 'r' => true ) ) ); ?></span>
						<?php endif; ?>
					</div>
					<div class="apiras-setup-step-info">
						<strong><?php echo esc_html( $step['label'] ); ?></strong>
						<span><?php echo esc_html( $step['desc'] ); ?></span>
					</div>
					<div class="apiras-setup-step-action">
						<?php if ( $complete ) : ?>
							<a href="<?php echo esc_url( $step_url ); ?>" class="apiras-button apiras-button-secondary apiras-step-btn"><?php esc_html_e( 'Edit', 'apirosite-assistant' ); ?></a>
						<?php elseif ( $can_access ) : ?>
							<a href="<?php echo esc_url( $step_url ); ?>" class="apiras-button apiras-button-primary apiras-step-btn"><?php esc_html_e( 'Configure', 'apirosite-assistant' ); ?></a>
						<?php else : ?>
							<span class="apiras-step-locked"><?php esc_html_e( 'Locked', 'apirosite-assistant' ); ?></span>
						<?php endif; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
	</section>

	<?php if ( $all_complete ) : ?>
		<section class="apiras-card apiras-publish-card">
			<h2><?php esc_html_e( 'Ready to publish', 'apirosite-assistant' ); ?></h2>
			<p><?php esc_html_e( 'Everything is set. Publishing shows the chat to your visitors; you can take it down again at any time.', 'apirosite-assistant' ); ?></p>
			<div class="apiras-publish-actions">
				<?php if ( $progress['is_published'] ) : ?>
					<button type="button" class="apiras-button apiras-button-secondary apiras-publish-btn" id="apiras-unpublish-btn"><?php esc_html_e( 'Unpublish', 'apirosite-assistant' ); ?></button>
					<span class="apiras-badge apiras-badge-green apiras-live-badge"><?php esc_html_e( 'Live on your site', 'apirosite-assistant' ); ?></span>
				<?php else : ?>
					<button type="button" class="apiras-button apiras-button-primary apiras-publish-btn" id="apiras-publish-btn"><?php esc_html_e( 'Publish & Go Live', 'apirosite-assistant' ); ?></button>
				<?php endif; ?>
			</div>
			<div class="apiras-inline-status" id="apiras-publish-status"></div>
			<p class="apiras-privacy"><strong><?php esc_html_e( 'Where chat messages go:', 'apirosite-assistant' ); ?></strong>
				<?php echo esc_html( sprintf( /* translators: %s: list of AI services */ __( 'questions from visitors, with matching text from your knowledge base, are sent to %s to write the answer. Mention this in your privacy policy.', 'apirosite-assistant' ), implode( ', ', APIRAS_Settings::active_services() ) ) ); ?></p>
		</section>
	<?php else : ?>
		<section class="apiras-card">
			<p class="apiras-note"><?php esc_html_e( 'Complete all steps above to unlock the Publish button and make your chat assistant live.', 'apirosite-assistant' ); ?></p>
		</section>
	<?php endif; ?>
</div>
