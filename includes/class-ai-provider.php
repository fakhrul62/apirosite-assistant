<?php
/**
 * Online AI provider client.
 *
 * @package APIRAS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APIRAS_AI_Provider {
	public static function generate_from_settings( array $settings, string $prompt, array $contents, string $knowledge = '' ) {
		$message = self::latest_user_message( $contents );

		// Check if any provider is enabled. Fall back to knowledge base if none are.
		$has_provider = ! empty( $settings['provider_google'] ) || ! empty( $settings['provider_free'] ) || ! empty( $settings['provider_custom'] );
		if ( ! $has_provider ) {
			return self::knowledge_fallback( $message, $knowledge );
		}

		// Wrap the dynamic prompt into the contents array for providers that support system messages
		$prompt_contents = array_merge(
			array( array( 'role' => 'system', 'parts' => array( array( 'text' => $prompt ) ) ) ),
			$contents
		);

		$first_error = null;

		// 1. Try Custom API (OpenAI-compatible, user-provided endpoint)
		if ( ! empty( $settings['provider_custom'] ) && ! empty( $settings['custom_api_key'] ) && ! empty( $settings['custom_api_url'] ) ) {
			$result = self::generate_custom( $settings, $prompt, $contents );
			if ( ! is_wp_error( $result ) ) {
				return $result;
			}
			if ( null === $first_error ) { $first_error = $result; }
			self::record_failure( 'custom', $result, $settings );
		}

		// 2. Try Google Gemini
		if ( ! empty( $settings['provider_google'] ) && ! empty( $settings['google_api_key'] ) ) {
			$result = self::generate_google( $prompt, $prompt_contents, $settings );
			if ( ! is_wp_error( $result ) ) {
				return $result;
			}
			if ( null === $first_error ) { $first_error = $result; }
			self::record_failure( 'google', $result, $settings );
		}

		// 3. Try Free fallbacks (Pollinations → OVH)
		if ( ! empty( $settings['provider_free'] ) ) {
			$result = self::generate_pollinations( $settings, $prompt, $contents );
			if ( ! is_wp_error( $result ) ) {
				return $result;
			}
			if ( null === $first_error ) { $first_error = $result; }
			self::record_failure( 'pollinations', $result, $settings );

			$result = self::generate_ovh( $prompt, $contents );
			if ( ! is_wp_error( $result ) ) {
				return $result;
			}
			if ( null === $first_error ) { $first_error = $result; }
			self::record_failure( 'ovh', $result, $settings );
		}

		// 4. If a provider was enabled but failed, return a clean error instead of raw knowledge
		if ( null !== $first_error ) {
			if ( self::is_auth_error( $first_error ) ) {
				return $first_error;
			}
			// Transient failure (rate limit, temp outage) — simple message
			return __( 'I am temporarily unavailable. Please try again in a moment.', 'apirosite-assistant' );
		}

		// 5. No provider enabled — brief response
		return __( 'Hi! How can I help you today?', 'apirosite-assistant' );
	}

	private static function is_auth_error( WP_Error $error ): bool {
		$msg = strtolower( $error->get_error_message() );
		// Auth/invalid key errors — show to user
		if ( str_contains( $msg, 'api key not found' ) ) return true;
		if ( str_contains( $msg, 'api key invalid' ) ) return true;
		if ( str_contains( $msg, 'not a valid api key' ) ) return true;
		if ( str_contains( $msg, 'api key expired' ) ) return true;
		if ( str_contains( $msg, 'access denied' ) ) return true;
		if ( str_contains( $msg, 'unauthorized' ) ) return true;
		if ( str_contains( $msg, 'forbidden' ) && ! str_contains( $msg, 'quota' ) ) return true;
		if ( str_contains( $msg, 'no such provider' ) ) return true;
		if ( str_contains( $msg, 'missing credential' ) ) return true;
		if ( str_contains( $msg, 'invalid credential' ) ) return true;
		// Everything else (rate limits, temp failures, model overloaded) → cascade
		return false;
	}

	public static function test_key( array $settings, string $provider ) {
		$prompt = 'You are a test assistant. Reply with exactly one word: OK.';
		$contents = array(
			array( 'role' => 'user', 'parts' => array( array( 'text' => 'Reply with OK.' ) ) ),
		);
		$prompt_contents = array_merge(
			array( array( 'role' => 'system', 'parts' => array( array( 'text' => $prompt ) ) ) ),
			$contents
		);

		switch ( $provider ) {
			case 'google':
				if ( empty( $settings['google_api_key'] ) ) {
					return new WP_Error( 'apiras_test_missing_key', __( 'Google API key is required for testing.', 'apirosite-assistant' ) );
				}
				return self::generate_google( $prompt, $prompt_contents, $settings, true );

			case 'custom':
				if ( empty( $settings['custom_api_key'] ) || empty( $settings['custom_api_url'] ) ) {
					return new WP_Error( 'apiras_test_missing_config', __( 'Custom API key and URL are required for testing.', 'apirosite-assistant' ) );
				}
				return self::generate_custom( $settings, $prompt, $contents, true );

			default:
				return new WP_Error( 'apiras_test_unknown', __( 'Unknown provider.', 'apirosite-assistant' ) );
		}
	}

	public static function test_fallbacks( array $settings ): string {
		$prompt = 'You are a test assistant. Reply with OK only.';
		$contents = array(
			array(
				'role'  => 'user',
				'parts' => array( array( 'text' => 'Reply with OK.' ) ),
			),
		);
		$results = array();
		$pollinations = self::generate_pollinations( $settings, $prompt, $contents, true );
		$results[] = is_wp_error( $pollinations ) ? 'Pollinations: ' . $pollinations->get_error_message() : 'Pollinations: OK';
		$ovh = self::generate_ovh( $prompt, $contents, true );
		$results[] = is_wp_error( $ovh ) ? 'OVH: ' . $ovh->get_error_message() : 'OVH: OK';
		return implode( "
", $results );
	}

	public static function embedding_from_settings( array $settings, string $text ) {
		$google_key = trim( (string) ( $settings['google_api_key'] ?? '' ) );
		if ( '' !== $google_key ) {
			$result = self::google_embedding( $google_key, $text );
			if ( ! is_wp_error( $result ) ) {
				return $result;
			}
			// Return the actual error from Google, not a generic one
			return $result;
		}
		return new WP_Error( 'apiras_embedding_missing_key', __( 'A Google Gemini API key is required for embeddings.', 'apirosite-assistant' ) );
	}

	private static function google_embedding( string $api_key, string $text ) {
		$endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/embedding-001:embedContent?key=' . rawurlencode( $api_key );

		$max_attempts = 2;
		for ( $attempt = 1; $attempt <= $max_attempts; $attempt++ ) {
			$response = wp_remote_post(
				$endpoint,
				array(
					'timeout' => 20,
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => wp_json_encode( array(
						'model' => 'models/embedding-001',
						'content' => array(
							'parts' => array( array( 'text' => self::limit_text( $text, 8000 ) ) ),
						),
					) ),
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}
			$code = (int) wp_remote_retrieve_response_code( $response );
			$body = wp_remote_retrieve_body( $response );
			$json = json_decode( $body, true );

			if ( 429 === $code && $attempt < $max_attempts ) {
				$wait = (int) wp_remote_retrieve_header( $response, 'retry-after' );
				if ( $wait < 1 || $wait > 60 ) { $wait = 30; }
				sleep( $wait );
				continue;
			}

			if ( 200 !== $code ) {
				$message = isset( $json['error']['message'] ) ? sanitize_text_field( $json['error']['message'] ) : sprintf( __( 'Google embeddings request failed with HTTP %d.', 'apirosite-assistant' ), $code );
				return new WP_Error( 'apiras_embedding_error', $message );
			}
			$vector = $json['embedding']['values'] ?? array();
			if ( ! is_array( $vector ) || empty( $vector ) ) {
				return new WP_Error( 'apiras_embedding_empty', __( 'Google returned an empty embedding.', 'apirosite-assistant' ) );
			}
			return array_values( array_map( 'floatval', $vector ) );
		}
		return new WP_Error( 'apiras_embedding_retry', __( 'Google embedding rate limit exceeded.', 'apirosite-assistant' ) );
	}

	private static function generate_pollinations( array $settings, string $prompt, array $contents, bool $force = false ) {
		if ( ! $force && self::provider_blocked( 'pollinations' ) ) {
			return new WP_Error( 'apiras_provider_blocked', __( 'Pollinations is temporarily skipped after repeated failures.', 'apirosite-assistant' ) );
		}
		return self::call_chat_completion(
			'pollinations',
			'https://text.pollinations.ai/openai',
			array( 'Content-Type' => 'application/json' ),
			! empty( $settings['ai_model'] ) ? $settings['ai_model'] : 'openai-fast',
			self::messages( $prompt, $contents ),
			700,
			0.5,
			array( 'safe' => true, 'stream' => false )
		);
	}

	private static function generate_ovh( string $prompt, array $contents, bool $force = false ) {
		if ( ! $force && self::provider_blocked( 'ovh' ) ) {
			return new WP_Error( 'apiras_provider_blocked', __( 'OVH fallback is temporarily skipped after repeated failures.', 'apirosite-assistant' ) );
		}
		return self::call_chat_completion(
			'ovh',
			'https://oai.endpoints.kepler.ai.cloud.ovh.net/v1/chat/completions',
			array( 'Content-Type' => 'application/json' ),
			'Llama-3.1-8B-Instruct',
			self::messages( $prompt, $contents ),
			700,
			0.5
		);
	}

	private static function generate_google( string $prompt, array $contents, array $settings, bool $force = false ) {
		$api_key = isset( $settings['google_api_key'] ) ? trim( (string) $settings['google_api_key'] ) : '';
		if ( '' === $api_key ) {
			return new WP_Error( 'apiras_google_missing_key', __( 'Google API key is missing.', 'apirosite-assistant' ) );
		}
		$model = ! empty( $settings['google_model'] ) ? $settings['google_model'] : 'gemini-2.5-flash';
		$endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent?key=' . rawurlencode( $api_key );

		// Build messages in Gemini format
		$system = array();
		$gemini_contents = array();
		foreach ( $contents as $content ) {
			$text = $content['parts'][0]['text'] ?? '';
			if ( '' === $text ) {
				continue;
			}
			if ( 'system' === $content['role'] ) {
				$system[] = $text;
			} else {
				$role = 'model' === $content['role'] ? 'model' : 'user';
				$gemini_contents[] = array(
					'role'  => $role,
					'parts' => array( array( 'text' => $text ) ),
				);
			}
		}

		$body = array(
			'contents'         => $gemini_contents,
			'generationConfig' => array(
				'maxOutputTokens' => 1500,
				'temperature'     => 0.3,
			),
		);

		if ( ! empty( $system ) ) {
			$body['systemInstruction'] = array(
				'parts' => array( array( 'text' => implode( "\n\n", $system ) ) ),
			);
		}

		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$json = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code ) {
			$message = isset( $json['error']['message'] ) ? sanitize_text_field( $json['error']['message'] ) : sprintf( __( 'Google Gemini request failed with HTTP %d.', 'apirosite-assistant' ), $code );
			return new WP_Error( 'apiras_google_error', $message );
		}

		$text = $json['candidates'][0]['content']['parts'][0]['text'] ?? '';
		$text = self::clean_ai_answer( (string) $text );
		return '' !== $text ? $text : new WP_Error( 'apiras_google_empty', __( 'Google Gemini returned an empty response.', 'apirosite-assistant' ) );
	}

	private static function generate_custom( array $settings, string $prompt, array $contents, bool $force = false ) {
		$api_key = isset( $settings['custom_api_key'] ) ? trim( (string) $settings['custom_api_key'] ) : '';
		$api_url = isset( $settings['custom_api_url'] ) ? trim( (string) $settings['custom_api_url'] ) : '';
		$model   = isset( $settings['custom_api_model'] ) ? trim( (string) $settings['custom_api_model'] ) : '';

		if ( '' === $api_key || '' === $api_url ) {
			return new WP_Error( 'apiras_custom_missing_config', __( 'Custom API key or URL is missing.', 'apirosite-assistant' ) );
		}

		$model = '' !== $model ? $model : 'gpt-4o-mini';

		return self::call_chat_completion(
			'custom',
			trailingslashit( $api_url ) . 'chat/completions',
			array(
				'Authorization' => 'Bearer ' . $api_key,
				'Content-Type'  => 'application/json',
			),
			$model,
			self::messages( $prompt, $contents ),
			800,
			0.3
		);
	}

	private static function messages( string $prompt, array $contents ): array {
		$messages = array( array( 'role' => 'system', 'content' => $prompt ) );
		foreach ( $contents as $content ) {
			$role = isset( $content['role'] ) && 'model' === $content['role'] ? 'assistant' : 'user';
			$text = $content['parts'][0]['text'] ?? '';
			if ( '' !== $text ) {
				$messages[] = array( 'role' => $role, 'content' => $text );
			}
		}
		return $messages;
	}

	private static function call_chat_completion( string $provider, string $endpoint, array $headers, string $model, array $messages, int $max_tokens, float $temperature, array $extra_body = array() ) {
		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 15,
				'headers' => $headers,
				'body'    => wp_json_encode(
					array_merge(
						$extra_body,
						array(
						'model'       => $model,
						'messages'    => $messages,
						'max_tokens'  => $max_tokens,
						'temperature' => $temperature,
						)
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$json = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code ) {
			$message = isset( $json['error']['message'] ) ? sanitize_text_field( $json['error']['message'] ) : sprintf( __( 'The %1$s AI request failed with HTTP %2$d.', 'apirosite-assistant' ), $provider, $code );
			return new WP_Error( 'apiras_' . sanitize_key( $provider ) . '_error', $message );
		}

		$text = $json['choices'][0]['message']['content'] ?? '';
		$text = self::clean_ai_answer( (string) $text );
		return '' !== $text ? $text : new WP_Error( 'apiras_' . sanitize_key( $provider ) . '_empty', __( 'The AI provider returned an empty response.', 'apirosite-assistant' ) );
	}

	private static function latest_user_message( array $contents ): string {
		for ( $i = count( $contents ) - 1; $i >= 0; $i-- ) {
			if ( isset( $contents[ $i ]['role'] ) && 'user' === $contents[ $i ]['role'] ) {
				return (string) ( $contents[ $i ]['parts'][0]['text'] ?? '' );
			}
		}
		return '';
	}

	private static function is_contact_question( string $message ): bool {
		$message = strtolower( $message );
		foreach ( array( 'contact', 'call', 'phone', 'number', 'email', 'address', 'location', 'reach', 'hours', 'open' ) as $term ) {
			if ( str_contains( $message, $term ) ) {
				return true;
			}
		}
		return false;
	}

	private static function is_services_question( string $message ): bool {
		$message = strtolower( $message );
		foreach ( array( 'service', 'services', 'offer', 'offers', 'provide', 'provides', 'do you do', 'what do you provide', 'what can you do', 'what does this company do', 'what does this site do' ) as $term ) {
			if ( str_contains( $message, $term ) ) {
				return true;
			}
		}
		return false;
	}

	private static function is_about_question( string $message ): bool {
		$message = strtolower( $message );
		foreach ( array( 'who are you', 'who are we', 'tell me about', 'about this', 'about us', 'about this company', 'about this site', 'what is this site', 'what is this website', 'what is this company', 'what kind of', 'what type of', 'introduce', 'introduction', 'company profile', 'overview of', 'background' ) as $term ) {
			if ( str_contains( $message, $term ) ) {
				return true;
			}
		}
		return false;
	}

	private static function is_product_question( string $message ): bool {
		$message = strtolower( $message );
		foreach ( array( 'product', 'products', 'product line', 'product range', 'catalog', 'catalogue', 'what do you sell', 'what do you make', 'what are your products', 'what do you manufacture', 'what do you offer', 'your offerings' ) as $term ) {
			if ( str_contains( $message, $term ) ) {
				return true;
			}
		}
		return false;
	}

	private static function is_location_question( string $message ): bool {
		$message = strtolower( $message );
		foreach ( array( 'where are you', 'where are you located', 'where is your office', 'where is the office', 'where is your headquarters', 'head office', 'office address', 'visit you', 'your location', 'your address', 'in which city', 'in which country', 'are you based' ) as $term ) {
			if ( str_contains( $message, $term ) ) {
				return true;
			}
		}
		return false;
	}

	private static function is_price_question( string $message ): bool {
		$message = strtolower( $message );
		foreach ( array( 'price', 'prices', 'pricing', 'cost', 'costs', 'fee', 'fees', 'charge', 'charges', 'rate', 'rates', 'how much', 'exact price', 'xact price' ) as $term ) {
			if ( str_contains( $message, $term ) ) {
				return true;
			}
		}
		return false;
	}

	private static function price_answer( string $knowledge ): string {
		$text = self::normalize_text( $knowledge );
		if ( '' === $text ) {
			return __( 'I could not find pricing details in the site knowledge base yet. Please run a crawl first.', 'apirosite-assistant' );
		}

		preg_match_all( '/(?:৳|Tk\.?|BDT|\$|USD|€|£)\s?\d[\d,]*(?:\.\d{1,2})?|\d[\d,]*(?:\.\d{1,2})?\s?(?:৳|Tk\.?|BDT|USD|dollars?|taka)/i', $text, $price_matches, PREG_OFFSET_CAPTURE );
		$items = array();

		foreach ( $price_matches[0] ?? array() as $match ) {
			$price = trim( (string) $match[0] );
			$offset = (int) $match[1];
			$context = self::price_context( $text, $offset );
			if ( self::is_noisy_price_context( $context ) ) {
				continue;
			}
			if ( ! self::is_pricing_context( $context ) ) {
				continue;
			}
			$label = self::price_label( $context, $price );
			$key = strtolower( $label . '|' . $price );
			$items[ $key ] = array(
				'label' => $label,
				'price' => $price,
			);
		}

		if ( empty( $items ) ) {
			return __( 'We do not have an exact public price listed in the site knowledge base. Please contact us directly for accurate pricing.', 'apirosite-assistant' );
		}

		$lines = array();
		foreach ( array_slice( array_values( $items ), 0, 6 ) as $item ) {
			$lines[] = '- ' . $item['label'] . ': ' . $item['price'];
		}

		return "Our listed pricing is:\n\n" . implode( "\n", $lines );
	}

	private static function price_context( string $text, int $offset ): string {
		$start = max( 0, $offset - 90 );
		$chunk = substr( $text, $start, 190 );
		return trim( preg_replace( '/\s+/', ' ', (string) $chunk ) );
	}

	private static function is_noisy_price_context( string $context ): bool {
		return (bool) preg_match( '/reasonable|competitive|affordable|cheap|best price|fair price|estimate only|salary|job opening|career|careers|role|hiring|vacancy|locationonsite/i', $context );
	}

	private static function is_pricing_context( string $context ): bool {
		return (bool) preg_match( '/price|pricing|cost|fee|charge|rate|starting from|starts from|from|package|plan|service|product|course/i', $context );
	}

	private static function price_label( string $context, string $price ): string {
		$before = trim( substr( $context, 0, max( 0, strpos( $context, $price ) ?: 0 ) ) );
		$before = preg_replace( '/\b(?:Starting From|Starts From|From|Price|Cost|Only|Claim offer|Request Job Estimate)\b/i', ' ', (string) $before );
		$before = preg_replace( '/[^A-Za-z0-9& ]+/', ' ', (string) $before );
		$before = trim( preg_replace( '/\s+/', ' ', (string) $before ) );
		$words = preg_split( '/\s+/', $before ) ?: array();
		$words = array_slice( $words, -5 );
		$label = trim( implode( ' ', $words ) );
		if ( '' === $label || preg_match( '/^(home|services|our|popular|starting)$/i', $label ) ) {
			return __( 'Listed price', 'apirosite-assistant' );
		}
		return self::title_case_label( $label );
	}

	private static function title_case_label( string $label ): string {
		$label = strtolower( $label );
		return ucwords( $label );
	}

	private static function location_answer( string $knowledge ): string {
		$text = self::normalize_text( $knowledge );
		if ( '' === $text ) {
			return __( 'I could not find location details in the site knowledge base yet. Please run a crawl first.', 'apirosite-assistant' );
		}
		$lines = array();
		$sentences = self::knowledge_sentences( $text );
		foreach ( $sentences as $sentence ) {
			$lower = strtolower( $sentence );
			// Check for location patterns
			if ( preg_match( '/(?:located|based|address|headquarters|head office|office|showroom|factory|plant|branch)\s*(?:in|at|:)?\s*[A-Z][A-Za-z\s,]+/i', $lower ) ) {
				$lines[] = self::to_site_voice( trim( $sentence ) );
				if ( count( $lines ) >= 2 ) break;
			}
		}
		if ( empty( $lines ) ) {
			// Try the contact_answer address
			$contact = self::contact_answer( $knowledge );
			if ( str_contains( $contact, 'Address:' ) ) {
				return $contact;
			}
			return __( 'I could not find location details in the site knowledge base yet.', 'apirosite-assistant' );
		}
		return implode( "

", $lines );
	}

	private static function products_answer( string $knowledge ): string {
		$text = self::normalize_text( $knowledge );
		if ( '' === $text ) {
			return __( 'I could not find product details in the site knowledge base yet. Please run a crawl first.', 'apirosite-assistant' );
		}

		// Look for a "Products:" or product-related section
		$product_section = self::extract_between_labels(
			$text,
			array( 'Products:', 'Our Products', 'Product Line', 'Product Range', 'Catalog', 'Catalogue', 'Our Popular Products', 'Featured Products' ),
			array( 'Services', 'Contact', 'About:', 'Projects', 'Portfolio', 'Testimonials', 'Reviews', 'Pricing', 'Blog', 'News' )
		);

		if ( '' !== $product_section ) {
			$items = preg_split( '/\s*[,;]\s*|\s{2,}/', $product_section );
			$items = array_values( array_filter( array_map( 'trim', $items ?: array() ), static fn( $i ) => strlen( $i ) > 3 && strlen( $i ) < 100 ) );
			if ( ! empty( $items ) ) {
				$lines = array_map( static fn( $item ) => '- ' . $item, array_slice( $items, 0, 8 ) );
				return "Our products include:

" . implode( "
", $lines );
			}
		}

		// Fallback: use extract_service_names (products often listed alongside services)
		$names = self::extract_service_names( $text );
		if ( ! empty( $names ) ) {
			$lines = array_map( static fn( $name ) => '- ' . $name, $names );
			return "Our products include:

" . implode( "
", $lines );
		}

		// Fallback: try to find sentences mentioning products
		$sentences = self::knowledge_sentences( $text );
		$product_sentences = array();
		foreach ( $sentences as $sentence ) {
			if ( preg_match( '/product|manufactur|produce|supply|develop|design|build|create/i', $sentence ) && strlen( $sentence ) > 25 ) {
				$product_sentences[] = self::to_site_voice( self::clean_sentence( $sentence ) );
				if ( count( $product_sentences ) >= 3 ) break;
			}
		}
		if ( ! empty( $product_sentences ) ) {
			return implode( "

", $product_sentences );
		}

		return __( 'We do not have a clear product list in the site knowledge base yet. Please check the relevant page or contact us directly for details.', 'apirosite-assistant' );
	}

	private static function services_answer( string $knowledge ): string {
		$text = self::normalize_text( $knowledge );
		if ( '' === $text ) {
			return __( 'I could not find service details in the site knowledge base yet. Please run a crawl first.', 'apirosite-assistant' );
		}

		$service_names = self::extract_service_names( $text );
		if ( empty( $service_names ) ) {
			return __( 'We do not have a clean services or offerings list in the site knowledge base yet. Please check the relevant page or contact us directly for details.', 'apirosite-assistant' );
		}

		$lines = array_map(
			static fn( $service ) => '- ' . $service,
			array_slice( $service_names, 0, 10 )
		);

		return "We provide:\n\n" . implode( "\n", $lines );
	}

	private static function extract_service_names( string $text ): array {
		$section = self::extract_between_labels(
			$text,
			array( 'Our Popular Services', 'Popular Services', 'Our Services', 'Services', 'Products', 'Courses', 'Programs', 'Offerings' ),
			array( 'Projects', 'Portfolio', 'Testimonials', 'Reviews', 'Contact', 'Address', 'Hours', 'About', 'Blog', 'News' )
		);
		if ( '' === $section ) {
			return array();
		}

		$section = preg_replace( '/\b(?:View all|Learn more|Read more|Claim offer|Request estimate|Contact us)\b/i', '. ', (string) $section );
		preg_match_all( '/(?:^|[.;:])\s*([A-Z][A-Za-z0-9&+\-\/ ]{3,60})(?=(?:[.;:]|$))/', $section, $matches );
		$candidates = array_map( 'trim', $matches[1] ?? array() );
		$services = array();
		foreach ( $candidates as $candidate ) {
			$candidate = trim( preg_replace( '/\s+/', ' ', $candidate ) );
			if ( strlen( $candidate ) < 4 || str_word_count( $candidate ) > 8 ) {
				continue;
			}
			if ( preg_match( '/testimonial|project|customer|review|address|hours|contact|welcome|home|about|trained site summary/i', $candidate ) ) {
				continue;
			}
			$services[] = $candidate;
		}

		return array_values( array_unique( array_slice( $services, 0, 10 ) ) );
	}

	private static function clean_ai_answer( string $answer ): string {
		$answer = trim( wp_strip_all_tags( $answer ) );
		// Strip common markdown formatting
		$answer = preg_replace( '/\*\*(.+?)\*\*/', '$1', (string) $answer );
		$answer = preg_replace( '/\*(.+?)\*/', '$1', (string) $answer );
		$answer = preg_replace( '/^#+\s*/m', '', (string) $answer );
		$answer = preg_replace( '/^`{3}.*\n?/m', '', (string) $answer );
		$answer = preg_replace( '/`([^`]+)`/', '$1', (string) $answer );
		$answer = preg_replace( "/[ \t]+\n/", "\n", (string) $answer );
		$answer = preg_replace( "/\n{3,}/", "\n\n", (string) $answer );
		$answer = preg_replace( '/[ \t]{2,}/', ' ', (string) $answer );
		if ( strlen( $answer ) > 4000 ) {
			$answer = substr( $answer, 0, 3997 ) . '...';
		}
		return trim( (string) $answer );
	}
	private static function limit_text( string $text, int $limit ): string {
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $limit ) : substr( $text, 0, $limit );
	}

	private static function about_answer( string $knowledge ): string {
		$text = self::normalize_text( $knowledge );
		if ( '' === $text ) {
			return __( 'I could not find company details in the site knowledge base yet. Please run a crawl first.', 'apirosite-assistant' );
		}

		// Extract the first paragraph that actually describes the company
		$sentences = self::knowledge_sentences( $text );
		$about_sentences = array();
		$capture = false;
		foreach ( $sentences as $sentence ) {
			$s = strtolower( $sentence );
			// Start capturing after "About:" or "About Us" header
			if ( str_contains( $s, 'about:' ) || preg_match( '/^(about us|about the company|who we are|our company|welcome to|since \d{4})/i', $s ) ) {
				$capture = true;
				continue;
			}
			// Stop at common section transitions
			if ( $capture && preg_match('/^(contact|services|products|portfolio|testimonial|review|projects|our blog|career|job)/i', $s ) ) {
				break;
			}
			if ( $capture && strlen( $sentence ) > 20 && ! self::is_noisy_sentence( $sentence ) ) {
				$about_sentences[] = self::to_site_voice( $sentence );
			}
		}

		// Fallback: if no "About" section found, take the first 2-3 substantial sentences that aren't navigation
		if ( empty( $about_sentences ) ) {
			foreach ( array_slice( $sentences, 0, 15 ) as $sentence ) {
				$s = self::clean_sentence( $sentence );
				if ( strlen( $s ) < 25 || self::is_noisy_sentence( $s ) ) {
					continue;
				}
				if ( preg_match( '/^(contact|home|menu|search|skip|all rights|copyright|privacy|terms|follow|subscribe|cart|shop|checkout|my account)/i', $s ) ) {
					continue;
				}
				$about_sentences[] = self::to_site_voice( $s );
				if ( count( $about_sentences ) >= 3 ) {
					break;
				}
			}
		}

		if ( empty( $about_sentences ) ) {
			return __( 'We do not have a company profile in the site knowledge base yet. Please check the About page or ask the site admin to add it.', 'apirosite-assistant' );
		}

		return implode( "

", $about_sentences );
	}

	private static function contact_answer( string $knowledge ): string {
		$text = self::normalize_text( $knowledge );
		if ( '' === $text ) {
			return __( 'I could not find contact details in the site knowledge base yet. Please run a crawl first.', 'apirosite-assistant' );
		}

		preg_match_all( '/(?:\+?\d[\d\s().-]{7,}\d)/', $text, $phone_matches );
		preg_match_all( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $text, $email_matches );

		$phones = array_values( array_unique( array_map( array( __CLASS__, 'clean_phone' ), $phone_matches[0] ?? array() ) ) );
		$emails = array_values( array_unique( array_map( array( __CLASS__, 'clean_email' ), $email_matches[0] ?? array() ) ) );
		$phones = array_values( array_filter( $phones, static fn( $phone ) => strlen( preg_replace( '/\D+/', '', $phone ) ) >= 8 ) );
		$emails = array_values( array_filter( $emails ) );

		$address = self::extract_between_labels( $text, array( 'Address', 'Location' ), array( 'Hours', 'Contacts', 'Contact', 'Phone', 'Email', 'Services' ) );
		$hours   = self::extract_between_labels( $text, array( 'Hours', 'Opening Hours', 'Business Hours' ), array( 'Contacts', 'Contact', 'Phone', 'Email', 'Services', 'Our Services' ) );

		$lines = array();
		if ( ! empty( $phones ) ) {
			$lines[] = 'Phone: ' . implode( ', ', array_slice( $phones, 0, 2 ) );
		}
		if ( ! empty( $emails ) ) {
			$lines[] = 'Email: ' . implode( ', ', array_slice( $emails, 0, 2 ) );
		}
		if ( '' !== $address ) {
			$lines[] = 'Address: ' . $address;
		}
		if ( '' !== $hours ) {
			$lines[] = 'Hours: ' . $hours;
		}

		if ( empty( $lines ) ) {
			return __( 'I could not find clear contact details in the site knowledge base. Please check the Contact page for the latest information.', 'apirosite-assistant' );
		}

		return "You can contact them here:\n\n" . implode( "\n\n", $lines );
	}

	private static function normalize_text( string $text ): string {
		$text = wp_strip_all_tags( $text );
		$text = str_replace( array( "\r", "\n", "\t", '---' ), ' ', $text );
		$text = preg_replace( '/\s+/', ' ', $text );
		$text = preg_replace( '/(\+?\d[\d\s().-]{7,}\d)([A-Z][A-Z0-9._%+\-]*@[A-Z0-9.\-]+\.[A-Z]{2,})/i', '$1 $2', (string) $text );
		$text = preg_replace( '/(\d)\s*-\s*([AP]M)/i', '$1 $2', (string) $text );
		$text = preg_replace( '/\bto(?=\d)/i', 'to ', (string) $text );
		return trim( (string) $text );
	}

	private static function clean_phone( string $phone ): string {
		$phone = preg_replace( '/[^\d+().\s-]/', '', $phone );
		return trim( preg_replace( '/\s+/', ' ', (string) $phone ) );
	}

	private static function clean_email( string $email ): string {
		$email = trim( $email );
		$email = preg_replace( '/^\d+([A-Z][A-Z0-9._%+\-]*@[A-Z0-9.\-]+\.[A-Z]{2,})$/i', '$1', $email );
		return sanitize_email( (string) $email );
	}

	private static function extract_between_labels( string $text, array $start_labels, array $end_labels ): string {
		foreach ( $start_labels as $start ) {
			$pattern = '/\b' . preg_quote( $start, '/' ) . '\b\s*:?\s*(.+?)(?=\b(?:' . implode( '|', array_map( static fn( $label ) => preg_quote( $label, '/' ), $end_labels ) ) . ')\b|$)/i';
			if ( preg_match( $pattern, $text, $matches ) ) {
				$value = trim( (string) $matches[1] );
				$value = preg_replace( '/\s+/', ' ', $value );
				$value = preg_replace( '/\b(\w+)(\s+\1\b)+/i', '$1', (string) $value );
				return trim( self::limit_sentence_noise( (string) $value ) );
			}
		}
		return '';
	}

	private static function limit_sentence_noise( string $value ): string {
		$parts = preg_split( '/(?<=[.!?])\s+/', $value );
		if ( is_array( $parts ) && count( $parts ) > 1 ) {
			$value = $parts[0];
		}
		return strlen( $value ) > 180 ? substr( $value, 0, 177 ) . '...' : $value;
	}

	private static function knowledge_fallback( string $message, string $knowledge ): string {
		$message = strtolower( trim( $message ) );
		if ( in_array( $message, array( 'hi', 'hello', 'hey', 'salam', 'assalamualaikum' ), true ) ) {
			return __( 'Hi! How can I help you today?', 'apirosite-assistant' );
		}
		if ( self::is_human_handoff_question( $message ) ) {
			return self::human_handoff_answer( $knowledge );
		}
		if ( self::is_source_question( $message ) ) {
			return __( 'I answer from the public site content and any custom knowledge entries added by the site admin. If something looks incorrect, please refresh the crawl or update the knowledge base.', 'apirosite-assistant' );
		}

		$knowledge = trim( wp_strip_all_tags( $knowledge ) );
		if ( '' === $knowledge ) {
			return __( 'I am online, but the free AI service is busy right now. Please try again in a moment.', 'apirosite-assistant' );
		}

		// Intent routing
		if ( self::is_about_question( $message ) ) {
			return self::about_answer( $knowledge );
		}
		if ( self::is_services_question( $message ) ) {
			return self::services_answer( $knowledge );
		}
		if ( self::is_product_question( $message ) ) {
			return self::products_answer( $knowledge );
		}
		if ( self::is_price_question( $message ) ) {
			return self::price_answer( $knowledge );
		}
		if ( self::is_location_question( $message ) ) {
			$loc = self::location_answer( $knowledge );
			if ( ! str_contains( $loc, 'could not find' ) ) {
				return $loc;
			}
			// Fall through to contact which may have address info
		}

		// Generic keyword matching
		$knowledge = self::normalize_text( $knowledge );
		$sentences = self::knowledge_sentences( $knowledge );
		$terms     = preg_split( '/\s+/', strtolower( sanitize_text_field( $message ) ) );
		$terms     = self::meaningful_terms( $terms ?: array() );
		if ( empty( $terms ) ) {
			return self::not_found_answer();
		}
		$scored    = array();

		foreach ( $sentences as $sentence ) {
			$sentence = self::clean_sentence( (string) $sentence );
			if ( '' === $sentence || self::is_noisy_sentence( $sentence ) ) {
				continue;
			}
			$score = 0;
			foreach ( $terms as $term ) {
				if ( str_contains( strtolower( $sentence ), $term ) ) {
					$score++;
				}
			}
			if ( $score < self::minimum_score( $terms ) ) {
				continue;
			}
			$scored[] = array(
				'text'  => $sentence,
				'score' => $score,
			);
		}

		usort( $scored, static fn( $a, $b ) => $b['score'] <=> $a['score'] );
		$best = array_slice( $scored, 0, 3 );
		if ( empty( $best ) || ( $best[0]['score'] ?? 0 ) < self::minimum_score( $terms ) ) {
			return self::not_found_answer();
		}

		return self::site_voice_summary( array_column( $best, 'text' ) );
	}

	private static function is_source_question( string $message ): bool {
		foreach ( array( 'where do you find', 'where did you find', 'source', 'where from', 'how do you know' ) as $term ) {
			if ( str_contains( $message, $term ) ) {
				return true;
			}
		}
		return false;
	}

	private static function is_human_handoff_question( string $message ): bool {
		foreach ( array( 'human', 'real person', 'person', 'agent', 'representative', 'support team', 'talk to someone', 'speak to someone', 'site admin', 'admin', 'owner', 'staff' ) as $term ) {
			if ( str_contains( $message, $term ) ) {
				return true;
			}
		}
		return false;
	}

	private static function human_handoff_answer( string $knowledge ): string {
		$contact = self::contact_answer( $knowledge );
		if ( ! str_contains( $contact, 'Phone:' ) && ! str_contains( $contact, 'Email:' ) && ! str_contains( $contact, 'Address:' ) ) {
			return __( 'Yes. If you want to speak with a person, please use the contact form or contact details on this site. I can also help answer questions here while you wait.', 'apirosite-assistant' );
		}
		return __( 'Yes. You can reach our team directly through these contact details:', 'apirosite-assistant' ) . "\n\n" . preg_replace( '/^You can contact them here:\s*/', '', $contact );
	}

	private static function meaningful_terms( array $terms ): array {
		$stop_words = array( 'what', 'which', 'where', 'when', 'how', 'can', 'could', 'would', 'should', 'the', 'and', 'for', 'with', 'you', 'your', 'are', 'that', 'this', 'there', 'have', 'has', 'about', 'tell', 'give', 'info', 'information', 'find', 'found', 'right', 'site', 'does', 'provide' );
		$clean = array();
		foreach ( $terms as $term ) {
			$term = strtolower( preg_replace( '/[^a-z0-9]+/i', '', (string) $term ) );
			if ( strlen( $term ) < 3 || in_array( $term, $stop_words, true ) ) {
				continue;
			}
			$clean[] = $term;
		}
		return array_values( array_unique( $clean ) );
	}

	private static function knowledge_sentences( string $knowledge ): array {
		return preg_split( '/(?<=[.!?])\s+/', (string) $knowledge ) ?: array();
	}

	private static function clean_sentence( string $sentence ): string {
		$sentence = trim( preg_replace( '/\s+/', ' ', $sentence ) );
		$sentence = preg_replace( '/\b(.{4,40})\s+\1\b/i', '$1', (string) $sentence );
		return strlen( $sentence ) > 220 ? substr( $sentence, 0, 217 ) . '...' : (string) $sentence;
	}

	private static function is_noisy_sentence( string $sentence ): bool {
		if ( strlen( $sentence ) < 18 ) {
			return true;
		}
		if ( preg_match( '/request job estimate|view all|claim offer|testimonial|they cleared|explained what caused|satisfaction guaranteed|job opening|career|careers|salary|locationonsite|right role|trained site summary|site summary saved/i', $sentence ) ) {
			return true;
		}
		if ( preg_match( '/reasonable|competitive prices|competitive pricing|affordable/i', $sentence ) ) {
			return true;
		}
		$word_count = str_word_count( $sentence );
		return $word_count > 34;
	}

	private static function minimum_score( array $terms ): int {
		return count( $terms ) >= 2 ? 2 : 1;
	}

	private static function site_voice_summary( array $sentences ): string {
		$sentences = array_values( array_filter( array_map( 'trim', $sentences ) ) );
		if ( empty( $sentences ) ) {
			return self::not_found_answer();
		}
		$lead = self::to_site_voice( $sentences[0] );
		if ( 1 === count( $sentences ) ) {
			return $lead;
		}
		$details = array_map( static fn( $sentence ) => '- ' . self::to_site_voice( $sentence ), array_slice( $sentences, 1, 2 ) );
		return $lead . "\n\n" . implode( "\n", $details );
	}

	private static function to_site_voice( string $sentence ): string {
		$sentence = preg_replace( '/\b(?:the company|this site|the site|they|them)\b/i', 'we', $sentence );
		$sentence = preg_replace( '/\btheir\b/i', 'our', (string) $sentence );
		return trim( (string) $sentence );
	}

	private static function not_found_answer(): string {
		return __( 'We do not have a clear answer for that in the site knowledge base yet. Please contact us directly, or ask the site admin to add this information to the knowledge base.', 'apirosite-assistant' );
	}

	private static function provider_blocked( string $provider ): bool {
		return (bool) get_transient( 'apiras_provider_blocked_' . sanitize_key( $provider ) );
	}

	private static function record_failure( string $provider, WP_Error $error, array $settings ): void {
		$key = 'apiras_provider_failures_' . sanitize_key( $provider );
		$count = (int) get_transient( $key ) + 1;
		set_transient( $key, $count, 10 * MINUTE_IN_SECONDS );
		if ( $count >= 3 ) {
			set_transient( 'apiras_provider_blocked_' . sanitize_key( $provider ), 1, 5 * MINUTE_IN_SECONDS );
			delete_transient( $key );
		}
		if ( ! empty( $settings['provider_logging'] ) ) {
			error_log( sprintf( 'Apiro Assistant provider failure [%s]: %s', sanitize_key( $provider ), $error->get_error_message() ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}
}
