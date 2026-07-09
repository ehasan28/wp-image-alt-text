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
			array( 'id' => 'meta-llama/llama-4-scout-17b-16e-instruct', 'label' => 'Llama 4 Scout 17B', 'tier' => 'free' ),
			array( 'id' => 'meta-llama/llama-4-maverick-17b-128e-instruct', 'label' => 'Llama 4 Maverick 17B', 'tier' => 'free' ),
		);
	}
}
