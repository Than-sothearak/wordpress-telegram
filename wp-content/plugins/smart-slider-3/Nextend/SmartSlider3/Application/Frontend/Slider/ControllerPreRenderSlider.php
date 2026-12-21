<?php


namespace Nextend\SmartSlider3\Application\Frontend\Slider;


use Nextend\Framework\Asset\Css\Css;
use Nextend\Framework\Controller\AbstractController;
use Nextend\Framework\ResourceTranslator\ResourceTranslator;
use Nextend\Framework\Request\Request;

class ControllerPreRenderSlider extends AbstractController {


    public function actionIframe() {

        $sliderIDorAlias = Request::$GET->getVar('sliderid') !== null ? Request::$GET->getVar('sliderid') : false;
        if ($sliderIDorAlias !== false) {
            // The same value is rendered that the hash was checked for.
            $sliderIDorAlias = \Nextend\SmartSlider3\Platform\WordPress\Shortcode\Shortcode::normalizeSliderIDorAlias($sliderIDorAlias);
        }
    

        if (empty($sliderIDorAlias)) {
            echo 'Slider ID or alias is empty.';
        } else {
            Css::addStaticGroup(ResourceTranslator::toPath('$ss3-frontend$/dist/normalize.min.css'), 'normalize');


            $view = new ViewIframe($this);

            $view->setSliderIDorAlias($sliderIDorAlias);

            $view->display();
        }
    }
}