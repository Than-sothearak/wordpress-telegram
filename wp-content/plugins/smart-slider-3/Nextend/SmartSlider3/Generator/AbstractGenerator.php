<?php

namespace Nextend\SmartSlider3\Generator;

use Nextend\Framework\Data\Data;
use Nextend\Framework\Form\Container\ContainerTable;
use Nextend\Framework\Form\ContainerInterface;
use Nextend\Framework\Form\Element\Message\Warning;
use Nextend\Framework\Notification\Notification;
use Nextend\Framework\Parser\Common;
use Nextend\Framework\Url\Url;
use Nextend\SmartSlider3\Platform\WordPress\Shortcode\Shortcode;

abstract class AbstractGenerator {

    protected $name = '';

    protected $label = '';

    protected $layout = '';

    /**
     * @var bool True when the records come from outside of the site, like from a feed, or from its visitors.
     */
    protected $isExternal = false;

    /** @var  AbstractGeneratorGroup */
    protected $group;

    /** @var Data */
    protected $data;

    /**
     *
     * @param AbstractGeneratorGroup $group
     * @param string                 $name
     * @param string                 $label
     */
    public function __construct($group, $name, $label) {
        $this->group = $group;
        $this->name  = $name;
        $this->label = $label;

        $this->group->addSource($name, $this);
    }

    /**
     *
     * @param ContainerInterface $container
     */
    public function renderFields($container) {

        if ($this->group->isDeprecated()) {
            $table = new ContainerTable($container, 'deprecation', n2_('Deprecation'));

            $row = $table->createRow('deprecation-row');
            new Warning($row, 'deprecation-warning', n2_('This generator will get deprecated soon, so you shouldn\'t use it anymore!'));
        }
    }

    public function setData($data) {
        $this->data = $data;
    }

    /**
     * @return bool
     * @see ExternalData
     */
    public function isExternal() {
        return $this->isExternal;
    }

    public final function getData($slides, $startIndex, $group) {
        Shortcode::shortcodeModeToNoop();
    

        $this->resetState();

        $data = array();
        // The notifications are stored for the current user, so they are loaded before the user is changed.
        Notification::loadSession();

        /**
         * The records are cached and shown to every visitor, so they are always read as a visitor would see them,
         * not with the rights of the user whose request builds the cache.
         */
        $currentUserID = get_current_user_id();
        wp_set_current_user(0);
        try {
            $linearData = $this->_getData($slides * $group, $startIndex - 1);
        } finally {
            wp_set_current_user($currentUserID);
        }

        if ($linearData != null) {
            $keys = array();
            for ($i = 0; $i < count($linearData); $i++) {
                $keys = array_merge($keys, array_keys($linearData[$i]));
            }

            $columns = array_fill_keys($keys, '');

            for ($i = 0; $i < count($linearData); $i++) {
                $firstIndex = intval($i / $group);
                if (!isset($data[$firstIndex])) {
                    $data[$firstIndex] = array();
                }
                $data[$firstIndex][$i % $group] = array_merge($columns, $linearData[$i]);
            }

            if (count($data) && count($data[count($data) - 1]) != $group) {
                if (count($data) - 1 == 0 && count($data[count($data) - 1]) > 0) {
                    while (count($data[0]) < $group) {
                        $data[0][] = $columns;
                    }
                } else {
                    array_pop($data);
                }
            }
        }
        Shortcode::shortcodeModeToNormal();
    

        return $data;
    }

    protected function resetState() {

    }

    protected abstract function _getData($count, $startIndex);

    function makeClickableLinks($s) {
        return preg_replace('@(https?://([-\w\.]+[-\w])+(:\d+)?(/([\w/_\.#-]*(\?\S+)?[^\.\s])?)?)@', '<a href="$1" target="_blank">$1</a>', $s);
    }

    protected function getIDs($field = 'ids') {
        $result = array_filter(array_map('trim', explode("\n", str_replace([
                "\r\n",
                "\n\r",
                "\r"
            ], "\n", $this->data->get($field)))), function ($value) {
            return is_numeric($value);
        });

        return array_values(array_map('intval', $result));
    }

    /**
     * Reads a comma separated list of IDs, like "1,12,25".
     *
     * @param string $field Name of the setting.
     *
     * @return int[] The IDs of the list. Values which are not positive numbers are left out.
     */
    protected function getCommaSeparatedIDs($field) {
        $value = $this->data->get($field, '');
        if (!is_string($value) && !is_int($value)) {
            return array();
        }

        return array_values(array_filter(array_map('intval', explode(',', (string)$value)), function ($id) {
            return $id > 0;
        }));
    }

    /**
     * Reads a "column|*|direction" order setting, so it can be used in an ORDER BY clause.
     *
     * The setting comes from the request or from the stored generator params, so it can't be trusted:
     * the column must be one of the options of the order field, otherwise the column of $default is used.
     * The direction is always "asc" or "desc".
     *
     * @param string $field   Name of the order setting.
     * @param string $default Default value in "column|*|direction" format. Only use a hardcoded value here.
     * @param array  $options Options of the order field. Their keys are the allowed columns.
     *
     * @return array The column and the direction. The column is the value of the "None" option, when ordering is turned off.
     */
    protected function getOrder($field, $default, $options) {
        $defaultOrder = (array)Common::parse($default);

        $value = $this->data->get($field, $default);
        $order = is_string($value) ? (array)Common::parse($value) : $defaultOrder;

        $allowedColumns = array_map('strval', array_keys($options));

        $column = isset($order[0]) ? $order[0] : null;
        if (!is_string($column) || !in_array($column, $allowedColumns, true)) {
            $column = $defaultOrder[0];
        }

        $direction = isset($order[1]) && is_string($order[1]) && strtolower($order[1]) === 'desc' ? 'desc' : 'asc';

        return array(
            $column,
            $direction
        );
    }

    public function filterName($name) {
        return $name;
    }

    public function hash($key) {
        return md5($key);
    }

    public static function cacheKey($params) {
        return '';
    }

    /**
     * @return string
     */
    public function getLabel() {
        return $this->label;
    }

    /**
     * @return string
     */
    public function getDescription() {
        return n2_('No description.');
    }

    /**
     * @return string
     */
    public function getLayout() {
        return $this->layout;
    }

    /**
     * @return string
     */
    public function getName() {
        return $this->name;
    }

    /**
     * @return AbstractGeneratorGroup
     */
    public function getGroup() {
        return $this->group;
    }

}