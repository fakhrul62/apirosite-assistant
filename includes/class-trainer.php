<?php
/**
 * Site training orchestration.
 *
 * @package APIRAS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APIRAS_Trainer {
	public static function stream_train(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			status_header( 403 );
			exit;
		}

		$nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			status_header( 403 );
			exit;
		}

		if ( get_transient( 'apiras_train_lock' ) ) {
			status_header( 409 );
			nocache_headers();
			header( 'Content-Type: text/event-stream; charset=' . get_option( 'blog_charset' ) );
			self::send_event( array( 'status' => 'error', 'message' => __( 'Training is already running. Please wait for it to finish.', 'apirosite-assistant' ), 'progress' => 100 ) );
			exit;
		}
		set_transient( 'apiras_train_lock', 1, 5 * MINUTE_IN_SECONDS );
		register_shutdown_function( static function () {
			delete_transient( 'apiras_train_lock' );
		} );

		nocache_headers();
		header( 'Content-Type: text/event-stream; charset=' . get_option( 'blog_charset' ) );
		header( 'X-Accel-Buffering: no' );

		$settings = APIRAS_Settings::get();
		$rows     = APIRAS_Knowledge::rows_for_training();
		if ( empty( $rows ) ) {
			$message = __( 'No knowledge content found. Run a crawl or add custom knowledge first.', 'apirosite-assistant' );
			self::persist_status( 'error', $message );
			self::send_event( array( 'status' => 'error', 'message' => $message, 'progress' => 100 ) );
			exit;
		}

		self::send_event( array( 'status' => 'started', 'message' => __( 'Training started.', 'apirosite-assistant' ), 'progress' => 0 ) );
		$knowledge_text = self::training_text( $rows );
		self::send_event( array( 'status' => 'summary_started', 'message' => __( 'Creating site summary.', 'apirosite-assistant' ), 'progress' => 10 ) );

		$summary = self::generate_summary( $settings, $knowledge_text );
		if ( is_wp_error( $summary ) ) {
			self::persist_status( 'error', $summary->get_error_message() );
			self::send_event( array( 'status' => 'error', 'message' => $summary->get_error_message(), 'progress' => 100 ) );
			exit;
		}
		$summary_id = APIRAS_Knowledge::upsert_summary( $summary );
		self::send_event( array( 'status' => 'summary_complete', 'message' => __( 'Site summary saved to the knowledge base.', 'apirosite-assistant' ), 'summary_id' => $summary_id, 'progress' => 35 ) );

		if ( empty( $settings['google_api_key'] ) && empty( $settings['custom_api_key'] ) ) {
			$complete_message = __( 'Training complete. Summary is now part of chat context.', 'apirosite-assistant' );
			self::persist_status( 'complete', $complete_message, 0 );
			self::send_event( array( 'status' => 'embeddings_skipped', 'message' => __( 'Embeddings require an AI provider key (Gemini or Custom API).', 'apirosite-assistant' ), 'progress' => 100 ) );
			self::send_event( array( 'status' => 'complete', 'message' => $complete_message, 'summary_id' => $summary_id, 'embeddings' => 0, 'progress' => 100 ) );
			exit;
		}

		$embedding_items = array();
		$embedding_error = null;
		$training_rows   = APIRAS_Knowledge::rows_for_training();
		$chunks          = self::chunks_from_rows( $training_rows );
		$total           = max( 1, count( $chunks ) );
		$done            = 0;
		self::send_event( array( 'status' => 'embeddings_started', 'message' => __( 'Creating semantic search embeddings.', 'apirosite-assistant' ), 'total' => $total, 'progress' => 40 ) );

		foreach ( $chunks as $chunk ) {
			$done++;
			$vector = APIRAS_AI_Provider::embedding_from_settings( $settings, $chunk['text'] );
			if ( is_wp_error( $vector ) ) {
				$embedding_error = $vector;
				if ( ! empty( $settings['provider_logging'] ) ) {
					error_log( sprintf( 'Apiro Assistant embedding failure: %s', $vector->get_error_message() ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				}
				$embedding_items = array();
				break;
			}
			$embedding_items[] = array(
				'knowledge_id' => $chunk['knowledge_id'],
				'chunk_text'   => $chunk['text'],
				'vector'       => $vector,
			);
		}

		$stored = 0;
		if ( empty( $embedding_items ) ) {
			$skip_message = $embedding_error
				? sprintf(
					/* translators: %s: underlying error message from the AI provider. */
					__( 'Semantic search not available: %s. Using keyword matching instead.', 'apirosite-assistant' ),
					$embedding_error->get_error_message()
				)
				: __( 'Semantic search not available for this API key. Using keyword matching instead.', 'apirosite-assistant' );
			self::send_event( array( 'status' => 'embeddings_skipped', 'message' => $skip_message, 'progress' => 100 ) );
		} else {
			$stored = APIRAS_Knowledge::replace_embeddings( $embedding_items );
			self::send_event( array( 'status' => 'embeddings_complete', 'message' => sprintf( __( '%d semantic chunks indexed.', 'apirosite-assistant' ), $stored ), 'progress' => 100 ) );
		}
		$final_message = __( 'Training complete.', 'apirosite-assistant' );
		self::persist_status( 'complete', $final_message, $stored );
		self::send_event( array( 'status' => 'complete', 'message' => $final_message, 'summary_id' => $summary_id, 'embeddings' => $stored, 'progress' => 100 ) );
		exit;
	}

	private static function persist_status( string $status, string $message, int $embeddings = 0 ): void {
		$data = array(
			'last_train_status'  => $status,
			'last_train_message' => $message,
		);
		if ( 'complete' === $status ) {
			$data['last_trained_at']       = current_time( 'mysql' );
			$data['last_train_embeddings'] = $embeddings;
		}
		APIRAS_Settings::update_status( $data );
	}

	private static function generate_summary( array $settings, string $knowledge_text ) {
		$prompt = 'You summarize WordPress site knowledge for a chatbot. Write as the site owner using "we" and "our".';
		$message = "Summarize this site's purpose, services, products, and key facts in 500 words or less. Use only the supplied content. Avoid invented details.\n\n" . self::limit_text( $knowledge_text, 24000 );
		$result = APIRAS_AI_Provider::generate_from_settings(
			$settings,
			$prompt,
			array(
				array(
					'role'  => 'user',
					'parts' => array( array( 'text' => $message ) ),
				),
			),
			''
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$result = trim( wp_strip_all_tags( (string) $result ) );
		if ( '' === $result || str_contains( strtolower( $result ), 'free ai service is busy' ) ) {
			return new WP_Error( 'apiras_summary_failed', __( 'Could not generate a useful site summary. Check the AI provider connection and try again.', 'apirosite-assistant' ) );
		}
		return $result;
	}

	private static function training_text( array $rows ): string {
		$parts = array();
		foreach ( $rows as $row ) {
			$parts[] = trim( (string) $row['title'] . "\n" . (string) $row['content'] );
		}
		return implode( "\n\n---\n\n", array_filter( $parts ) );
	}

	private static function chunks_from_rows( array $rows ): array {
		$chunks = array();
		foreach ( $rows as $row ) {
			$text = trim( (string) $row['title'] . "\n" . (string) $row['content'] );
			foreach ( self::chunk_text( $text, 500 ) as $chunk ) {
				$chunks[] = array(
					'knowledge_id' => absint( $row['id'] ),
					'text'         => $chunk,
				);
			}
		}
		return $chunks;
	}

	private static function chunk_text( string $text, int $size ): array {
		$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $text ) ) );
		if ( '' === $text ) {
			return array();
		}
		$chunks = array();
		$length = strlen( $text );
		for ( $offset = 0; $offset < $length; $offset += $size ) {
			$chunk = trim( substr( $text, $offset, $size ) );
			if ( strlen( $chunk ) >= 40 ) {
				$chunks[] = $chunk;
			}
		}
		return $chunks;
	}

	private static function limit_text( string $text, int $limit ): string {
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $limit ) : substr( $text, 0, $limit );
	}

	private static function send_event( array $data ): void {
		echo 'data: ' . wp_json_encode( $data ) . "\n\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( function_exists( 'ob_flush' ) ) {
			ob_flush();
		}
		flush();
	}
}
