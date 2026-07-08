<?php
/**
 * Orchestrates: attachment -> provider -> sanitized text -> (optionally) save.
 *
 * @package WP_Image_Alt_Text
 */

defined( 'ABSPATH' ) || exit;

/**
 * Generator service.
 */
class WPIAT_Generator {

	/**
	 * Settings.
	 *
	 * @var WPIAT_Settings
	 */
	private $settings;

	/**
	 * Provider registry.
	 *
	 * @var WPIAT_Provider_Registry
	 */
	private $providers;

	/**
	 * Attachment helper.
	 *
	 * @var WPIAT_Attachments
	 */
	private $attachments;

	/**
	 * Logger.
	 *
	 * @var WPIAT_Logger
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param WPIAT_Settings          $settings    Settings.
	 * @param WPIAT_Provider_Registry $providers   Registry.
	 * @param WPIAT_Attachments       $attachments Attachments.
	 * @param WPIAT_Logger            $logger      Logger.
	 */
	public function __construct( $settings, $providers, $attachments, $logger ) {
		$this->settings    = $settings;
		$this->providers   = $providers;
		$this->attachments = $attachments;
		$this->logger      = $logger;
	}

	/**
	 * Generate (and optionally apply) text for one attachment/field.
	 *
	 * Returns an array describing the outcome so the UI can show review data.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $field         Field key (v1: 'alt').
	 * @param array  $opts          array( 'apply' => bool, 'force' => bool ).
	 * @return array|WP_Error {
	 *     @type string $status  generated|applied|skipped.
	 *     @type string $text    Generated text (or existing when skipped).
	 *     @type string $old     Previous value.
	 * }
	 */
	public function generate_for_attachment( $attachment_id, $field = 'alt', $opts = array() ) {
		$attachment_id = (int) $attachment_id;
		$apply         = ! empty( $opts['apply'] );
		$force         = ! empty( $opts['force'] );

		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			return new WP_Error( 'wpiat_not_image', __( 'That attachment is not an image.', 'onylogy-image-alt-text' ) );
		}

		$current = $this->attachments->get_field( $attachment_id, $field );

		// Overwrite protection: skip non-empty fields unless "always" / forced.
		$overwrite = $this->settings->get( 'overwrite_' . $field, 'empty' );
		if ( ! $force && 'always' !== $overwrite && '' !== trim( $current ) ) {
			return array(
				'status' => 'skipped',
				'text'   => $current,
				'old'    => $current,
				'reason' => __( 'Already has content (overwrite protection).', 'onylogy-image-alt-text' ),
			);
		}

		$path = $this->attachments->get_file_path( $attachment_id );
		$image = array(
			'path' => $path,
			'url'  => $this->attachments->get_image_url( $attachment_id ),
			'mime' => get_post_mime_type( $attachment_id ),
		);

		$prompt = $this->build_prompt( $field, $attachment_id );
		$text   = $this->run_chain( $image, $prompt );
		if ( is_wp_error( $text ) ) {
			return $text;
		}

		$text = $this->post_process( $text, $field );

		if ( $apply ) {
			$saved = $this->attachments->set_field( $attachment_id, $field, $text );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$this->logger->record( $attachment_id, $field, $current, $text );
			return array(
				'status' => 'applied',
				'text'   => $text,
				'old'    => $current,
			);
		}

