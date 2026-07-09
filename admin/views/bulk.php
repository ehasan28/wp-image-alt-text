<?php
/**
 * Bulk Generate tab view.
 *
 * @package Onylogy_Image_Alt_Text
 *
 * @var OIAT_Settings $settings Injected from admin page.
 */

defined( 'ABSPATH' ) || exit;

// This template is included from within OIAT_Admin_Page::render(); its
// variables are method-scoped, not global.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$attachments  = oiat()->attachments;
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

<div class="oiat-card">
	<h2><?php esc_html_e( 'Bulk Generate', 'onylogy-image-alt-text' ); ?></h2>
	<p class="oiat-muted">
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
		<div class="oiat-warning">
			<?php
			printf(
				/* translators: %s: settings tab URL. */
				wp_kses_post( __( 'No API key set for the selected provider. <a href="%s">Add a key in Settings</a> first.', 'onylogy-image-alt-text' ) ),
				esc_url( admin_url( 'upload.php?page=oiat-settings&tab=settings' ) )
			);
			?>
		</div>
	<?php endif; ?>

	<div class="oiat-stats">
		<div class="oiat-stat">
			<span class="oiat-stat-num" id="oiat-total-images"><?php echo esc_html( number_format_i18n( $total_images ) ); ?></span>
			<span class="oiat-stat-label"><?php esc_html_e( 'Images total', 'onylogy-image-alt-text' ); ?></span>
		</div>
		<div class="oiat-stat">
			<span class="oiat-stat-num" id="oiat-missing-images"><?php echo esc_html( number_format_i18n( $missing ) ); ?></span>
			<span class="oiat-stat-label"><?php esc_html_e( 'Missing alt text', 'onylogy-image-alt-text' ); ?></span>
		</div>
	</div>

	<label class="oiat-toggle">
		<input type="checkbox" id="oiat-missing-only" checked />
		<span><?php esc_html_e( 'Only images that are missing alt text', 'onylogy-image-alt-text' ); ?></span>
	</label>

	<p class="oiat-muted">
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

	<?php
	$pacing      = oiat()->pacing();
	$capacity    = (int) $pacing['capacity'];
	$default_run = $capacity > 0 ? min( max( $missing, 1 ), $capacity ) : min( max( $missing, 1 ), 100 );
	?>
	<div class="oiat-run-controls">
		<label class="oiat-field oiat-run-limit-field">
			<span class="oiat-label">
				<?php esc_html_e( 'Process up to this many images now', 'onylogy-image-alt-text' ); ?>
				<?php echo oiat_tip( __( 'One run processes at most this many images, so you can do a library in daily chunks that fit your provider’s free limit. 0 = no cap.', 'onylogy-image-alt-text' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</span>
			<input type="number" id="oiat-run-limit" min="0" step="1" value="<?php echo esc_attr( $default_run ); ?>" />
		</label>
		<p class="oiat-muted oiat-capacity-note">
			<?php
			if ( $pacing['unlimited'] ) {
				esc_html_e( 'Your current key(s) have no strict free daily limit — process as many as you like.', 'onylogy-image-alt-text' );
			} elseif ( $capacity > 0 ) {
				echo esc_html(
					sprintf(
						/* translators: %s: estimated number of images. */
						__( 'Estimated safe daily total on your current setup: about %s images. (Add keys or enable pooling in Settings to stack more.)', 'onylogy-image-alt-text' ),
						number_format_i18n( $capacity )
					)
				);
			} else {
				esc_html_e( 'Add an API key on the AI & Performance tab to see your estimated daily capacity.', 'onylogy-image-alt-text' );
			}
			?>
		</p>
	</div>

	<div class="oiat-actions">
		<button type="button" class="button button-primary oiat-start" id="oiat-start" <?php disabled( ! $provider_ok ); ?>><?php esc_html_e( 'Start', 'onylogy-image-alt-text' ); ?></button>
		<button type="button" class="button oiat-stop" id="oiat-stop" disabled><?php esc_html_e( 'Stop', 'onylogy-image-alt-text' ); ?></button>
	</div>

	<div class="oiat-progress-wrap" id="oiat-progress-wrap" hidden>
		<div class="oiat-progress"><div class="oiat-progress-bar" id="oiat-progress-bar"></div></div>
		<div class="oiat-progress-meta">
			<span id="oiat-progress-text">0 / 0</span>
			<span id="oiat-progress-status"></span>
		</div>
	</div>

	<div class="oiat-results-bar" id="oiat-results-bar" hidden>
		<span class="oiat-muted" id="oiat-results-count"></span>
		<span class="oiat-results-actions">
			<button type="button" class="button button-primary oiat-save-all" id="oiat-save-all" hidden><?php esc_html_e( 'Save all', 'onylogy-image-alt-text' ); ?></button>
			<button type="button" class="button oiat-clear-results" id="oiat-clear-results"><?php esc_html_e( 'Clear results', 'onylogy-image-alt-text' ); ?></button>
		</span>
	</div>

	<div class="oiat-results" id="oiat-results" aria-live="polite"></div>
</div>

<p class="oiat-muted oiat-note">
	<?php esc_html_e( 'Note: keep this tab open while generating. If you leave and return, an unfinished run resumes automatically. Results are remembered on this browser until you clear them.', 'onylogy-image-alt-text' ); ?>
</p>
