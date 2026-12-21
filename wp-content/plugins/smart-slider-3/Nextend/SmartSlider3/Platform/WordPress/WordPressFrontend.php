<?php


namespace Nextend\SmartSlider3\Platform\WordPress;


use Exception;
use Nextend\Framework\PageFlow;
use Nextend\Framework\Request\Request;
use Nextend\SmartSlider3\Application\ApplicationSmartSlider3;
use Nextend\SmartSlider3\Platform\WordPress\Shortcode\Shortcode;

class WordPressFrontend {

    public function __construct() {

        add_action('init', array(
            $this,
            'preRender'
        ), 1000000);

        /**
         * Visitors load the iframe after the request is parsed, so login walls, maintenance mode and other access
         * control plugins run first.
         */
        add_action('template_redirect', array(
            $this,
            'preRenderForVisitors'
        ), 1000);
    }

    /**
     * @return string The normalized slider ID or alias of the request.
     */
    private static function getRequestedSliderIDorAlias() {
        return Shortcode::normalizeSliderIDorAlias(Request::$GET->getVar('sliderid', ''));
    }

    public function preRenderForVisitors() {
        if (Request::$GET->getInt('n2prerender') && Request::$GET->getCmd('n2app') !== '') {
            $sliderIDorAlias = self::getRequestedSliderIDorAlias();
            $hash            = Request::$GET->getCmd('hash');
            if ($sliderIDorAlias !== '' && $sliderIDorAlias !== '0' && is_string($hash) && $hash !== '' && hash_equals(Shortcode::getIframeHash($sliderIDorAlias), $hash)) {
                try {
                    $application = ApplicationSmartSlider3::getInstance();

                    $applicationType = $application->getApplicationTypeFrontend();

                    $applicationType->process('PreRenderSlider', 'iframe');

                    PageFlow::exitApplication();
                } catch (Exception $e) {
                    exit;
                }
            }
        }
    }

    public function preRender() {
        if (Request::$GET->getInt('n2prerender') && Request::$GET->getCmd('n2app') !== '') {
            if (current_user_can('smartslider') || current_user_can('edit_posts') || current_user_can('edit_pages')) {
                try {

                    $application = ApplicationSmartSlider3::getInstance();

                    $applicationType = $application->getApplicationTypeFrontend();

                    $applicationType->process('PreRender' . Request::$GET->getCmd('n2controller'), Request::$GET->getCmd('n2action'));

                    PageFlow::exitApplication();
                } catch (Exception $e) {
                    exit;
                }
            }
        }
    }
}