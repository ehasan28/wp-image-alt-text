<?php
/**
 * Main plugin bootstrap: loads dependencies and wires up hooks.
 *
 * @package WP_Image_Alt_Text
 */

defined( 'ABSPATH' ) || exit;

/**
 * Core singleton.
 */
final class WPIAT_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var WPIAT_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Settings handler.
	 *
	 * @var WPIAT_Settings
	 */
	public $settings;

	/**
	 * Provider registry.
	 *
	 * @var WPIAT_Provider_Registry
	 */
	public $providers;

	/**
	 * Generator (image -> text orchestration).
	 *
	 * @var WPIAT_Generator
	 */
	public $generator;

	/**
	 * Attachment helper.
	 *
	 * @var WPIAT_Attachments
	 */
	public $attachments;

	/**
	 * Activity logger.
	 *
	 * @var WPIAT_Logger
	 */
	public $logger;

	/**
	 * Get the singleton.
	 *
	 * @return WPIAT_Plugin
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
		$inc = WPIAT_DIR . 'includes/';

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
			require_once WPIAT_DIR . 'admin/class-admin-page.php';
			require_once WPIAT_DIR . 'admin/class-media-integration.php';
		}
	}

	/**
	 * Instantiate services and store references.
	 */
	private function init_services() {
		$this->logger      = new WPIAT_Logger();
		$this->settings    = new WPIAT_Settings();
		$this->providers   = new WPIAT_Provider_Registry();
		$this->attachments = new WPIAT_Attachments();
		$this->generator   = new WPIAT_Generator( $this->settings, $this->providers, $this->attachments, $this->logger );

		// REST/AJAX endpoints.
		new WPIAT_REST( $this->generator, $this->settings, $this->attachments );

		if ( is_admin() ) {
			new WPIAT_Admin_Page( $this->settings, $this->providers );
			new WPIAT_Media_Integration();
		}
	}

	/**
	 * Register global hooks.
	 */
	private function hooks() {
		add_action( 'init', array( $this, 'load_textdomain' ) );

		// Auto-generate on new uploads when enabled.
		add_action( 'add_attachment', array( $this, 'maybe_generate_on_upload' ) );

		// "Settings" link on the Plugins list row.
		add_filter( 'plugin_action_links_' . WPIAT_BASENAME, array( $this, 'action_links' ) );
	}

	/**
	 * Load translations.
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'wp-image-alt-text', false, dirname( WPIAT_BASENAME ) . '/languages' );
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
		$url  = admin_url( 'upload.php?page=wpiat-settings' );
		$link = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'wp-image-alt-text' ) . '</a>';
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
		require_once WPIAT_DIR . 'includes/class-settings.php';

		if ( false === get_option( WPIAT_Settings::OPTION_KEY ) ) {
			add_option( WPIAT_Settings::OPTION_KEY, WPIAT_Settings::defaults() );
		}
	}
}
