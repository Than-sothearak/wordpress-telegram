<?php
/**
 * MCP Settings
 *
 * Reads and writes the `rdcfe_mcp_settings` option that decides which ways an AI
 * client can reach the plugin (WordPress Abilities API, built-in MCP server) and
 * how much it may do (Edit, Delete).
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Services;

use RDCFE\Mcp\McpBootstrap;
use RDCFE\REST\RestManager;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class McpSettings
 */
class McpSettings {

	/**
	 * Option that stores the MCP switches.
	 */
	public const OPTION_KEY = 'rdcfe_mcp_settings';

	/**
	 * Route of the built-in MCP server, relative to the plugin REST namespace.
	 */
	public const SERVER_ROUTE = 'mcp';

	/**
	 * Switches and their defaults. Everything is off until an admin opts in.
	 *
	 * @var array<string, bool>
	 */
	private const DEFAULTS = array(
		'mcp_abilities_api_enable' => false,
		'mcp_server_enable'        => false,
		'mcp_edit_enable'          => false,
		'mcp_delete_enable'        => false,
		'mcp_content_enable'       => false,
	);

	/**
	 * Names of the stored switches.
	 *
	 * @return array<int, string>
	 */
	public static function keys(): array {
		return array_keys( self::DEFAULTS );
	}

	/**
	 * Stored switches merged over the defaults, cast to booleans.
	 *
	 * @return array<string, bool>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION_KEY, array() );
		$stored = is_array( $stored ) ? $stored : array();

		$settings = array();

		foreach ( self::DEFAULTS as $key => $default ) {
			$settings[ $key ] = array_key_exists( $key, $stored )
				? rest_sanitize_boolean( $stored[ $key ] )
				: $default;
		}

		return $settings;
	}

	/**
	 * Whether a switch is in force right now.
	 *
	 * The Abilities API switch needs an Abilities API to register with. Edit, Delete
	 * and Content only count while at least one way in (Abilities API or MCP server) is open.
	 *
	 * @param string $key Switch name.
	 * @return bool
	 */
	public static function is_on( string $key ): bool {
		$settings = self::all();

		if ( ! array_key_exists( $key, $settings ) ) {
			return false;
		}

		if ( 'mcp_abilities_api_enable' === $key ) {
			return $settings[ $key ] && self::abilities_api_available();
		}

		if ( in_array( $key, array( 'mcp_edit_enable', 'mcp_delete_enable', 'mcp_content_enable' ), true ) ) {
			return $settings[ $key ] && ( self::is_on( 'mcp_abilities_api_enable' ) || $settings['mcp_server_enable'] );
		}

		return $settings[ $key ];
	}

	/**
	 * Save the whitelisted switches and return what was stored.
	 *
	 * @param array<string, mixed> $params Switch values; unknown keys are ignored.
	 * @return array<string, bool>
	 */
	public static function save( array $params ): array {
		$settings = self::all();

		foreach ( self::keys() as $key ) {
			if ( array_key_exists( $key, $params ) ) {
				$settings[ $key ] = rest_sanitize_boolean( $params[ $key ] );
			}
		}

		// The Abilities API switch cannot be on where WordPress has no Abilities API.
		if ( ! self::abilities_api_available() ) {
			$settings['mcp_abilities_api_enable'] = false;
		}

		// Edit, Delete and Content only apply while a way in is open. Clearing them here
		// means opening a way in again later never silently brings Delete back.
		if ( ! $settings['mcp_abilities_api_enable'] && ! $settings['mcp_server_enable'] ) {
			$settings['mcp_edit_enable']    = false;
			$settings['mcp_delete_enable']  = false;
			$settings['mcp_content_enable'] = false;
		}

		update_option( self::OPTION_KEY, $settings );

		return $settings;
	}

	/**
	 * Whether this WordPress has the Abilities API (WordPress 6.9 and later).
	 *
	 * @return bool
	 */
	public static function abilities_api_available(): bool {
		return function_exists( 'wp_register_ability' );
	}

	/**
	 * Public URL of the built-in MCP server.
	 *
	 * @return string
	 */
	public static function endpoint(): string {
		return RestManager::get_rest_url( self::SERVER_ROUTE );
	}

	/**
	 * Number of tools per level, counted from the registered abilities.
	 *
	 * Tools behind an extra switch (the content tools) are counted under `content`,
	 * per level, so the settings tab can add them only while that switch is on.
	 *
	 * @return array{read: int, edit: int, delete: int, content: array{read: int, edit: int, delete: int}}
	 */
	public static function tool_counts(): array {
		$levels = array(
			'read'   => 0,
			'edit'   => 0,
			'delete' => 0,
		);
		$counts            = $levels;
		$counts['content'] = $levels;

		foreach ( McpBootstrap::abilities() as $ability ) {
			$level = $ability->level();

			if ( ! isset( $levels[ $level ] ) ) {
				continue;
			}

			if ( 'mcp_content_enable' === $ability->extra_switch() ) {
				++$counts['content'][ $level ];
			} else {
				++$counts[ $level ];
			}
		}

		return $counts;
	}

	/**
	 * Stored switches plus the derived, never-stored fields the settings tab needs.
	 *
	 * @return array<string, mixed>
	 */
	public static function for_response(): array {
		$user = wp_get_current_user();

		return array_merge(
			self::all(),
			array(
				'endpoint'                => self::endpoint(),
				'username'                => $user->user_login,
				'app_passwords_url'       => admin_url( 'profile.php#application-passwords-section' ),
				'app_passwords_available' => wp_is_application_passwords_available(),
				'wp_abilities_available'  => self::abilities_api_available(),
				'tool_counts'             => self::tool_counts(),
			)
		);
	}
}
