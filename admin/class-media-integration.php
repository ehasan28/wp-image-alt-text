<?php
/**
 * Media Library integration: a per-image "Generate alt text" button in the
 * attachment details, plus a bulk action in the Media list view.
 *
 * @package Onylogy_Image_Alt_Text
 */

defined( 'ABSPATH' ) || exit;

/**
 * Media integration.
 */
class OIAT_Media_Integration {

	/**
	 * Hook up integrations.
	 */
	public function __construct() {
		// Button + field in the attachment edit panel.
		add_filter( 'attachment_fields_to_edit', array( $this, 'add_button' ), 10, 2 );

		// Small script to power the single-image button on media screens.
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );

		// Bulk action on the Media list table.
		add_filter( 'bulk_actions-upload', array( $this, 'register_bulk_action' ) );
		add_filter( 'handle_bulk_actions-upload', array( $this, 'handle_bulk_action' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'bulk_notice' ) );
	}

	/**
	 * Enqueue the single-button script on media screens.
	 *
	 * @param string $hook Admin page hook.
	 */
	public function assets( $hook ) {
		if ( ! in_array( $hook, array( 'upload.php', 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		wp_enqueue_style( 'oiat-admin', OIAT_URL . 'assets/css/admin.css', array(), OIAT_VERSION );
		wp_enqueue_script( 'oiat-toast', OIAT_URL . 'assets/js/toast.js', array(), OIAT_VERSION, true );
		wp_enqueue_script( 'oiat-media', OIAT_URL . 'assets/js/media.js', array( 'jquery', 'wp-api-fetch', 'oiat-toast' ), OIAT_VERSION, true );
		wp_localize_script(
			'oiat-media',
			'OIAT_MEDIA',
			array(
				'restUrl' => esc_url_raw( rest_url( OIAT_REST::NS ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'mode'    => oiat()->settings->get( 'mode', 'review' ),
				'i18n'    => array(
					'generate'   => __( 'Generate alt text (AI)', 'onylogy-image-alt-text' ),
					'regenerate' => __( 'Regenerate', 'onylogy-image-alt-text' ),
					'push'       => __( 'Use in Alt Text ↑', 'onylogy-image-alt-text' ),
					'generating' => __( 'Generating…', 'onylogy-image-alt-text' ),
					'pushed'     => __( 'Added to Alternative Text.', 'onylogy-image-alt-text' ),
					'error'      => __( 'Generation failed:', 'onylogy-image-alt-text' ),
				),
			)
		);
	}

	/**
	 * Add a Generate button to the attachment edit fields.
	 *
	 * @param array   $fields Attachment fields.
	 * @param WP_Post $post   Attachment post.
	 * @return array
	 */
	public function add_button( $fields, $post ) {
		if ( ! wp_attachment_is_image( $post->ID ) ) {
			return $fields;
		}

		$id     = (int) $post->ID;
		$labels = array(
			'alt'         => __( 'Alt Text', 'onylogy-image-alt-text' ),
			'caption'     => __( 'Caption', 'onylogy-image-alt-text' ),
			'description' => __( 'Description', 'onylogy-image-alt-text' ),
			'title'       => __( 'Title', 'onylogy-image-alt-text' ),
		);

		// One control per field the user has enabled in Settings.
		$enabled = oiat()->settings->enabled_fields();

		$boxes = '';
		foreach ( $enabled as $field ) {
			$label = isset( $labels[ $field ] ) ? $labels[ $field ] : $field;
			$boxes .= sprintf(
				'<div class="oiat-media-box" data-id="%1$d" data-field="%2$s">
					<div class="oiat-media-head">
						<button type="button" class="button oiat-generate-btn">%3$s</button>
						<span class="oiat-inline-status" aria-live="polite"></span>
					</div>
					<div class="oiat-media-out" hidden>
						<textarea class="oiat-media-text" rows="2"></textarea>
						<div class="oiat-media-actions">
							<button type="button" class="button button-primary oiat-media-push">%4$s</button>
							<button type="button" class="button oiat-media-regen">%5$s</button>
						</div>
					</div>
				</div>',
				$id,
				esc_attr( $field ),
				/* translators: %s: field name. */
				esc_html( sprintf( __( 'Generate %s (AI)', 'onylogy-image-alt-text' ), $label ) ),
				/* translators: %s: field name. */
				esc_html( sprintf( __( 'Use in %s ↑', 'onylogy-image-alt-text' ), $label ) ),
				esc_html__( 'Regenerate', 'onylogy-image-alt-text' )
			);
		}

		$fields['oiat_generate'] = array(
			'label' => __( 'AI Fields', 'onylogy-image-alt-text' ),
			'input' => 'html',
			'html'  => '<div class="oiat-media-panel">' . $boxes . '</div>',
			'helps' => __( 'Generate a suggestion for each enabled field, then click “Use in …” to push it into that field. Manage which fields appear under Media → Alt Text (AI) → Settings.', 'onylogy-image-alt-text' ),
		);

		return $fields;
	}

	/**
	 * Register the "Generate alt text" bulk action.
	 *
	 * @param array $actions Existing actions.
	 * @return array
	 */
	public function register_bulk_action( $actions ) {
		$actions['oiat_generate'] = __( 'Generate alt text (AI)', 'onylogy-image-alt-text' );
		return $actions;
	}

	/**
	 * Handle the bulk action: generate + apply for each selected image.
	 *
	 * For big libraries the dedicated Bulk Generate screen is recommended (it
	 * throttles and shows progress); this handles small selections synchronously.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Action name.
	 * @param int[]  $ids      Selected attachment IDs.
	 * @return string
	 */
	public function handle_bulk_action( $redirect, $action, $ids ) {
		if ( 'oiat_generate' !== $action ) {
			return $redirect;
		}
		if ( ! current_user_can( 'upload_files' ) ) {
			return $redirect;
		}

		$done = 0;
		foreach ( (array) $ids as $id ) {
			$id = (int) $id;
			// Only touch attachments this user is actually allowed to edit.
			if ( ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			$result = oiat()->generator->generate_for_attachment( $id, 'alt', array( 'apply' => true ) );
			if ( ! is_wp_error( $result ) && isset( $result['status'] ) && 'applied' === $result['status'] ) {
				$done++;
			}
		}

		return add_query_arg( 'oiat_done', $done, $redirect );
	}

	/**
	 * Show a notice after the bulk action runs.
	 */
	public function bulk_notice() {
		if ( ! isset( $_GET['oiat_done'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$done = (int) $_GET['oiat_done']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %d: number of images updated. */
					_n( 'Alt text generated for %d image.', 'Alt text generated for %d images.', $done, 'onylogy-image-alt-text' ),
					$done
				)
			)
		);
	}
}
