<?php
namespace MetForm\Core\Analytics;

use MetForm\Base\Assets_Enqueue;
use MetForm\Core\Compatibility\Pro_Version;

defined( 'ABSPATH' ) || exit;

/**
 * Analytics Admin Page
 *
 * Free only registers the menu entry and a static information panel. The real
 * dashboard (tracking, REST API and React UI) lives in MetForm Pro, which
 * replaces the panel through the `metform/admin/analytics/page_content` filter.
 */
class Base {
    use \MetForm\Traits\Singleton;

    const SCREEN_ID = 'metform_page_metform-analytics';

    public function init() {
        add_action('admin_menu', [$this, 'register_analytics_menu'], 12);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_notice_style']);
    }

    /**
     * Load the upgrade card style, only when Pro does not replace the page body.
     */
    public function enqueue_notice_style() {
        $screen = get_current_screen();

        if ( ! $screen || self::SCREEN_ID !== $screen->id || has_filter( 'metform/admin/analytics/page_content' ) ) {
            return;
        }

        Assets_Enqueue::get_style( 'metform-analytics-notice' );
    }

    /**
     * Register analytics menu after entries
     */
    public function register_analytics_menu() {
        /**
         * Filters whether the Analytics submenu is registered.
         *
         * @param bool $show Default true.
         */
        if ( ! apply_filters( 'metform/admin/analytics/show_menu', true ) ) {
            return;
        }

        add_submenu_page(
            'metform-menu',
            esc_html__('Analytics', 'metform'),
            esc_html__('Analytics', 'metform'),
            'manage_options',
            'metform-analytics',
            [$this, 'render_analytics_page'],
            12 // Position after entries (entries is at 11)
        );
    }

    /**
     * Default page body: a static "Upgrade to Pro" card, no sample data.
     *
     * An active but outdated MetForm Pro also lands here (it does not supply the
     * dashboard), so that user is asked to update instead of to buy Pro.
     *
     * The hidden h1 and `wp-header-end` keep WordPress admin notices above the
     * card instead of inside it.
     *
     * @return string
     */
    private function get_default_page_content() {
        $features = [
            __( 'Traffic & Sources', 'metform' ),
            __( 'Device & Browsers', 'metform' ),
            __( 'Geographic', 'metform' ),
            __( 'Trends', 'metform' ),
        ];

        $is_pro_outdated = Pro_Version::instance()->is_outdated();

        ob_start();
        ?>
        <h1 class="screen-reader-text"><?php esc_html_e( 'Form Analytics', 'metform' ); ?></h1>
        <hr class="wp-header-end">
        <div class="mf-analytics-pro-notice">
            <span class="mf-analytics-pro-notice__badge"><?php esc_html_e( 'Pro', 'metform' ); ?></span>
            <h2 class="mf-analytics-pro-notice__title"><?php echo $is_pro_outdated ? esc_html__( 'Update MetForm Pro to Use Form Analytics', 'metform' ) : esc_html__( 'Make Smarter Decisions with Form Analytics', 'metform' ); ?></h2>
            <p class="mf-analytics-pro-notice__desc"><?php echo $is_pro_outdated ? esc_html__( 'Your MetForm Pro version is too old to show Form Analytics here. Your analytics data is safe.', 'metform' ) : esc_html__( 'Get the MetForm Professional Plan to track your form performance.', 'metform' ); ?></p>
            <ul class="mf-analytics-pro-notice__features">
                <?php foreach ( $features as $feature ) : ?>
                    <li><?php echo esc_html( $feature ); ?></li>
                <?php endforeach; ?>
            </ul>
            <?php if ( $is_pro_outdated ) : ?>
                <a class="mf-analytics-pro-notice__btn" href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>"><?php esc_html_e( 'Update MetForm Pro', 'metform' ); ?></a>
            <?php else : ?>
                <a class="mf-analytics-pro-notice__btn" href="<?php echo esc_url( 'https://wpmet.com/plugin/metform/pricing/' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Upgrade to Pro', 'metform' ); ?></a>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Render analytics page
     */
    public function render_analytics_page() {
        /**
         * Filters the Analytics admin page body.
         *
         * @param string $content Default static notice HTML.
         */
        $content = apply_filters( 'metform/admin/analytics/page_content', $this->get_default_page_content() );
        ?>
        <div class="wrap">
            <?php echo wp_kses_post( $content ); ?>
        </div>
        <?php
    }
}
