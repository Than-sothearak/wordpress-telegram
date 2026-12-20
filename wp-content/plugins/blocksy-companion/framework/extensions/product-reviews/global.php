<?php

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, VariableAnalysis.CodeAnalysis.VariableAnalysis.UndefinedVariable -- include scope, variables come from blocksy_theme_get_dynamic_styles()

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$prefix           = 'blc-product-review_single';
$heading_selector = blocksy_companion_theme_functions()->blocksy_prefix_selector(
	'.ct-product-review-heading',
	$prefix
);

blocksy_companion_theme_functions()->blocksy_output_font_css(
	array(
		'font_value' => blocksy_companion_theme_functions()->blocksy_get_theme_mod(
			$prefix . '_summary_heading_font',
			blocksy_companion_theme_functions()->blocksy_typography_default_values(
				array(
					'size' => '18px',
				)
			)
		),
		'css'        => $css,
		'tablet_css' => $tablet_css,
		'mobile_css' => $mobile_css,
		'selector'   => $heading_selector,
	)
);

blocksy_companion_theme_functions()->blocksy_output_colors(
	array(
		'value'     => blocksy_companion_theme_functions()->blocksy_get_theme_mod(
			$prefix . '_summary_heading_color',
			array()
		),
		'default'   => array(
			'default' => array(
				'color' => Blocksy_Css_Injector::get_skip_rule_keyword( 'DEFAULT' ),
			),
		),
		'css'       => $css,
		'variables' => array(
			'default' => array(
				'selector' => $heading_selector,
				'variable' => 'theme-heading-color',
			),
		),
	)
);

$product_scores_width = blocksy_companion_theme_functions()->blocksy_get_theme_mod( $prefix . '_product_scores_width', 800 );

if ( 800 !== $product_scores_width ) {
	$css->put(
		blocksy_companion_theme_functions()->blocksy_prefix_selector( '.ct-product-scores', $prefix ),
		'--product-scores-width: ' . $product_scores_width . 'px'
	);
}

blocksy_companion_theme_functions()->blocksy_output_colors(
	array(
		'value'     => blocksy_companion_theme_functions()->blocksy_get_theme_mod(
			$prefix . '_star_rating_color',
			array()
		),
		'default'   => array(
			'default'  => array(
				'color' => Blocksy_Css_Injector::get_skip_rule_keyword( 'DEFAULT' ),
			),
			'inactive' => array(
				'color' => Blocksy_Css_Injector::get_skip_rule_keyword( 'DEFAULT' ),
			),
		),
		'css'       => $css,
		'variables' => array(
			'default'  => array(
				'selector' => blocksy_companion_theme_functions()->blocksy_prefix_selector(
					'.ct-product-scores',
					$prefix
				),
				'variable' => 'star-rating-initial-color',
			),

			'inactive' => array(
				'selector' => blocksy_companion_theme_functions()->blocksy_prefix_selector(
					'.ct-product-scores',
					$prefix
				),
				'variable' => 'star-rating-inactive-color',
			),
		),
	)
);

blocksy_companion_theme_functions()->blocksy_output_colors(
	array(
		'value'     => blocksy_companion_theme_functions()->blocksy_get_theme_mod(
			$prefix . '_overall_score_text',
			array()
		),
		'default'   => array(
			'default' => array(
				'color' => Blocksy_Css_Injector::get_skip_rule_keyword( 'DEFAULT' ),
			),
		),
		'css'       => $css,
		'variables' => array(
			'default' => array(
				'selector' => blocksy_companion_theme_functions()->blocksy_prefix_selector(
					'.ct-product-scores',
					$prefix
				),
				'variable' => 'overall-score-text-color',
			),
		),
	)
);

blocksy_companion_theme_functions()->blocksy_output_colors(
	array(
		'value'     => blocksy_companion_theme_functions()->blocksy_get_theme_mod(
			$prefix . '_overall_score_backgroud',
			array()
		),
		'default'   => array(
			'default' => array(
				'color' => Blocksy_Css_Injector::get_skip_rule_keyword( 'DEFAULT' ),
			),
		),
		'css'       => $css,
		'variables' => array(
			'default' => array(
				'selector' => blocksy_companion_theme_functions()->blocksy_prefix_selector(
					'.ct-product-scores',
					$prefix
				),
				'variable' => 'overall-score-box-background',
			),
		),
	)
);


$prefix = 'blc-product-review_archive';

blocksy_companion_theme_functions()->blocksy_output_colors(
	array(
		'value'     => blocksy_companion_theme_functions()->blocksy_get_theme_mod(
			$prefix . '_star_rating_color',
			array()
		),
		'default'   => array(
			'default'  => array(
				'color' => Blocksy_Css_Injector::get_skip_rule_keyword( 'DEFAULT' ),
			),
			'inactive' => array(
				'color' => Blocksy_Css_Injector::get_skip_rule_keyword( 'DEFAULT' ),
			),
		),
		'css'       => $css,
		'variables' => array(
			'default'  => array(
				'selector' => blocksy_companion_theme_functions()->blocksy_prefix_selector(
					'.star-rating',
					$prefix
				),
				'variable' => 'star-rating-initial-color',
			),

			'inactive' => array(
				'selector' => blocksy_companion_theme_functions()->blocksy_prefix_selector(
					'.star-rating',
					$prefix
				),
				'variable' => 'star-rating-inactive-color',
			),
		),
	)
);
