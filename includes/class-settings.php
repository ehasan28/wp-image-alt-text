<?php
/**
 * Settings storage + Settings API registration.
 *
 * All plugin options live under a single option array so we only touch one row.
 *
 * @package WP_Image_Alt_Text
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings handler.
 */
class WPIAT_Settings {

	const OPTION_KEY = 'wpiat_settings';

	/**
	 * Cached settings array.
	 *
	 * @var array|null
	 */
	private $cache = null;

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'provider'       => 'groq',
			'model'          => '', // Empty = use provider default.
			'api_keys'       => array(), // provider_id => key.
			'mode'           => 'review', // review | auto.
			'auto_on_upload' => 0,

			// Which fields to generate. Only Alt text is on by default; Caption,
			// Description and Title are opt-in. (Title also mirrors the filename.)
			'fields'         => array(
				'alt'         => 1,
				'caption'     => 0,
				'description' => 0,
				'title'       => 0,
			),

			// Per-field overwrite protection: empty | always.
			'overwrite_alt'         => 'empty',
			'overwrite_caption'     => 'empty',
			'overwrite_description' => 'empty',
			'overwrite_title'       => 'empty',

			// Per-field custom prompts (empty = built-in default).
			'prompt_alt'         => '',
			'prompt_caption'     => '',
			'prompt_description' => '',
			'prompt_title'       => '',

			// Per-field max length (characters), from researched best practice.
			'max_chars'            => 90,  // Alt: 80–125 sweet spot.
			'max_caption_chars'    => 160, // Caption: 50–160.
			'max_description_chars' => 300, // Description: ~2–3 sentences.
			'max_title_chars'      => 60,  // Title: meta-title standard 50–60.

			// Bulk pacing.
			'auto_pace'       => 1,    // Derive the delay from the provider's RPM.
			'throttle_ms'     => 1500, // Manual delay (used when auto-pace is off).
			'batch_size'      => 3,    // Take a longer pause after this many images.
			'batch_pause_sec' => 0,    // Length of that longer pause (0 = off).

