<?php
/**
 * OpenRouter provider — one key unlocks many free vision models
 * (Qwen2.5-VL, Gemma-3, Llama Vision, etc.), including the "Chinese" models.
 *
 * @package Onylogy_Image_Alt_Text
 */

defined( 'ABSPATH' ) || exit;

/**
 * OpenRouter adapter.
 */
class OIAT_Provider_OpenRouter extends OIAT_Provider_OpenAI_Compatible {

	/** {@inheritDoc} */
	public function id() {
		return 'openrouter';
	}

	/** {@inheritDoc} */
	public function label() {
		return 'OpenRouter (Qwen, Gemma, Llama…)';
	}

	/** {@inheritDoc} */
	public function key_url() {
		return 'https://openrouter.ai/keys';
	}

	/** {@inheritDoc} */
	protected function endpoint() {
		return 'https://openrouter.ai/api/v1/chat/completions';
	}

	/** {@inheritDoc} */
	protected function extra_headers() {
		return array(
			'HTTP-Referer' => home_url(),
			'X-Title'      => 'Onylogy Image Alt Text',
		);
	}

	/** {@inheritDoc} */
	public function models() {
		return array(
			array( 'id' => 'qwen/qwen2.5-vl-72b-instruct:free', 'label' => 'Qwen2.5-VL 72B', 'tier' => 'free' ),
			array( 'id' => 'qwen/qwen2.5-vl-32b-instruct:free', 'label' => 'Qwen2.5-VL 32B', 'tier' => 'free' ),
			array( 'id' => 'google/gemma-3-27b-it:free', 'label' => 'Gemma 3 27B', 'tier' => 'free' ),
			array( 'id' => 'meta-llama/llama-3.2-11b-vision-instruct:free', 'label' => 'Llama 3.2 Vision 11B', 'tier' => 'free' ),
			array( 'id' => 'openai/gpt-4o', 'label' => 'GPT-4o (via OpenRouter)', 'tier' => 'paid' ),
		);
	}
}
