<?php

namespace Nextend\Framework\Session\WordPress;

use Nextend\Framework\Session\AbstractStorage;
use function delete_transient;
use function get_current_user_id;
use function get_transient;
use function set_transient;

class WordPressStorage extends AbstractStorage {

    /**
     * @var int The session is only stored for the users of the site, visitors have an empty session in every request.
     */
    private $userID;

    public function __construct() {
        $this->userID = get_current_user_id();

        parent::__construct($this->userID);
    }

    /**
     * Load the whole session
     */
    protected function load() {
        $stored = $this->userID ? get_transient($this->hash) : false;

        if (!is_array($stored)) {
            $stored = array();
        }
        $this->storage = $stored;
    }

    /**
     * Store the whole session
     */
    protected function store() {
        if (!$this->userID) {
            return;
        }

        if (count($this->storage) > 0) {
            set_transient($this->hash, $this->storage, self::$expire);
        } else {
            delete_transient($this->hash);
        }
    }
}