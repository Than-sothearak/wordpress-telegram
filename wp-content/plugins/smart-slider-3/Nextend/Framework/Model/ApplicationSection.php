<?php

namespace Nextend\Framework\Model;

class ApplicationSection {

    private $application = 'system';

    /**
     * Quick cache implementation to prevent duplicate queries. It might have bugs.
     *
     * @var array
     */
    protected $cache = array();

    public function __construct($application) {
        $this->application = $application;
    }

    public function getById($id, $section) {
        return Section::getById($id, $section);
    }

    /**
     * @param int         $id
     * @param string      $value
     * @param string|null $section When set, only a row of this section can be changed.
     *
     * @return bool
     */
    public function setById($id, $value, $section = null) {
        $this->cache = array();

        if (!$this->isOwnRow($id, $section)) {
            return false;
        }

        return Section::setById($id, $value);
    }

    /**
     * The IDs come from the request, so a row can only be changed or deleted through the storage of its own application
     * and section.
     *
     * @param int         $id
     * @param string|null $section
     *
     * @return bool
     */
    private function isOwnRow($id, $section = null) {
        $row = Section::$tableSectionStorage->findByAttributes(array(
            "id" => intval($id)
        ));

        if (!is_array($row) || $row['application'] !== $this->application) {
            return false;
        }

        if ($section !== null && $row['section'] !== $section) {
            return false;
        }

        return true;
    }

    public function get($section, $referenceKey = null, $default = null) {

        if (isset($this->cache[$section . '///' . $referenceKey])) {
            return $this->cache[$section . '///' . $referenceKey];
        }

        $attributes = array(
            "application" => $this->application,
            "section"     => $section
        );

        if ($referenceKey !== null) {
            $attributes['referencekey'] = $referenceKey;
        }
        $result = Section::$tableSectionStorage->findByAttributes($attributes);
        if (is_array($result)) {
            $this->cache[$section . '///' . $referenceKey] = $result['value'];

            return $result['value'];
        }

        return $default;
    }

    public function getAll($section, $referenceKey = null) {
        return Section::getAll($this->application, $section, $referenceKey);
    }

    public function set($section, $referenceKey, $value) {
        if (isset($this->cache[$section . '///' . $referenceKey])) {
            unset($this->cache[$section . '///' . $referenceKey]);
        }

        Section::set($this->application, $section, $referenceKey, $value);
    }

    public function add($section, $referenceKey, $value) {
        if (isset($this->cache[$section . '///' . $referenceKey])) {
            unset($this->cache[$section . '///' . $referenceKey]);
        }

        return Section::add($this->application, $section, $referenceKey, $value);
    }

    public function delete($section, $referenceKey = null) {
        if (isset($this->cache[$section . '///' . $referenceKey])) {
            unset($this->cache[$section . '///' . $referenceKey]);
        }

        return Section::delete($this->application, $section, $referenceKey);
    }

    public function deleteById($id, $section = null) {
        if (!$this->isOwnRow($id, $section)) {
            return false;
        }

        return Section::deleteById($id);
    }
}