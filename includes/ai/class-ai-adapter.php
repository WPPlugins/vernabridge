<?php
/**
 * Bridge to the WordPress Core AI Client.
 *
 * @package Vernabridge
 */

namespace Vernabridge\AI;

use Vernabridge\Languages;
use Vernabridge\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * The single place where Vernabridge talks to AI. It uses only the public
 * WordPress AI Client API (wp_supports_ai(), wp_ai_client_prompt()) so that
 * provider choice, credentials and model selection stay in Core's hands
 * (Settings → Connectors).
 */
class AI_Adapter {

	const STATUS_TRANSIENT = 'vernabridge_ai_status';
	const WORKING_MODEL    = 'vernabridge_working_model';
	const BAD_MODELS       = 'vernabridge_bad_models';

	/**
	 * Text-generation models offered by the configured providers, read from
	 * the AI Client's own model metadata.
	 *
	 * @return array<int, array{id: string, provider: string}>
	 */
	public static function available_models() {
		if ( ! self::client_available() || ! class_exists( '\\WordPress\\AiClient\\AiClient' ) ) {
			return array();
		}
		$models = array();
		try {
			$registry = \WordPress\AiClient\AiClient::defaultRegistry();
			foreach ( $registry->getRegisteredProviderIds() as $provider ) {
				if ( ! $registry->isProviderConfigured( $provider ) ) {
					continue;
				}
				$class = $registry->getProviderClassName( $provider );
				foreach ( $class::modelMetadataDirectory()->listModelMetadata() as $meta ) {
					$caps = array_map(
						static function ( $c ) {
							return (string) $c->value;
						},
						$meta->getSupportedCapabilities()
					);
					// Translation needs plain text generation; skip speech, image, embedding and realtime models.
					if ( ! in_array( 'text_generation', $caps, true ) || preg_match( '/tts|image|embedding|live|transcribe|audio|realtime|speech/i', $meta->getId() ) ) {
						continue;
					}
					$models[] = array(
						'id'       => $meta->getId(),
						'provider' => $provider,
					);
				}
			}
		} catch ( \Exception $e ) {
			return array();
		}
		return $models;
	}

	/**
	 * Ordered models to try: the chosen model, the last model that worked,
	 * then Core's automatic choice (null), then other available models.
	 * Models that recently failed as unavailable go last.
	 *
	 * @return array<int, string|null>
	 */
	private static function model_candidates() {
		$bad     = self::bad_models();
		$setting = (string) Settings::get( 'model', '' );
		$list    = array();
		if ( '' !== $setting ) {
			$list[] = $setting;
		}
		$working = (string) get_option( self::WORKING_MODEL, '' );
		if ( '' !== $working ) {
			$list[] = $working;
		}
		if ( ! isset( $bad[ self::default_model_marker() ] ) ) {
			$list[] = null;
		}
		$fresh = array();
		$stale = array();
		foreach ( self::available_models() as $m ) {
			if ( isset( $bad[ $m['id'] ] ) ) {
				$stale[] = $m['id'];
			} else {
				$fresh[] = $m['id'];
			}
		}
		$list = array_merge( $list, $fresh, $stale );
		$out  = array();
		foreach ( $list as $id ) {
			if ( ! in_array( $id, $out, true ) ) {
				$out[] = $id;
			}
		}
		return $out;
	}

	/**
	 * Marker for "Core's automatic model" in the bad-model list.
	 *
	 * @return string
	 */
	private static function default_model_marker() {
		return '__auto__';
	}

	/**
	 * Recently unavailable models.
	 *
	 * @return array model => timestamp.
	 */
	private static function bad_models() {
		$bad = get_transient( self::BAD_MODELS );
		return is_array( $bad ) ? $bad : array();
	}

	/**
	 * Remembers that a model is unavailable for six hours.
	 *
	 * @param string $model Model ID.
	 */
	private static function mark_bad_model( $model ) {
		$bad           = self::bad_models();
		$bad[ $model ] = time();
		set_transient( self::BAD_MODELS, $bad, 6 * HOUR_IN_SECONDS );
	}

	/**
	 * Whether an error means "this model can't serve us" (retired, unknown,
	 * out of quota, overloaded) rather than a problem with the request.
	 *
	 * @param WP_Error $error Error.
	 * @return bool
	 */
	private static function is_model_error( $error ) {
		$data   = $error->get_error_data();
		$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
		if ( in_array( $status, array( 404, 429, 503 ), true ) ) {
			return true;
		}
		return (bool) preg_match( '/no longer available|not found|not supported for|quota|overloaded|high demand/i', $error->get_error_message() );
	}

