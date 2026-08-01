<?php
/**
 * Base adapter for OpenAI-compatible chat/vision APIs.
 *
 * Most providers (OpenRouter, Groq, Mistral, Together, OpenAI itself) accept the
 * same POST /chat/completions shape with an image_url content part. Subclasses
 * only need to set base URL, models, and labels.
 *
 * @package Onylogy_Image_Alt_Text
 */

defined( 'ABSPATH' ) || exit;

/**
 * Abstract OpenAI-compatible provider.
 */
abstract class OIAT_Provider_OpenAI_Compatible implements OIAT_Provider_Interface {

	/**
	 * Chat completions endpoint.
	 *
	 * @return string
	 */
	abstract protected function endpoint();

	/**
	 * Extra HTTP headers (e.g. OpenRouter referer).
	 *
	 * @return array
	 */
	protected function extra_headers() {
		return array();
	}

	/**
	 * Send an image as a data URL by default (works offline / private sites).
	 * Providers that require a public URL can override to return false.
	 *
	 * @return bool
	 */
	protected function use_base64() {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function key_url() {
		return '';
	}

	/**
	 * Build the image content part.
	 *
	 * @param array $image Image descriptor.
	 * @return array|WP_Error
	 */
	protected function image_part( $image ) {
		if ( $this->use_base64() ) {
			$data = $this->encode_base64( $image );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			return array(
				'type'      => 'image_url',
				'image_url' => array( 'url' => $data ),
			);
		}

		if ( empty( $image['url'] ) ) {
			return new WP_Error( 'oiat_no_url', __( 'Image URL unavailable.', 'onylogy-image-alt-text' ) );
		}

		return array(
			'type'      => 'image_url',
			'image_url' => array( 'url' => $image['url'] ),
		);
	}

	/**
	 * Encode a local image file as a data URL.
	 *
	 * @param array $image Image descriptor.
	 * @return string|WP_Error
	 */
	protected function encode_base64( $image ) {
		if ( empty( $image['path'] ) || ! file_exists( $image['path'] ) ) {
			return new WP_Error( 'oiat_no_file', __( 'Image file not found on disk.', 'onylogy-image-alt-text' ) );
		}
		$bytes = file_get_contents( $image['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( false === $bytes ) {
			return new WP_Error( 'oiat_read_fail', __( 'Could not read image file.', 'onylogy-image-alt-text' ) );
		}
		$mime = ! empty( $image['mime'] ) ? $image['mime'] : 'image/jpeg';
		return 'data:' . $mime . ';base64,' . base64_encode( $bytes ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	/**
	 * {@inheritDoc}
	 */
	public function generate( $image, $prompt, $args ) {
		$api_key = isset( $args['api_key'] ) ? $args['api_key'] : '';
		$model   = ! empty( $args['model'] ) ? $args['model'] : $this->default_model();

		// A previously-saved model id may have since been retired by the provider; fall back rather than hard-fail.
		if ( ! empty( $args['model'] ) && ! in_array( $model, wp_list_pluck( $this->models(), 'id' ), true ) ) {
			$model = $this->default_model();
		}

		if ( empty( $api_key ) ) {
			return new WP_Error( 'oiat_no_key', __( 'No API key configured for this provider.', 'onylogy-image-alt-text' ) );
		}

		$image_part = $this->image_part( $image );
		if ( is_wp_error( $image_part ) ) {
			return $image_part;
		}

		$body = array(
			'model'      => $model,
			'max_tokens' => 300,
			'messages'   => array(
				array(
					'role'    => 'user',
					'content' => array(
						array(
							'type' => 'text',
							'text' => $prompt,
						),
						$image_part,
					),
				),
			),
		);

		$headers = array_merge(
			array(
				'Authorization' => 'Bearer ' . $api_key,
				'Content-Type'  => 'application/json',
			),
			$this->extra_headers()
		);

		$response = wp_remote_post(
			$this->endpoint(),
			array(
				'headers' => $headers,
				'body'    => wp_json_encode( $body ),
				'timeout' => 45,
			)
		);

		return $this->parse_response( $response );
	}

	/**
	 * Parse a wp_remote_post response into text or WP_Error.
	 *
	 * @param array|WP_Error $response HTTP response.
	 * @return string|WP_Error
	 */
	protected function parse_response( $response ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$raw  = wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );

		if ( 429 === (int) $code ) {
			// Distinguish "out of credit / quota" (permanent) from a transient rate limit.
			$type = isset( $data['error']['type'] ) ? $data['error']['type'] : '';
			$emsg = isset( $data['error']['message'] ) ? $data['error']['message'] : '';
			if ( 'insufficient_quota' === $type || false !== stripos( $emsg, 'quota' ) || false !== stripos( $emsg, 'billing' ) ) {
				return new WP_Error(
					'oiat_quota',
					$emsg ? $emsg : __( 'This provider reports no available quota/credit for your key.', 'onylogy-image-alt-text' ),
					array( 'status' => 402 )
				);
			}
			$retry = (int) wp_remote_retrieve_header( $response, 'retry-after' );
			return new WP_Error(
				'oiat_rate_limited',
				__( 'Rate limit reached. Pausing.', 'onylogy-image-alt-text' ),
				array( 'status' => 429, 'retry_after' => $retry ? $retry : 30 )
			);
		}

		if ( $code < 200 || $code >= 300 ) {
			$msg = isset( $data['error']['message'] ) ? $data['error']['message'] : sprintf( /* translators: %d: HTTP status code. */ __( 'API error (HTTP %d).', 'onylogy-image-alt-text' ), (int) $code );
			return new WP_Error( 'oiat_api_error', $msg, array( 'status' => $code ) );
		}

		$text = isset( $data['choices'][0]['message']['content'] ) ? $data['choices'][0]['message']['content'] : '';
		if ( is_array( $text ) ) {
			// Some APIs return an array of parts.
			$text = isset( $text[0]['text'] ) ? $text[0]['text'] : '';
		}

		$text = trim( (string) $text );
		if ( '' === $text ) {
			return new WP_Error( 'oiat_empty', __( 'The model returned an empty response.', 'onylogy-image-alt-text' ) );
		}

		return $text;
	}

	/**
	 * Default model id (first free model, else first model).
	 *
	 * @return string
	 */
	protected function default_model() {
		$models = $this->models();
		foreach ( $models as $m ) {
			if ( isset( $m['tier'] ) && 'free' === $m['tier'] ) {
				return $m['id'];
			}
		}
		return isset( $models[0]['id'] ) ? $models[0]['id'] : '';
	}
}
