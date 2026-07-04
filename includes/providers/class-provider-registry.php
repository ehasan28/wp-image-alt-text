<?php
/**
 * Registry of available providers.
 *
 * Adding a new provider = instantiate it here (and require it in class-plugin.php).
 * Third parties can hook 'wpiat_providers' to register their own adapter.
 *
 * @package WP_Image_Alt_Text
 */

defined( 'ABSPATH' ) || exit;

/**
 * Provider registry.
 */
class WPIAT_Provider_Registry {

	/**
	 * Map of provider id => provider instance.
	 *
	 * @var WPIAT_Provider_Interface[]
	 */
	private $providers = array();

	/**
	 * Build the registry.
	 */
	public function __construct() {
		$defaults = array(
			new WPIAT_Provider_Groq(),      // Default: fast, generous free tier.
			new WPIAT_Provider_Gemini(),
			new WPIAT_Provider_OpenRouter(),
			new WPIAT_Provider_Mistral(),
			new WPIAT_Provider_Together(),
			new WPIAT_Provider_OpenAI(),
			new WPIAT_Provider_Anthropic(),
		);

		/**
		 * Filter the provider list so add-ons can register more adapters.
		 *
		 * @param WPIAT_Provider_Interface[] $defaults Provider instances.
		 */
		$providers = apply_filters( 'wpiat_providers', $defaults );

		foreach ( $providers as $provider ) {
			if ( $provider instanceof WPIAT_Provider_Interface ) {
				$this->providers[ $provider->id() ] = $provider;
			}
		}
	}

	/**
	 * Get all providers.
	 *
	 * @return WPIAT_Provider_Interface[]
	 */
	public function all() {
		return $this->providers;
	}

	/**
	 * Get one provider by id.
	 *
	 * @param string $id Provider id.
	 * @return WPIAT_Provider_Interface|null
	 */
	public function get( $id ) {
		return isset( $this->providers[ $id ] ) ? $this->providers[ $id ] : null;
	}
}
