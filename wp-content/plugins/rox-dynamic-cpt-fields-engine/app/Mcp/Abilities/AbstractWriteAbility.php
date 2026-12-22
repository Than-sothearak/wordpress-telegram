<?php
/**
 * MCP Abstract Write Ability
 *
 * Base for tools that create or change data. They are `edit` level: reachable
 * only while the Edit switch is on.
 *
 * Every write runs in two calls. The first call (no `confirm_token`) only works
 * out what would happen and returns a preview with a one-time token; nothing is
 * saved. The second call, with the same arguments and that token, applies it.
 * The token is bound to the user, the tool, the arguments and a fingerprint of
 * the saved data the preview was based on, so a changed argument or a change
 * made in the meantime means "preview again". There is no way to skip the preview.
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities;

use RDCFE\Mcp\Services\ConfigSchema;
use RDCFE\Mcp\Services\ConfirmToken;
use RDCFE\Schema\ValidationResult;
use RDCFE\Schema\Validator;
use WP_Error;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AbstractWriteAbility
 */
abstract class AbstractWriteAbility extends AbstractAbility {

	/**
	 * A write tool is not read-only.
	 *
	 * @var bool
	 */
	protected bool $read_only = false;

	/**
	 * Repeating a write is not guaranteed to change nothing more.
	 *
	 * @var bool
	 */
	protected bool $idempotent = false;

	/**
	 * Write tools return configuration data, which must not be altered.
	 *
	 * @var bool
	 */
	protected bool $redact_output = false;

	/**
	 * Work out what the call would do, without writing anything.
	 *
	 * Return an array with:
	 * - `summary`     one sentence for the user,
	 * - `preview`     what will be saved,
	 * - `impact`      plain sentences about side effects (may be empty),
	 * - `warnings`    plain sentences the user should read first (may be empty),
	 * - `fingerprint` a string that changes when the saved data the plan is based on changes,
	 * plus anything `apply()` needs. Or a WP_Error when the call cannot go ahead.
	 *
	 * @param array<string, mixed> $input Validated input, without `confirm_token`.
	 * @return array<string, mixed>|WP_Error
	 */
	abstract protected function plan( array $input ): array|WP_Error;

	/**
	 * Carry out a plan that the user confirmed.
	 *
	 * @param array<string, mixed> $input Validated input, without `confirm_token`.
	 * @param array<string, mixed> $plan  What plan() returned for this input.
	 * @return array<string, mixed>|WP_Error
	 */
	abstract protected function apply( array $input, array $plan ): array|WP_Error;

