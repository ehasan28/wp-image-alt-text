<?php
/**
 * Bulk Generate tab view.
 *
 * @package WP_Image_Alt_Text
 *
 * @var WPIAT_Settings $settings Injected from admin page.
 */

defined( 'ABSPATH' ) || exit;

// This template is included from within WPIAT_Admin_Page::render(); its
// variables are method-scoped, not global.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$attachments  = wpiat()->attachments;
$total_images = $attachments->count_images( false );
$missing      = $attachments->count_images( true );
$provider_ok  = '' !== $settings->get_api_key();

$field_labels  = array(
	'alt'         => __( 'Alt text', 'onylogy-image-alt-text' ),
	'caption'     => __( 'Caption', 'onylogy-image-alt-text' ),
	'description' => __( 'Description', 'onylogy-image-alt-text' ),
	'title'       => __( 'Title', 'onylogy-image-alt-text' ),
);
$enabled_names = array();
foreach ( $settings->enabled_fields() as $f ) {
	$enabled_names[] = isset( $field_labels[ $f ] ) ? $field_labels[ $f ] : $f;
}
?>

<div class="wpiat-card">
	<h2><?php esc_html_e( 'Bulk Generate', 'onylogy-image-alt-text' ); ?></h2>
	<p class="wpiat-muted">
		<?php
		echo esc_html(
			sprintf(
				/* translators: %s: comma-separated field names. */
				__( 'Generating: %s. Change which fields in Settings.', 'onylogy-image-alt-text' ),
				implode( ', ', $enabled_names )
			)
		);
		?>
	</p>

	<?php if ( ! $provider_ok ) : ?>
		<div class="wpiat-warning">
			<?php
			printf(
				/* translators: %s: settings tab URL. */
				wp_kses_post( __( 'No API key set for the selected provider. <a href="%s">Add a key in Settings</a> first.', 'onylogy-image-alt-text' ) ),
				esc_url( admin_url( 'upload.php?page=wpiat-settings&tab=settings' ) )
			);
			?>
		</div>
	<?php endif; ?>

	<div class="wpiat-stats">
		<div class="wpiat-stat">
			<span class="wpiat-stat-num" id="wpiat-total-images"><?php echo esc_html( number_format_i18n( $total_images ) ); ?></span>
			<span class="wpiat-stat-label"><?php esc_html_e( 'Images total', 'onylogy-image-alt-text' ); ?></span>
		</div>
		<div class="wpiat-stat">
			<span class="wpiat-stat-num" id="wpiat-missing-images"><?php echo esc_html( number_format_i18n( $missing ) ); ?></span>
			<span class="wpiat-stat-label"><?php esc_html_e( 'Missing alt text', 'onylogy-image-alt-text' ); ?></span>
		</div>
	</div>

	<label class="wpiat-toggle">
		<input type="checkbox" id="wpiat-missing-only" checked />
		<span><?php esc_html_e( 'Only images that are missing alt text', 'onylogy-image-alt-text' ); ?></span>
	</label>

	<p class="wpiat-muted">
		<?php
		echo esc_html(
			sprintf(
				/* translators: %s: current mode. */
				__( 'Current mode: %s. Change it in Settings.', 'onylogy-image-alt-text' ),
				'review' === $settings->get( 'mode' ) ? __( 'Review (approve each)', 'onylogy-image-alt-text' ) : __( 'Auto (save automatically)', 'onylogy-image-alt-text' )
			)
		);
		?>
	</p>

	<div class="wpiat-actions">
		<button type="button" class="button button-primary wpiat-start" id="wpiat-start" <?php disabled( ! $provider_ok ); ?>><?php esc_html_e( 'Start', 'onylogy-image-alt-text' ); ?></button>
		<button type="button" class="button wpiat-stop" id="wpiat-stop" disabled><?php esc_html_e( 'Stop', 'onylogy-image-alt-text' ); ?></button>
	</div>

	<div class="wpiat-progress-wrap" id="wpiat-progress-wrap" hidden>
		<div class="wpiat-progress"><div class="wpiat-progress-bar" id="wpiat-progress-bar"></div></div>
		<div class="wpiat-progress-meta">
			<span id="wpiat-progress-text">0 / 0</span>
			<span id="wpiat-progress-status"></span>
		</div>
	</div>

	<div class="wpiat-results-bar" id="wpiat-results-bar" hidden>
		<span class="wpiat-muted" id="wpiat-results-count"></span>
		<span class="wpiat-results-actions">
			<button type="button" class="button button-primary wpiat-save-all" id="wpiat-save-all" hidden><?php esc_html_e( 'Save all', 'onylogy-image-alt-text' ); ?></button>
			<button type="button" class="button wpiat-clear-results" id="wpiat-clear-results"><?php esc_html_e( 'Clear results', 'onylogy-image-alt-text' ); ?></button>
		</span>
	</div>

	<div class="wpiat-results" id="wpiat-results" aria-live="polite"></div>
</div>

<p class="wpiat-muted wpiat-note">
	<?php esc_html_e( 'Note: keep this tab open while generating. If you leave and return, an unfinished run resumes automatically. Results are remembered on this browser until you clear them.', 'onylogy-image-alt-text' ); ?>
</p>
