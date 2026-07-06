<?php
/**
 * Guide & Limits tab: a plain-language quick guide plus an interactive
 * "how many images can I process" calculator.
 *
 * @package WP_Image_Alt_Text
 *
 * @var WPIAT_Settings $settings Injected from admin page.
 */

defined( 'ABSPATH' ) || exit;

// This template is included from within WPIAT_Admin_Page::render(); its
// variables are method-scoped, not global.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$throttle = (int) $settings->get( 'throttle_ms', 1200 );
?>

<div class="wpiat-guide">

	<div class="wpiat-card">
		<h2><?php esc_html_e( 'How it works', 'onylogy-image-alt-text' ); ?></h2>
		<ul class="wpiat-guide-list">
			<li><?php esc_html_e( 'The plugin sends each image to the AI provider you configured, using your own API key, and writes the result into the native WordPress fields (Alternative Text, Caption, Description, Title).', 'onylogy-image-alt-text' ); ?></li>
			<li><?php esc_html_e( 'All the fields you enable are produced in ONE request per image. Turning on Caption and Description costs almost nothing extra — the image is only sent once.', 'onylogy-image-alt-text' ); ?></li>
			<li><?php esc_html_e( 'Nothing leaves your site until you set a key and press Generate. Text is stored on your images and remains even if the plugin is removed.', 'onylogy-image-alt-text' ); ?></li>
		</ul>
	</div>

	<div class="wpiat-card">
		<h2><?php esc_html_e( 'Understanding your usage (from the API log)', 'onylogy-image-alt-text' ); ?></h2>
		<p class="wpiat-muted"><?php esc_html_e( 'A typical request in your provider log looks like this:', 'onylogy-image-alt-text' ); ?></p>
		<ul class="wpiat-guide-list">
			<li><strong><?php esc_html_e( 'Input tokens (~800–900):', 'onylogy-image-alt-text' ); ?></strong> <?php esc_html_e( 'the image encoded as tokens plus the instruction prompt. This is the bulk of the cost and is the same no matter how many fields you generate.', 'onylogy-image-alt-text' ); ?></li>
			<li><strong><?php esc_html_e( 'Output tokens (~25–150):', 'onylogy-image-alt-text' ); ?></strong> <?php esc_html_e( 'the generated text. Alt text alone is small; adding caption and description adds a little more.', 'onylogy-image-alt-text' ); ?></li>
			<li><strong><?php esc_html_e( 'Latency (~0.5–1.2s):', 'onylogy-image-alt-text' ); ?></strong> <?php esc_html_e( 'time for one image. Normal and fast for Groq.', 'onylogy-image-alt-text' ); ?></li>
		</ul>
		<p class="wpiat-muted"><?php esc_html_e( 'Free tiers are limited by requests-per-minute (RPM), requests-per-day (RPD), tokens-per-minute (TPM) and tokens-per-day (TPD). Per-minute limits reset every 60 seconds; per-day limits reset once every 24 hours.', 'onylogy-image-alt-text' ); ?></p>
	</div>

	<div class="wpiat-card">
		<h2><?php esc_html_e( 'Capacity calculator', 'onylogy-image-alt-text' ); ?></h2>
		<p class="wpiat-muted">
			<?php esc_html_e( 'Estimate how many images you can process. Numbers are pre-filled with typical Groq free-tier limits — for exact figures, copy them from your provider console (Groq: console.groq.com → Settings → Limits) and paste them below.', 'onylogy-image-alt-text' ); ?>
		</p>

		<div class="wpiat-calc" id="wpiat-calc" data-throttle="<?php echo esc_attr( $throttle ); ?>">
			<div class="wpiat-calc-grid">
				<label class="wpiat-field">
					<span class="wpiat-label"><?php esc_html_e( 'Provider preset', 'onylogy-image-alt-text' ); ?></span>
					<select id="wpiat-calc-preset">
						<option value="groq"><?php esc_html_e( 'Groq — Llama 4 Scout (free)', 'onylogy-image-alt-text' ); ?></option>
						<option value="gemini"><?php esc_html_e( 'Google Gemini Flash (free)', 'onylogy-image-alt-text' ); ?></option>
						<option value="custom"><?php esc_html_e( 'Custom', 'onylogy-image-alt-text' ); ?></option>
					</select>
				</label>

				<label class="wpiat-field">
					<span class="wpiat-label"><?php esc_html_e( 'Requests / minute (RPM)', 'onylogy-image-alt-text' ); ?></span>
					<input type="number" id="wpiat-calc-rpm" min="0" value="30" />
				</label>
				<label class="wpiat-field">
					<span class="wpiat-label"><?php esc_html_e( 'Requests / day (RPD)', 'onylogy-image-alt-text' ); ?></span>
					<input type="number" id="wpiat-calc-rpd" min="0" value="1000" />
				</label>
				<label class="wpiat-field">
					<span class="wpiat-label"><?php esc_html_e( 'Tokens / minute (TPM)', 'onylogy-image-alt-text' ); ?></span>
					<input type="number" id="wpiat-calc-tpm" min="0" value="30000" />
				</label>
				<label class="wpiat-field">
					<span class="wpiat-label"><?php esc_html_e( 'Tokens / day (TPD, 0 = none)', 'onylogy-image-alt-text' ); ?></span>
					<input type="number" id="wpiat-calc-tpd" min="0" value="500000" />
				</label>

				<label class="wpiat-field">
					<span class="wpiat-label"><?php esc_html_e( 'Input tokens per image', 'onylogy-image-alt-text' ); ?></span>
					<input type="number" id="wpiat-calc-input" min="1" value="850" />
				</label>
				<label class="wpiat-field">
					<span class="wpiat-label"><?php esc_html_e( 'Delay between images (ms)', 'onylogy-image-alt-text' ); ?></span>
					<input type="number" id="wpiat-calc-delay" min="0" step="100" value="<?php echo esc_attr( $throttle ); ?>" />
				</label>
			</div>

			<div class="wpiat-calc-fields">
				<span class="wpiat-label"><?php esc_html_e( 'Fields to generate', 'onylogy-image-alt-text' ); ?></span>
				<label class="wpiat-toggle"><input type="checkbox" class="wpiat-calc-field" value="alt" data-out="30" checked disabled /> <span><?php esc_html_e( 'Alt text', 'onylogy-image-alt-text' ); ?></span></label>
				<label class="wpiat-toggle"><input type="checkbox" class="wpiat-calc-field" value="caption" data-out="45" /> <span><?php esc_html_e( 'Caption', 'onylogy-image-alt-text' ); ?></span></label>
				<label class="wpiat-toggle"><input type="checkbox" class="wpiat-calc-field" value="description" data-out="80" /> <span><?php esc_html_e( 'Description', 'onylogy-image-alt-text' ); ?></span></label>
				<label class="wpiat-toggle"><input type="checkbox" class="wpiat-calc-field" value="title" data-out="20" /> <span><?php esc_html_e( 'Title', 'onylogy-image-alt-text' ); ?></span></label>
			</div>

			<label class="wpiat-field wpiat-calc-target">
				<span class="wpiat-label"><?php esc_html_e( 'I want to process this many images', 'onylogy-image-alt-text' ); ?></span>
				<input type="number" id="wpiat-calc-target" min="1" value="100" />
			</label>

			<div class="wpiat-calc-results" id="wpiat-calc-results"></div>
		</div>
	</div>

	<div class="wpiat-card">
		<h2><?php esc_html_e( 'Tips to avoid limits', 'onylogy-image-alt-text' ); ?></h2>
		<ul class="wpiat-guide-list">
			<li><?php esc_html_e( 'If you see rate-limit pauses, increase the "Delay between images" on the AI & Performance tab.', 'onylogy-image-alt-text' ); ?></li>
			<li><?php esc_html_e( 'Add API keys for more than one provider — the plugin automatically fails over to the next key when one is limited.', 'onylogy-image-alt-text' ); ?></li>
			<li><?php esc_html_e( 'Run big libraries in sessions: if you hit a daily cap, the rest will process after the daily reset. You can leave and return — an unfinished run resumes automatically.', 'onylogy-image-alt-text' ); ?></li>
			<li><?php esc_html_e( 'Use “Only images that are missing alt text” so you never spend requests re-processing done images.', 'onylogy-image-alt-text' ); ?></li>
		</ul>
	</div>

</div>
