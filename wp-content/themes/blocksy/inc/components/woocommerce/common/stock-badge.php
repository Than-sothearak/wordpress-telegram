<?php

if ( ! function_exists( 'blocksy_get_woo_out_of_stock_badge' ) ) {
	function blocksy_get_woo_out_of_stock_badge( $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				// archive | single
				'location' => 'archive',
			)
		);

		$has_stock_badge = blocksy_get_theme_mod(
			'has_stock_badge',
			array(
				'archive' => true,
				'single'  => true,
			)
		);

		if (
			'archive' === $args['location'] && ! $has_stock_badge['archive']
			||
			'single' === $args['location'] && ! $has_stock_badge['single']
		) {
			return '';
		}

		return blocksy_html_tag(
			'span',
			array(
				'class'      => 'out-of-stock-badge',
				'data-shape' => blocksy_get_theme_mod( 'sale_badge_shape', 'type-2' ),
			),
			blocksy_translate_dynamic(
				blocksy_get_theme_mod(
					'stock_badge_value',
					__( 'SOLD OUT', 'blocksy' )
				),
				'stock_badge_value'
			)
		);
	}
}
