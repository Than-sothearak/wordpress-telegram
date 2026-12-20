<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/helpers.php';

class BlocksyExtensionProductReviews {
	public function __construct() {
		add_action(
			'blocksy:hero:title:before',
			function () {
				if ( ! is_singular( 'blc-product-review' ) ) {
					return;
				}

				/**
				 * Filters the product review options used to render the review front end.
				 *
				 * @since 1.8.7
				 *
				 * @param array $atts    Options stored in the `blocksy_product_review_options` post meta.
				 * @param int   $post_id The product review post ID.
				 */
				$atts = apply_filters(
					'blocksy:ext:product-reviews:frontend:atts',
					blocksy_companion_theme_functions()->blocksy_get_post_options(
						null,
						array(
							'meta_id' => 'blocksy_product_review_options',
						)
					),
					get_the_ID()
				);

				$product_review_entity = blocksy_companion_akg(
					'product_review_entity',
					$atts,
					'Thing'
				);

				$maybe_schema = blocksy_companion_theme_functions()->blocksy_schema_org_definitions(
					'itemReviewed',
					array(
						'to_merge' => array(
							'itemtype' => 'https://schema.org/' . $product_review_entity,
						),
					)
				);

				if ( ! $maybe_schema ) {
					return;
				}

				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '<div ' . $maybe_schema . '>';
				echo '<meta itemprop="name" content="' . esc_attr( get_the_title() ) . '">';
				if ( get_the_post_thumbnail_url() ) {
					echo '<meta itemprop="image" content="' . esc_url( get_the_post_thumbnail_url() ) . '">';
				}

				$product_description = blocksy_companion_akg( 'product_description', $atts, '' );

				if ( ! empty( $product_description ) ) {
					blocksy_companion_html_tag_e(
						'meta',
						array(
							'itemprop' => 'description',
							'content'  => wp_strip_all_tags( $product_description ),
						)
					);
				}

				if ( 'Product' === $product_review_entity ) {
					$product_entity_sku   = blocksy_companion_akg( 'product_entity_sku', $atts, '' );
					$product_entity_brand = blocksy_companion_akg( 'product_entity_brand', $atts, '' );
					$product_entity_price = blocksy_companion_akg( 'product_entity_price', $atts, '' );

					if ( ! empty( $product_entity_sku ) ) {
						blocksy_companion_html_tag_e(
							'meta',
							array(
								'itemprop' => 'sku',
								'content'  => $product_entity_sku,
							)
						);
					}

					if ( ! empty( $product_entity_brand ) ) {
						blocksy_companion_html_tag_e(
							'div',
							array(
								'itemprop'  => 'brand',
								'itemscope' => '',
								'itemtype'  => 'https://schema.org/Brand',
							),
							blocksy_companion_html_tag(
								'meta',
								array(
									'itemprop' => 'name',
									'content'  => $product_entity_brand,
								)
							)
						);
					}

					$product_link = blocksy_companion_akg( 'product_link', $atts, '#' );

					$offers_contents = '';

					if ( ! empty( $product_link ) ) {
						$offers_contents .= blocksy_companion_html_tag(
							'link',
							array(
								'itemprop' => 'url',
								'href'     => $product_link,
							)
						);
					}

					$offers_contents .= blocksy_companion_html_tag(
						'meta',
						array(
							'itemprop' => 'availability',
							'content'  => 'https://schema.org/InStock',
						)
					);

					if ( ! empty( $product_entity_price ) ) {
						$parsed_price = preg_replace(
							'/[^0-9.,]/',
							'',
							$product_entity_price
						);

						$parsed_currency = preg_replace(
							'/[0-9.,]/',
							'',
							$product_entity_price
						);

						$offers_contents .= blocksy_companion_html_tag(
							'meta',
							array(
								'itemprop' => 'price',
								'content'  => $parsed_price,
							)
						);

						$currencies = array(
							'$'  => 'USD',
							'€'  => 'EUR',
							'₡'  => 'CRC',
							'£'  => 'GBP',
							'₪'  => 'ILS',
							'₹'  => 'INR',
							'¥'  => 'JPY',
							'₩'  => 'KRW',
							'₦'  => 'NGN',
							'₱'  => 'PHP',
							'zł' => 'PLN',
							'₲'  => 'PYG',
							'฿'  => 'THB',
							'₴'  => 'UAH',
							'₫'  => 'VND',
						);

						if ( $parsed_currency && isset( $currencies[ $parsed_currency ] ) ) {
							$parsed_currency = $currencies[ $parsed_currency ];
						}

						$offers_contents .= blocksy_companion_html_tag(
							'meta',
							array(
								'itemprop' => 'priceCurrency',
								'content'  => $parsed_currency,
							)
						);
					}

					blocksy_companion_html_tag_e(
						'div',
						array(
							'itemprop'  => 'offers',
							'itemscope' => '',
							'itemtype'  => 'https://schema.org/Offer',
						),
						$offers_contents
					);
				}

				if ( 'LocalBusiness' === $product_review_entity ) {
					$local_business_address = blocksy_companion_akg( 'local_business_address', $atts, '' );

					if ( ! empty( $local_business_address ) ) {
						blocksy_companion_html_tag_e(
							'div',
							array(
								'itemprop'  => 'address',
								'itemscope' => '',
								'itemtype'  => 'https://schema.org/PostalAddress',
							),
							blocksy_companion_html_tag(
								'meta',
								array(
									'itemprop' => 'streetAddress',
									'content'  => $local_business_address,
								)
							)
						);
					}
				}
			}
		);

		add_action(
			'blocksy:hero:title:after',
			function () {
				if ( ! is_singular( 'blc-product-review' ) ) {
					return;
				}

				$maybe_schema = blocksy_companion_theme_functions()->blocksy_schema_org_definitions( 'itemReviewed' );

				if ( ! $maybe_schema ) {
					return;
				}

				echo '</div>';
			}
		);

		add_filter(
			'blocksy:options:cpt:page-title-args',
			function ( $args, $cpt ) {
				if ( 'blc-product-review' === $cpt ) {
					$args['has_hero_type'] = false;
				}

				return $args;
			},
			10,
			2
		);

		add_action(
			'customize_preview_init',
			function () {
				if ( ! function_exists( 'get_plugin_data' ) ) {
					require_once ABSPATH . 'wp-admin/includes/plugin.php';
				}

				$data = get_plugin_data( BLOCKSY__FILE__ );

				wp_enqueue_script(
					'blocksy-product-reviews-customizer-sync',
					BLOCKSY_URL . 'framework/extensions/product-reviews/static/bundle/sync.js',
					array( 'ct-scripts', 'customize-preview', 'blocksy-companion-sync-scripts' ),
					$data['Version'],
					true
				);
			}
		);

		add_action( 'init', array( $this, 'declare_cpt' ) );

		add_action( 'load-post.php', array( $this, 'init_metabox' ) );
		add_action( 'load-post-new.php', array( $this, 'init_metabox' ) );

		add_filter(
			'blocksy:single:has-default-hero',
			function ( $def ) {
				if ( ! is_singular( 'blc-product-review' ) ) {
					return $def;
				}

				return false;
			}
		);

		add_filter(
			'blocksy:hero:type-1:default-alignment',
			function ( $default_value, $prefix ) {
				if ( 'blc-product-review_single' === $prefix ) {
					return 'center';
				}

				return $default_value;
			},
			10,
			2
		);

		add_filter(
			'blocksy:archive:render-card-layers',
			function ( $layers, $prefix ) {
				if ( 'blc-product-review_archive' !== $prefix ) {
					return $layers;
				}

				$layers['overall_score'] = blocksy_companion_get_product_review_overall_score();

				return $layers;
			},
			10,
			2
		);

		add_filter(
			'blocksy:options:posts-listing:design:before_card_background',
			function ( $opts, $prefix ) {
				if ( 'blc-product-review_archive' !== $prefix ) {
					return $opts;
				}

				if ( ! class_exists( 'Blocksy_Css_Injector' ) ) {
					return $opts;
				}

				$opts[ blocksy_companion_rand_md5() ] = array(
					'type'      => 'ct-condition',
					'condition' => array(
						$prefix . '_archive_order:array-ids:overall_score:enabled' => '!no',
					),
					'options'   => array(
						$prefix . '_star_rating_color' => array(
							'label'   => __( 'Star Rating Color', 'blocksy-companion' ),
							'type'    => 'ct-color-picker',
							'design'  => 'inline',
							'divider' => 'top:full',
							'setting' => array( 'transport' => 'postMessage' ),

							'value'   => array(
								'default'  => array(
									'color' => Blocksy_Css_Injector::get_skip_rule_keyword( 'DEFAULT' ),
								),

								'inactive' => array(
									'color' => Blocksy_Css_Injector::get_skip_rule_keyword( 'DEFAULT' ),
								),
							),

							'pickers' => array(
								array(
									'title'   => __( 'Active', 'blocksy-companion' ),
									'id'      => 'default',
									'inherit' => '#FDA256',
								),

								array(
									'title'   => __( 'Inactive', 'blocksy-companion' ),
									'id'      => 'inactive',
									'inherit' => '#F9DFCC',
								),
							),
						),
					),
				);

				return $opts;
			},
			10,
			2
		);

		add_filter(
			'blocksy:posts-listing:archive-order:default',
			function ( $default_value, $prefix ) {
				if ( 'blc-product-review_archive' !== $prefix ) {
					return $default_value;
				}

				$default_value[] = array(
					'id'      => 'overall_score',
					'enabled' => true,
				);

				return $default_value;
			},
			10,
			2
		);

		add_filter(
			'blocksy:options:posts-listing-archive-order',
			function ( $option, $prefix ) {
				if ( 'blc-product-review_archive' !== $prefix ) {
					return $option;
				}

				$option['value'][] = array(
					'id'      => 'overall_score',
					'enabled' => true,
				);

				$option['settings']['overall_score'] = array(
					'label'   => __( 'Overall Score', 'blocksy-companion' ),
					'options' => array(
						'spacing' => array(
							'label'      => __( 'Bottom Spacing', 'blocksy-companion' ),
							'type'       => 'ct-slider',
							'min'        => 0,
							'max'        => 100,
							'value'      => 20,
							'responsive' => true,
							'sync'       => array(
								'id' => $prefix . '_archive_order_skip',
							),
						),
					),
				);

				return $option;
			},
			10,
			2
		);

		add_action(
			'blocksy:template:before',
			function () {
				if ( ! is_singular( 'blc-product-review' ) ) {
					return;
				}

				blocksy_companion_render_view_e(
					__DIR__ . '/views/single-top.php',
					array()
				);
			}
		);

		add_action(
			'wp_enqueue_scripts',
			function () {
				if ( ! function_exists( 'get_plugin_data' ) ) {
					require_once ABSPATH . 'wp-admin/includes/plugin.php';
				}

				$data = get_plugin_data( BLOCKSY__FILE__ );

				if ( is_admin() ) {
					return;
				}

				wp_enqueue_style(
					'blocksy-ext-product-reviews-styles',
					BLOCKSY_URL . 'framework/extensions/product-reviews/static/bundle/main.min.css',
					array( 'ct-main-styles' ),
					$data['Version']
				);
			},
			50
		);

		add_filter(
			'blocksy_single_posts_post_elements_start',
			function ( $options, $prefix ) {
				if ( 'blc-product-review_single' !== $prefix ) {
					return $options;
				}

				if ( ! class_exists( 'Blocksy_Css_Injector' ) ) {
					return $options;
				}

				$options[ $prefix . '_reviews_summary' ] = array(
					'label'         => __( 'Review Summary', 'blocksy-companion' ),
					'type'          => 'ct-panel',
					'setting'       => array( 'transport' => 'postMessage' ),
					'inner-options' => array(

						blocksy_companion_rand_md5() => array(
							'title'   => __( 'General', 'blocksy-companion' ),
							'type'    => 'tab',
							'options' => array(

								$prefix . '_product_scores_width' => array(
									'label'   => __( 'Scores Box Width', 'blocksy-companion' ),
									'type'    => 'ct-slider',
									'min'     => 0,
									'max'     => 1200,
									'value'   => 800,
									// 'responsive' => true,
									'setting' => array( 'transport' => 'postMessage' ),
								),

								$prefix . '_has_read_more' => array(
									'label'   => __( 'Read More Button', 'blocksy-companion' ),
									'type'    => 'ct-switch',
									'value'   => 'yes',
									'divider' => 'top',
									'sync'    => blocksy_companion_theme_functions()->blocksy_sync_single_post_container(
										array(
											'prefix' => $prefix,
											'loader_selector' => '.ct-product-actions-group',
										)
									),
								),

								$prefix . '_has_buy_now'   => array(
									'label'   => __( 'Buy Now Button', 'blocksy-companion' ),
									'type'    => 'ct-switch',
									'value'   => 'yes',
									'divider' => 'top',
									'sync'    => blocksy_companion_theme_functions()->blocksy_sync_single_post_container(
										array(
											'prefix' => $prefix,
											'loader_selector' => '.ct-product-actions-group',
										)
									),
								),

								$prefix . '_summary_heading_tag' => array(
									'label'   => __( 'Specs, Pros & Cons Heading Tag', 'blocksy-companion' ),
									'type'    => 'ct-select',
									'value'   => 'h2',
									'view'    => 'text',
									'design'  => 'inline',
									'divider' => 'top:full',
									'choices' => blocksy_companion_theme_functions()->blocksy_ordered_keys(
										array(
											'h1' => 'H1',
											'h2' => 'H2',
											'h3' => 'H3',
											'h4' => 'H4',
											'h5' => 'H5',
											'h6' => 'H6',
										)
									),
									'sync'    => blocksy_companion_theme_functions()->blocksy_sync_single_post_container(
										array(
											'prefix' => $prefix,
											'loader_selector' => '.ct-product-info',
										)
									),
								),

							),
						),

						blocksy_companion_rand_md5() => array(
							'title'   => __( 'Design', 'blocksy-companion' ),
							'type'    => 'tab',
							'options' => array(

								$prefix . '_star_rating_color' => array(
									'label'   => __( 'Star Rating Color', 'blocksy-companion' ),
									'type'    => 'ct-color-picker',
									'design'  => 'inline',
									'setting' => array( 'transport' => 'postMessage' ),

									'value'   => array(
										'default'  => array(
											'color' => Blocksy_Css_Injector::get_skip_rule_keyword( 'DEFAULT' ),
										),

										'inactive' => array(
											'color' => Blocksy_Css_Injector::get_skip_rule_keyword( 'DEFAULT' ),
										),
									),

									'pickers' => array(
										array(
											'title'   => __( 'Active', 'blocksy-companion' ),
											'id'      => 'default',
											'inherit' => '#FDA256',
										),

										array(
											'title'   => __( 'Inactive', 'blocksy-companion' ),
											'id'      => 'inactive',
											'inherit' => '#F9DFCC',
										),
									),
								),

								$prefix . '_overall_score_text' => array(
									'label'   => __( 'Overll Score Text', 'blocksy-companion' ),
									'type'    => 'ct-color-picker',
									'design'  => 'inline',
									'divider' => 'top',
									'setting' => array( 'transport' => 'postMessage' ),

									'value'   => array(
										'default' => array(
											'color' => Blocksy_Css_Injector::get_skip_rule_keyword( 'DEFAULT' ),
										),
									),

									'pickers' => array(
										array(
											'title'   => __( 'Active', 'blocksy-companion' ),
											'id'      => 'default',
											'inherit' => 'var(--theme-palette-color-8)',
										),
									),
								),

								$prefix . '_overall_score_backgroud' => array(
									'label'   => __( 'Overll Score Background', 'blocksy-companion' ),
									'type'    => 'ct-color-picker',
									'design'  => 'inline',
									'setting' => array( 'transport' => 'postMessage' ),

									'value'   => array(
										'default' => array(
											'color' => Blocksy_Css_Injector::get_skip_rule_keyword( 'DEFAULT' ),
										),
									),

									'pickers' => array(
										array(
											'title'   => __( 'Active', 'blocksy-companion' ),
											'id'      => 'default',
											'inherit' => 'var(--theme-palette-color-4)',
										),
									),
								),

								$prefix . '_summary_heading_font' => array(
									'label'   => __( 'Specs, Pros & Cons Heading Font', 'blocksy-companion' ),
									'type'    => 'ct-typography',
									'value'   => blocksy_companion_theme_functions()->blocksy_typography_default_values(
										array(
											'size' => '18px',
										)
									),
									'sync'    => 'live',
									'divider' => 'top:full',
								),

								$prefix . '_summary_heading_color' => array(
									'label'   => __( 'Specs, Pros & Cons Heading Color', 'blocksy-companion' ),
									'type'    => 'ct-color-picker',
									'design'  => 'inline',
									'sync'    => 'live',
									'value'   => array(
										'default' => array(
											'color' => Blocksy_Css_Injector::get_skip_rule_keyword( 'DEFAULT' ),
										),
									),
									'pickers' => array(
										array(
											'title'   => __( 'Initial', 'blocksy-companion' ),
											'id'      => 'default',
											'inherit' => array(
												'var(--theme-heading-1-color, var(--theme-headings-color))' => array(
													$prefix . '_summary_heading_tag' => 'h1',
												),
												'var(--theme-heading-2-color, var(--theme-headings-color))' => array(
													$prefix . '_summary_heading_tag' => 'h2',
												),
												'var(--theme-heading-3-color, var(--theme-headings-color))' => array(
													$prefix . '_summary_heading_tag' => 'h3',
												),
												'var(--theme-heading-4-color, var(--theme-headings-color))' => array(
													$prefix . '_summary_heading_tag' => 'h4',
												),
												'var(--theme-heading-5-color, var(--theme-headings-color))' => array(
													$prefix . '_summary_heading_tag' => 'h5',
												),
												'var(--theme-heading-6-color, var(--theme-headings-color))' => array(
													$prefix . '_summary_heading_tag' => 'h6',
												),
											),
										),
									),
								),

							),
						),

					),
				);

				return $options;
			},
			10,
			2
		);

		add_action(
			'blocksy:global-dynamic-css:enqueue',
			'BlocksyExtensionProductReviews::add_global_styles',
			10,
			1
		);
	}

