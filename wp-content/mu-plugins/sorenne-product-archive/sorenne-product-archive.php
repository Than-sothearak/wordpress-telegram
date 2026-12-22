<?php
/**
 * Plugin Name: SORENNE Catalog Integration
 * Description: Catalog filters and site compatibility for the editable ShopEngine templates.
 * Version: 2.0.0
 */

defined( 'ABSPATH' ) || exit;

function sorenne_is_product_archive() {
    return function_exists( 'is_shop' ) && (
        is_shop() || is_product_taxonomy() ||
        ( is_search() && 'product' === get_query_var( 'post_type' ) )
    );
}

function sorenne_archive_input( $key ) {
    return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] )
        ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) )
        : '';
}

// Extend the main WooCommerce query, preserving visibility, ordering and pagination.
add_action( 'woocommerce_product_query', function ( $query ) {
    if ( ! $query->is_main_query() ) {
        return;
    }

    // Solace Extra sets paginated archives to one item per page for its own widget.
    // Keep the page size consistent with the WooCommerce catalog settings.
    $query->set( 'posts_per_page', wc_get_default_products_per_row() * wc_get_default_product_rows_per_page() );

    // Empty price fields represent an open bound in WooCommerce's price filter.
    foreach ( array( 'min_price', 'max_price' ) as $key ) {
        $value = sorenne_archive_input( $key );
        if ( '' === $value || ! is_numeric( $value ) || (float) $value < 0 ) {
            unset( $_GET[ $key ] );
        }
    }

    $category = sanitize_title( sorenne_archive_input( 'sorenne_category' ) );
    if ( $category ) {
        $query->set( 'tax_query', array(
            'relation' => 'AND',
            $query->get( 'tax_query' ),
            array(
                'taxonomy' => 'product_cat',
                'field'    => 'slug',
                'terms'    => $category,
            ),
        ) );
    }

    $stock = sorenne_archive_input( 'sorenne_stock' );
    if ( in_array( $stock, array( 'instock', 'outofstock', 'onbackorder' ), true ) ) {
        $query->set( 'meta_query', array(
            'relation' => 'AND',
            $query->get( 'meta_query' ),
            array( 'key' => '_stock_status', 'value' => $stock ),
        ) );
    }

    if ( '1' === sorenne_archive_input( 'sorenne_sale' ) ) {
        $sale_ids = wc_get_product_ids_on_sale();
        $included = $query->get( 'post__in' );
        if ( $included ) {
            $sale_ids = array_intersect( $sale_ids, $included );
        }
        $query->set( 'post__in', array_values( $sale_ids ) ?: array( 0 ) );
    }
} );

// ShopEngine owns the template. Retain only the storefront-specific product metadata.
add_action( 'wp', function () {
    if ( ! sorenne_is_product_archive() && ! sorenne_is_shopengine_preview() ) {
        return;
    }
    remove_filter( 'woocommerce_sale_flash', 'solace_custom_product_badge_text', 10 );
    add_action( 'woocommerce_after_shop_loop_item_title', 'sorenne_archive_stock_status', 15 );
}, 100 );

function sorenne_is_shopengine_preview() {
    return is_singular( 'shopengine-template' ) && in_array(
        get_post_meta( get_queried_object_id(), 'shopengine_template__post_meta__type', true ),
        array( 'shop', 'archive' ),
        true
    );
}

add_action( 'elementor/frontend/widget/before_render', function ( $widget ) {
    if ( 'shopengine-archive-products' !== $widget->get_name() ) {
        return;
    }

    // ShopEngine prints its own product title. Remove Solace's duplicate
    // title callback for this widget, including Elementor's live preview.
    global $wp_filter;
    if ( isset( $wp_filter['woocommerce_shop_loop_item_title'] ) ) {
        foreach ( $wp_filter['woocommerce_shop_loop_item_title']->callbacks as $priority => $callbacks ) {
            foreach ( $callbacks as $callback ) {
                $function = $callback['function'];
                if ( is_array( $function ) && 'solace_template_loop_product_title' === $function[1] ) {
                    remove_action( 'woocommerce_shop_loop_item_title', $function, $priority );
                }
            }
        }
    }
    $color = sanitize_hex_color( $widget->get_settings_for_display( 'shopengine_sale_flash_color' ) );
    if ( $color ) {
        $widget->add_render_attribute( '_wrapper', 'style', '--sorenne-sale-color:' . $color . ';' );
    }
    if ( 'yes' === $widget->get_settings_for_display( 'shopengine_independent_add_to_cart' ) &&
        'bottom' === $widget->get_settings_for_display( 'shopengine_independent_add_to_cart_position' ) ) {
        add_action( 'woocommerce_before_shop_loop', 'sorenne_shopengine_close_product_link_before_button', 99 );
    }
} );

