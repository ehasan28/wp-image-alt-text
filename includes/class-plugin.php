<?php
/**
 * Main plugin bootstrap: loads dependencies and wires up hooks.
 *
 * @package Onylogy_Image_Alt_Text
 */

defined( 'ABSPATH' ) || exit;

/**
 * Core singleton.
 */
final class OIAT_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var OIAT_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Settings handler.
	 *
	 * @var OIAT_Settings
	 */
	public $settings;

	/**
	 * Provider registry.
	 *
	 * @var OIAT_Provider_Registry
	 */
	public $providers;

	/**
	 * Generator (image -> text orchestration).
	 *
	 * @var OIAT_Generator
	 */
	public $generator;

	/**
	 * Attachment helper.
	 *
	 * @var OIAT_Attachments
	 */
	public $attachments;

	/**
	 * Activity logger.
	 *
	 * @var OIAT_Logger
	 */
	public $logger;

	/**
	 * Get the singleton.
	 *
	 * @return OIAT_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor: load files, instantiate services, register hooks.
	 */
	private function __construct() {
		$this->includes();
		$this->init_services();
		$this->hooks();
	}

	/**
	 * Load class files.
	 */
	private function includes() {
		$inc = OIAT_DIR . 'includes/';

		require_once $inc . 'helpers.php';
		require_once $inc . 'class-logger.php';
		require_once $inc . 'class-settings.php';
		require_once $inc . 'class-attachments.php';

		// Providers.
		require_once $inc . 'providers/interface-provider.php';
		require_once $inc . 'providers/abstract-openai-compatible.php';
		require_once $inc . 'providers/class-provider-gemini.php';
		require_once $inc . 'providers/class-provider-openrouter.php';
		require_once $inc . 'providers/class-provider-groq.php';
		require_once $inc . 'providers/class-provider-mistral.php';
		require_once $inc . 'providers/class-provider-together.php';
		require_once $inc . 'providers/class-provider-openai.php';
		require_once $inc . 'providers/class-provider-anthropic.php';
		require_once $inc . 'providers/class-provider-registry.php';

		require_once $inc . 'class-generator.php';
		require_once $inc . 'class-rest.php';

		if ( is_admin() ) {
			require_once OIAT_DIR . 'admin/class-admin-page.php';
			require_once OIAT_DIR . 'admin/class-media-integration.php';
		}
	}

	/**
	 * Instantiate services and store references.
	 */
	private function init_services() {
		$this->logger      = new OIAT_Logger();
		$this->settings    = new OIAT_Settings();
		$this->providers   = new OIAT_Provider_Registry();
		$this->attachments = new OIAT_Attachments();
		$this->generator   = new OIAT_Generator( $this->settings, $this->providers, $this->attachments, $this->logger );

		// REST/AJAX endpoints.
		new OIAT_REST( $this->generator, $this->settings, $this->attachments );

		if ( is_admin() ) {
			new OIAT_Admin_Page( $this->settings, $this->providers );
			new OIAT_Media_Integration();
		}
	}

	/**
	 * Compute bulk pacing and estimated daily capacity from the configured
	 * provider(s) and their free-tier limits.
	 *
	 * @return array{throttle_ms:int,capacity:int,unlimited:bool,providers:string[]}
	 */
	public function pacing() {
		$active   = $this->settings->get( 'provider' );
		$fallback = (bool) $this->settings->get( 'provider_fallback', 0 );

		// The set of providers a run can actually use.
		$set = array();
		if ( '' !== $this->settings->get_api_key( $active ) ) {
			$set[] = $active;
		}
		if ( $fallback ) {
			foreach ( array_keys( $this->providers->all() ) as $id ) {
				if ( $id !== $active && '' !== $this->settings->get_api_key( $id ) ) {
					$set[] = $id;
				}
			}
		}

		// Tokens per image = image input (~900) + output for each enabled field.
		$out_tokens = array( 'alt' => 30, 'caption' => 45, 'description' => 80, 'title' => 20 );
		$per_image  = 900;
		foreach ( $this->settings->enabled_fields() as $f ) {
			$per_image += isset( $out_tokens[ $f ] ) ? $out_tokens[ $f ] : 40;
		}

		$combined_rpm = 0;
		$capacity     = 0;
		$unlimited    = false;

		foreach ( $set as $id ) {
			$t             = $this->providers->free_tier( $id );
			$combined_rpm += (int) $t['rpm'];

			$by_rpd = $t['rpd'] > 0 ? (int) $t['rpd'] : 0;
			$by_tpd = $t['tpd'] > 0 ? (int) floor( $t['tpd'] / $per_image ) : 0;
			if ( 0 === $by_rpd && 0 === $by_tpd ) {
				$unlimited = true; // No known daily cap (e.g. a paid key).
				continue;
			}
			$daily     = min( array_filter( array( $by_rpd, $by_tpd ) ) );
			$capacity += $daily;
		}

		// Pacing: auto = derive from combined requests-per-minute; else manual.
		if ( $this->settings->get( 'auto_pace', 1 ) && $combined_rpm > 0 ) {
			$throttle = (int) ceil( 60000 / $combined_rpm );
		} else {
			$throttle = (int) $this->settings->get( 'throttle_ms', 1500 );
		}
		$throttle = max( 200, min( 30000, $throttle ) );

		return array(
			'throttle_ms' => $throttle,
			'capacity'    => $capacity,
			'unlimited'   => $unlimited,
			'providers'   => $set,
		);
	}

	/**
	 * Register global hooks.
	 */
	private function hooks() {
		// Auto-generate on new uploads when enabled.
		add_action( 'add_attachment', array( $this, 'maybe_generate_on_upload' ) );

		// "Settings" link on the Plugins list row.
		add_filter( 'plugin_action_links_' . OIAT_BASENAME, array( $this, 'action_links' ) );
	}

	/**
	 * Auto-generate alt text right after an image is uploaded, if enabled.
	 *
	 * @param int $attachment_id Attachment post ID.
	 */
	public function maybe_generate_on_upload( $attachment_id ) {
		if ( ! $this->settings->get( 'auto_on_upload' ) ) {
			return;
		}
		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			return;
		}
		// On-upload always writes directly (there is no review UI at upload time).
		$this->generator->generate_fields( $attachment_id, $this->settings->enabled_fields(), array( 'apply' => true ) );
	}

	/**
	 * Add a Settings link to the plugin row.
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public function action_links( $links ) {
		$url  = admin_url( 'upload.php?page=oiat-settings' );
		$link = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'onylogy-image-alt-text' ) . '</a>';
		array_unshift( $links, $link );
		return $links;
	}

	/**
	 * Activation: seed default options if not present.
	 *
	 * Runs in isolation before plugins_loaded fires for this plugin, so the
	 * settings class is not yet autoloaded — require it explicitly first.
	 */
	public static function activate() {
		require_once OIAT_DIR . 'includes/class-settings.php';

		// Carry settings/log over from the pre-rename prefix (wpiat_ -> oiat_).
		foreach ( array( 'settings', 'activity_log' ) as $key ) {
			$old = get_option( 'wpiat_' . $key );
			if ( false !== $old && false === get_option( 'oiat_' . $key ) ) {
				add_option( 'oiat_' . $key, $old );
			}
		}

		if ( false === get_option( OIAT_Settings::OPTION_KEY ) ) {
			add_option( OIAT_Settings::OPTION_KEY, OIAT_Settings::defaults() );
		}
	}
}
