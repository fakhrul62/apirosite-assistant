<?php
/**
 * Settings storage.
 *
 * @package APIRAS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APIRAS_Settings {
	/** Decrypted keys: only ever held in memory, never stored or sent to the browser. */
	private const PLAIN_KEYS = array( 'google_api_key', 'custom_api_key' );

	public static function defaults(): array {
		return array(
			'is_published'           => false,
			'setup_step'             => 'ai-config',
			'provider_google'        => false,
			'provider_free'          => true,
			'provider_custom'        => false,
			'google_api_key'         => '',
			'google_api_key_encrypted' => '',
			'google_api_key_last4'   => '',
			'google_model'           => 'gemini-2.5-flash',
			'custom_api_key'         => '',
			'custom_api_key_encrypted' => '',
			'custom_api_key_last4'   => '',
			'custom_api_url'         => '',
			'custom_api_model'       => '',
			'ai_model'               => 'openai-fast',
			'provider_logging'       => false,
			'language'               => 'English',
			'tone'                   => 'friendly',
			'whitelist'              => '',
			'blacklist'              => '',
			'custom_instructions'    => '',
			'system_prompt_override' => '',
			'cache_enabled'          => true,
			'cache_ttl_hours'        => 24,
			'last_crawled_at'        => '',
			'last_crawl_count'       => 0,
			'last_crawl_skipped'     => 0,
			'last_trained_at'        => '',
			'last_train_embeddings'  => 0,
			'last_train_status'      => '',
			'last_train_message'     => '',
			'shop_url'               => '',
			'show_on_mode'           => 'all',
			'show_on_ids'            => array(),
			'hide_on_ids'            => array(),
			'widget'                 => array(
				'position'           => 'bottom-right',
				'custom_x'           => '',
				'custom_y'           => '',
				'bubble_color'       => '#01356f',
				'bubble_icon'        => 'default',
				'bubble_icon_url'    => '',
				'window_bg'          => '#ffffff',
				'header_bg'          => '#01356f',
				'header_text_color'  => '#ffffff',
				'bot_name'           => 'Assistant',
				'bot_avatar_url'     => '',
				'user_msg_bg'        => '#0092f0',
				'user_msg_color'     => '#ffffff',
				'bot_msg_bg'         => '#eaf5ff',
				'bot_msg_color'      => '#01356f',
				'font_size'          => '14',
				'font_family'        => 'inherit',
				'border_radius'      => '12',
				'shadow'             => true,
				'window_width'       => '360',
				'window_height'      => '520',
				'welcome_message'    => 'Hi! How can I help you today?',
				'input_placeholder'  => 'Type a message...',
				'shortcode_mode'     => false,
				'show_powered_by'    => false,
			),
		);
	}

	public static function get(): array {
		$raw      = get_option( APIRAS_OPTION, '' );
		$decoded  = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : array();
		$settings = is_array( $decoded ) ? $decoded : array();
		unset( $settings['api_key'], $settings['ollama_url'] );
		$settings = self::merge_defaults( $settings, self::defaults() );
		$settings['google_api_key'] = self::decrypt_api_key( (string) $settings['google_api_key_encrypted'] );
		// APIRAS_GOOGLE_API_KEY constant in wp-config.php takes highest priority
		if ( defined( 'APIRAS_GOOGLE_API_KEY' ) && '' !== APIRAS_GOOGLE_API_KEY ) {
			$settings['google_api_key'] = APIRAS_GOOGLE_API_KEY;
		}
		$settings['custom_api_key'] = self::decrypt_api_key( (string) $settings['custom_api_key_encrypted'] );
		return $settings;
	}

	public static function get_for_admin(): array {
		$settings = self::get();
		$settings['google_api_key_masked'] = self::masked_api_key( (string) $settings['google_api_key_last4'] );
		$settings['custom_api_key_masked'] = self::masked_api_key( (string) $settings['custom_api_key_last4'] );
		unset( $settings['google_api_key_encrypted'], $settings['custom_api_key_encrypted'] );
		return self::without_plain_keys( $settings );
	}

	public static function get_public_safe(): array {
		$settings = self::get_for_admin();
		unset( $settings['google_api_key'], $settings['google_api_key_masked'], $settings['google_api_key_last4'], $settings['custom_api_key'], $settings['custom_api_key_last4'] );
		return $settings;
	}

	public static function ensure_defaults(): void {
		if ( false === get_option( APIRAS_OPTION, false ) ) {
			add_option( APIRAS_OPTION, wp_json_encode( self::defaults() ), '', false );
			return;
		}

		$raw     = get_option( APIRAS_OPTION, '' );
		$decoded = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : array();
		if ( is_array( $decoded ) ) {
			$changed = false;
			if ( isset( $decoded['api_key'] ) || isset( $decoded['ollama_url'] ) ) {
				unset( $decoded['api_key'], $decoded['ollama_url'] );
				$changed = true;
			}
			// Versions up to 1.0.5 left the readable key next to the encrypted one.
			foreach ( self::PLAIN_KEYS as $name ) {
				if ( empty( $decoded[ $name ] ) ) {
					continue;
				}
				if ( empty( $decoded[ $name . '_encrypted' ] ) ) {
					$plain = sanitize_text_field( (string) $decoded[ $name ] );
					$decoded[ $name . '_encrypted' ] = self::encrypt_api_key( $plain );
					$decoded[ $name . '_last4' ]     = substr( $plain, -4 );
				}
				$decoded[ $name ] = '';
				$changed = true;
			}
			if ( $changed ) {
				$decoded['ai_model']    = ! empty( $decoded['ai_model'] ) ? sanitize_text_field( (string) $decoded['ai_model'] ) : 'openai-fast';
				update_option( APIRAS_OPTION, wp_json_encode( self::merge_defaults( $decoded, self::defaults() ) ), false );
			}
		}
	}

	public static function save( array $settings ): array {
		$clean = self::sanitize( $settings );
		update_option( APIRAS_OPTION, wp_json_encode( self::without_plain_keys( $clean ) ), false );
		return $clean;
	}

	public static function sanitize( array $input ): array {
		$current = self::get();
		$merged  = self::merge_defaults( $input, $current );

		unset( $merged['api_key'], $merged['ollama_url'] );
		
		$merged['is_published']           = (bool) $merged['is_published'];
		$merged['setup_step']             = in_array( $merged['setup_step'], array( 'ai-config', 'knowledge', 'widget', 'placement', 'published' ), true ) ? $merged['setup_step'] : 'ai-config';
		$merged['provider_free']          = (bool) $merged['provider_free'];
		$merged['provider_custom']        = (bool) $merged['provider_custom'];
		// At least one provider must be enabled — auto-enable free if none are
		if ( ! $merged['provider_google'] && ! $merged['provider_free'] && ! $merged['provider_custom'] ) {
			$merged['provider_free'] = true;
		}
		$merged['ai_model']               = sanitize_text_field( (string) $merged['ai_model'] );
		$new_google_key = isset( $input['google_api_key'] ) ? trim( sanitize_text_field( (string) $input['google_api_key'] ) ) : '';
		if ( '' !== $new_google_key ) {
			$merged['google_api_key_encrypted'] = self::encrypt_api_key( $new_google_key );
			$merged['google_api_key_last4']     = substr( $new_google_key, -4 );
		} else {
			$current_google_key       = (string) ( $current['google_api_key'] ?? '' );
			$merged['google_api_key_encrypted'] = ! empty( $current['google_api_key_encrypted'] ) ? (string) $current['google_api_key_encrypted'] : self::encrypt_api_key( $current_google_key );
			$merged['google_api_key_last4']     = ! empty( $current['google_api_key_last4'] ) ? (string) $current['google_api_key_last4'] : ( '' !== $current_google_key ? substr( $current_google_key, -4 ) : '' );
		}
		$merged['google_api_key'] = self::decrypt_api_key( (string) $merged['google_api_key_encrypted'] );
		$merged['google_model'] = '' !== (string) $merged['google_model'] ? sanitize_text_field( (string) $merged['google_model'] ) : 'gemini-2.5-flash';
		$new_custom_key = isset( $input['custom_api_key'] ) ? trim( sanitize_text_field( (string) $input['custom_api_key'] ) ) : '';
		if ( '' !== $new_custom_key ) {
			$merged['custom_api_key_encrypted'] = self::encrypt_api_key( $new_custom_key );
			$merged['custom_api_key_last4']     = substr( $new_custom_key, -4 );
		} else {
			$current_custom_key = (string) ( $current['custom_api_key'] ?? '' );
			$merged['custom_api_key_encrypted'] = ! empty( $current['custom_api_key_encrypted'] ) ? (string) $current['custom_api_key_encrypted'] : self::encrypt_api_key( $current_custom_key );
			$merged['custom_api_key_last4']     = ! empty( $current['custom_api_key_last4'] ) ? (string) $current['custom_api_key_last4'] : ( '' !== $current_custom_key ? substr( $current_custom_key, -4 ) : '' );
		}
		$merged['custom_api_key'] = self::decrypt_api_key( (string) $merged['custom_api_key_encrypted'] );
		$merged['custom_api_url'] = '' !== (string) $merged['custom_api_url'] ? esc_url_raw( (string) $merged['custom_api_url'] ) : '';
		$merged['custom_api_model'] = '' !== (string) $merged['custom_api_model'] ? sanitize_text_field( (string) $merged['custom_api_model'] ) : '';
		$merged['language']               = sanitize_text_field( (string) $merged['language'] );
		$merged['tone']                   = in_array( $merged['tone'], array( 'friendly', 'professional', 'formal', 'concise' ), true ) ? $merged['tone'] : 'friendly';
		$merged['whitelist']              = sanitize_textarea_field( (string) $merged['whitelist'] );
		$merged['blacklist']              = sanitize_textarea_field( (string) $merged['blacklist'] );
		$merged['custom_instructions']    = sanitize_textarea_field( (string) $merged['custom_instructions'] );
		$merged['system_prompt_override'] = sanitize_textarea_field( (string) $merged['system_prompt_override'] );
		$merged['cache_enabled']          = (bool) $merged['cache_enabled'];
		$merged['cache_ttl_hours']        = max( 1, absint( $merged['cache_ttl_hours'] ) );
		$merged['provider_logging']       = (bool) $merged['provider_logging'];
		$merged['shop_url']               = esc_url_raw( (string) $merged['shop_url'] );
		$merged['show_on_mode']           = 'specific' === $merged['show_on_mode'] ? 'specific' : 'all';
		$merged['show_on_ids']            = array_values( array_filter( array_map( 'absint', (array) $merged['show_on_ids'] ) ) );
		$merged['hide_on_ids']            = array_values( array_filter( array_map( 'absint', (array) $merged['hide_on_ids'] ) ) );

		$w = $merged['widget'];
		$w['position']          = in_array( $w['position'], array( 'bottom-right', 'bottom-left', 'bottom-center', 'custom' ), true ) ? $w['position'] : 'bottom-right';
		$w['custom_x']          = self::clean_number_string( $w['custom_x'] );
		$w['custom_y']          = self::clean_number_string( $w['custom_y'] );
		$w['bubble_color']      = sanitize_hex_color( $w['bubble_color'] ) ?: '#01356f';
		$w['bubble_icon']       = 'custom' === $w['bubble_icon'] ? 'custom' : 'default';
		$w['bubble_icon_url']   = esc_url_raw( (string) $w['bubble_icon_url'] );
		$w['window_bg']         = sanitize_hex_color( $w['window_bg'] ) ?: '#ffffff';
		$w['header_bg']         = sanitize_hex_color( $w['header_bg'] ) ?: '#01356f';
		$w['header_text_color'] = sanitize_hex_color( $w['header_text_color'] ) ?: '#ffffff';
		$w['bot_name']          = sanitize_text_field( (string) $w['bot_name'] );
		$w['bot_avatar_url']    = esc_url_raw( (string) $w['bot_avatar_url'] );
		$w['user_msg_bg']       = sanitize_hex_color( $w['user_msg_bg'] ) ?: '#0092f0';
		$w['user_msg_color']    = sanitize_hex_color( $w['user_msg_color'] ) ?: '#ffffff';
		$w['bot_msg_bg']        = sanitize_hex_color( $w['bot_msg_bg'] ) ?: '#eaf5ff';
		$w['bot_msg_color']     = sanitize_hex_color( $w['bot_msg_color'] ) ?: '#01356f';
		$w['font_size']         = (string) min( 24, max( 11, absint( $w['font_size'] ) ) );
		$w['font_family']       = in_array( $w['font_family'], array( 'inherit', 'Inter', 'system-ui', 'Georgia', 'monospace' ), true ) ? $w['font_family'] : 'inherit';
		$w['border_radius']     = (string) min( 32, max( 0, absint( $w['border_radius'] ) ) );
		$w['shadow']            = (bool) $w['shadow'];
		$w['window_width']      = (string) min( 640, max( 280, absint( $w['window_width'] ) ) );
		$w['window_height']     = (string) min( 760, max( 360, absint( $w['window_height'] ) ) );
		$w['welcome_message']   = sanitize_text_field( (string) $w['welcome_message'] );
		$w['input_placeholder'] = sanitize_text_field( (string) $w['input_placeholder'] );
		$w['shortcode_mode']    = (bool) $w['shortcode_mode'];
		$w['show_powered_by']   = (bool) $w['show_powered_by'];

		$merged['widget'] = $w;
		return $merged;
	}

	public static function response_safe( array $settings ): array {
		$settings['google_api_key_masked'] = self::masked_api_key( (string) ( $settings['google_api_key_last4'] ?? '' ) );
		$settings['custom_api_key_masked'] = self::masked_api_key( (string) ( $settings['custom_api_key_last4'] ?? '' ) );
		unset( $settings['google_api_key_encrypted'], $settings['custom_api_key_encrypted'] );
		return self::without_plain_keys( $settings );
	}

	private static function without_plain_keys( array $settings ): array {
		foreach ( self::PLAIN_KEYS as $name ) {
			$settings[ $name ] = '';
		}
		return $settings;
	}

	private static function clean_number_string( mixed $value ): string {
		if ( '' === $value || null === $value ) {
			return '';
		}
		return (string) absint( $value );
	}

	private static function encryption_key(): string {
		return hash( 'sha256', wp_salt( 'auth' ) . wp_salt( 'secure_auth' ), true );
	}

	private static function encrypt_api_key( string $value ): string {
		if ( '' === $value ) {
			return '';
		}
		if ( function_exists( 'openssl_encrypt' ) ) {
			$iv = random_bytes( 16 );
			$ciphertext = openssl_encrypt( $value, 'aes-256-cbc', self::encryption_key(), OPENSSL_RAW_DATA, $iv );
			if ( false !== $ciphertext ) {
				return 'enc:' . base64_encode( $iv . $ciphertext );
			}
		}
		return 'b64:' . base64_encode( $value );
	}

	private static function decrypt_api_key( string $value ): string {
		if ( '' === $value ) {
			return '';
		}
		if ( str_starts_with( $value, 'enc:' ) && function_exists( 'openssl_decrypt' ) ) {
			$raw = base64_decode( substr( $value, 4 ), true );
			if ( is_string( $raw ) && strlen( $raw ) > 16 ) {
				$iv = substr( $raw, 0, 16 );
				$ciphertext = substr( $raw, 16 );
				$plain = openssl_decrypt( $ciphertext, 'aes-256-cbc', self::encryption_key(), OPENSSL_RAW_DATA, $iv );
				return is_string( $plain ) ? $plain : '';
			}
		}
		if ( str_starts_with( $value, 'b64:' ) ) {
			$plain = base64_decode( substr( $value, 4 ), true );
			return is_string( $plain ) ? $plain : '';
		}
		return $value;
	}

	private static function masked_api_key( string $last4 ): string {
		return '' === $last4 ? '' : '********' . $last4;
	}

	private static function merge_defaults( array $settings, array $defaults ): array {
		foreach ( $defaults as $key => $value ) {
			if ( is_array( $value ) ) {
				$settings[ $key ] = self::merge_defaults( isset( $settings[ $key ] ) && is_array( $settings[ $key ] ) ? $settings[ $key ] : array(), $value );
			} elseif ( ! array_key_exists( $key, $settings ) ) {
				$settings[ $key ] = $value;
			}
		}
		return $settings;
	}

	public static function update_status( array $status ): void {
		$raw     = get_option( APIRAS_OPTION, '' );
		$decoded = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : array();
		$current = is_array( $decoded ) ? $decoded : array();
		foreach ( $status as $key => $value ) {
			$current[ $key ] = $value;
		}
		update_option( APIRAS_OPTION, wp_json_encode( $current ), false );
	}

	public static function is_step_complete( string $step ): bool {
		$settings = self::get();
		switch ( $step ) {
			case 'ai-config':
				$has_google  = ! empty( $settings['provider_google'] ) && ! empty( $settings['google_api_key'] );
				$has_custom  = ! empty( $settings['provider_custom'] ) && ! empty( $settings['custom_api_key'] ) && ! empty( $settings['custom_api_url'] );
				$has_free    = ! empty( $settings['provider_free'] );
				return $has_google || $has_custom || $has_free;
			case 'knowledge':
				global $wpdb;
				$table = APIRAS_Knowledge::table();
				$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE is_stale = 0 AND type != 'summary'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				return $count > 0;
			case 'widget':
				$w = $settings['widget'];
				return ! empty( $w['bot_name'] );
			case 'placement':
				return true;
			default:
				return false;
		}
	}

	/** Services that receive visitor messages with the current settings, in the order they are tried. */
	public static function active_services(): array {
		$settings = self::get();
		$services = array();
		if ( ! empty( $settings['provider_custom'] ) && ! empty( $settings['custom_api_key'] ) && ! empty( $settings['custom_api_url'] ) ) {
			$services[] = (string) wp_parse_url( $settings['custom_api_url'], PHP_URL_HOST );
		}
		if ( ! empty( $settings['provider_google'] ) && ! empty( $settings['google_api_key'] ) ) {
			$services[] = 'Google Gemini';
		}
		if ( ! empty( $settings['provider_free'] ) ) {
			array_push( $services, 'Pollinations.AI', 'OVHcloud AI Endpoints' );
		}
		return $services;
	}

	public static function active_provider_label(): string {
		$settings = self::get();
		if ( ! empty( $settings['provider_google'] ) && ! empty( $settings['google_api_key'] ) ) {
			return __( 'Connected via Gemini.', 'apirosite-assistant' );
		}
		if ( ! empty( $settings['provider_custom'] ) && ! empty( $settings['custom_api_key'] ) && ! empty( $settings['custom_api_url'] ) ) {
			return __( 'Connected via Custom API.', 'apirosite-assistant' );
		}
		if ( ! empty( $settings['provider_free'] ) ) {
			return __( 'Using the free built-in provider.', 'apirosite-assistant' );
		}
		return __( 'Connect your AI provider and test the connection.', 'apirosite-assistant' );
	}

	public static function get_next_step(): string {
		$steps = array( 'ai-config', 'knowledge', 'widget', 'placement' );
		foreach ( $steps as $step ) {
			if ( ! self::is_step_complete( $step ) ) {
				return $step;
			}
		}
		return 'published';
	}

	public static function get_setup_progress(): array {
		$steps = array( 'ai-config', 'knowledge', 'widget', 'placement' );
		$progress = array();
		foreach ( $steps as $step ) {
			$progress[ $step ] = self::is_step_complete( $step );
		}
		$settings = self::get();
		return array(
			'steps'        => $progress,
			'current_step' => $settings['setup_step'],
			'is_published' => $settings['is_published'],
			'can_publish'  => self::is_step_complete( 'ai-config' ) && self::is_step_complete( 'knowledge' ) && self::is_step_complete( 'widget' ),
		);
	}
}