		return array(
			'status' => 'generated',
			'text'   => $text,
			'old'    => $current,
		);
	}

	/**
	 * Run the provider failover chain for a prompt and return raw text.
	 *
	 * @param array  $image  Image descriptor.
	 * @param string $prompt Prompt.
	 * @return string|WP_Error
	 */
	private function run_chain( $image, $prompt ) {
		$chain = $this->build_provider_chain();
		if ( empty( $chain ) ) {
			return new WP_Error( 'wpiat_no_key', __( 'No API key is configured. Add one in Settings.', 'onylogy-image-alt-text' ) );
		}

		$last_error = null;
		$tried_any  = false;

		foreach ( $chain as $candidate ) {
			// During pooling, skip a provider we already know is exhausted.
			if ( count( $chain ) > 1 && $this->is_exhausted( $candidate['id'] ) ) {
				continue;
			}
			$tried_any = true;

			$result = $candidate['provider']->generate(
				$image,
				$prompt,
				array(
					'api_key' => $candidate['api_key'],
					'model'   => $candidate['model'],
				)
			);

			if ( ! is_wp_error( $result ) ) {
				return $result;
			}

			$last_error = $result;
			$code       = $result->get_error_code();
			$data       = $result->get_error_data();

			// Rate limit or out of quota: this provider is exhausted. Fail over
			// to the next configured provider (pooling); otherwise surface it.
			if ( 'wpiat_rate_limited' === $code || 'wpiat_quota' === $code ) {
				$back_off = 'wpiat_quota' === $code ? 900 : ( is_array( $data ) && ! empty( $data['retry_after'] ) ? (int) $data['retry_after'] : 60 );
				$this->mark_exhausted( $candidate['id'], $back_off );
				continue;
			}

			// Any OTHER error: do NOT silently switch providers — return it, so
			// the user's selected provider is respected (fixes "it used Gemini").
			return $result;
		}

		// Nothing usable: every configured provider is rate-limited/exhausted.
		if ( ! $tried_any || ( $last_error && in_array( $last_error->get_error_code(), array( 'wpiat_rate_limited', 'wpiat_quota' ), true ) ) ) {
			return new WP_Error(
				'wpiat_rate_limited',
				__( 'All configured providers are rate-limited right now. Pausing.', 'onylogy-image-alt-text' ),
				array( 'status' => 429, 'retry_after' => 60 )
			);
		}
		return $last_error ? $last_error : new WP_Error( 'wpiat_failed', __( 'Generation failed.', 'onylogy-image-alt-text' ) );
	}

	/**
	 * Generate several fields for one image in a single API call (efficient:
	 * one request instead of one per field, so far fewer rate-limit hits).
	 *
	 * @param int   $attachment_id Attachment ID.
	 * @param array $fields        Field keys to generate, e.g. array( 'alt', 'caption' ).
	 * @param array $opts          array( 'apply' => bool, 'force' => bool ).
	 * @return array|WP_Error array( 'ok' => true, 'fields' => array( field => outcome ) ).
	 */
	public function generate_fields( $attachment_id, $fields, $opts = array() ) {
		$attachment_id = (int) $attachment_id;
		$apply         = ! empty( $opts['apply'] );
		$force         = ! empty( $opts['force'] );

		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			return new WP_Error( 'wpiat_not_image', __( 'That attachment is not an image.', 'onylogy-image-alt-text' ) );
		}

		// Only generate fields that are enabled and (unless forced) pass overwrite protection.
		$targets = array();
		$out     = array();
		foreach ( $fields as $field ) {
			$current   = $this->attachments->get_field( $attachment_id, $field );
			$overwrite = $this->settings->get( 'overwrite_' . $field, 'empty' );
			if ( ! $force && 'always' !== $overwrite && '' !== trim( $current ) ) {
				$out[ $field ] = array( 'status' => 'skipped', 'text' => $current, 'old' => $current );
				continue;
			}
			$targets[ $field ] = $current;
		}

		if ( empty( $targets ) ) {
			return array( 'ok' => true, 'fields' => $out );
		}

		$image = array(
			'path' => $this->attachments->get_file_path( $attachment_id ),
			'url'  => $this->attachments->get_image_url( $attachment_id ),
			'mime' => get_post_mime_type( $attachment_id ),
		);

		$keys = array_keys( $targets );

		if ( count( $keys ) === 1 ) {
			// Only one field: ask for plain text ("return only the alt text").
			// This avoids JSON entirely, which is where truncated-JSON leaks like
			// `{"alt": "..."` came from.
			$field  = $keys[0];
			$prompt = $this->build_prompt( $field, $attachment_id );
			$raw    = $this->run_chain( $image, $prompt );
			if ( is_wp_error( $raw ) ) {
				return $raw;
			}
			$parsed = array( $field => $raw );
		} else {
			$prompt = $this->build_multi_prompt( $keys, $attachment_id );
			$raw    = $this->run_chain( $image, $prompt );
			if ( is_wp_error( $raw ) ) {
				return $raw; // Rate limit / no key etc. — let the caller handle/pause.
			}
			$parsed = $this->parse_json_fields( $raw, $keys );
		}

		foreach ( $targets as $field => $current ) {
			$text = isset( $parsed[ $field ] ) ? $parsed[ $field ] : '';
			$text = $this->post_process( $text, $field );

			if ( '' === $text ) {
				$out[ $field ] = array( 'status' => 'failed', 'text' => '', 'old' => $current, 'message' => __( 'Model returned no value for this field.', 'onylogy-image-alt-text' ) );
				continue;
			}

			if ( $apply ) {
				$saved = $this->attachments->set_field( $attachment_id, $field, $text );
				if ( is_wp_error( $saved ) ) {
					$out[ $field ] = array( 'status' => 'failed', 'text' => $text, 'old' => $current, 'message' => $saved->get_error_message() );
					continue;
				}
				$this->logger->record( $attachment_id, $field, $current, $text );
				$out[ $field ] = array( 'status' => 'applied', 'text' => $text, 'old' => $current );
			} else {
				$out[ $field ] = array( 'status' => 'generated', 'text' => $text, 'old' => $current );
			}
		}

		return array( 'ok' => true, 'fields' => $out );
	}

	/**
	 * Build a single prompt asking for all requested fields as JSON.
	 *
	 * @param array $fields        Field keys.
	 * @param int   $attachment_id Attachment ID.
	 * @return string
	 */
	private function build_multi_prompt( $fields, $attachment_id ) {
		$max_alt     = (int) $this->settings->get( 'max_chars', 90 );
		$max_caption = (int) $this->settings->get( 'max_caption_chars', 160 );
		$max_desc    = (int) $this->settings->get( 'max_description_chars', 300 );
		$max_title   = (int) $this->settings->get( 'max_title_chars', 60 );

		$specs = array(
			/* translators: %d: maximum number of characters. */
			'alt'         => sprintf( __( '"alt": concise alt text under %d characters, no "image of" prefix, describe the actual content.', 'onylogy-image-alt-text' ), $max_alt ),
			/* translators: %d: maximum number of characters. */
			'caption'     => sprintf( __( '"caption": one natural sentence a reader would see under the image, under %d characters.', 'onylogy-image-alt-text' ), $max_caption ),
			/* translators: %d: maximum number of characters. */
			'description' => sprintf( __( '"description": 2–3 sentences describing the image in more detail, under %d characters.', 'onylogy-image-alt-text' ), $max_desc ),
			/* translators: %d: maximum number of characters. */
			'title'       => sprintf( __( '"title": a short descriptive title under %d characters.', 'onylogy-image-alt-text' ), $max_title ),
		);

		$lines = array();
		foreach ( $fields as $f ) {
			if ( isset( $specs[ $f ] ) ) {
				$lines[] = '- ' . $specs[ $f ];
			}
		}

		$prompt  = __( 'Look at this image and return ONLY a valid JSON object (no markdown, no commentary) with these keys:', 'onylogy-image-alt-text' );
		$prompt .= "\n" . implode( "\n", $lines );
		$prompt .= "\n\n" . __( 'Do not use quotation marks inside values. Base everything on what you actually see.', 'onylogy-image-alt-text' );

		$title    = get_the_title( $attachment_id );
		$filename = basename( (string) get_attached_file( $attachment_id ) );
		$context  = array();
		if ( $title ) {
			/* translators: %s: the image's existing title. */
			$context[] = sprintf( __( 'Existing title: %s', 'onylogy-image-alt-text' ), $title );
		}
		if ( $filename ) {
			/* translators: %s: the image file name. */
			$context[] = sprintf( __( 'File name: %s', 'onylogy-image-alt-text' ), $filename );
		}
		if ( $context ) {
			$prompt .= "\n\n" . __( 'Context (use only if consistent with the image):', 'onylogy-image-alt-text' ) . ' ' . implode( '; ', $context );
		}

		/** This filter is documented in build_prompt(). */
		return apply_filters( 'wpiat_prompt', $prompt, 'multi', $attachment_id );
	}

	/**
	 * Leniently parse a JSON object out of the model's raw text.
	 *
	 * @param string $raw    Raw model output.
	 * @param array  $fields Expected field keys.
	 * @return array field => value.
	 */
	private function parse_json_fields( $raw, $fields ) {
		$raw = trim( $raw );
		// Strip code fences if present.
		$raw = preg_replace( '/^```(?:json)?|```$/mi', '', $raw );

		$start = strpos( $raw, '{' );
		$end   = strrpos( $raw, '}' );
		$json  = ( false !== $start && false !== $end && $end > $start ) ? substr( $raw, $start, $end - $start + 1 ) : $raw;

		$data = json_decode( $json, true );

		if ( is_array( $data ) ) {
			$result = array();
			foreach ( $fields as $f ) {
				$result[ $f ] = isset( $data[ $f ] ) ? (string) $data[ $f ] : '';
			}
			return $result;
		}

		// JSON was malformed/truncated. Extract each value with a regex so a
		// broken response never dumps raw JSON (e.g. `{"alt": "...`) into a field.
		$result = array();
		foreach ( $fields as $f ) {
			$q = preg_quote( $f, '/' );
			if ( preg_match( '/"' . $q . '"\s*:\s*"((?:\\\\.|[^"\\\\])*)"/s', $raw, $m ) ) {
				// Complete "key":"value".
				$result[ $f ] = $this->json_unescape( $m[1] );
			} elseif ( preg_match( '/"' . $q . '"\s*:\s*"(.*)$/s', $raw, $m ) ) {
				// Truncated: value has no closing quote — take the rest, trim junk.
				$val = preg_replace( '/["}\s]+$/', '', $m[1] );
				$result[ $f ] = $this->json_unescape( $val );
			} else {
				$result[ $f ] = '';
			}
		}
		return $result;
	}

	/**
	 * Undo the common JSON string escapes in an extracted value.
	 *
	 * @param string $s Value.
	 * @return string
	 */
	private function json_unescape( $s ) {
		$decoded = json_decode( '"' . str_replace( array( '\\"', '"' ), array( '"', '\\"' ), $s ) . '"' );
		if ( is_string( $decoded ) ) {
			return $decoded;
		}
		return str_replace( array( '\\"', '\\n', '\\/', '\\\\' ), array( '"', "\n", '/', '\\' ), $s );
	}

	/**
	 * Build the ordered list of providers to try.
	 *
	 * Strict mode (default): only the selected provider. Fallback mode: the
	 * selected provider first, then every other provider that has a key, so the
	 * queue can stack free quotas when one provider is rate-limited.
	 *
	 * @return array[] Each: array( 'id' => string, 'provider' => obj, 'api_key' => string, 'model' => string ).
	 */
	private function build_provider_chain() {
		$active_id = $this->settings->get( 'provider' );
		$fallback  = (bool) $this->settings->get( 'provider_fallback', 0 );
		$chain     = array();
		$seen      = array();

		$add = function ( $id, $use_configured_model ) use ( &$chain, &$seen ) {
			if ( isset( $seen[ $id ] ) ) {
				return;
			}
			$provider = $this->providers->get( $id );
			if ( ! $provider ) {
				return;
			}
			$key = $this->settings->get_api_key( $id );
			if ( '' === $key ) {
				return;
			}
			$seen[ $id ] = true;
			$chain[]     = array(
				'id'       => $id,
				'provider' => $provider,
				'api_key'  => $key,
				'model'    => $use_configured_model ? $this->valid_model_for( $id ) : '',
			);
		};

		// Selected provider first.
		$add( $active_id, true );

		// Only add other providers when fallback/pooling is enabled.
		if ( $fallback ) {
			foreach ( $this->providers->all() as $id => $provider ) {
				$add( $id, false );
			}
		}

		return $chain;
	}

	/**
	 * Mark a provider as temporarily exhausted (rate-limited / out of quota) so
	 * the chain skips it during pooling instead of hammering it.
	 *
	 * @param string $id      Provider id.
	 * @param int    $seconds Back-off duration.
	 */
	private function mark_exhausted( $id, $seconds ) {
		$seconds = max( 30, (int) $seconds );
		set_transient( 'wpiat_exhausted_' . $id, time() + $seconds, $seconds );
	}

	/**
	 * Whether a provider is currently marked exhausted.
	 *
	 * @param string $id Provider id.
	 * @return bool
	 */
	private function is_exhausted( $id ) {
		return (bool) get_transient( 'wpiat_exhausted_' . $id );
	}

	/**
	 * Return the configured model only if it belongs to the given provider;
	 * otherwise empty (so the adapter uses its own default). Prevents sending,
	 * e.g., a Gemini model id to OpenAI when the provider was switched.
	 *
	 * @param string $provider_id Provider id.
	 * @return string
	 */
	private function valid_model_for( $provider_id ) {
		$model = (string) $this->settings->get( 'model' );
		if ( '' === $model ) {
			return '';
		}
		$provider = $this->providers->get( $provider_id );
		if ( ! $provider ) {
			return '';
		}
		foreach ( $provider->models() as $m ) {
			if ( isset( $m['id'] ) && $m['id'] === $model ) {
				return $model;
			}
		}
		return '';
	}

	/**
	 * Build the instruction prompt for a field, injecting available context.
	 *
	 * @param string $field         Field key.
	 * @param int    $attachment_id Attachment ID.
	 * @return string
	 */
	private function build_prompt( $field, $attachment_id ) {
		$custom = $this->settings->get( 'prompt_' . $field );
		$max    = (int) $this->settings->get( 'max_chars', 125 );

		if ( $custom ) {
			$base = $custom;
		} else {
			$defaults = array(
				'alt'         => sprintf(
					/* translators: %d: maximum characters. */
					__( 'Write concise, descriptive alt text for this image for accessibility and SEO. Describe the actual visual content in plain language. Do not start with "image of" or "picture of". Do not use quotation marks. Keep it under %d characters (roughly 16 words), one sentence, no keyword stuffing. Return only the alt text.', 'onylogy-image-alt-text' ),
					$max
				),
				'caption'     => __( 'Write a short, natural caption (one sentence) that a reader would see beneath this image. Describe what is shown. Return only the caption.', 'onylogy-image-alt-text' ),
				'description' => __( 'Write a 2–3 sentence description of this image, covering the main subject and relevant details. Return only the description.', 'onylogy-image-alt-text' ),
				'title'       => __( 'Write a short, descriptive title for this image (3–6 words). Return only the title.', 'onylogy-image-alt-text' ),
			);
			$base = isset( $defaults[ $field ] ) ? $defaults[ $field ] : $defaults['alt'];
		}

		// Context: existing title & filename help keep text on-topic.
		$title    = get_the_title( $attachment_id );
		$filename = basename( (string) get_attached_file( $attachment_id ) );
		$context  = array();
		if ( $title ) {
			/* translators: %s: the image's title. */
			$context[] = sprintf( __( 'Image title: %s', 'onylogy-image-alt-text' ), $title );
		}
		if ( $filename ) {
			/* translators: %s: the image file name. */
			$context[] = sprintf( __( 'File name: %s', 'onylogy-image-alt-text' ), $filename );
		}

		if ( $context ) {
			$base .= "\n\n" . __( 'Context (use only if consistent with what you actually see):', 'onylogy-image-alt-text' ) . ' ' . implode( '; ', $context );
		}

		/**
		 * Filter the final prompt.
		 *
		 * @param string $base          Prompt text.
		 * @param string $field         Field key.
		 * @param int    $attachment_id Attachment ID.
		 */
		return apply_filters( 'wpiat_prompt', $base, $field, $attachment_id );
	}

	/**
	 * Clean up and length-cap the model output.
	 *
	 * @param string $text  Raw text.
	 * @param string $field Field key.
	 * @return string
	 */
	private function post_process( $text, $field ) {
		$text = trim( (string) $text );

		// Safety net: if a JSON fragment slipped through (e.g. `{"alt": "text`),
		// pull out the value so brackets/keys never reach the saved field.
		if ( '' !== $text && ( '{' === $text[0] || preg_match( '/^\s*\{?\s*"(?:alt|caption|description|title)"\s*:/i', $text ) ) ) {
			if ( preg_match( '/"(?:alt|caption|description|title)"\s*:\s*"((?:\\\\.|[^"\\\\])*)"?/is', $text, $m ) ) {
				$text = $this->json_unescape( $m[1] );
			}
		}

		$text = trim( wp_strip_all_tags( $text ) );
		// Strip wrapping quotes/braces some models add.
		$text = trim( $text, "{}\"' \t\n\r" );
		// Remove a leading "Alt text:" style label if present.
		$text = preg_replace( '/^(alt text|alt|description|caption|title)\s*[:\-]\s*/i', '', $text );

		// Per-field length caps (configurable in Settings).
		$cap_key = array(
			'alt'         => 'max_chars',
			'caption'     => 'max_caption_chars',
			'description' => 'max_description_chars',
			'title'       => 'max_title_chars',
		);
		$cap = isset( $cap_key[ $field ] ) ? (int) $this->settings->get( $cap_key[ $field ], 0 ) : 0;

		if ( $cap > 0 && mb_strlen( $text ) > $cap ) {
			$text  = rtrim( mb_substr( $text, 0, $cap ) );
			$space = mb_strrpos( $text, ' ' );
			if ( $space && $space > $cap * 0.6 ) {
				$text = rtrim( mb_substr( $text, 0, $space ) );
			}
		}

		return $text;
	}
}
