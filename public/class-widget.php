<?php
/**
 * Frontend widget renderer.
 *
 * @package APIRAS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APIRAS_Widget {
	private static bool $shortcode_rendered = false;

	public static function register_assets(): void {
		wp_register_style( 'apiras-widget', APIRAS_URL . 'public/assets/widget.css', array(), APIRAS_VERSION );
		wp_register_script( 'apiras-widget', APIRAS_URL . 'public/assets/widget.js', array(), APIRAS_VERSION, true );
	}

	public static function shortcode(): string {
		$settings = APIRAS_Settings::get();
		if ( empty( $settings['is_published'] ) ) {
			return '';
		}
		self::$shortcode_rendered = true;
		self::enqueue( false );
		return self::html( false );
	}

	public static function render_floating_widget(): void {
		$settings = APIRAS_Settings::get();
		if ( empty( $settings['is_published'] ) ) {
			return;
		}
		if ( $settings['widget']['shortcode_mode'] || self::$shortcode_rendered || ! self::visible_on_current_page( $settings ) ) {
			return;
		}
		self::enqueue( true );
		echo self::html( true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	private static function enqueue( bool $floating ): void {
		wp_enqueue_style( 'apiras-widget' );
		wp_enqueue_script( 'apiras-widget' );
		$settings = APIRAS_Settings::get();
		wp_add_inline_style( 'apiras-widget', self::inline_style( $settings['widget'], $floating ) );
	}

	private static function visible_on_current_page( array $settings ): bool {
		$id = get_queried_object_id();
		if ( $id && in_array( $id, $settings['hide_on_ids'], true ) ) {
			return false;
		}
		if ( 'specific' === $settings['show_on_mode'] ) {
			return $id && in_array( $id, $settings['show_on_ids'], true );
		}
		return true;
	}

	private static function html( bool $floating ): string {
		$settings = APIRAS_Settings::get();
		$w        = $settings['widget'];
		$config   = array(
			'rest_url'        => esc_url_raw( rest_url( 'apiras/v1/chat' ) ),
			'nonce'           => wp_create_nonce( 'wp_rest' ),
			'welcome_message' => $w['welcome_message'],
		);
		$encoded  = base64_encode( wp_json_encode( $config ) );
		$icon     = ( 'custom' === $w['bubble_icon'] && $w['bubble_icon_url'] ) ? '<img src="' . esc_url( $w['bubble_icon_url'] ) . '" alt="">' : self::icon_chat();
		$avatar   = $w['bot_avatar_url'] ? '<img class="apiras-avatar" src="' . esc_url( $w['bot_avatar_url'] ) . '" alt="">' : '<span class="apiras-avatar apiras-avatar-fallback"></span>';

		ob_start();
		?>
		<div id="apiras-root" class="<?php echo esc_attr( ( $floating ? 'apiras-floating ' : 'apiras-inline ' ) . 'apiras-pos-' . sanitize_html_class( $w['position'] ) ); ?>" data-config="<?php echo esc_attr( $encoded ); ?>">
			<button id="apiras-bubble" type="button" aria-label="<?php esc_attr_e( 'Open chat', 'apirosite-assistant' ); ?>"><?php echo wp_kses( $icon, self::svg_kses() ); ?></button>
			<div id="apiras-window" aria-hidden="true">
				<div id="apiras-header"><?php echo wp_kses( $avatar, self::avatar_kses() ); ?><span class="apiras-botname"><?php echo esc_html( $w['bot_name'] ); ?></span><button class="apiras-close" type="button" aria-label="<?php esc_attr_e( 'Close chat', 'apirosite-assistant' ); ?>"><?php echo wp_kses( self::icon_x(), self::svg_kses() ); ?></button></div>
				<div id="apiras-messages" role="log" aria-live="polite"></div>
				<?php if ( ! empty( $w['show_powered_by'] ) ) : ?><div class="apiras-powered-by"><?php esc_html_e( 'Powered by Apiro Assistant', 'apirosite-assistant' ); ?></div><?php endif; ?>
				<div id="apiras-input-area"><textarea id="apiras-input" placeholder="<?php echo esc_attr( $w['input_placeholder'] ); ?>" rows="1"></textarea><button id="apiras-send" type="button" aria-label="<?php esc_attr_e( 'Send', 'apirosite-assistant' ); ?>"><?php echo wp_kses( self::icon_send(), self::svg_kses() ); ?></button></div>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	private static function inline_style( array $w, bool $floating ): string {
		$position = '';
		if ( $floating ) {
			if ( 'bottom-left' === $w['position'] ) {
				$position = 'left:24px;right:auto;bottom:24px;';
			} elseif ( 'bottom-center' === $w['position'] ) {
				$position = 'left:50%;right:auto;bottom:24px;transform:translateX(-50%);';
			} elseif ( 'custom' === $w['position'] ) {
				$x = $w['custom_x'] ?: '24';
				$y = $w['custom_y'] ?: '24';
				$position = 'right:' . absint( $x ) . 'px;bottom:' . absint( $y ) . 'px;';
			} else {
				$position = 'right:24px;bottom:24px;';
			}
		}
		$font_family = in_array( $w['font_family'], array( 'inherit', 'Inter', 'system-ui', 'Georgia', 'monospace' ), true ) ? $w['font_family'] : 'inherit';
		return '#apiras-root{--apiras-bubble:' . sanitize_hex_color( $w['bubble_color'] ) . ';--apiras-window-bg:' . sanitize_hex_color( $w['window_bg'] ) . ';--apiras-header-bg:' . sanitize_hex_color( $w['header_bg'] ) . ';--apiras-header-text:' . sanitize_hex_color( $w['header_text_color'] ) . ';--apiras-user-bg:' . sanitize_hex_color( $w['user_msg_bg'] ) . ';--apiras-user-text:' . sanitize_hex_color( $w['user_msg_color'] ) . ';--apiras-bot-bg:' . sanitize_hex_color( $w['bot_msg_bg'] ) . ';--apiras-bot-text:' . sanitize_hex_color( $w['bot_msg_color'] ) . ';--apiras-font-size:' . absint( $w['font_size'] ) . 'px;--apiras-font-family:' . $font_family . ';--apiras-radius:' . absint( $w['border_radius'] ) . 'px;--apiras-width:' . absint( $w['window_width'] ) . 'px;--apiras-height:' . absint( $w['window_height'] ) . 'px;--apiras-shadow:' . ( $w['shadow'] ? '0 18px 60px rgba(0,0,0,.18)' : 'none' ) . ';' . $position . '}';
	}

	private static function icon_chat(): string { return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 11.5a8.4 8.4 0 0 1-9 8.4 9 9 0 0 1-3.8-.8L3 21l1.8-4.7A8.2 8.2 0 0 1 3 11.5C3 6.8 7 3 12 3s9 3.8 9 8.5Z"/></svg>'; }
	private static function icon_x(): string { return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>'; }
	private static function icon_send(): string { return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m22 2-7 20-4-9-9-4 20-7Z"/><path d="M22 2 11 13"/></svg>'; }
	private static function svg_kses(): array { return array( 'svg' => array( 'viewBox' => true, 'aria-hidden' => true ), 'path' => array( 'd' => true ), 'img' => array( 'src' => true, 'alt' => true ) ); }
	private static function avatar_kses(): array { return array( 'img' => array( 'class' => true, 'src' => true, 'alt' => true ), 'span' => array( 'class' => true ) ); }
}