function sorenne_shopengine_close_product_link_before_button() {
    if ( remove_action( 'woocommerce_after_shop_loop_item', 'woocommerce_template_loop_product_link_close', 5 ) ) {
        add_action( 'woocommerce_after_shop_loop_item_title', 'woocommerce_template_loop_product_link_close', 39 );
    }
}

add_action( 'elementor/frontend/widget/after_render', function ( $widget ) {
    if ( 'shopengine-archive-products' !== $widget->get_name() ) {
        return;
    }
    remove_action( 'woocommerce_before_shop_loop', 'sorenne_shopengine_close_product_link_before_button', 99 );
    if ( remove_action( 'woocommerce_after_shop_loop_item_title', 'woocommerce_template_loop_product_link_close', 39 ) ) {
        add_action( 'woocommerce_after_shop_loop_item', 'woocommerce_template_loop_product_link_close', 5 );
    }
} );

function sorenne_archive_stock_status() {
    global $product;
    if ( ! $product instanceof WC_Product ) {
        return;
    }
    $statuses = wc_get_product_stock_status_options();
    $status = $product->get_stock_status();
    if ( isset( $statuses[ $status ] ) ) {
        echo '<span class="sorenne-stock-status">' . esc_html( $statuses[ $status ] ) . '</span>';
    }
}

add_shortcode( 'sorenne_product_filters', function () {
    if ( ! function_exists( 'wc_get_page_permalink' ) ) {
        return '';
    }
    ob_start();
    sorenne_archive_filter_form();
    return ob_get_clean();
} );

add_action( 'wp_enqueue_scripts', function () {
    if ( sorenne_is_commerce_page() ) {
        wp_dequeue_script( 'sorenne-interactions' );
    }
    $preview = sorenne_is_shopengine_preview();
    if ( ! sorenne_is_product_archive() && ! $preview ) {
        return;
    }
    wp_enqueue_style( 'sorenne-shopengine', plugin_dir_url( __FILE__ ) . 'shopengine.css', array(), filemtime( __DIR__ . '/shopengine.css' ) );
    if ( ! $preview ) {
        wp_enqueue_script( 'sorenne-shopengine-search', plugin_dir_url( __FILE__ ) . 'shopengine-search.js', array(), filemtime( __DIR__ . '/shopengine-search.js' ), true );
        wp_add_inline_script( 'sorenne-shopengine-search', 'window.sorenneProductSearchUrl = ' . wp_json_encode( home_url( '/' ) ) . ';', 'before' );
    }
}, 100 );

add_filter( 'body_class', function ( $classes ) {
    if ( sorenne_is_product_archive() ) {
        $classes[] = 'sorenne-catalog';
    }
    return $classes;
} );

function sorenne_archive_base_url() {
    if ( is_search() ) {
        return add_query_arg( array( 's' => get_search_query( false ), 'post_type' => 'product' ), home_url( '/' ) );
    }
    if ( is_product_taxonomy() ) {
        $link = get_term_link( get_queried_object() );
        if ( ! is_wp_error( $link ) ) {
            return $link;
        }
    }
    return wc_get_page_permalink( 'shop' );
}