	/**
	 * The `confirm_token` input property every write tool has.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function token_property(): array {
		return array(
			'confirm_token' => array(
				'type'        => 'string',
				'description' => 'Leave out on the first call to get a preview. To apply, send the confirm_token from that preview with exactly the same other arguments.',
			),
		);
	}

	/**
	 * Preview or apply.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	final protected function run( array $input ): array|WP_Error {
		$token = is_string( $input['confirm_token'] ?? null ) ? $input['confirm_token'] : '';

		unset( $input['confirm_token'] );

		$this->phase = '' === $token ? 'preview' : 'apply';

		$plan = $this->plan( $input );

		if ( is_wp_error( $plan ) ) {
			return $plan;
		}

		$user    = get_current_user_id();
		$payload = array(
			'input' => $input,
			'state' => (string) ( $plan['fingerprint'] ?? '' ),
		);

		if ( '' === $token ) {
			$issued = ConfirmToken::issue( $user, $this->name, $payload );

			if ( '' === $issued ) {
				return new WP_Error( 'rdcfe_mcp_no_user', __( 'A signed-in user is needed to preview a change.', 'rox-dynamic-cpt-fields-engine' ) );
			}

			return array(
				'status'             => 'preview',
				'saved'              => false,
				'summary'            => (string) ( $plan['summary'] ?? '' ),
				'preview'            => $plan['preview'] ?? array(),
				'impact'             => array_values( (array) ( $plan['impact'] ?? array() ) ),
				'warnings'           => array_values( (array) ( $plan['warnings'] ?? array() ) ),
				'confirm_token'      => $issued,
				'expires_in_seconds' => ConfirmToken::TTL,
				'next_step'          => sprintf(
					'Nothing has been saved. Show the summary, impact and warnings to the user and ask. To apply exactly this, call %s again with the same arguments plus confirm_token.',
					$this->name
				),
			);
		}

		if ( ! ConfirmToken::consume( $user, $this->name, $payload, $token ) ) {
			return new WP_Error(
				'rdcfe_mcp_invalid_token',
				sprintf(
					/* translators: %s: tool name */
					__( 'Nothing was saved. The confirmation token is not valid: it was already used, it expired, or the arguments or the saved data changed since the preview. Call %s again without confirm_token to get a fresh preview.', 'rox-dynamic-cpt-fields-engine' ),
					$this->name
				)
			);
		}

		$result = $this->apply( $input, $plan );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'status'  => 'applied',
			'saved'   => true,
			'summary' => (string) ( $plan['summary'] ?? '' ),
			'result'  => $result,
		);
	}

	/**
	 * Reject keys a type does not accept, naming the one probably meant.
	 *
	 * `Validator` does not reject unknown keys, so without this a typo would be
	 * saved and silently do nothing. Types without a key list are not checked.
	 *
	 * @param string               $type Config type.
	 * @param array<string, mixed> $data Keys to check.
	 * @return WP_Error|null
	 */
	protected function check_keys( string $type, array $data ): ?WP_Error {
		if ( null === ConfigSchema::get( $type ) ) {
			return null;
		}

		$unknown = ConfigSchema::unknown_keys( $type, $data );

		if ( array() === $unknown ) {
			return null;
		}

		$parts = array();

		foreach ( $unknown as $key => $suggestion ) {
			$parts[] = null === $suggestion ? '"' . $key . '"' : sprintf( '"%s" (did you mean "%s"?)', $key, $suggestion );
		}

		return new WP_Error(
			'rdcfe_mcp_unknown_keys',
			sprintf(
				/* translators: 1: config type, 2: list of keys */
				__( 'Nothing was saved. These keys are not accepted for %1$s: %2$s. Call describe-config-type to see the accepted keys.', 'rox-dynamic-cpt-fields-engine' ),
				$type,
				implode( ', ', $parts )
			)
		);
	}

	/**
	 * Why a slug is not valid, or null when it is. Whether another configuration of the
	 * type already uses it is checked by ConfigRepository::slug_exists().
	 *
	 * @param string $slug Slug the configuration will be saved with.
	 * @return string|null Message for the client.
	 */
	protected function slug_problem( string $slug ): ?string {
		if ( '' !== $slug && sanitize_title( $slug ) === $slug ) {
			return null;
		}

		return sprintf(
			/* translators: %s: slug */
			__( 'The slug "%s" is not valid. Use lowercase letters, digits, hyphens and underscores only.', 'rox-dynamic-cpt-fields-engine' ),
			$slug
		);
	}

	/**
	 * Validate configuration data the same way the plugin's REST routes do.
	 *
	 * A type the plugin's `Validator` does not know (Pro's query, listing, relation)
	 * would only get a generic check, so its owner can hand back its own result
	 * through `rdcfe_mcp_validate_config`; the preview then refuses what the route refuses.
	 *
	 * @param string               $type Config type.
	 * @param array<string, mixed> $data Data.
	 * @return array<int, string>|WP_Error Warnings to show, or an error listing every problem.
	 */
	protected function validate_data( string $type, array $data ): array|WP_Error {
		/**
		 * Filters the validation of configuration data in an MCP preview.
		 *
		 * Return a ValidationResult to validate the type yourself (use the same
		 * validator your REST route uses); leave null to use the plugin's Validator.
		 *
		 * @since 1.3.0
		 *
		 * @param ValidationResult|null $result Null, or the result of an earlier callback.
		 * @param string                $type   Config type.
		 * @param array<string, mixed>  $data   Data to validate.
		 */
		$result = apply_filters( 'rdcfe_mcp_validate_config', null, $type, $data );

		if ( ! $result instanceof ValidationResult ) {
			$result = ( new Validator() )->validate_for_save( $type, $data );
		}

		if ( ! $result->is_valid() ) {
			return new WP_Error(
				'rdcfe_mcp_invalid_data',
				__( 'Nothing was saved. The data is not valid:', 'rox-dynamic-cpt-fields-engine' ) . ' ' . implode( '; ', self::messages( $result->get_errors() ) )
			);
		}

		return self::messages( $result->get_warnings() );
	}

	/**
	 * "path: message" lines from validator entries.
	 *
	 * @param array<int, array<string, mixed>> $entries Errors or warnings.
	 * @return array<int, string>
	 */
	private static function messages( array $entries ): array {
		$lines = array();

		foreach ( $entries as $entry ) {
			$path    = (string) ( $entry['path'] ?? '' );
			$message = (string) ( $entry['message'] ?? '' );
			$lines[] = '' !== $path ? $path . ': ' . $message : $message;
		}

		return $lines;
	}
}