	/**
	 * Whether WordPress exposes the AI Client at all.
	 *
	 * @return bool
	 */
	public static function client_available() {
		return function_exists( 'wp_ai_client_prompt' ) && function_exists( 'wp_supports_ai' );
	}

	/**
	 * Readiness report for the UI. Cached briefly because the support check
	 * walks the provider registry.
	 *
	 * @param bool $refresh Bypass cache.
	 * @return array{ready: bool, code: string, message: string}
	 */
	public static function status( $refresh = false ) {
		if ( ! $refresh ) {
			$cached = get_transient( self::STATUS_TRANSIENT );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		if ( ! self::client_available() ) {
			$status = array(
				'ready'   => false,
				'code'    => 'no_client',
				'message' => __( 'This WordPress version does not include the AI Client. Update to WordPress 7.0 or newer.', 'vernabridge' ),
			);
		} elseif ( ! wp_supports_ai() ) {
			$status = array(
				'ready'   => false,
				'code'    => 'disabled',
				'message' => __( 'AI features are disabled in this environment (WP_AI_SUPPORT or the wp_supports_ai filter).', 'vernabridge' ),
			);
		} else {
			$supported = wp_ai_client_prompt( 'Translate: hello' )->is_supported_for_text_generation();
			$status    = $supported
				? array(
					'ready'   => true,
					'code'    => 'ready',
					'message' => __( 'Connected to an AI provider via WordPress.', 'vernabridge' ),
				)
				: array(
					'ready'   => false,
					'code'    => 'no_provider',
					'message' => __( 'No AI provider that supports text generation is connected yet.', 'vernabridge' ),
				);
		}

		set_transient( self::STATUS_TRANSIENT, $status, 10 * MINUTE_IN_SECONDS );
		return $status;
	}

	/**
	 * Translates a set of text segments in a single AI request.
	 *
	 * @param array<string, string> $segments Key => source text (plain text or HTML).
	 * @param string                $target   Target language code.
	 * @param string                $source   Source language code.
	 * @param array                 $opts     timeout (seconds per model), max_models (fallback attempts).
	 * @return array<string, string>|WP_Error Key => translated text.
	 */
	public function translate( array $segments, $target, $source, array $opts = array() ) {
		$opts = wp_parse_args(
			$opts,
			array(
				'timeout'    => 45,
				'max_models' => 5,
			)
		);
		if ( ! self::client_available() ) {
			return new WP_Error( 'vernabridge_no_ai', __( 'The WordPress AI Client is not available.', 'vernabridge' ) );
		}
		if ( ! $segments ) {
			return array();
		}

		$payload = wp_json_encode( array( 'segments' => (object) $segments ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

		$properties = array();
		foreach ( array_keys( $segments ) as $key ) {
			$properties[ (string) $key ] = array( 'type' => 'string' );
		}
		$schema = array(
			'type'                 => 'object',
			'properties'           => array(
				'segments' => array(
					'type'                 => 'object',
					'properties'           => $properties,
					'required'             => array_map( 'strval', array_keys( $segments ) ),
					'additionalProperties' => false,
				),
			),
			'required'             => array( 'segments' ),
			'additionalProperties' => false,
		);

		$system     = $this->system_instruction( $target, $source );
		$candidates = self::model_candidates();
		$tried      = 0;

		do {
			$model   = array_shift( $candidates );
			$builder = wp_ai_client_prompt( $payload )
				->using_system_instruction( $system )
				->using_temperature( 0.2 )
				->as_json_response( $schema );
			if ( $model ) {
				$builder = $builder->using_model_preference( $model );
			}
			if ( class_exists( '\\WordPress\\AiClient\\Providers\\Http\\DTO\\RequestOptions' ) ) {
				$request_options = new \WordPress\AiClient\Providers\Http\DTO\RequestOptions();
				$request_options->setTimeout( (float) $opts['timeout'] );
				$request_options->setConnectTimeout( 10.0 );
				$builder = $builder->using_request_options( $request_options );
			}

			/**
			 * Filters the prompt builder before a translation request is sent.
			 * Use it to pin a provider or model, e.g. ->using_provider( 'anthropic' ).
			 *
			 * @param \WP_AI_Client_Prompt_Builder $builder  Builder.
			 * @param array                        $segments Segments.
			 * @param string                       $target   Target language.
			 */
			$builder = apply_filters( 'vernabridge_prompt_builder', $builder, $segments, $target );
			$text    = $builder->generate_text();
			++$tried;

			if ( ! is_wp_error( $text ) ) {
				if ( $model && get_option( self::WORKING_MODEL ) !== $model ) {
					update_option( self::WORKING_MODEL, $model, false );
				}
				break;
			}
			if ( ! self::is_model_error( $text ) ) {
				return $text;
			}
			// This model is retired or out of quota: skip it for a while and try the next one.
			self::mark_bad_model( $model ? $model : self::default_model_marker() );
			if ( $model && get_option( self::WORKING_MODEL ) === $model ) {
				delete_option( self::WORKING_MODEL );
			}
		} while ( $candidates && $tried < (int) $opts['max_models'] );

		if ( is_wp_error( $text ) ) {
			return $text;
		}

		$decoded = json_decode( $this->strip_fences( $text ), true );
		if ( ! is_array( $decoded ) ) {
			return new WP_Error( 'vernabridge_bad_json', __( 'The AI response was not valid JSON.', 'vernabridge' ) );
		}
		$out = isset( $decoded['segments'] ) && is_array( $decoded['segments'] ) ? $decoded['segments'] : $decoded;

		$result = array();
		foreach ( $segments as $key => $original ) {
			if ( ! isset( $out[ $key ] ) || ! is_string( $out[ $key ] ) ) {
				/* translators: %s: segment key */
				return new WP_Error( 'vernabridge_missing_segment', sprintf( __( 'The AI response is missing segment "%s".', 'vernabridge' ), $key ) );
			}
			$result[ $key ] = $out[ $key ];
		}
		return $result;
	}

	/**
	 * Builds the system instruction.
	 *
	 * @param string $target Target code.
	 * @param string $source Source code.
	 * @return string
	 */
	private function system_instruction( $target, $source ) {
		$tones = array(
			'natural'  => 'Use natural, fluent, idiomatic phrasing a native copywriter would use.',
			'formal'   => 'Use a formal, polite register.',
			'informal' => 'Use a friendly, informal register.',
			'literal'  => 'Stay as close to the source wording as grammar allows.',
		);
		$tone = Settings::get( 'tone', 'natural' );

		$lines = array(
			sprintf( 'You are a professional website localization engine. Translate from %1$s to %2$s.', Languages::name( $source ), Languages::name( $target ) ),
			'Input is JSON {"segments":{key:text}}. Return JSON {"segments":{key:translation}} with exactly the same keys.',
			isset( $tones[ $tone ] ) ? $tones[ $tone ] : $tones['natural'],
			'Rules:',
			'- Preserve ALL HTML tags, attributes, entities and their order exactly; translate only human-readable text nodes plus alt, title, placeholder and aria-label attribute values.',
			'- Preserve WordPress block comments (<!-- wp:... -->), shortcodes ([...]), URLs, e-mail addresses, code, and placeholders such as %s, %1$s, {name}, %%title%% byte-for-byte.',
			'- Keep leading/trailing whitespace and line breaks. Never add commentary, explanations or wrapping quotes.',
			'- If a segment is empty, a number, a brand name or already in the target language, return it unchanged.',
		);

		$glossary = trim( (string) Settings::get( 'glossary', '' ) );
		if ( '' !== $glossary ) {
			$lines[] = "Glossary (source => required translation; '=' means never translate):\n" . $glossary;
		}
		$context = trim( (string) Settings::get( 'context', '' ) );
		if ( '' !== $context ) {
			$lines[] = "About this website:\n" . $context;
		}

		/**
		 * Filters the translation system instruction.
		 *
		 * @param string $instruction Instruction.
		 * @param string $target      Target language.
		 * @param string $source      Source language.
		 */
		return apply_filters( 'vernabridge_system_instruction', implode( "\n", $lines ), $target, $source );
	}

	/**
	 * Removes markdown code fences some models add around JSON.
	 *
	 * @param string $text Raw response.
	 * @return string
	 */
	private function strip_fences( $text ) {
		$text = trim( $text );
		if ( 0 === strpos( $text, '```' ) ) {
			$text = preg_replace( '/^```[a-z]*\s*|\s*```$/i', '', $text );
		}
		return $text;
	}
}
