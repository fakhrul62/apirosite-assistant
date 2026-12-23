<?php
/**
 * REST API routes.
 *
 * @package APIRAS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APIRAS_REST_API {
	public static function register_routes(): void {
		register_rest_route( 'apiras/v1', '/crawl/start', array( 'methods' => 'POST', 'callback' => array( 'APIRAS_Crawler', 'stream_crawl' ), 'permission_callback' => array( __CLASS__, 'can_manage' ) ) );
		register_rest_route( 'apiras/v1', '/train/start', array( 'methods' => 'POST', 'callback' => array( 'APIRAS_Trainer', 'stream_train' ), 'permission_callback' => array( __CLASS__, 'can_manage' ) ) );
		register_rest_route( 'apiras/v1', '/knowledge', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'get_knowledge' ), 'permission_callback' => array( __CLASS__, 'can_manage' ) ) );
		register_rest_route( 'apiras/v1', '/knowledge/status', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'get_knowledge_status' ), 'permission_callback' => array( __CLASS__, 'can_manage' ) ) );
		register_rest_route( 'apiras/v1', '/knowledge', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'add_knowledge' ), 'permission_callback' => array( __CLASS__, 'can_manage' ) ) );
		register_rest_route( 'apiras/v1', '/knowledge/bulk', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'bulk_add_knowledge' ), 'permission_callback' => array( __CLASS__, 'can_manage' ) ) );
		register_rest_route( 'apiras/v1', '/knowledge/(?P<id>\d+)', array( 'methods' => 'PUT', 'callback' => array( __CLASS__, 'update_knowledge' ), 'permission_callback' => array( __CLASS__, 'can_manage' ) ) );
		register_rest_route( 'apiras/v1', '/knowledge/(?P<id>\d+)', array( 'methods' => 'DELETE', 'callback' => array( __CLASS__, 'delete_knowledge' ), 'permission_callback' => array( __CLASS__, 'can_manage' ) ) );
		register_rest_route( 'apiras/v1', '/knowledge/(?P<id>\d+)/resync', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'resync_knowledge' ), 'permission_callback' => array( __CLASS__, 'can_manage' ) ) );
		register_rest_route( 'apiras/v1', '/settings', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'get_settings' ), 'permission_callback' => array( __CLASS__, 'can_manage' ) ) );
		register_rest_route( 'apiras/v1', '/settings', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'save_settings' ), 'permission_callback' => array( __CLASS__, 'can_manage' ) ) );
		register_rest_route( 'apiras/v1', '/publish', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'publish_widget' ), 'permission_callback' => array( __CLASS__, 'can_manage' ) ) );
		register_rest_route( 'apiras/v1', '/setup-progress', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'get_setup_progress' ), 'permission_callback' => array( __CLASS__, 'can_manage' ) ) );
		register_rest_route( 'apiras/v1', '/test-fallbacks', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'test_fallbacks' ), 'permission_callback' => array( __CLASS__, 'can_manage' ) ) );
		register_rest_route( 'apiras/v1', '/test-key/(?P<provider>[a-z]+)', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'test_key' ), 'permission_callback' => array( __CLASS__, 'can_manage' ) ) );
		// Public by design: this endpoint accepts text only, never accepts URLs or provider endpoints, rate-limits by IP, and sends requests only to fixed provider URLs.
		register_rest_route( 'apiras/v1', '/chat', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'chat' ), 'permission_callback' => '__return_true' ) );
	}

	public static function can_manage( WP_REST_Request $request ): bool {
		$nonce = $request->get_header( 'X-WP-Nonce' );
		return current_user_can( 'manage_options' ) && wp_verify_nonce( $nonce, 'wp_rest' );
	}

	public static function get_knowledge( WP_REST_Request $request ): WP_REST_Response {
		return rest_ensure_response( APIRAS_Knowledge::list( max( 1, absint( $request['page'] ?: 1 ) ), min( 100, max( 1, absint( $request['per_page'] ?: 20 ) ) ) ) );
	}

	public static function get_knowledge_status(): WP_REST_Response {
		$settings = APIRAS_Settings::get_for_admin();
		return rest_ensure_response(
			array(
				'last_crawled_at'       => $settings['last_crawled_at'],
				'last_crawl_count'      => (int) $settings['last_crawl_count'],
				'last_crawl_skipped'    => (int) $settings['last_crawl_skipped'],
				'last_trained_at'       => $settings['last_trained_at'],
				'last_train_embeddings' => (int) $settings['last_train_embeddings'],
				'last_train_status'     => $settings['last_train_status'],
				'last_train_message'    => $settings['last_train_message'],
				'indexed_count'         => APIRAS_Knowledge::indexed_count(),
				'stale_count'           => APIRAS_Knowledge::stale_count(),
			)
		);
	}

	public static function add_knowledge( WP_REST_Request $request ) {
		$title   = sanitize_text_field( (string) $request->get_param( 'title' ) );
		$content = wp_kses_post( (string) $request->get_param( 'content' ) );
		if ( ! APIRAS_Knowledge::add_custom( $title, $content ) ) {
			return new WP_Error( 'create_failed', __( 'Could not add knowledge item.', 'apirosite-assistant' ), array( 'status' => 400 ) );
		}
		return rest_ensure_response( array( 'success' => true ) );
	}

	public static function bulk_add_knowledge( WP_REST_Request $request ) {
		$items = $request->get_param( 'items' );
		if ( ! is_array( $items ) || empty( $items ) ) {
			return new WP_Error( 'invalid_items', __( 'Items must be a non-empty array.', 'apirosite-assistant' ), array( 'status' => 400 ) );
		}
		$added  = 0;
		$failed = 0;
		foreach ( $items as $item ) {
			$title   = isset( $item['title'] ) ? sanitize_text_field( (string) $item['title'] ) : '';
			$content = isset( $item['content'] ) ? wp_kses_post( (string) $item['content'] ) : '';
			if ( '' === $title || '' === $content ) {
				$failed++;
				continue;
			}
			if ( APIRAS_Knowledge::add_custom( $title, $content ) ) {
				$added++;
			} else {
				$failed++;
			}
		}
		return rest_ensure_response( array( 'success' => true, 'added' => $added, 'failed' => $failed ) );
	}

	public static function update_knowledge( WP_REST_Request $request ) {
		$id      = absint( $request['id'] );
		$content = wp_kses_post( (string) $request->get_param( 'content' ) );
		if ( ! APIRAS_Knowledge::update_content( $id, $content ) ) {
			return new WP_Error( 'update_failed', __( 'Could not update knowledge item.', 'apirosite-assistant' ), array( 'status' => 500 ) );
		}
		return rest_ensure_response( array( 'success' => true, 'item' => APIRAS_Knowledge::get( $id ) ) );
	}

	public static function delete_knowledge( WP_REST_Request $request ) {
		if ( ! APIRAS_Knowledge::delete( absint( $request['id'] ) ) ) {
			return new WP_Error( 'delete_failed', __( 'Could not delete knowledge item.', 'apirosite-assistant' ), array( 'status' => 500 ) );
		}
		return rest_ensure_response( array( 'success' => true ) );
	}

	public static function resync_knowledge( WP_REST_Request $request ) {
		$item = APIRAS_Knowledge::get( absint( $request['id'] ) );
		if ( ! $item ) {
			return new WP_Error( 'not_found', __( 'Knowledge item not found.', 'apirosite-assistant' ), array( 'status' => 404 ) );
		}
		$post = get_post( $item['object_id'] );
		if ( ! $post || 'publish' !== $post->post_status ) {
			return new WP_Error( 'source_missing', __( 'Original content is no longer published.', 'apirosite-assistant' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( APIRAS_Crawler::crawl_post( $post ) );
	}

	public static function get_settings(): WP_REST_Response {
		$settings = APIRAS_Settings::get_for_admin();
		$settings['system_prompt_preview'] = APIRAS_Prompt_Builder::preview( $settings );
		return rest_ensure_response( $settings );
	}

	public static function save_settings( WP_REST_Request $request ): WP_REST_Response {
		$payload  = json_decode( $request->get_body(), true );
		$settings = APIRAS_Settings::save( is_array( $payload ) ? $payload : array() );
		$safe_settings = APIRAS_Settings::response_safe( $settings );
		$safe_settings['system_prompt_preview'] = APIRAS_Prompt_Builder::preview( $settings );
		return rest_ensure_response( array( 'success' => true, 'settings' => $safe_settings ) );
	}

	public static function publish_widget( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$payload   = json_decode( $request->get_body(), true );
		$published = isset( $payload['published'] ) ? (bool) $payload['published'] : true;
		if ( $published && ! APIRAS_Settings::get_setup_progress()['can_publish'] ) {
			return new WP_Error( 'cannot_publish', __( 'Complete all setup steps before publishing.', 'apirosite-assistant' ), array( 'status' => 400 ) );
		}
		$current = APIRAS_Settings::get();
		$current['is_published'] = $published;
		$current['setup_step']   = $published ? 'published' : APIRAS_Settings::get_next_step();
		APIRAS_Settings::save( $current );
		return rest_ensure_response( array( 'success' => true, 'published' => $published, 'progress' => APIRAS_Settings::get_setup_progress() ) );
	}

	public static function get_setup_progress(): WP_REST_Response {
		return rest_ensure_response( APIRAS_Settings::get_setup_progress() );
	}

	public static function test_key( WP_REST_Request $request ) {
		$provider = $request->get_param( 'provider' );
		if ( ! in_array( $provider, array( 'google', 'custom' ), true ) ) {
			return new WP_Error( 'apiras_invalid_provider', __( 'Invalid provider. Must be "google" or "custom".', 'apirosite-assistant' ), array( 'status' => 400 ) );
		}
		$payload  = json_decode( $request->get_body(), true );
		$current  = APIRAS_Settings::get();
		$settings = is_array( $payload ) ? APIRAS_Settings::sanitize( array_merge( $current, $payload ) ) : $current;
		$result   = APIRAS_AI_Provider::test_key( $settings, $provider );

		if ( is_wp_error( $result ) ) {
			return new WP_Error( 'apiras_test_failed', $result->get_error_message(), array( 'status' => 400 ) );
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'message' => __( 'Connection successful!', 'apirosite-assistant' ),
			)
		);
	}

	public static function test_fallbacks( WP_REST_Request $request ) {
		$payload  = json_decode( $request->get_body(), true );
		$current  = APIRAS_Settings::get();
		$settings = is_array( $payload ) ? APIRAS_Settings::sanitize( array_merge( $current, $payload ) ) : $current;
		$result   = APIRAS_AI_Provider::test_fallbacks( $settings );
		return rest_ensure_response( array( 'success' => true, 'message' => $result ) );
	}

	public static function chat( WP_REST_Request $request ) {
		$limited = self::rate_limited();
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$payload = json_decode( $request->get_body(), true );
		$message = isset( $payload['message'] ) ? sanitize_text_field( (string) $payload['message'] ) : '';
		if ( '' === $message || strlen( $message ) > 1000 ) {
			return new WP_Error( 'invalid_message', __( 'Message must be between 1 and 1000 characters.', 'apirosite-assistant' ), array( 'status' => 400 ) );
		}

		$settings = APIRAS_Settings::get();
		$hash     = APIRAS_Cache::hash( $message );
		if ( $settings['cache_enabled'] ) {
			$cached = APIRAS_Cache::get( $hash, (int) $settings['cache_ttl_hours'] );
			if ( null !== $cached ) {
				return rest_ensure_response( array( 'response' => $cached, 'cached' => true ) );
			}
		}

		$knowledge = self::knowledge_for_message( $message );
		$prompt    = APIRAS_Prompt_Builder::build( $settings, $knowledge );
		$contents  = self::sanitize_conversation( isset( $payload['conversation'] ) && is_array( $payload['conversation'] ) ? $payload['conversation'] : array() );
		$contents[] = array( 'role' => 'user', 'parts' => array( array( 'text' => $message ) ) );

		$result = APIRAS_AI_Provider::generate_from_settings( $settings, $prompt, $contents, $knowledge );
		if ( is_wp_error( $result ) ) {
			return new WP_Error( 'apiras_ai_failed', $result->get_error_message(), array( 'status' => 500 ) );
		}

		if ( $settings['cache_enabled'] ) {
			APIRAS_Cache::set( $hash, $result );
		}
		return rest_ensure_response( array( 'response' => $result ) );
	}

	private static function sanitize_conversation( array $conversation ): array {
		$items = array_slice( $conversation, -10 );
		$out   = array();
		foreach ( $items as $item ) {
			$role = isset( $item['role'] ) && 'model' === $item['role'] ? 'model' : 'user';
			$text = isset( $item['text'] ) ? sanitize_text_field( (string) $item['text'] ) : '';
			if ( '' !== $text ) {
				$out[] = array( 'role' => $role, 'parts' => array( array( 'text' => self::limit_text( $text, 1000 ) ) ) );
			}
		}
		return $out;
	}

	private static function limit_text( string $text, int $limit ): string {
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $limit ) : substr( $text, 0, $limit );
	}

	private static function knowledge_for_message( string $message ): string {
		$settings = APIRAS_Settings::get();
		$semantic_chunks = array();
		if ( ! empty( $settings['google_api_key'] ) ) {
			$query_vector = APIRAS_AI_Provider::embedding_from_settings( $settings, $message );
			if ( ! is_wp_error( $query_vector ) ) {
				$semantic_chunks = APIRAS_Knowledge::embedding_chunks_for_query( $query_vector, 5 );
			}
		}
		if ( ! empty( $semantic_chunks ) ) {
			$chunks = $semantic_chunks;
		} elseif ( APIRAS_Knowledge::total_chars() < 32000 ) {
			$chunks = array_map( static fn( $row ) => trim( $row['title'] . "\n" . $row['content'] ), APIRAS_Knowledge::all_content() );
		} else {
			$chunks = APIRAS_Knowledge::best_chunks( $message, 5 );
		}
		return self::fit_knowledge_budget( implode( "\n\n---\n\n", array_filter( $chunks ) ), 9000 );
	}

	private static function fit_knowledge_budget( string $knowledge, int $max_tokens ): string {
		$max_chars = $max_tokens * 4;
		if ( strlen( $knowledge ) <= $max_chars ) {
			return $knowledge;
		}
		return rtrim( substr( $knowledge, 0, $max_chars ) ) . "\n\n[Knowledge truncated to fit the configured token budget.]";
	}

	private static function rate_limited() {
		$ip   = self::request_ip();
		$key  = 'apiras_rl_' . md5( $ip );
		$hits = (int) get_transient( $key );
		if ( $hits >= 20 ) {
			return new WP_Error( 'rate_limited', __( 'Too many chat requests. Please wait a minute and try again.', 'apirosite-assistant' ), array( 'status' => 429 ) );
		}
		set_transient( $key, $hits + 1, MINUTE_IN_SECONDS );
		return true;
	}

	private static function request_ip(): string {
		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$remote_addr = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
			return filter_var( $remote_addr, FILTER_VALIDATE_IP ) ? $remote_addr : 'unknown';
		}
		return 'unknown';
	}
}