function sorenne_archive_filter_form() {
    $base = sorenne_archive_base_url();
    $categories = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true ) );
    $active_category = sorenne_archive_input( 'sorenne_category' );
    $stock = sorenne_archive_input( 'sorenne_stock' );
    $sale = sorenne_archive_input( 'sorenne_sale' );
    $min = sorenne_archive_input( 'min_price' );
    $max = sorenne_archive_input( 'max_price' );
    $fields = array( 'sorenne_category', 'sorenne_stock', 'sorenne_sale', 'min_price', 'max_price' );
    ?>
    <details class="sorenne-archive-filters" <?php if ( $active_category || $stock || $sale || '' !== $min || '' !== $max ) echo 'open'; ?>>
        <summary><?php esc_html_e( 'Filter products', 'sorenne' ); ?></summary>
        <form method="get" action="<?php echo esc_url( strtok( $base, '?' ) ); ?>" class="sorenne-filter-form">
            <?php if ( ! is_product_category() && ! is_wp_error( $categories ) && $categories ) : ?>
                <label><?php esc_html_e( 'Category', 'sorenne' ); ?>
                    <select name="sorenne_category">
                        <option value=""><?php esc_html_e( 'All categories', 'sorenne' ); ?></option>
                        <?php foreach ( $categories as $category ) : ?>
                            <option value="<?php echo esc_attr( $category->slug ); ?>" <?php selected( $active_category, $category->slug ); ?>><?php echo esc_html( $category->name ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            <?php endif; ?>
            <label><?php esc_html_e( 'Minimum price', 'sorenne' ); ?>
                <input type="number" name="min_price" min="0" step="any" value="<?php echo esc_attr( $min ); ?>" placeholder="0">
            </label>
            <label><?php esc_html_e( 'Maximum price', 'sorenne' ); ?>
                <input type="number" name="max_price" min="0" step="any" value="<?php echo esc_attr( $max ); ?>" placeholder="<?php esc_attr_e( 'Any', 'sorenne' ); ?>">
            </label>
            <label><?php esc_html_e( 'Availability', 'sorenne' ); ?>
                <select name="sorenne_stock">
                    <option value=""><?php esc_html_e( 'All products', 'sorenne' ); ?></option>
                    <?php foreach ( wc_get_product_stock_status_options() as $value => $label ) : ?>
                        <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $stock, $value ); ?>><?php echo esc_html( $label ); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="sorenne-sale-filter"><input type="checkbox" name="sorenne_sale" value="1" <?php checked( $sale, '1' ); ?>> <?php esc_html_e( 'On sale', 'sorenne' ); ?></label>
            <div class="sorenne-filter-actions">
                <button type="submit" class="button"><?php esc_html_e( 'Apply filters', 'sorenne' ); ?></button>
                <a href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( 'Clear filters', 'sorenne' ); ?></a>
            </div>
            <?php
            wc_query_string_form_fields( $base );
            wc_query_string_form_fields( null, array_merge( $fields, array( 's', 'post_type', 'product_cat', 'product_tag', 'taxonomy', 'term', 'page_id', 'paged', 'page', 'product-page', 'add-to-cart' ) ) );
            ?>
        </form>
    </details>
    <?php
}

// Elementor may cache individual widgets; filter the completed template HTML.
function sorenne_is_commerce_page() {
    return function_exists( 'is_woocommerce' ) && (
        sorenne_is_product_archive() || is_product() || is_cart() || is_checkout()
    );
}

add_filter( 'elementor/frontend/the_content', function ( $content ) {
    if ( ! function_exists( 'wc_get_page_permalink' ) ) {
        return $content;
    }

    $shop = wc_get_page_permalink( 'shop' );
    $targets = array();
    if ( is_front_page() ) {
        $targets['sorenne-view-all'] = $shop;
    }
    if ( ! is_admin() ) {
        $targets['sorenne-search'] = sorenne_is_product_archive() ? '#sorenne-product-search' : $shop . '#sorenne-product-search';
        $targets['sorenne-bag'] = wc_get_cart_url();
    }
    foreach ( $targets as $class => $url ) {
        $html = new WP_HTML_Tag_Processor( $content );
        if ( $html->next_tag( array( 'class_name' => $class ) ) && $html->next_tag( 'A' ) ) {
            $html->set_attribute( 'href', $url );
            if ( 'sorenne-bag' === $class && $html->next_tag( array( 'class_name' => 'elementor-button-text' ) ) && $html->next_token() ) {
                $count = WC()->cart ? WC()->cart->get_cart_contents_count() : 0;
                $html->set_modifiable_text( sprintf( 'Bag (%d)', $count ) );
            }
            $content = $html->get_updated_html();
        }
    }

    if ( sorenne_is_commerce_page() && ( str_contains( $content, 'sorenne-header' ) || str_contains( $content, 'sorenne-footer' ) ) ) {
        $html = new WP_HTML_Tag_Processor( $content );
        while ( $html->next_tag( 'A' ) ) {
            if ( '/#shop' === $html->get_attribute( 'href' ) ) {
                $html->set_attribute( 'href', $shop );
            }
        }
        $content = $html->get_updated_html();
    }
    return $content;
} );

add_filter( 'woocommerce_add_to_cart_fragments', function ( $fragments ) {
    $fragments['body.woocommerce .sorenne-bag .elementor-button-text, body.woocommerce-cart .sorenne-bag .elementor-button-text, body.woocommerce-checkout .sorenne-bag .elementor-button-text'] = '<span class="elementor-button-text">' . esc_html( sprintf( 'Bag (%d)', WC()->cart->get_cart_contents_count() ) ) . '</span>';
    return $fragments;
} );
