<?php
/**
 * Groq provider — very fast, free tier, Llama vision models.
 *
 * @package Onylogy_Image_Alt_Text
 */

defined( 'ABSPATH' ) || exit;

/**
 * Groq adapter.
 */
class OIAT_Provider_Groq extends OIAT_Provider_OpenAI_Compatible {

	/** {@inheritDoc} */
	public function id() {
		return 'groq';
	}

	/** {@inheritDoc} */
	public function label() {
		return 'Groq (fast, free)';
	}

	/** {@inheritDoc} */
	public function key_url() {
		return 'https://console.groq.com/keys';
	}

	/** {@inheritDoc} */
	protected function endpoint() {
		return 'https://api.groq.com/openai/v1/chat/completions';
	}

	/** {@inheritDoc} */
	public function models() {
		return array(
			array( 'id' => 'qwen/qwen3.6-27b', 'label' => 'Qwen3.6 27B (vision)', 'tier' => 'free' ),
		);
	}
}
