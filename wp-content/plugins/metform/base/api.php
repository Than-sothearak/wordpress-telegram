<?php

namespace MetForm\Base;

defined('ABSPATH') || exit;

abstract class Api
{

    public $prefix = '';
    public $param = '';
    public $request = null;

    public function __construct()
    {
        $this->config();
        $this->init();
    }

    public abstract function config();

    public function init()
    {
        add_action('rest_api_init', function () {
            register_rest_route(untrailingslashit('metform/v1/' . $this->prefix), '/(?P<action>\w+)/' . ltrim($this->param, '/'), array(
                'methods' => \WP_REST_Server::ALLMETHODS,
                'callback' => [$this, 'action'],
                'permission_callback' => [$this, 'permission_check'],
            ));
        });
    }

    /**
     * Resolve the handler method name for a request, e.g. `post_insert`.
     *
     * @param \WP_REST_Request $request
     * @return string
     */
    protected function get_action_method($request)
    {
        return strtolower($request->get_method()) . '_' . $request['action'];
    }

    /**
     * Handler methods reachable without the default capability check
     * (e.g. frontend form submission, payment gateway returns).
     *
     * Subclasses override this to whitelist genuinely public actions.
     *
     * @return string[] Handler method names, e.g. [ 'post_insert' ].
     */
    protected function public_actions()
    {
        return [];
    }

    /**
     * REST permission callback. Every route is admin-only unless its handler
     * is listed in public_actions(). Subclasses may override for finer control.
     *
     * @param \WP_REST_Request $request
     * @return bool
     */
    public function permission_check($request)
    {
        if (in_array($this->get_action_method($request), $this->public_actions(), true)) {
            return true;
        }

        return current_user_can('manage_options');
    }

    public function action($request)
    {
        $this->request = $request;
        $action_class = $this->get_action_method($request);

        if (method_exists($this, $action_class)) {

            return $this->{$action_class}();
            
        }
    }
}
