<?php
/**
 * Attachment helpers: query images, read/write the native media fields.
 *
 * The whole point of the plugin: we write to the SAME fields the Media editor
 * uses, so results look exactly like a human typed them in.
 *
 * @package Onylogy_Image_Alt_Text
 */

defined( 'ABSPATH' ) || exit;

/**
 * Attachment field reader/writer.
 */
class OIAT_Attachments {

	const ALT_META_KEY = '_wp_attachment_image_alt';

	/**
	 * Read the current value of a field for an attachment.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $field         alt|caption|description|title.
	 * @return string
	 */
	public function get_field( $attachment_id, $field ) {
		switch ( $field ) {
			case 'alt':
				return (string) get_post_meta( $attachment_id, self::ALT_META_KEY, true );
			case 'caption':
				return (string) get_post_field( 'post_excerpt', $attachment_id );
			case 'description':
				return (string) get_post_field( 'post_content', $attachment_id );
			case 'title':
				return (string) get_post_field( 'post_title', $attachment_id );
		}
		return '';
	}

	/**
	 * Write a value into the native field (same as the Media editor Update button).
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $field         alt|caption|description|title.
	 * @param string $value         New value.
	 * @return true|WP_Error
	 */
	public function set_field( $attachment_id, $field, $value ) {
		if ( 'alt' === $field ) {
			update_post_meta( $attachment_id, self::ALT_META_KEY, sanitize_text_field( $value ) );
			return true;
		}

		$map = array(
			'caption'     => 'post_excerpt',
			'description' => 'post_content',
			'title'       => 'post_title',
		);

		if ( ! isset( $map[ $field ] ) ) {
			return new WP_Error( 'oiat_bad_field', __( 'Unknown field.', 'onylogy-image-alt-text' ) );
		}

		$result = wp_update_post(
			array(
				'ID'          => $attachment_id,
				$map[ $field ] => 'title' === $field ? sanitize_text_field( $value ) : wp_kses_post( $value ),
			),
			true
		);

		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Get an absolute file path for the full-size image, for base64 encoding.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string|false
	 */
	public function get_file_path( $attachment_id ) {
		$path = get_attached_file( $attachment_id );
		return ( $path && file_exists( $path ) ) ? $path : false;
	}

	/**
	 * Public URL to a reasonably sized version of the image (for URL-based providers).
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string
	 */
	public function get_image_url( $attachment_id ) {
		$src = wp_get_attachment_image_src( $attachment_id, 'large' );
		if ( $src && ! empty( $src[0] ) ) {
			return $src[0];
		}
		return (string) wp_get_attachment_url( $attachment_id );
	}

	/**
	 * Count image attachments, optionally only those missing alt text.
	 *
	 * @param bool $missing_alt_only Only count images with empty alt.
	 * @return int
	 */
	public function count_images( $missing_alt_only = false ) {
		return count( $this->get_image_ids( $missing_alt_only, -1 ) );
	}

	/**
	 * Get image attachment IDs.
	 *
	 * @param bool $missing_alt_only Only images with empty/missing alt.
	 * @param int  $limit            Max IDs (-1 = all).
	 * @return int[]
	 */
	public function get_image_ids( $missing_alt_only = false, $limit = -1 ) {
		$args = array(
			'post_type'      => 'attachment',
			'post_mime_type' => 'image',
			'post_status'    => 'inherit',
			'posts_per_page' => $limit,
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		);

		if ( $missing_alt_only ) {
			// Finding images with empty/missing alt text unavoidably needs a meta
			// query; it runs only on the admin Bulk screen, not on the front end.
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'relation' => 'OR',
				array(
					'key'     => self::ALT_META_KEY,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => self::ALT_META_KEY,
					'value'   => '',
					'compare' => '=',
				),
			);
		}

		$q = new WP_Query( $args );
		return array_map( 'intval', $q->posts );
	}
}
