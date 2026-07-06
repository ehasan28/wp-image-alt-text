<?php
/**
 * Google Gemini provider (native generateContent API).
 *
 * Gemini's request/response shape differs from OpenAI, so it has its own adapter.
 * Free tier (Gemini Flash family) is generous and vision-capable.
 *
 * @package WP_Image_Alt_Text
 */

defined( 'ABSPATH' ) || exit;

/**
 * Gemini adapter.
 */
class WPIAT_Provider_Gemini implements WPIAT_Provider_Interface {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'gemini';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return 'Google Gemini';
	}

	/**
	 * {@inheritDoc}
	 */
	public function key_url() {
		return 'https://aistudio.google.com/app/apikey';
	}

	/**
	 * {@inheritDoc}
	 */
	public function models() {
		return array(
			array( 'id' => 'gemini-2.5-flash', 'label' => 'Gemini 2.5 Flash', 'tier' => 'free' ),
			array( 'id' => 'gemini-2.5-flash-lite', 'label' => 'Gemini 2.5 Flash-Lite', 'tier' => 'free' ),
			array( 'id' => 'gemini-2.5-pro', 'label' => 'Gemini 2.5 Pro', 'tier' => 'paid' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function generate( $image, $prompt, $args ) {
		$api_key = isset( $args['api_key'] ) ? $args['api_key'] : '';
		$model   = ! empty( $args['model'] ) ? $args['model'] : 'gemini-2.5-flash';

		if ( empty( $api_key ) ) {
			return new WP_Error( 'wpiat_no_key', __( 'No Gemini API key configured.', 'onylogy-image-alt-text' ) );
		}

		if ( empty( $image['path'] ) || ! file_exists( $image['path'] ) ) {
			return new WP_Error( 'wpiat_no_file', __( 'Image file not found on disk.', 'onylogy-image-alt-text' ) );
		}

		$bytes = file_get_contents( $image['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( false === $bytes ) {
			return new WP_Error( 'wpiat_read_fail', __( 'Could not read image file.', 'onylogy-image-alt-text' ) );
		}
		$mime = ! empty( $image['mime'] ) ? $image['mime'] : 'image/jpeg';

		$endpoint = sprintf(
			'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent',
			rawurlencode( $model )
		);

		$body = array(
			'contents' => array(
				array(
					'parts' => array(
						array( 'text' => $prompt ),
						array(
							'inline_data' => array(
								'mime_type' => $mime,
								'data'      => base64_encode( $bytes ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
							),
						),
					),
				),
			),
			'generationConfig' => array(
				'maxOutputTokens' => 300,
				'temperature'     => 0.4,
			),
		);

		$response = wp_remote_post(
			$endpoint,
			array(
				'headers' => array(
					'Content-Type'   => 'application/json',
					'x-goog-api-key' => $api_key,
				),
				'body'    => wp_json_encode( $body ),
				'timeout' => 45,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 429 === (int) $code ) {
			$retry = (int) wp_remote_retrieve_header( $response, 'retry-after' );
			return new WP_Error(
				'wpiat_rate_limited',
				__( 'Gemini rate limit reached. Pausing.', 'onylogy-image-alt-text' ),
				array( 'status' => 429, 'retry_after' => $retry ? $retry : 30 )
			);
		}

		if ( $code < 200 || $code >= 300 ) {
			$msg = isset( $data['error']['message'] ) ? $data['error']['message'] : sprintf( /* translators: %d: HTTP status code. */ __( 'Gemini API error (HTTP %d).', 'onylogy-image-alt-text' ), (int) $code );
			return new WP_Error( 'wpiat_api_error', $msg, array( 'status' => $code ) );
		}

		$text = '';
		if ( isset( $data['candidates'][0]['content']['parts'] ) ) {
			foreach ( $data['candidates'][0]['content']['parts'] as $part ) {
				if ( isset( $part['text'] ) ) {
					$text .= $part['text'];
				}
			}
		}

		$text = trim( $text );
		if ( '' === $text ) {
			return new WP_Error( 'wpiat_empty', __( 'Gemini returned an empty response.', 'onylogy-image-alt-text' ) );
		}

		return $text;
	}
}
