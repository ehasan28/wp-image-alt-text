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

	/**
	 * Approximate free-tier limits per provider, used to auto-pace bulk runs and
	 * estimate daily capacity. These are typical published figures and can vary
	 * by account — treat them as guidance. 0 means "no/unknown limit".
	 *
	 * @param string $id Provider id.
	 * @return array{rpm:int,rpd:int,tpm:int,tpd:int}
	 */
	public function free_tier( $id ) {
		$map = array(
			'groq'       => array( 'rpm' => 30, 'rpd' => 1000, 'tpm' => 30000, 'tpd' => 500000 ),
			'gemini'     => array( 'rpm' => 15, 'rpd' => 1500, 'tpm' => 1000000, 'tpd' => 0 ),
			'openrouter' => array( 'rpm' => 20, 'rpd' => 200, 'tpm' => 0, 'tpd' => 0 ),
			'mistral'    => array( 'rpm' => 60, 'rpd' => 500, 'tpm' => 500000, 'tpd' => 0 ),
			'together'   => array( 'rpm' => 60, 'rpd' => 0, 'tpm' => 0, 'tpd' => 0 ),
			'openai'     => array( 'rpm' => 0, 'rpd' => 0, 'tpm' => 0, 'tpd' => 0 ),
			'anthropic'  => array( 'rpm' => 0, 'rpd' => 0, 'tpm' => 0, 'tpd' => 0 ),
		);

		$limits = isset( $map[ $id ] ) ? $map[ $id ] : array( 'rpm' => 0, 'rpd' => 0, 'tpm' => 0, 'tpd' => 0 );

		/**
		 * Filter a provider's free-tier limits (rpm/rpd/tpm/tpd).
		 *
		 * @param array  $limits Limits array.
		 * @param string $id     Provider id.
		 */
		return apply_filters( 'wpiat_provider_free_tier', $limits, $id );
	}
}
