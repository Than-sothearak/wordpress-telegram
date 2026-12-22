<?php
namespace ShopEngine\Core\Page_Templates\Hooks;

defined('ABSPATH') || exit;


class Base_Content{
    public $prod_tpl_id;
    public $prod_tpl_slug;

    /**
     * Priority used for the `the_content` filter that swaps the post content for
     * the rendered builder template.
     *
     * It must be LATER than every core callback that would otherwise parse the
     * template's markup, because that markup embeds user generated content
     * (product review text and reviewer names):
     *
     *   - do_shortcode            priority 11 - would execute any shortcode a
     *                             guest wrote into a review.
     *   - wp_filter_content_tags  priority 12 - harmless, and still applied to
     *                             the template because it runs on the way out
     *                             of this filter via wp_filter_content_tags()
     *                             below.
     *
     * @var int
     */
    const CONTENT_FILTER_PRIORITY = 99;

    use \ShopEngine\Traits\Singleton;

    public function set_tpl_data($id, $slug) {

        if(!empty($_GET['change_template']) && !empty($_GET['shopengine_template_id']) && !empty($_GET['preview_nonce'])){
            $shopengine_template_id = sanitize_text_field(wp_unslash($_GET['shopengine_template_id']));
            if(false !== wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['preview_nonce'])), 'template_preview_' . $shopengine_template_id)){
                $id = $this->get_revision_or_main_post($shopengine_template_id);
            }
        }

		$this->prod_tpl_id = $id;
		$this->prod_tpl_slug = $slug;
	}

    public function get_revision_or_main_post($main_post_id){
        $main_post = get_post($main_post_id);
        $latest_revision = wp_get_post_revisions( $main_post->ID );
        $latest_revision = array_shift( $latest_revision );

        if(!empty($latest_revision) && strtotime($latest_revision->post_modified) > strtotime($main_post->post_modified)){
            return $latest_revision->ID;
        }

        return $main_post->ID;
	}

    public function content_filter($content = '') {
         if(did_action('elementor/loaded')) {
             remove_filter('the_content', [
                 \ShopEngine\Core\Page_Templates\Hooks\Base_Content::instance(),
                 'content_filter'
             ], self::CONTENT_FILTER_PRIORITY);

             $rendered = \Elementor\Plugin::$instance->frontend->get_builder_content_for_display($this->prod_tpl_id);

             /**
              * Core's wp_filter_content_tags() (priority 12) has already run by
              * now, so apply it to the template ourselves. It adds the image
              * loading hints (decoding/loading/fetchpriority) that the markup
              * would otherwise lose. It does not parse shortcodes.
              */
             if(function_exists('wp_filter_content_tags')) {
                 $rendered = wp_filter_content_tags($rendered, 'the_content');
             }

             return $rendered;
       }

       return $content;
	}

	public function load_content_designed_from_builder($base = null) {

        /**
         * Hooked late on purpose - see CONTENT_FILTER_PRIORITY. Running after
         * core's do_shortcode (priority 11) means the rendered template, and the
         * user generated review markup inside it, is never scanned for
         * shortcodes; do_shortcode only ever sees the template post's own
         * stored content.
         */
        add_filter('the_content', [$this, 'content_filter'], self::CONTENT_FILTER_PRIORITY);

        do_action('shopengine/templates/elementor/content/before', $this->prod_tpl_slug);
        do_action('shopengine/templates/elementor/content/before_' . $this->prod_tpl_slug);

        if ($base instanceof Base) {
            $base->before_hooks();
            the_content();
            $base->after_hooks();
        } else {
            the_content();
        }

        do_action('shopengine/templates/elementor/content/after_' . $this->prod_tpl_slug);
        do_action('shopengine/templates/elementor/content/after', $this->prod_tpl_slug);
	}
}
