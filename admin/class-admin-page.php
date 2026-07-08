<?php
/**
 * Admin submenu (under Media): Settings + Bulk Generate screens.
 *
 * @package WP_Image_Alt_Text
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin page controller.
 */
class WPIAT_Admin_Page {

	const HOOK_SUFFIX = 'media_page_wpiat-settings';

	/**
	 * Settings.
	 *
	 * @var WPIAT_Settings
	 */
	private $settings;

	/**
	 * Providers.
	 *
	 * @var WPIAT_Provider_Registry
	 */
	private $providers;

	/**
	 * Constructor.
	 *
	 * @param WPIAT_Settings          $settings  Settings.
	 * @param WPIAT_Provider_Registry $providers Providers.
	 */
	public function __construct( $settings, $providers ) {
		$this->settings  = $settings;
		$this->providers = $providers;

		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	/**
	 * Add the submenu under Media.
	 */
	public function menu() {
		add_submenu_page(
			'upload.php',
			__( 'Onylogy Image Alt Text', 'onylogy-image-alt-text' ),
			__( 'Image Alt Text', 'onylogy-image-alt-text' ),
			'upload_files',
			'wpiat-settings',
			array( $this, 'render' )
		);
	}

	/**
	 * Enqueue admin assets on our screen only.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function assets( $hook ) {
		if ( 'media_page_wpiat-settings' !== $hook ) {
			return;
		}

		wp_enqueue_style( 'wpiat-admin', WPIAT_URL . 'assets/css/admin.css', array(), WPIAT_VERSION );

		wp_enqueue_script( 'wpiat-toast', WPIAT_URL . 'assets/js/toast.js', array(), WPIAT_VERSION, true );
		wp_enqueue_script( 'wpiat-bulk', WPIAT_URL . 'assets/js/bulk.js', array( 'wp-api-fetch', 'wpiat-toast' ), WPIAT_VERSION, true );
		wp_localize_script(
			'wpiat-bulk',
			'WPIAT',
			array(
				'restUrl'     => esc_url_raw( rest_url( WPIAT_REST::NS ) ),
				'nonce'       => wp_create_nonce( 'wp_rest' ),
				'mode'        => $this->settings->get( 'mode', 'review' ),
				'fieldLabels' => array(
					'alt'         => __( 'Alt', 'onylogy-image-alt-text' ),
					'caption'     => __( 'Caption', 'onylogy-image-alt-text' ),
					'description' => __( 'Description', 'onylogy-image-alt-text' ),
					'title'       => __( 'Title', 'onylogy-image-alt-text' ),
				),
				'i18n'    => array(
					'generating' => __( 'Generating…', 'onylogy-image-alt-text' ),
					'applied'    => __( 'Saved', 'onylogy-image-alt-text' ),
					'save'       => __( 'Save', 'onylogy-image-alt-text' ),
					'saveAll'    => __( 'Save all', 'onylogy-image-alt-text' ),
					'skipped'    => __( 'Skipped', 'onylogy-image-alt-text' ),
					'failed'     => __( 'Failed', 'onylogy-image-alt-text' ),
					'done'       => __( 'All done.', 'onylogy-image-alt-text' ),
					'paused'     => __( 'Rate limit — pausing', 'onylogy-image-alt-text' ),
				),
			)
		);
	}

	/**
	 * Render the tabbed page.
	 */
	public function render() {
		if ( ! current_user_can( 'upload_files' ) ) {
			return;
		}

		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'fields'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = in_array( $tab, array( 'fields', 'engine', 'bulk', 'log', 'guide' ), true ) ? $tab : 'fields';

		$settings  = $this->settings;
		$providers = $this->providers;

		echo '<div class="wrap wpiat-wrap">';
		echo '<h1 class="wpiat-title">' . esc_html__( 'Onylogy Image Alt Text', 'onylogy-image-alt-text' ) . ' <a class="wpiat-badge" href="https://onylogy.com" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Onylogy Studio', 'onylogy-image-alt-text' ) . '</a></h1>';

		$base = admin_url( 'upload.php?page=wpiat-settings' );
		$tabs = array(
			'fields' => __( 'Field Settings', 'onylogy-image-alt-text' ),
			'engine' => __( 'AI & Performance', 'onylogy-image-alt-text' ),
			'bulk'   => __( 'Bulk Generate', 'onylogy-image-alt-text' ),
			'log'    => __( 'Activity Log', 'onylogy-image-alt-text' ),
			'guide'  => __( 'Guide & Limits', 'onylogy-image-alt-text' ),
		);
		echo '<nav class="wpiat-tabs">';
		foreach ( $tabs as $slug => $label ) {
			printf(
				'<a href="%s" class="wpiat-tab %s">%s</a>',
				esc_url( add_query_arg( 'tab', $slug, $base ) ),
				$slug === $tab ? 'is-active' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';

		$views = array(
			'fields' => 'admin/views/fields.php',
			'engine' => 'admin/views/engine.php',
			'bulk'   => 'admin/views/bulk.php',
			'log'    => 'admin/views/log.php',
			'guide'  => 'admin/views/guide.php',
		);
		require WPIAT_DIR . $views[ $tab ];

		echo '</div>';
	}
}
