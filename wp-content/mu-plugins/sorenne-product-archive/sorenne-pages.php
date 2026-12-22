<?php
/**
 * Elementor Free template routing for non-commerce archives and native WooCommerce fallback widgets.
 */
defined( 'ABSPATH' ) || exit;

function sorenne_editorial_template_id() {
    $templates = get_option( 'sorenne_editorial_templates', array() );
    if ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) {
        return absint( $templates['confirmation'] ?? 0 );
    }
    if ( is_404() ) {
        return absint( $templates['404'] ?? 0 );
    }
    if ( is_search() && ! sorenne_is_product_archive() ) {
        return absint( $templates['search'] ?? 0 );
    }
    if ( is_singular( 'post' ) ) {
        return absint( $templates['article'] ?? 0 );
    }
    if ( is_home() || is_category() || is_tag() || is_author() || is_date() ) {
        return absint( $templates['journal'] ?? 0 );
    }
    return 0;
}

add_filter( 'template_include', function ( $template ) {
    $id = sorenne_editorial_template_id();
    if ( ! $id || 'publish' !== get_post_status( $id ) || ! did_action( 'elementor/loaded' ) || is_feed() || is_embed() ) {
        return $template;
    }
    $elementor = \Elementor\Plugin::$instance;
    $module = $elementor->modules_manager->get_modules( 'page-templates' );
    if ( ! $module ) {
        return $template;
    }
    $path = $module->get_template_path( 'elementor_header_footer' );
    if ( ! $path ) {
        return $template;
    }

    add_action( 'wp_enqueue_scripts', function () use ( $id ) {
        \Elementor\Core\Files\CSS\Post::create( $id )->enqueue();
    }, 19 );
    $module->set_print_callback( function () use ( $elementor, $id ) {
        // Elementor's frontend renderer escapes and prints the saved template.
        echo $elementor->frontend->get_builder_content_for_display( $id, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    } );
    return $path;
}, 100003 );

add_action( 'wp_enqueue_scripts', function () {
    wp_enqueue_style( 'sorenne-interior-pages', plugin_dir_url( __FILE__ ) . 'sorenne-pages.css', array(), filemtime( __DIR__ . '/sorenne-pages.css' ) );
}, 110 );

add_shortcode( 'sorenne_journal_grid', function () {
    global $wp_query;
    $query = $wp_query;
    // Supply representative content in the reusable template editor.
    if ( is_singular( 'elementor_library' ) ) {
        $query = new WP_Query( array( 'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 6, 'no_found_rows' => true ) );
    }
    $posts = $query->posts;
    ob_start();
    if ( ! $posts ) {
        echo '<p class="sorenne-empty-results">' . esc_html__( 'No matching results. Try another search.', 'sorenne' ) . '</p>';
    } else {
        echo '<div class="sorenne-journal-grid">';
        foreach ( $posts as $post ) {
            if ( ! $post instanceof WP_Post ) {
                continue;
            }
            ?>
            <article class="sorenne-journal-card">
                <a href="<?php echo esc_url( get_permalink( $post ) ); ?>">
                    <?php if ( has_post_thumbnail( $post ) ) : ?>
                        <div class="sorenne-journal-card-image"><?php echo get_the_post_thumbnail( $post, 'large' ); ?></div>
                    <?php endif; ?>
                    <h2><?php echo esc_html( get_the_title( $post ) ); ?></h2>
                </a>
                <p><?php echo esc_html( wp_trim_words( wp_strip_all_tags( get_the_excerpt( $post ) ), 24 ) ); ?></p>
                <a class="sorenne-read-more" href="<?php echo esc_url( get_permalink( $post ) ); ?>"><?php esc_html_e( 'Read more', 'sorenne' ); ?> <span aria-hidden="true">→</span></a>
            </article>
            <?php
        }
        echo '</div>';
    }
    if ( $query->max_num_pages > 1 ) {
        echo '<nav class="sorenne-journal-pagination" aria-label="' . esc_attr__( 'Pagination', 'sorenne' ) . '">' . wp_kses_post( paginate_links( array( 'total' => $query->max_num_pages, 'current' => max( 1, get_query_var( 'paged' ) ) ) ) ) . '</nav>';
    }
    return ob_get_clean();
} );

function sorenne_current_article() {
    if ( is_singular( 'post' ) ) {
        return get_post( get_queried_object_id() );
    }
    if ( is_singular( 'elementor_library' ) ) {
        $posts = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => 1 ) );
        return $posts[0] ?? null;
    }
    return null;
}

add_shortcode( 'sorenne_article_header', function () {
    $article = sorenne_current_article();
    if ( ! $article ) {
        return '';
    }
    ob_start();
    ?>
    <header class="sorenne-article-heading">
        <p class="sorenne-eyebrow"><?php echo esc_html( get_the_date( '', $article ) ); ?></p>
        <h1><?php echo esc_html( get_the_title( $article ) ); ?></h1>
        <p><?php echo esc_html( get_the_excerpt( $article ) ); ?></p>
    </header>
    <?php if ( has_post_thumbnail( $article ) ) : ?>
        <div class="sorenne-article-photo"><?php echo get_the_post_thumbnail( $article, 'full' ); ?></div>
    <?php endif; ?>
    <?php
    return ob_get_clean();
} );

add_shortcode( 'sorenne_article_body', function () {
    $article = sorenne_current_article();
    if ( ! $article || post_password_required( $article ) ) {
        return $article ? get_the_password_form( $article ) : '';
    }
    global $post;
    $saved_post = $post;
    $post = $article;
    setup_postdata( $post );
    $content = apply_filters( 'the_content', $article->post_content );
    $post = $saved_post;
    if ( $post instanceof WP_Post ) {
        setup_postdata( $post );
    }
    return '<div class="sorenne-article-body">' . $content . '</div>';
} );

add_shortcode( 'sorenne_site_search_heading', function () {
    return '<h1 class="sorenne-dynamic-heading">' . esc_html( is_search() ? sprintf( __( 'Search results for “%s”', 'sorenne' ), get_search_query( false ) ) : __( 'Search the site', 'sorenne' ) ) . '</h1>';
} );

add_shortcode( 'sorenne_site_search_form', function () {
    ob_start();
    ?>
    <form class="sorenne-site-search-form" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>" role="search">
        <label class="screen-reader-text" for="sorenne-site-query"><?php esc_html_e( 'Search the website', 'sorenne' ); ?></label>
        <input id="sorenne-site-query" type="search" name="s" value="<?php echo esc_attr( get_search_query( false ) ); ?>" placeholder="<?php esc_attr_e( 'Search the website', 'sorenne' ); ?>" required>
        <button type="submit" class="button"><?php esc_html_e( 'Search', 'sorenne' ); ?></button>
    </form>
    <?php
    return ob_get_clean();
} );

add_shortcode( 'sorenne_wishlist', function () {
    if ( ! function_exists( 'wc_get_page_permalink' ) || ! class_exists( '\ShopEngine\Modules\Wishlist\Wishlist' ) ) {
        return '<p>' . esc_html__( 'Wishlist is currently unavailable.', 'sorenne' ) . '</p>';
    }
    if ( ! is_user_logged_in() ) {
        return '<p>' . esc_html__( 'Sign in to save and view your wishlist.', 'sorenne' ) . '</p><p><a class="button" href="' . esc_url( wc_get_page_permalink( 'myaccount' ) ) . '">' . esc_html__( 'Sign in or register', 'sorenne' ) . '</a></p>';
    }
    $list = get_user_meta( get_current_user_id(), \ShopEngine\Modules\Wishlist\Wishlist::UMK_WISHLIST, true );
    if ( empty( $list ) ) {
        return '<p>' . esc_html__( 'Your wishlist is empty. Save a piece from the shop to see it here.', 'sorenne' ) . '</p>';
    }
    ob_start();
    \ShopEngine\Modules\Wishlist\Wishlist::instance()->wishlist_content();
    return ob_get_clean();
} );

// ShopEngine registers a root wishlist endpoint as well as the account endpoint.
// Route the public saved-pieces page explicitly, without touching the account endpoint.
add_action( 'init', function () {
    add_rewrite_rule( '^wishlist/?$', 'index.php?pagename=wishlist', 'top' );
}, 99 );
