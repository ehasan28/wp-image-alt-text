<?php
/**
 * Lightweight activity log with undo support.
 *
 * Stores the last N actions in an option. Each entry records the attachment,
 * field, the previous value (for undo) and the new value.
 *
 * @package Onylogy_Image_Alt_Text
 */

defined( 'ABSPATH' ) || exit;

/**
 * Activity logger.
 */
class OIAT_Logger {

	const OPTION_KEY = 'oiat_activity_log';
	const MAX_ROWS   = 200;

	/**
	 * Record an applied change.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $field         Field key (alt|caption|description|title).
	 * @param string $old           Previous value.
	 * @param string $new           New value.
	 */
	public function record( $attachment_id, $field, $old, $new ) {
		$log = $this->all();

		array_unshift(
			$log,
			array(
				'id'    => (int) $attachment_id,
				'field' => sanitize_key( $field ),
				'old'   => (string) $old,
				'new'   => (string) $new,
				'time'  => time(),
				'user'  => get_current_user_id(),
			)
		);

		$log = array_slice( $log, 0, self::MAX_ROWS );
		update_option( self::OPTION_KEY, $log, false );
	}

	/**
	 * Get all log rows (newest first).
	 *
	 * @return array
	 */
	public function all() {
		$log = get_option( self::OPTION_KEY, array() );
		return is_array( $log ) ? $log : array();
	}

	/**
	 * Clear the log.
	 */
	public function clear() {
		delete_option( self::OPTION_KEY );
	}
}
