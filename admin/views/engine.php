<?php
/**
 * AI & Performance tab: provider, model, API keys, and bulk pacing.
 *
 * @package WP_Image_Alt_Text
 *
 * @var WPIAT_Settings          $settings  Injected from admin page.
 * @var WPIAT_Provider_Registry $providers Injected from admin page.
 */

defined( 'ABSPATH' ) || exit;

// This template is included from within WPIAT_Admin_Page::render(); its
// variables are method-scoped, not global.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$opt             = WPIAT_Settings::OPTION_KEY;
$active_provider = $settings->get( 'provider' );
$api_keys        = $settings->get( 'api_keys', array() );
?>

<form method="post" action="options.php" class="wpiat-form">
	<?php settings_fields( 'wpiat_settings_group' ); ?>
	<input type="hidden" name="<?php echo esc_attr( $opt ); ?>[_section]" value="engine" />

	<div class="wpiat-card">
		<h2><?php esc_html_e( 'AI Provider', 'onylogy-image-alt-text' ); ?></h2>
		<p class="wpiat-muted"><?php esc_html_e( 'Bring your own API key. Free or paid keys both work — paid keys unlock higher-quality models.', 'onylogy-image-alt-text' ); ?></p>

		<label class="wpiat-field">
			<span class="wpiat-label">
				<?php esc_html_e( 'Provider', 'onylogy-image-alt-text' ); ?>
				<?php echo wpiat_tip( __( 'Groq is the default — fast and rarely rate-limited on its free tier. You can switch any time.', 'onylogy-image-alt-text' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</span>
			<select name="<?php echo esc_attr( $opt ); ?>[provider]" id="wpiat-provider">
				<?php foreach ( $providers->all() as $p ) : ?>
					<option value="<?php echo esc_attr( $p->id() ); ?>" <?php selected( $active_provider, $p->id() ); ?>>
						<?php echo esc_html( $p->label() ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</label>

		<label class="wpiat-field">
			<span class="wpiat-label">
				<?php esc_html_e( 'Model', 'onylogy-image-alt-text' ); ?>
				<?php echo wpiat_tip( __( 'Leave on “Provider default” unless you know you want a specific model. Free models are labelled Free.', 'onylogy-image-alt-text' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</span>
			<select name="<?php echo esc_attr( $opt ); ?>[model]" id="wpiat-model">
				<option value=""><?php esc_html_e( 'Provider default (recommended free model)', 'onylogy-image-alt-text' ); ?></option>
				<?php
				foreach ( $providers->all() as $p ) :
					foreach ( $p->models() as $m ) :
						$tier = isset( $m['tier'] ) ? $m['tier'] : 'free';
						printf(
							'<option value="%1$s" data-provider="%2$s" %3$s>%4$s — %5$s</option>',
							esc_attr( $m['id'] ),
							esc_attr( $p->id() ),
							selected( $settings->get( 'model' ), $m['id'], false ),
							esc_html( $m['label'] ),
							'free' === $tier ? esc_html__( 'Free', 'onylogy-image-alt-text' ) : esc_html__( 'Paid', 'onylogy-image-alt-text' )
						);
					endforeach;
				endforeach;
				?>
			</select>
			<span class="wpiat-help"><?php esc_html_e( 'Models are filtered to the selected provider.', 'onylogy-image-alt-text' ); ?></span>
		</label>

		<div class="wpiat-keys">
			<span class="wpiat-label">
				<?php esc_html_e( 'API Keys', 'onylogy-image-alt-text' ); ?>
				<?php echo wpiat_tip( __( 'Add keys for more than one provider to enable automatic failover. Keys are stored in your own database.', 'onylogy-image-alt-text' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</span>
			<p class="wpiat-help"><?php esc_html_e( 'If your selected provider is rate-limited or out of quota, the plugin automatically tries the next key you have added.', 'onylogy-image-alt-text' ); ?></p>
			<?php foreach ( $providers->all() as $p ) : ?>
				<?php
				$pid       = $p->id();
				$has_key   = ! empty( $api_keys[ $pid ] );
				$key_const = defined( 'WPIAT_' . strtoupper( $pid ) . '_KEY' );
				?>
				<div class="wpiat-key-row" data-provider="<?php echo esc_attr( $pid ); ?>">
					<label class="wpiat-key-label">
						<span class="wpiat-key-name"><?php echo esc_html( $p->label() ); ?></span>
						<span class="wpiat-key-input">
							<input
								type="password"
								name="<?php echo esc_attr( $opt ); ?>[api_keys][<?php echo esc_attr( $pid ); ?>]"
								placeholder="<?php echo $has_key ? esc_attr__( '•••••••• (saved — leave blank to keep)', 'onylogy-image-alt-text' ) : esc_attr__( 'Paste API key', 'onylogy-image-alt-text' ); ?>"
								autocomplete="off"
								<?php echo $key_const ? 'disabled' : ''; ?>
							/>
							<?php if ( $has_key && ! $key_const ) : ?>
								<input type="hidden" class="wpiat-key-remove-flag" name="<?php echo esc_attr( $opt ); ?>[api_keys_remove][<?php echo esc_attr( $pid ); ?>]" value="0" />
								<button type="button" class="wpiat-key-clear" aria-label="<?php esc_attr_e( 'Remove saved key', 'onylogy-image-alt-text' ); ?>" title="<?php esc_attr_e( 'Remove saved key', 'onylogy-image-alt-text' ); ?>">&times;</button>
							<?php endif; ?>
						</span>
					</label>
					<?php if ( $key_const ) : ?>
						<span class="wpiat-pill"><?php esc_html_e( 'Set in wp-config.php', 'onylogy-image-alt-text' ); ?></span>
					<?php endif; ?>
					<span class="wpiat-key-removed-note" hidden><?php esc_html_e( 'Will be removed on Save', 'onylogy-image-alt-text' ); ?></span>
					<?php if ( $p->key_url() ) : ?>
						<a class="wpiat-getkey" href="<?php echo esc_url( $p->key_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get a free key ↗', 'onylogy-image-alt-text' ); ?></a>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
	</div>

	<div class="wpiat-card">
		<h2><?php esc_html_e( 'Multiple keys', 'onylogy-image-alt-text' ); ?></h2>
		<label class="wpiat-toggle">
			<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[provider_fallback]" value="1" <?php checked( $settings->get( 'provider_fallback' ), 1 ); ?> />
			<span><?php esc_html_e( 'Also use my other keys when the selected provider is rate-limited', 'onylogy-image-alt-text' ); ?></span>
			<?php echo wpiat_tip( __( 'Off (default): only your selected provider is used. On: when the selected provider hits its limit, the plugin continues with your other keys — stacking each provider’s free daily quota so a big library finishes sooner.', 'onylogy-image-alt-text' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</label>
	</div>

	<div class="wpiat-card">
		<h2><?php esc_html_e( 'Bulk performance (rate-limit pacing)', 'onylogy-image-alt-text' ); ?></h2>
		<p class="wpiat-muted"><?php esc_html_e( 'Images are processed one at a time — never all at once. These settings control the spacing so free-tier rate limits are not tripped.', 'onylogy-image-alt-text' ); ?></p>

		<label class="wpiat-toggle">
			<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[auto_pace]" value="1" <?php checked( $settings->get( 'auto_pace' ), 1 ); ?> />
			<span><?php esc_html_e( 'Auto-pace to my provider’s rate limit (recommended)', 'onylogy-image-alt-text' ); ?></span>
			<?php echo wpiat_tip( __( 'Automatically waits the right amount between images based on your provider’s requests-per-minute limit, so you rarely hit a rate limit. Turn off to set the delay yourself below.', 'onylogy-image-alt-text' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</label>

		<div class="wpiat-inline-fields">
			<label class="wpiat-field">
				<span class="wpiat-label">
					<?php esc_html_e( 'Manual delay between images (ms)', 'onylogy-image-alt-text' ); ?>
					<?php echo wpiat_tip( __( 'Used only when auto-pace is off. 1500 ms ≈ 40 images per minute. Increase if you hit rate limits.', 'onylogy-image-alt-text' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</span>
				<input type="number" min="0" max="30000" step="100" name="<?php echo esc_attr( $opt ); ?>[throttle_ms]" value="<?php echo esc_attr( $settings->get( 'throttle_ms', 1500 ) ); ?>" />
			</label>
			<label class="wpiat-field">
				<span class="wpiat-label">
					<?php esc_html_e( 'Longer pause every N images', 'onylogy-image-alt-text' ); ?>
					<?php echo wpiat_tip( __( 'After this many images, take the extra pause set below.', 'onylogy-image-alt-text' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</span>
				<input type="number" min="1" max="50" name="<?php echo esc_attr( $opt ); ?>[batch_size]" value="<?php echo esc_attr( $settings->get( 'batch_size', 3 ) ); ?>" />
			</label>
			<label class="wpiat-field">
				<span class="wpiat-label">
					<?php esc_html_e( 'Extra pause (seconds)', 'onylogy-image-alt-text' ); ?>
					<?php echo wpiat_tip( __( 'How long that longer pause lasts. 0 turns it off (auto-pace already spaces requests).', 'onylogy-image-alt-text' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</span>
				<input type="number" min="0" max="300" step="1" name="<?php echo esc_attr( $opt ); ?>[batch_pause_sec]" value="<?php echo esc_attr( $settings->get( 'batch_pause_sec', 0 ) ); ?>" />
			</label>
		</div>
	</div>

	<?php submit_button( __( 'Save AI & performance settings', 'onylogy-image-alt-text' ) ); ?>
</form>
