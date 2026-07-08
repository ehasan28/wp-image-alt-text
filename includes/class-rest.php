<?php
/**
 * REST endpoints that power the single-image button and the bulk loop.
 *
 * Everything is guarded by capability + nonce (WP REST cookie auth).
 *
 * @package WP_Image_Alt_Text
 */

defined( 'ABSPATH' ) || exit;

/**
 * REST controller.
 */
class WPIAT_REST {

	const NS = 'wpiat/v1';

	/**
	 * Generator.
	 *
	 * @var WPIAT_Generator
	 */
	private $generator;

	/**
	 * Settings.
	 *
	 * @var WPIAT_Settings
	 */
	private $settings;

	/**
	 * Attachments.
	 *
	 * @var WPIAT_Attachments
	 */
	private $attachments;

	/**
	 * Constructor.
	 *
	 * @param WPIAT_Generator   $generator   Generator.
	 * @param WPIAT_Settings    $settings    Settings.
	 * @param WPIAT_Attachments $attachments Attachments.
	 */
	public function __construct( $generator, $settings, $attachments ) {
		$this->generator   = $generator;
		$this->settings    = $settings;
		$this->attachments = $attachments;
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Permission check: user can upload/manage media (baseline for listing).
	 *
	 * @return bool
	 */
	public function can_manage() {
		return current_user_can( 'upload_files' );
	}

	/**
	 * Permission check for actions that touch a specific attachment: the user
	 * must be allowed to edit that exact attachment, not merely upload files.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public function can_edit_attachment( $request ) {
		$id = (int) $request['id'];
		return $id > 0 && current_user_can( 'edit_post', $id );
	}

	/**
	 * Register routes.
	 */
	public function routes() {
		register_rest_route(
			self::NS,
			'/generate',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( $this, 'can_edit_attachment' ),
				'callback'            => array( $this, 'generate' ),
				'args'                => array(
					'id'    => array( 'required' => true, 'type' => 'integer' ),
					'field' => array( 'default' => 'alt', 'type' => 'string' ),
					'apply' => array( 'default' => false, 'type' => 'boolean' ),
					'force' => array( 'default' => false, 'type' => 'boolean' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/generate-fields',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( $this, 'can_edit_attachment' ),
				'callback'            => array( $this, 'generate_fields' ),
				'args'                => array(
					'id'    => array( 'required' => true, 'type' => 'integer' ),
					'apply' => array( 'default' => false, 'type' => 'boolean' ),
					'force' => array( 'default' => false, 'type' => 'boolean' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/apply',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( $this, 'can_edit_attachment' ),
				'callback'            => array( $this, 'apply' ),
				'args'                => array(
					'id'    => array( 'required' => true, 'type' => 'integer' ),
					'field' => array( 'default' => 'alt', 'type' => 'string' ),
					'text'  => array( 'required' => true, 'type' => 'string' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/reset',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( $this, 'can_reset' ),
				'callback'            => array( $this, 'reset' ),
			)
		);

		register_rest_route(
			self::NS,
			'/clear-log',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( $this, 'can_reset' ),
				'callback'            => array( $this, 'clear_log' ),
			)
		);

		register_rest_route(
			self::NS,
			'/queue',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => array( $this, 'can_manage' ),
				'callback'            => array( $this, 'queue' ),
				'args'                => array(
					'missing_only' => array( 'default' => true, 'type' => 'boolean' ),
				),
			)
		);
	}

	/**
	 * Generate (and optionally apply) for a single attachment.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function generate( $req ) {
		$id    = (int) $req->get_param( 'id' );
		$field = sanitize_key( $req->get_param( 'field' ) );
		$apply = (bool) $req->get_param( 'apply' );
		$force = (bool) $req->get_param( 'force' );

		$result = $this->generator->generate_for_attachment( $id, $field, array( 'apply' => $apply, 'force' => $force ) );

		if ( is_wp_error( $result ) ) {
			$data      = $result->get_error_data();
			$http_code = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400;
			return new WP_REST_Response(
				array(
					'ok'          => false,
					'id'          => $id,
					'code'        => $result->get_error_code(),
					'message'     => $result->get_error_message(),
					'retry_after' => is_array( $data ) && isset( $data['retry_after'] ) ? (int) $data['retry_after'] : 0,
				),
				$http_code
			);
		}

		$result['ok'] = true;
		$result['id'] = $id;
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Generate all enabled fields for a single attachment (one API call).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public function generate_fields( $req ) {
		$id     = (int) $req->get_param( 'id' );
		$apply  = (bool) $req->get_param( 'apply' );
		$force  = (bool) $req->get_param( 'force' );
		$fields = $this->settings->enabled_fields();

		$result = wpiat()->generator->generate_fields( $id, $fields, array( 'apply' => $apply, 'force' => $force ) );

		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			$http = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400;
			return new WP_REST_Response(
				array(
					'ok'          => false,
					'id'          => $id,
					'code'        => $result->get_error_code(),
					'message'     => $result->get_error_message(),
					'retry_after' => is_array( $data ) && isset( $data['retry_after'] ) ? (int) $data['retry_after'] : 0,
				),
				$http
			);
		}

		$result['id']    = $id;
		$result['thumb'] = wp_get_attachment_image_url( $id, 'thumbnail' );
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Apply an (edited) value from Review mode.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function apply( $req ) {
		$id    = (int) $req->get_param( 'id' );
		$field = sanitize_key( $req->get_param( 'field' ) );
		$text  = (string) $req->get_param( 'text' );

		if ( ! wp_attachment_is_image( $id ) ) {
			return new WP_Error( 'wpiat_not_image', __( 'Not an image.', 'onylogy-image-alt-text' ), array( 'status' => 400 ) );
		}

		$old   = $this->attachments->get_field( $id, $field );
		$saved = $this->attachments->set_field( $id, $field, $text );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		wpiat()->logger->record( $id, $field, $old, $text );

		return new WP_REST_Response( array( 'ok' => true, 'id' => $id, 'text' => $text ), 200 );
	}

	/**
	 * Reset is more sensitive than generation — require an admin.
	 *
	 * @return bool
	 */
	public function can_reset() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Reset all settings to defaults and clear the activity log.
	 *
	 * @return WP_REST_Response
	 */
	public function reset() {
		update_option( WPIAT_Settings::OPTION_KEY, WPIAT_Settings::defaults() );
		wpiat()->logger->clear();
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * Clear the activity log.
	 *
	 * @return WP_REST_Response
	 */
	public function clear_log() {
		wpiat()->logger->clear();
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * Return the list of attachment IDs to process, plus counts.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public function queue( $req ) {
		$missing_only = (bool) $req->get_param( 'missing_only' );
		$ids          = $this->attachments->get_image_ids( $missing_only, -1 );
		$pacing       = wpiat()->pacing();

		return new WP_REST_Response(
			array(
				'ok'             => true,
				'ids'            => $ids,
				'total'          => count( $ids ),
				'batch_size'     => (int) $this->settings->get( 'batch_size', 3 ),
				'batch_pause_ms' => (int) $this->settings->get( 'batch_pause_sec', 0 ) * 1000,
				'throttle_ms'    => $pacing['throttle_ms'],
				'capacity'       => $pacing['capacity'],
				'mode'           => $this->settings->get( 'mode', 'review' ),
				'fields'         => $this->settings->enabled_fields(),
			),
			200
		);
	}
}
