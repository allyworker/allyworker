<?php
/**
 * Ability: allyworker/option-get
 *
 * @package AllyWorker
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace AllyWorker\Abilities\Site;

use AllyWorker\Abilities\AbstractAbility;

/**
 * Class OptionGet
 *
 * @since 1.0.0
 */
class OptionGet extends AbstractAbility {

	/**
	 * Substrings (case-insensitive) that mark an option name as likely to hold
	 * a credential — API key, secret, password, or token — belonging to
	 * WordPress core or another plugin (e.g. `connectors_ai_openai_api_key`).
	 * The AI agent must not be able to exfiltrate such values through a
	 * generic "read any option" ability.
	 *
	 * @since 1.0.0
	 * @var list<string>
	 */
	private const SENSITIVE_NAME_PATTERNS = [
		'api_key', 'apikey', 'api_secret', 'secret_key', 'secretkey',
		'private_key', 'privatekey', 'client_secret', 'access_token',
		'refresh_token', 'auth_token', 'bearer_token', '_token', 'password',
		'passwd', 'credential', 'encryption_key', 'signing_key', 'secret',
	];

	/** {@inheritDoc} */
	public function get_category(): string {
		return 'allyworker-site';
	}

	/** {@inheritDoc} */
	public function get_name(): string {
		return 'allyworker/option-get';
	}

	/** {@inheritDoc} */
	public function get_label(): string {
		return __( 'Get Option', 'allyworker' );
	}

	/** {@inheritDoc} */
	public function get_description(): string {
		return __( 'Get a WordPress option value by name. Returns the value as JSON.', 'allyworker' );
	}

	/** {@inheritDoc} */
	public function get_input_schema(): array {
		return [
			'type'       => 'object',
			'properties' => [
				'option_name' => [
					'type'        => 'string',
					'description' => 'The WordPress option name.',
				],
				'default'     => [
					'type'        => 'string',
					'description' => 'Default value if the option does not exist.',
					'default'     => '',
				],
			],
			'required'   => [ 'option_name' ],
		];
	}

	/** {@inheritDoc} */
	public function get_output_schema(): array {
		return [
			'type'        => 'string',
			'description' => 'JSON-encoded option value.',
		];
	}

	/** {@inheritDoc} */
	public function get_annotations(): array {
		return [
			'readonly'    => true,
			'destructive' => false,
			'idempotent'  => true,
		];
	}

	/** {@inheritDoc} */
	public function execute( array $input ): string|\WP_Error {
		if ( empty( $input['option_name'] ) || ! is_string( $input['option_name'] ) ) {
			return new \WP_Error( 'allyworker_invalid_input', __( 'option_name must be a non-empty string.', 'allyworker' ) );
		}

		$option_name = sanitize_key( $input['option_name'] );

		if ( self::looks_sensitive( $option_name ) ) {
			return new \WP_Error(
				'allyworker_sensitive_option_blocked',
				__( 'Reading this option is blocked because its name suggests it holds a credential (API key, secret, password, or token). Manage credentials directly in wp-admin instead.', 'allyworker' )
			);
		}

		$default = $input['default'] ?? '';
		$value   = get_option( $option_name, $default );
		return wp_json_encode( $value, JSON_PRETTY_PRINT ) ?: 'null';
	}

	/**
	 * Whether an option name looks like it holds a credential.
	 *
	 * @since 1.0.0
	 * @return bool
	 */
	private static function looks_sensitive( string $option_name ): bool {
		foreach ( self::SENSITIVE_NAME_PATTERNS as $pattern ) {
			if ( str_contains( $option_name, $pattern ) ) {
				return true;
			}
		}
		return false;
	}
}