			// Provider behaviour. Strict = use only the selected provider. When
			// fallback is on, other configured keys are used once a provider is
			// rate-limited (stacking free quotas).
			'provider_fallback' => 0,
		);
	}

	/**
	 * Register settings + REST-safe sanitisation.
	 */
	public function __construct() {
		add_action( 'admin_init', array( $this, 'register' ) );
	}

	/**
	 * Register the option with the Settings API.
	 */
	public function register() {
		$this->maybe_migrate();

		register_setting(
			'wpiat_settings_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * One-time migrations for installs created by older versions.
	 */
	private function maybe_migrate() {
		$opts = get_option( self::OPTION_KEY );
		if ( ! is_array( $opts ) ) {
			return;
		}
		$schema = isset( $opts['_schema'] ) ? (int) $opts['_schema'] : 1;
		if ( $schema >= 2 ) {
			return;
		}

		// The old default alt length was 125; lower it to the new 90 default
		// unless the user had picked a different value.
		if ( ! isset( $opts['max_chars'] ) || 125 === (int) $opts['max_chars'] ) {
			$opts['max_chars'] = 90;
		}

		$opts['_schema'] = 2;
		update_option( self::OPTION_KEY, $opts );
		$this->cache = null;
	}

	/**
	 * Get all settings (merged with defaults).
	 *
	 * @return array
	 */
	public function all() {
		if ( null === $this->cache ) {
			$stored      = get_option( self::OPTION_KEY, array() );
			$this->cache = wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
		}
		return $this->cache;
	}

	/**
	 * Get one setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public function get( $key, $default = null ) {
		$all = $this->all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Ordered list of field keys that are enabled for generation.
	 *
	 * @return string[]
	 */
	public function enabled_fields() {
		$fields  = $this->get( 'fields', array() );
		$order   = array( 'alt', 'caption', 'description', 'title' );
		$enabled = array();
		foreach ( $order as $f ) {
			if ( ! empty( $fields[ $f ] ) ) {
				$enabled[] = $f;
			}
		}
		return $enabled ? $enabled : array( 'alt' );
	}

	/**
	 * Get the API key for the active (or given) provider.
	 *
	 * Allows a wp-config constant override: WPIAT_<PROVIDER>_KEY.
	 *
	 * @param string $provider Provider id, or empty for the active one.
	 * @return string
	 */
	public function get_api_key( $provider = '' ) {
		$provider = $provider ? $provider : $this->get( 'provider' );
		$const    = 'WPIAT_' . strtoupper( $provider ) . '_KEY';
		if ( defined( $const ) && constant( $const ) ) {
			return (string) constant( $const );
		}
		$keys = $this->get( 'api_keys', array() );
		return isset( $keys[ $provider ] ) ? (string) $keys[ $provider ] : '';
	}

	/**
	 * Sanitize incoming settings.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public function sanitize( $input ) {
		$this->cache = null; // Bust cache on save.
		$defaults    = self::defaults();
		$existing    = get_option( self::OPTION_KEY, $defaults );
		$existing    = is_array( $existing ) ? $existing : $defaults;
		$out         = $existing;

		if ( ! is_array( $input ) ) {
			return $existing;
		}

		// Settings live on two tabs (two forms). We only touch the keys that
		// belong to the submitted section so saving one tab never clears the
		// other tab's checkboxes.
		$section    = isset( $input['_section'] ) ? sanitize_key( $input['_section'] ) : '';
		$field_keys = array( 'alt', 'caption', 'description', 'title' );

		if ( 'fields' === $section || '' === $section ) {
			if ( isset( $input['mode'] ) ) {
				$out['mode'] = in_array( $input['mode'], array( 'review', 'auto' ), true ) ? $input['mode'] : 'review';
			}
			if ( 'fields' === $section ) {
				$out['auto_on_upload'] = empty( $input['auto_on_upload'] ) ? 0 : 1;

				// Field toggles (checkboxes: present = on).
				$fields_in = isset( $input['fields'] ) && is_array( $input['fields'] ) ? $input['fields'] : array();
				foreach ( $field_keys as $fk ) {
					$out['fields'][ $fk ] = empty( $fields_in[ $fk ] ) ? 0 : 1;
				}
			}

			// Per-field overwrite mode, custom prompt, and max length.
			$max_bounds = array(
				'max_chars'             => array( 20, 300 ),
				'max_caption_chars'     => array( 30, 300 ),
				'max_description_chars' => array( 60, 1000 ),
				'max_title_chars'       => array( 20, 150 ),
			);
			$max_key = array(
				'alt'         => 'max_chars',
				'caption'     => 'max_caption_chars',
				'description' => 'max_description_chars',
				'title'       => 'max_title_chars',
			);
			foreach ( $field_keys as $fk ) {
				$ow_key = 'overwrite_' . $fk;
				if ( isset( $input[ $ow_key ] ) ) {
					$out[ $ow_key ] = in_array( $input[ $ow_key ], array( 'empty', 'always' ), true ) ? $input[ $ow_key ] : 'empty';
				}
				$pr_key = 'prompt_' . $fk;
				if ( isset( $input[ $pr_key ] ) ) {
					$out[ $pr_key ] = sanitize_textarea_field( $input[ $pr_key ] );
				}
				$mk = $max_key[ $fk ];
				if ( isset( $input[ $mk ] ) ) {
					$out[ $mk ] = max( $max_bounds[ $mk ][0], min( $max_bounds[ $mk ][1], absint( $input[ $mk ] ) ) );
				}
			}
		}

		if ( 'engine' === $section || '' === $section ) {
			if ( isset( $input['provider'] ) ) {
				$out['provider'] = sanitize_key( $input['provider'] );
			}
			if ( isset( $input['model'] ) ) {
				$out['model'] = sanitize_text_field( $input['model'] );
			}
			$out['auto_pace']         = empty( $input['auto_pace'] ) ? 0 : 1;
			$out['provider_fallback'] = empty( $input['provider_fallback'] ) ? 0 : 1;
			if ( isset( $input['batch_size'] ) ) {
				$out['batch_size'] = max( 1, min( 50, absint( $input['batch_size'] ) ) );
			}
			if ( isset( $input['batch_pause_sec'] ) ) {
				$out['batch_pause_sec'] = max( 0, min( 300, absint( $input['batch_pause_sec'] ) ) );
			}
			if ( isset( $input['throttle_ms'] ) ) {
				$out['throttle_ms'] = max( 0, min( 30000, absint( $input['throttle_ms'] ) ) );
			}

			// API keys: merge, preserve existing when a field is left blank.
			$keys = isset( $existing['api_keys'] ) && is_array( $existing['api_keys'] ) ? $existing['api_keys'] : array();
			if ( isset( $input['api_keys'] ) && is_array( $input['api_keys'] ) ) {
				foreach ( $input['api_keys'] as $pid => $val ) {
					$pid = sanitize_key( $pid );
					$val = trim( sanitize_text_field( $val ) );
					if ( '' !== $val ) {
						$keys[ $pid ] = $val;
					}
				}
			}
			// Explicit per-provider key removal (ticked "Remove").
			if ( isset( $input['api_keys_remove'] ) && is_array( $input['api_keys_remove'] ) ) {
				foreach ( $input['api_keys_remove'] as $pid => $flag ) {
					if ( ! empty( $flag ) ) {
						unset( $keys[ sanitize_key( $pid ) ] );
					}
				}
			}
			$out['api_keys'] = $keys;
		}

		return $out;
	}
}
