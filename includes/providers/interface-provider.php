<?php
/**
 * Contract every AI vision provider adapter must satisfy.
 *
 * @package Onylogy_Image_Alt_Text
 */

defined( 'ABSPATH' ) || exit;

/**
 * Provider interface.
 */
interface OIAT_Provider_Interface {

	/**
	 * Unique provider id (lowercase, used as array key / option key).
	 *
	 * @return string
	 */
	public function id();

	/**
	 * Human-readable label.
	 *
	 * @return string
	 */
	public function label();

	/**
	 * URL where a user gets an API key.
	 *
	 * @return string
	 */
	public function key_url();

	/**
	 * Selectable models: array of array( 'id' => ..., 'label' => ..., 'tier' => 'free'|'paid' ).
	 *
	 * @return array
	 */
	public function models();

	/**
	 * Generate text for an image.
	 *
	 * @param array  $image  array( 'path' => string, 'url' => string, 'mime' => string ).
	 * @param string $prompt Instruction prompt.
	 * @param array  $args   array( 'api_key' => string, 'model' => string ).
	 * @return string|WP_Error Generated text or error.
	 */
	public function generate( $image, $prompt, $args );
}