	public static function add_global_styles( $args ) {
		blocksy_companion_theme_functions()->blocksy_theme_get_dynamic_styles(
			array_merge(
				array(
					'path'  => __DIR__ . '/global.php',
					'chunk' => 'global',
				),
				$args
			)
		);
	}

	public static function onDeactivation() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- public API
		remove_action(
			'blocksy:global-dynamic-css:enqueue',
			'BlocksyExtensionProductReviews::add_global_styles',
			10,
			3
		);
	}

	public function init_metabox() {
		add_action( 'add_meta_boxes', array( $this, 'setup_meta_box' ) );
		add_action( 'save_post', array( $this, 'save_meta_box' ) );
	}

	public function declare_cpt() {
		$settings = $this->get_settings();

		register_post_type(
			'blc-product-review',
			array(
				'label'               => __( 'Product Reviews', 'blocksy-companion' ),
				'description'         => __( 'Product Reviews', 'blocksy-companion' ),
				'menu_icon'           => 'dashicons-star-filled',
				'labels'              => array(
					'name'               => __( 'Product Reviews', 'blocksy-companion' ),
					'singular_name'      => __( 'Product Review', 'blocksy-companion' ),
					'menu_name'          => __( 'Product Reviews', 'blocksy-companion' ),
					'parent_item_colon'  => __( 'Parent Product Review', 'blocksy-companion' ),
					'all_items'          => __( 'All Reviews', 'blocksy-companion' ),
					'view_item'          => __( 'View Product Review', 'blocksy-companion' ),
					'add_new_item'       => __( 'Add New Product Review', 'blocksy-companion' ),
					'add_new'            => __( 'Add New Review', 'blocksy-companion' ),
					'edit_item'          => __( 'Edit Product Review', 'blocksy-companion' ),
					'update_item'        => __( 'Update Product Review', 'blocksy-companion' ),
					'search_items'       => __( 'Search Product Review', 'blocksy-companion' ),
					'not_found'          => __( 'Not Found', 'blocksy-companion' ),
					'not_found_in_trash' => __( 'Not found in Trash', 'blocksy-companion' ),
				),
				'supports'            => array(
					'comments',
					'title',
					'editor',
					'excerpt',
					'author',
					'thumbnail',
					'revisions',
					'custom-fields',
				),
				'show_in_rest'        => true,
				'public'              => true,
				'hierarchical'        => false,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_nav_menus'   => true,
				'show_in_admin_bar'   => true,
				'has_archive'         => true,
				'can_export'          => true,
				'exclude_from_search' => false,
				// 'taxonomies' => array('post_tag'),
				'publicly_queryable'  => true,
				'capability_type'     => 'page',
				'rewrite'             => array(
					'slug' => $settings['single_slug'],
				),
			)
		);

		register_taxonomy(
			'blc-product-review-categories',
			array(
				'blc-product-review',
			),
			array(
				'hierarchical'      => true,
				'labels'            => array(
					'name'              => __( 'Categories', 'blocksy-companion' ),
					'singular_name'     => __( 'Category', 'blocksy-companion' ),
					'search_items'      => __( 'Search Category', 'blocksy-companion' ),
					'all_items'         => __( 'All Categories', 'blocksy-companion' ),
					'parent_item'       => __( 'Parent Category', 'blocksy-companion' ),
					'parent_item_colon' => __( 'Parent Category:', 'blocksy-companion' ),
					'edit_item'         => __( 'Edit Category', 'blocksy-companion' ),
					'update_item'       => __( 'Update Category', 'blocksy-companion' ),
					'add_new_item'      => __( 'Add New Category', 'blocksy-companion' ),
					'new_item_name'     => __( 'New Category Name', 'blocksy-companion' ),
					'menu_name'         => __( 'Categories', 'blocksy-companion' ),
				),
				'show_ui'           => true,
				'show_admin_column' => true,
				'query_var'         => true,
				'show_in_rest'      => true,
				'rewrite'           => array(
					'slug' => $settings['category_slug'],
				),
			)
		);
	}

	public function setup_meta_box() {
		add_meta_box(
			'blocksy_settings_meta_box',
			blocksy_companion_safe_sprintf(
				// Translators: %s is the theme name.
				__( '%s Settings', 'blocksy-companion' ),
				__( 'Blocksy', 'blocksy-companion' )
			),
			function ( $post ) {
				$values = get_post_meta( $post->ID, 'blocksy_product_review_options' );

				if ( empty( $values ) ) {
					$values = array( array() );
				}

				$options = blocksy_companion_get_options(
					__DIR__ . '/metabox.php',
					array(),
					false
				);

				/**
				 * Note to code reviewers: This line doesn't need to be escaped.
				 * Function blocksy_output_options_panel() used here escapes the value properly.
				 */
				$options_panel = blocksy_companion_theme_functions()->blocksy_output_options_panel(
					array(
						'options'     => $options,
						'values'      => $values[0],
						'id_prefix'   => 'ct-post-meta-options',
						'name_prefix' => 'blocksy_product_review_options',
						'attr'        => array(
							'class'                       => 'ct-meta-box',
							'data-disable-reverse-button' => 'yes',
						),
					)
				);

				echo $options_panel; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

				wp_nonce_field( basename( __FILE__ ), 'blocksy_settings_meta_box' );
			},
			'blc-product-review',
			'normal',
			'default'
		);
	}

	public function save_meta_box( $post_id ) {
		$is_autosave    = wp_is_post_autosave( $post_id );
		$is_revision    = wp_is_post_revision( $post_id );
		$is_valid_nonce = ! ! (
			isset( $_POST['blocksy_settings_meta_box'] ) && wp_verify_nonce(
				sanitize_text_field( wp_unslash( $_POST['blocksy_settings_meta_box'] ) ),
				basename( __FILE__ )
			)
		);

		if ( $is_autosave || $is_revision || ! $is_valid_nonce ) {
			return;
		}

		$values = array();

		if ( isset( $_POST['blocksy_product_review_options'][ blocksy_companion_post_name() ] ) ) {
			$values = json_decode(
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				wp_unslash( $_POST['blocksy_product_review_options'][ blocksy_companion_post_name() ] ),
				true
			);
		}

		if ( ! is_array( $values ) ) {
			$values = array();
		}

		$raw_description = null;

		if ( isset( $values['product_description'] ) ) {
			$raw_description = $values['product_description'];
		}

		// Deny-by-default: recursively empties any string containing < or >,
		// null bytes or serialized payloads — covering every field, including
		// ones added later. The matching output templates escape every value
		// (esc_html / esc_attr / esc_url), so this is the storage-side guard.
		$values = blocksy_companion_theme_functions()->blocksy_sanitize_post_meta_options( $values );

		if ( \Blocksy\ThemeFunctions::NON_EXISTING_FUNCTION === $values ) {
			return;
		}

		// product_description is the only rich-text (wp-editor) field, so the
		// blunt pass above would have emptied it. Restore it from the raw value
		// through the dedicated user-HTML sanitizer.
		if ( null !== $raw_description ) {
			$sanitized_description = blocksy_companion_theme_functions()->blocksy_sanitize_user_html( $raw_description );

			if ( \Blocksy\ThemeFunctions::NON_EXISTING_FUNCTION === $sanitized_description ) {
				return;
			}

			$values['product_description'] = $sanitized_description;
		}

		update_post_meta(
			$post_id,
			'blocksy_product_review_options',
			$values
		);
	}

	public function get_settings() {
		return get_option(
			'blocksy_ext_product_reviews_settings',
			array(
				'single_slug'   => 'product-review',
				'category_slug' => 'product-review-category',
			)
		);
	}

	public function set_settings( $value ) {
		update_option( 'blocksy_ext_product_reviews_settings', $value );

		unregister_post_type( 'blc-product-review' );
		$this->declare_cpt();
	}
}
