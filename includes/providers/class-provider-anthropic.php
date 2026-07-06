<?php
/**
 * Anthropic Claude provider — paid, excellent vision quality.
 *
 * Uses the native Messages API (different shape from OpenAI), so it has its
 * own adapter rather than extending the OpenAI-compatible base.
 *
 * @package WP_Image_Alt_Text
 */

defined( 'ABSPATH' ) || exit;

/**
 * Anthropic adapter.
 */
class WPIAT_Provider_Anthropic implements WPIAT_Provider_Interface {

	/** {@inheritDoc} */
	public function id() {
		return 'anthropic';
	}

	/** {@inheritDoc} */
	public function label() {
		return 'Anthropic (Claude)';
	}

	/** {@inheritDoc} */
	public function key_url() {
		return 'https://console.anthropic.com/settings/keys';
	}

	/** {@inheritDoc} */
	public function models() {
		return array(
			array( 'id' => 'claude-haiku-4-5-20251001', 'label' => 'Claude Haiku 4.5', 'tier' => 'paid' ),
			array( 'id' => 'claude-sonnet-4-5', 'label' => 'Claude Sonnet 4.5', 'tier' => 'paid' ),
		);
	}

	/** {@inheritDoc} */
	public function generate( $image, $prompt, $args ) {
		$api_key = isset( $args['api_key'] ) ? $args['api_key'] : '';
		$model   = ! empty( $args['model'] ) ? $args['model'] : 'claude-haiku-4-5-20251001';

		if ( empty( $api_key ) ) {
			return new WP_Error( 'wpiat_no_key', __( 'No Anthropic API key configured.', 'onylogy-image-alt-text' ) );
		}
		if ( empty( $image['path'] ) || ! file_exists( $image['path'] ) ) {
			return new WP_Error( 'wpiat_no_file', __( 'Image file not found on disk.', 'onylogy-image-alt-text' ) );
		}

		$bytes = file_get_contents( $image['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( false === $bytes ) {
			return new WP_Error( 'wpiat_read_fail', __( 'Could not read image file.', 'onylogy-image-alt-text' ) );
		}
		$mime = ! empty( $image['mime'] ) ? $image['mime'] : 'image/jpeg';

		$body = array(
			'model'      => $model,
			'max_tokens' => 300,
			'messages'   => array(
				array(
					'role'    => 'user',
					'content' => array(
						array(
							'type'   => 'image',
							'source' => array(
								'type'       => 'base64',
								'media_type' => $mime,
								'data'       => base64_encode( $bytes ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
							),
						),
						array(
							'type' => 'text',
							'text' => $prompt,
						),
					),
				),
			),
		);

		$response = wp_remote_post(
			'https://api.anthropic.com/v1/messages',
			array(
				'headers' => array(
					'x-api-key'         => $api_key,
					'anthropic-version' => '2023-06-01',
					'Content-Type'      => 'application/json',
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
				__( 'Anthropic rate limit reached. Pausing.', 'onylogy-image-alt-text' ),
				array( 'status' => 429, 'retry_after' => $retry ? $retry : 30 )
			);
		}

		if ( $code < 200 || $code >= 300 ) {
			$msg = isset( $data['error']['message'] ) ? $data['error']['message'] : sprintf( /* translators: %d: HTTP status code. */ __( 'Anthropic API error (HTTP %d).', 'onylogy-image-alt-text' ), (int) $code );
			return new WP_Error( 'wpiat_api_error', $msg, array( 'status' => $code ) );
		}

		$text = isset( $data['content'][0]['text'] ) ? trim( $data['content'][0]['text'] ) : '';
		if ( '' === $text ) {
			return new WP_Error( 'wpiat_empty', __( 'Claude returned an empty response.', 'onylogy-image-alt-text' ) );
		}

		return $text;
	}
}
