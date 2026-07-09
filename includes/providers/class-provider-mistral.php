<?php
/**
 * Mistral provider — Pixtral vision models, free tier available.
 *
 * @package Onylogy_Image_Alt_Text
 */

defined( 'ABSPATH' ) || exit;

/**
 * Mistral adapter.
 */
class OIAT_Provider_Mistral extends OIAT_Provider_OpenAI_Compatible {

	/** {@inheritDoc} */
	public function id() {
		return 'mistral';
	}

	/** {@inheritDoc} */
	public function label() {
		return 'Mistral (Pixtral)';
	}

	/** {@inheritDoc} */
	public function key_url() {
		return 'https://console.mistral.ai/api-keys';
	}

	/** {@inheritDoc} */
	protected function endpoint() {
		return 'https://api.mistral.ai/v1/chat/completions';
	}

	/** {@inheritDoc} */
	public function models() {
		return array(
			array( 'id' => 'pixtral-12b-2409', 'label' => 'Pixtral 12B', 'tier' => 'free' ),
			array( 'id' => 'pixtral-large-latest', 'label' => 'Pixtral Large', 'tier' => 'paid' ),
		);
	}
}
