<?php
/**
 * Field Settings tab: general behaviour + per-field settings (with tooltips).
 *
 * @package WP_Image_Alt_Text
 *
 * @var WPIAT_Settings $settings Injected from admin page.
 */

defined( 'ABSPATH' ) || exit;

// This template is included from within WPIAT_Admin_Page::render(); its
// variables are method-scoped, not global.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$opt       = WPIAT_Settings::OPTION_KEY;
$fields_on = $settings->get( 'fields', array() );

/**
 * Render one field's settings card.
 *
 * @param string $key         Field key.
 * @param string $label       Display label.
 * @param string $max_key     Settings key for max length.
 * @param int    $max_default Default max length.
 * @param string $max_hint    Tooltip for the max-length field.
 * @param string $prompt_ph   Placeholder for the custom prompt.
 * @param string $note        Optional muted note shown under the toggle.
 */
$render_field = function ( $key, $label, $max_key, $max_default, $max_hint, $prompt_ph, $note = '' ) use ( $settings, $opt, $fields_on ) {
	?>
	<div class="wpiat-card wpiat-field-card">
		<div class="wpiat-field-card-head">
			<label class="wpiat-toggle">
				<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[fields][<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( ! empty( $fields_on[ $key ] ) ); ?> />
				<span class="wpiat-field-title"><?php echo esc_html( $label ); ?></span>
			</label>
			<?php
			echo wpiat_tip( sprintf( /* translators: %s: field name. */ __( 'Turn on to generate the %s field in bulk runs, on upload, and via its button on the image editor.', 'onylogy-image-alt-text' ), $label ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
		</div>

		<?php if ( $note ) : ?>
			<p class="wpiat-field-note"><?php echo esc_html( $note ); ?></p>
		<?php endif; ?>

		<div class="wpiat-field-card-body">
			<label class="wpiat-field">
				<span class="wpiat-label">
					<?php esc_html_e( 'When it already has content', 'onylogy-image-alt-text' ); ?>
					<?php echo wpiat_tip( __( '“Only if empty” protects text you already wrote. “Always regenerate” overwrites the existing value.', 'onylogy-image-alt-text' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</span>
				<select name="<?php echo esc_attr( $opt ); ?>[overwrite_<?php echo esc_attr( $key ); ?>]">
					<option value="empty" <?php selected( $settings->get( 'overwrite_' . $key ), 'empty' ); ?>><?php esc_html_e( 'Only if empty (protect existing)', 'onylogy-image-alt-text' ); ?></option>
					<option value="always" <?php selected( $settings->get( 'overwrite_' . $key ), 'always' ); ?>><?php esc_html_e( 'Always regenerate (overwrite)', 'onylogy-image-alt-text' ); ?></option>
				</select>
			</label>

			<label class="wpiat-field">
				<span class="wpiat-label">
					<?php esc_html_e( 'Max characters', 'onylogy-image-alt-text' ); ?>
					<?php echo wpiat_tip( $max_hint ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</span>
				<input type="number" min="20" max="1000" name="<?php echo esc_attr( $opt ); ?>[<?php echo esc_attr( $max_key ); ?>]" value="<?php echo esc_attr( $settings->get( $max_key, $max_default ) ); ?>" />
			</label>

			<label class="wpiat-field">
				<span class="wpiat-label">
					<?php esc_html_e( 'Custom prompt (optional)', 'onylogy-image-alt-text' ); ?>
					<?php echo wpiat_tip( __( 'Advanced: replace the instruction sent to the AI for this field. Leave blank to use the built-in, optimized prompt.', 'onylogy-image-alt-text' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</span>
				<textarea name="<?php echo esc_attr( $opt ); ?>[prompt_<?php echo esc_attr( $key ); ?>]" rows="2" placeholder="<?php echo esc_attr( $prompt_ph ); ?>"><?php echo esc_textarea( $settings->get( 'prompt_' . $key ) ); ?></textarea>
			</label>
		</div>
	</div>
	<?php
};
?>

<form method="post" action="options.php" class="wpiat-form">
	<?php settings_fields( 'wpiat_settings_group' ); ?>
	<input type="hidden" name="<?php echo esc_attr( $opt ); ?>[_section]" value="fields" />

	<div class="wpiat-card">
		<h2><?php esc_html_e( 'General behaviour', 'onylogy-image-alt-text' ); ?></h2>
		<p class="wpiat-muted"><?php esc_html_e( 'These apply to every field below.', 'onylogy-image-alt-text' ); ?></p>

		<label class="wpiat-field">
			<span class="wpiat-label">
				<?php esc_html_e( 'Mode', 'onylogy-image-alt-text' ); ?>
				<?php echo wpiat_tip( __( 'Review lets you approve or edit each suggestion before it is saved. Auto saves generated text immediately.', 'onylogy-image-alt-text' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</span>
			<select name="<?php echo esc_attr( $opt ); ?>[mode]">
				<option value="review" <?php selected( $settings->get( 'mode' ), 'review' ); ?>><?php esc_html_e( 'Review — approve before saving', 'onylogy-image-alt-text' ); ?></option>
				<option value="auto" <?php selected( $settings->get( 'mode' ), 'auto' ); ?>><?php esc_html_e( 'Auto — save automatically', 'onylogy-image-alt-text' ); ?></option>
			</select>
		</label>

		<label class="wpiat-toggle">
			<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[auto_on_upload]" value="1" <?php checked( $settings->get( 'auto_on_upload' ), 1 ); ?> />
			<span><?php esc_html_e( 'Automatically generate for new uploads', 'onylogy-image-alt-text' ); ?></span>
			<?php echo wpiat_tip( __( 'When on, each newly uploaded image is processed automatically using the fields you enable below.', 'onylogy-image-alt-text' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</label>
	</div>

	<h2 class="wpiat-section-title"><?php esc_html_e( 'Fields', 'onylogy-image-alt-text' ); ?></h2>
	<p class="wpiat-muted wpiat-fields-intro"><?php esc_html_e( 'Alternative text is on by default. Caption, Description and Title are optional — turn on the ones you want.', 'onylogy-image-alt-text' ); ?></p>

	<?php
	$render_field(
		'alt',
		__( 'Alternative text', 'onylogy-image-alt-text' ),
		'max_chars',
		90,
		__( 'Recommended 80–125 characters for accessibility & SEO. Screen readers truncate around 125.', 'onylogy-image-alt-text' ),
		__( 'Leave blank for the built-in SEO-optimized prompt.', 'onylogy-image-alt-text' ),
		__( 'The core field for accessibility and image SEO. Kept on by default.', 'onylogy-image-alt-text' )
	);
	$render_field(
		'caption',
		__( 'Caption', 'onylogy-image-alt-text' ),
		'max_caption_chars',
		160,
		__( 'Recommended 50–160 characters — one clear sentence readers see under the image.', 'onylogy-image-alt-text' ),
		__( 'Leave blank for the built-in caption prompt.', 'onylogy-image-alt-text' ),
		__( 'Optional. Visible text shown beneath the image in many themes.', 'onylogy-image-alt-text' )
	);
	$render_field(
		'description',
		__( 'Description', 'onylogy-image-alt-text' ),
		'max_description_chars',
		300,
		__( 'Recommended up to ~300 characters (2–3 sentences) for a fuller description.', 'onylogy-image-alt-text' ),
		__( 'Leave blank for the built-in description prompt.', 'onylogy-image-alt-text' ),
		__( 'Optional. A longer description used on attachment pages and by some galleries.', 'onylogy-image-alt-text' )
	);
	$render_field(
		'title',
		__( 'Title', 'onylogy-image-alt-text' ),
		'max_title_chars',
		60,
		__( 'Recommended 50–60 characters, like an SEO title.', 'onylogy-image-alt-text' ),
		__( 'Leave blank for the built-in title prompt.', 'onylogy-image-alt-text' ),
		__( 'Optional. The Title usually mirrors the file name — only enable this if you want the AI to rewrite it.', 'onylogy-image-alt-text' )
	);
	?>

	<?php submit_button( __( 'Save field settings', 'onylogy-image-alt-text' ) ); ?>
</form>

<div class="wpiat-card wpiat-card-advanced">
	<h2><?php esc_html_e( 'Reset', 'onylogy-image-alt-text' ); ?></h2>
	<div class="wpiat-danger">
		<p class="wpiat-muted" style="margin:0;flex:1 1 320px;">
			<?php esc_html_e( 'Restore every plugin setting (provider, keys, fields, prompts, lengths, pacing) to its default and clear the activity log — the fresh, first-install experience. It does NOT change any text already saved on your images.', 'onylogy-image-alt-text' ); ?>
		</p>
		<button type="button" class="button" id="wpiat-reset"><?php esc_html_e( 'Reset all settings', 'onylogy-image-alt-text' ); ?></button>
	</div>
</div>
