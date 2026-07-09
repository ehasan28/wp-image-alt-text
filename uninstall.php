<?php
/**
 * Uninstall cleanup.
 *
 * Removes plugin options only. Generated alt text lives in native WordPress
 * fields (_wp_attachment_image_alt, post fields) and is intentionally LEFT
 * IN PLACE so the accessibility/SEO work survives uninstalling the plugin.
 *
 * @package Onylogy_Image_Alt_Text
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'oiat_settings' );
delete_option( 'oiat_activity_log' );

// Clean up options from the pre-rename prefix, if any remain.
delete_option( 'wpiat_settings' );
delete_option( 'wpiat_activity_log' );
