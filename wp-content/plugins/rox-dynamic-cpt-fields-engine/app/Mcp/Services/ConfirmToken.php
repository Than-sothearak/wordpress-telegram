<?php
/**
 * MCP Confirm Token
 *
 * One-time confirmation code that ties an apply call to the preview that came
 * before it. A write tool first returns a preview and a token; it saves only
 * when the same tool is called again with the same data and that token.
 *
 * The token is an HMAC of the user, the tool and the normalized payload, so it
 * cannot be made up. A stored copy makes it work once, for ten minutes: using
 * it deletes the stored row, and only the request whose delete removed the row
 * may go on, so two calls sent at the same time cannot both apply.
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Services;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ConfirmToken
 */
class ConfirmToken {

	/**
	 * Seconds a token stays valid.
	 */
	public const TTL = 600;

	/**
	 * Option name prefix. Each token is one non-autoloaded option, value "expiry|user".
	 */
	private const KEY_PREFIX = 'rdcfe_mcp_ct_';

	/**
	 * Issue a token for a preview.
	 *
	 * Previewing the same data again gives the same token and restarts its ten minutes.
	 *
	 * @param int                  $user_id User the preview was shown to.
	 * @param string               $tool    Tool name.
	 * @param array<string, mixed> $payload What the apply call will send, without the token itself.
	 * @return string The token, or an empty string when there is no signed-in user.
	 */
	public static function issue( int $user_id, string $tool, array $payload ): string {
		if ( $user_id < 1 ) {
			return '';
		}

		self::forget_expired();

		$token = self::compute( $user_id, $tool, $payload );
		$key   = self::KEY_PREFIX . $token;

		// forget_expired() deletes rows with SQL, which a persistent object cache does not see.
		// Drop any cached copy first, or update_option() would compare with that stale copy,
		// update a row that is gone, and silently store nothing.
		wp_cache_delete( $key, 'options' );

		update_option( $key, ( time() + self::TTL ) . '|' . $user_id, false );

		return $token;
	}

	/**
	 * Check a token and use it up.
	 *
	 * Fails for another user, another tool, changed data, an expired token, a
	 * token that was already used, or a second call racing the first.
	 *
	 * @param int                  $user_id User making the apply call.
	 * @param string               $tool    Tool name.
	 * @param array<string, mixed> $payload What the apply call sends, without the token itself.
	 * @param string               $token   Token from the preview.
	 * @return bool
	 */
	public static function consume( int $user_id, string $tool, array $payload, string $token ): bool {
		if ( $user_id < 1 || '' === $token ) {
			return false;
		}

		$expected = self::compute( $user_id, $tool, $payload );

		if ( ! hash_equals( $expected, $token ) ) {
			return false;
		}

		$key    = self::KEY_PREFIX . $expected;
		$stored = (string) get_option( $key, '' );

		list( $expires, $owner ) = array_pad( explode( '|', $stored, 2 ), 2, '' );

		if ( '' === $stored || (int) $owner !== $user_id || (int) $expires < time() ) {
			return false;
		}

		// Claim it. delete_option() is true only for the request whose DELETE removed the row.
		return delete_option( $key );
	}

	/**
	 * Sort the keys of every object so the same data always gives the same token.
	 *
	 * Lists keep their order, because order is part of what was previewed.
	 *
	 * @param mixed $value Any JSON-like value.
	 * @return mixed
	 */
	public static function normalize( mixed $value ): mixed {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		$value = array_map( array( self::class, 'normalize' ), $value );

		if ( ! array_is_list( $value ) ) {
			ksort( $value );
		}

		return $value;
	}

	/**
	 * Build the token.
	 *
	 * @param int                  $user_id User ID.
	 * @param string               $tool    Tool name.
	 * @param array<string, mixed> $payload Payload.
	 * @return string
	 */
	private static function compute( int $user_id, string $tool, array $payload ): string {
		$data = $user_id . '|' . $tool . '|' . (string) wp_json_encode( self::normalize( $payload ) );

		return hash_hmac( 'sha256', $data, wp_salt( 'auth' ) );
	}

	/**
	 * Remove tokens that expired without being used.
	 *
	 * @return void
	 */
	private static function forget_expired(): void {
		global $wpdb;

		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk cleanup of this plugin's own expired rows.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST( SUBSTRING_INDEX( option_value, '|', 1 ) AS UNSIGNED ) < %d",
				$wpdb->esc_like( self::KEY_PREFIX ) . '%',
				time()
			)
		);
	}
}
