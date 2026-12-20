<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- include scope, variables come from blocksy_companion_get_variables_from_file()

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$options = array();

if (
	function_exists( 'blocksy_get_all_i18n_languages' )
	&&
	! empty( blocksy_get_all_i18n_languages() )
) {
	$options[] = array(
		'title' => __( 'Languages', 'blocksy-companion' ),
		'rules' => array(
			array(
				'id'    => 'current_language',
				'title' => __( 'Current Language', 'blocksy-companion' ),
			),
		),
	);
}
