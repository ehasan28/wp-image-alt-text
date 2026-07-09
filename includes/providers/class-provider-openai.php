<?php
/**
 * OpenAI provider — paid, high quality (GPT-4o family).
 *
 * Included so users with a paid subscription key get top-tier results.
 *
 * @package Onylogy_Image_Alt_Text
 */

defined( 'ABSPATH' ) || exit;

/**
 * OpenAI adapter.
 */
class OIAT_Provider_OpenAI extends OIAT_Provider_OpenAI_Compatible {

	/** {@inheritDoc} */
	public function id() {
		return 'openai';
	}

	/** {@inheritDoc} */
	public function label() {
		return 'OpenAI (GPT-4o)';
	}

	/** {@inheritDoc} */
	public function key_url() {
		return 'https://platform.openai.com/api-keys';
	}

	/** {@inheritDoc} */
	protected function endpoint() {
		return 'https://api.openai.com/v1/chat/completions';
	}

	/** {@inheritDoc} */
	public function models() {
		return array(
			array( 'id' => 'gpt-4o-mini', 'label' => 'GPT-4o mini', 'tier' => 'paid' ),
			array( 'id' => 'gpt-4o', 'label' => 'GPT-4o', 'tier' => 'paid' ),
		);
	}
}
