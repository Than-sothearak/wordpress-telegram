<?php
/**
 * Plugin Name: SORENNE Site Interactions
 * Description: Source-matched collection filtering, product preview, search, bag and editorial dialogs for the native Elementor layout.
 */
add_action('wp_enqueue_scripts', function() {
    $ids = get_option('sorenne_build_ids', []);
    if (!empty($ids['page']) && is_page((int) $ids['page'])) {
        wp_enqueue_script('sorenne-interactions', plugin_dir_url(__FILE__).'sorenne-interactions.js', [], '1.0.2', true);
    }
});
add_action('wp_head', function() {
    $ids=get_option('sorenne_build_ids',[]);
    if (!empty($ids['page']) && is_page((int)$ids['page'])) {
        echo '<meta name="description" content="SORENNE — architectural silhouettes, considered materials, and enduring pieces for a modern wardrobe.">', "\n";
    }
});
// The collection page has its own clear preview message in the bag dialog.
// Keep the existing WooCommerce notice on actual WooCommerce pages.
add_filter('woocommerce_demo_store', function($notice) {
    $ids=get_option('sorenne_build_ids',[]);
    return !empty($ids['page']) && is_page((int)$ids['page']) ? '' : $notice;
});
