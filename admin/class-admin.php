<?php
/**
 * Admin UI.
 *
 * @package APIRAS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APIRAS_Admin {
	public static function add_privacy_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content = wp_kses_post(
			'<p>' .
			__( 'When a visitor uses the Apiro Assistant chat, visitor messages, recent conversation context, and relevant content from the site knowledge base may be sent to the AI service chosen by the site owner (Google Gemini, an OpenAI-compatible provider, Pollinations.AI, or OVHcloud AI Endpoints) to generate a response. The site administrator selects the provider mode and is responsible for explaining this processing in the site privacy policy. The plugin also temporarily hashes the visitor IP address for rate limiting; it does not store the raw IP address in the plugin database.', 'apirosite-assistant' ) .
			'</p>'
		);

		wp_add_privacy_policy_content( __( 'Apiro Assistant', 'apirosite-assistant' ), $content );
	}

	public static function register_menu(): void {
		// Inline SVG so WordPress can tint it to match the admin colour scheme.
		$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" fill-rule="evenodd" d="M4.5 2h11A2.5 2.5 0 0 1 18 4.5v7a2.5 2.5 0 0 1-2.5 2.5h-4.300l-4 3.700a.5.5 0 0 1-.9-.4V14H4.5A2.5 2.5 0 0 1 2 11.5v-7A2.5 2.5 0 0 1 4.5 2ZM10 4 6 11.200h2.100L10 7.600l1.900 3.600H14Z"/></svg>' );
		add_menu_page( __( 'AI Chat', 'apirosite-assistant' ), __( 'AI Chat', 'apirosite-assistant' ), 'manage_options', 'apiras-setup', array( __CLASS__, 'render_setup' ), $icon, 56 );
		add_submenu_page( 'apiras-setup', __( 'Setup & Publish', 'apirosite-assistant' ), __( 'Setup & Publish', 'apirosite-assistant' ), 'manage_options', 'apiras-setup', array( __CLASS__, 'render_setup' ) );
		add_submenu_page( 'apiras-setup', __( 'AI Configuration', 'apirosite-assistant' ), __( 'AI Configuration', 'apirosite-assistant' ), 'manage_options', 'apiras-ai-config', array( __CLASS__, 'render_ai_config' ) );
		add_submenu_page( 'apiras-setup', __( 'Knowledge Base', 'apirosite-assistant' ), __( 'Knowledge Base', 'apirosite-assistant' ), 'manage_options', 'apiras-knowledge', array( __CLASS__, 'render_crawl' ) );
		add_submenu_page( 'apiras-setup', __( 'Widget Designer', 'apirosite-assistant' ), __( 'Widget Designer', 'apirosite-assistant' ), 'manage_options', 'apiras-widget-designer', array( __CLASS__, 'render_widget_designer' ) );
		add_submenu_page( 'apiras-setup', __( 'Placement', 'apirosite-assistant' ), __( 'Placement', 'apirosite-assistant' ), 'manage_options', 'apiras-placement', array( __CLASS__, 'render_placement' ) );
	}

	public static function enqueue_assets( string $hook ): void {
		$screen = get_current_screen();
		$allowed = array( 'apiras-setup', 'apiras-ai-config', 'apiras-knowledge', 'apiras-widget-designer', 'apiras-placement' );
		if (
			false === strpos( $hook, 'apirosite-assistant' ) &&
			false === strpos( $hook, 'apiras' ) &&
			( ! $screen || ! in_array( $screen->id, $allowed, true ) )
		) {
			return;
		}
		wp_register_style( 'apiras-admin', APIRAS_URL . 'admin/assets/admin.css', array(), APIRAS_VERSION );
		wp_register_script( 'apiras-admin', APIRAS_URL . 'admin/assets/admin.js', array(), APIRAS_VERSION, true );
		wp_enqueue_style( 'apiras-admin' );
		wp_enqueue_script( 'apiras-admin' );
		wp_enqueue_media();
		$settings = APIRAS_Settings::get_for_admin();
		wp_localize_script(
			'apiras-admin',
			'APIRASAdmin',
			array(
				'restUrl'   => esc_url_raw( rest_url( 'apiras/v1' ) ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'settings'  => $settings,
				'prompt'    => APIRAS_Prompt_Builder::preview( APIRAS_Settings::get() ),
				'chatIcon'  => self::icon_chat(),
				'xIcon'     => self::icon_x(),
				'sendIcon'  => self::icon_send(),
			)
		);
	}

	public static function render_setup(): void { require APIRAS_PATH . 'admin/views/page-setup.php'; }
	public static function render_crawl(): void { require APIRAS_PATH . 'admin/views/page-crawl.php'; }
	public static function render_ai_config(): void { require APIRAS_PATH . 'admin/views/page-ai-config.php'; }
	public static function render_widget_designer(): void { require APIRAS_PATH . 'admin/views/page-widget-designer.php'; }
	public static function render_placement(): void { require APIRAS_PATH . 'admin/views/page-placement.php'; }


	public static function dashboard_header( string $title, string $description ): void {
		$current = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$pages   = array(
			'apiras-setup'           => __( 'Setup', 'apirosite-assistant' ),
			'apiras-ai-config'       => __( 'AI Configuration', 'apirosite-assistant' ),
			'apiras-knowledge'       => __( 'Knowledge Base', 'apirosite-assistant' ),
			'apiras-widget-designer' => __( 'Widget Designer', 'apirosite-assistant' ),
			'apiras-placement'       => __( 'Placement', 'apirosite-assistant' ),
		);
		?>
		<div class="apiras-bar">
			<div class="apiras-bar-brand">
				<img src="<?php echo esc_url( APIRAS_URL . 'branding/logo.svg' ); ?>" alt="" width="36" height="36">
				<div><strong><?php esc_html_e( 'Apiro Assistant', 'apirosite-assistant' ); ?></strong> <span><?php echo esc_html( APIRAS_VERSION ); ?></span></div>
			</div>
			<nav class="apiras-bar-nav" aria-label="<?php esc_attr_e( 'Apiro Assistant', 'apirosite-assistant' ); ?>">
				<?php foreach ( $pages as $slug => $label ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>"<?php echo $slug === $current ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<div class="apiras-bar-side">
				<?php if ( ! empty( APIRAS_Settings::get()['is_published'] ) ) : ?>
					<span class="apiras-badge apiras-badge-green"><?php esc_html_e( 'Live on your site', 'apirosite-assistant' ); ?></span>
				<?php else : ?>
					<span class="apiras-badge apiras-badge-yellow"><?php esc_html_e( 'Not published', 'apirosite-assistant' ); ?></span>
				<?php endif; ?>
				<a href="https://wordpress.org/support/plugin/apirosite-assistant/" target="_blank" rel="noopener"><?php esc_html_e( 'Support', 'apirosite-assistant' ); ?></a>
			</div>
		</div>
		<header class="apiras-page-header">
			<h1><?php echo esc_html( $title ); ?></h1>
			<p><?php echo esc_html( $description ); ?></p>
		</header>
		<?php
	}

	public static function icon_chat(): string {
		return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 11.5a8.4 8.4 0 0 1-9 8.4 9 9 0 0 1-3.8-.8L3 21l1.8-4.7A8.2 8.2 0 0 1 3 11.5C3 6.8 7 3 12 3s9 3.8 9 8.5Z"/></svg>';
	}
	public static function icon_x(): string { return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>'; }
	public static function icon_send(): string { return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m22 2-7 20-4-9-9-4 20-7Z"/><path d="M22 2 11 13"/></svg>'; }
	public static function icon_eye(): string { return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>'; }
}
