<?php

namespace MetForm\Core\Integrations;

defined( 'ABSPATH' ) || exit;


interface Mail_Adapter_Contract {


	public function get_token();

	public function get_adapter();

}