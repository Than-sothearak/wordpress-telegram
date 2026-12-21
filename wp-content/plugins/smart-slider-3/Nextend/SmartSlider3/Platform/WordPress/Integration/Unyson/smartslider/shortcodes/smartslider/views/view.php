<?php if (!defined('FW')) {
    die('Forbidden');
}

/**
 * @var array $atts
 */

// PHPCS - Content already escaped
echo \Nextend\SmartSlider3\Platform\WordPress\Shortcode\Shortcode::renderSlider($atts['id']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped