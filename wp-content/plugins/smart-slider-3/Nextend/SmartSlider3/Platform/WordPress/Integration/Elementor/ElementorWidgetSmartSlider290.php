<?php


namespace Nextend\SmartSlider3\Platform\WordPress\Integration\Elementor;


use Elementor\Plugin;
use Elementor\Widget_Base;
use Nextend\SmartSlider3\Platform\WordPress\Shortcode\Shortcode;

class ElementorWidgetSmartSlider290 extends Widget_Base {

    public function get_name() {
        return 'smartslider';
    }

    public function get_title() {
        return 'Smart Slider';
    }

    public function get_icon() {
        return 'eicon-slider-3d';
    }

    protected function _register_controls() {

        $this->start_controls_section('section_smart_slider_elementor', [
            'label' => esc_html('Smart Slider'),
        ]);

        $this->add_control('smartsliderid', [
            'label'   => 'Slider ID or Alias',
            'type'    => 'smartsliderfield',
            'default' => '',
            'title'   => 'Slider ID or Alias',
        ]);

        $this->end_controls_section();

    }

    protected function render() {
        if (Plugin::instance()->editor->is_edit_mode() || Plugin::instance()->preview->is_preview_mode()) {

            // PHPCS - Content already escaped
            echo Shortcode::renderIframe($this->get_settings('smartsliderid')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        } else {
            // PHPCS - Content already escaped
            echo Shortcode::renderSlider($this->get_settings('smartsliderid')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
    }

    /**
     * Must be declared as empty method to prevent issues with SEO plugins.
     */
    public function render_plain_content() {
    }

    /**
     * The Elementor deprecated this function in version 2.9.0 and it will be removed in 3.7.0
     * @url https://developers.elementor.com/v2-9-0-planned-deprecations/
     */
    protected function _content_template() {

        // PHPCS - Content already escaped
        // The setting can be set by Contributors, so only the characters of an ID or alias are kept.
        ?>
        <# var n2SSSliderID = encodeURIComponent(String(settings.smartsliderid === undefined || settings.smartsliderid === null ? '' : settings.smartsliderid).replace(/[^A-Za-z0-9%_-]/g, '')); #>
        <?php
        echo Shortcode::renderIframe('{{{n2SSSliderID}}}', true); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
}