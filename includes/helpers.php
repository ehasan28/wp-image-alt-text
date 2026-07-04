<?php
/**
 * Small view helpers.
 *
 * @package WP_Image_Alt_Text
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'wpiat_tip' ) ) {
	/**
	 * Render a small "?" tooltip trigger. The bubble is drawn from data-tip in CSS,
	 * and the same text is exposed to screen readers via aria-label.
	 *
	 * @param string $text Tooltip text.
	 * @return string HTML.
	 */
	function wpiat_tip( $text ) {
		return '<span class="wpiat-tip" tabindex="0" role="note" aria-label="'
			. esc_attr( $text ) . '" data-tip="' . esc_attr( $text ) . '">?</span>';
	}
}
