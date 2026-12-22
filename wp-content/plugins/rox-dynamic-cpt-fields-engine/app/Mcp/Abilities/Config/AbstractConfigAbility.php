<?php
/**
 * MCP Abstract Config Ability
 *
 * Base of the read tools that work on one configuration type.
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities\Config;

use RDCFE\Mcp\Abilities\AbstractAbility;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AbstractConfigAbility
 */
abstract class AbstractConfigAbility extends AbstractAbility {

	use ConfigTypeInput;
}
