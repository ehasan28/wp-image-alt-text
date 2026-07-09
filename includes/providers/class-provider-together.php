<?php
/**
 * Together.ai provider — hosts many open vision models (Llama Vision, Qwen-VL).
 *
 * @package Onylogy_Image_Alt_Text
 */

defined( 'ABSPATH' ) || exit;

/**
 * Together adapter.
 */
class OIAT_Provider_Together extends OIAT_Provider_OpenAI_Compatible {

	/** {@inheritDoc} */
	public function id() {
		return 'together';
	}

	/** {@inheritDoc} */
	public function label() {
		return 'Together.ai';
	}

	/** {@inheritDoc} */
	public function key_url() {
		return 'https://api.together.ai/settings/api-keys';
	}

	/** {@inheritDoc} */
	protected function endpoint() {
		return 'https://api.together.xyz/v1/chat/completions';
	}

	/** {@inheritDoc} */
	public function models() {
		return array(
			array( 'id' => 'meta-llama/Llama-Vision-Free', 'label' => 'Llama 3.2 11B Vision (Free)', 'tier' => 'free' ),
			array( 'id' => 'Qwen/Qwen2.5-VL-72B-Instruct', 'label' => 'Qwen2.5-VL 72B', 'tier' => 'paid' ),
		);
	}
}
