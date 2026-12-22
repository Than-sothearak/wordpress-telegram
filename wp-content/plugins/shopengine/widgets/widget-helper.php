<?php

namespace ShopEngine\Widgets;

defined('ABSPATH') || exit;

use ShopEngine\Traits\Singleton;
class Widget_Helper {

	use Singleton;

	public function wc_template_filter_by_match($match, $replace_with) {

		add_filter(
			'wc_get_template',
			function (
				$template,
				$template_name = '',
				$args = '',
				$template_path = '',
				$default_path = ''
			) use ($match, $replace_with) {

				if(strpos($template, $match) !== false) {

					$template = WC_ABSPATH . $replace_with;

					return $template;
				}

				return $template;
			}
		);
	}

	public function wc_template_part_filter_by_match($match, $replace_with) {

		add_filter('wc_get_template_part', function ($template, $slug = '', $name = '') use ($match, $replace_with) {

			if(strpos($template, $match) !== false) {

				$template = WC_ABSPATH . $replace_with;
			}

			return $template;
		});
	}

	public function wc_template_part_filter() {

		add_filter('wc_get_template_part', function ($template, $slug = '', $name = '') {

			if(strpos($template, 'woocommerce/content-product.php') !== false) {

				$template = WC_ABSPATH . 'templates/content-product.php';

			} elseif(strpos($template, 'woocommerce/content-product-base.php') !== false) {

				//$template = WC_ABSPATH . 'templates/content-product.php';

			}

			return $template;
		}, 999);
	}

	/**
	 *  replace single woocommerce template  .
	 * alternative function for wc_template_part_filter_by_match, wc_template_filter_by_match
	 *
	 * @param $needle
	 * @param string $filter_tag
	 */
	public function wc_template_replace( $needle, $filter_tag = 'wc_get_template' ) { 
		add_filter( $filter_tag, function ( $template ) use ( $needle ) {

			if ( strpos( $template, 'woocommerce/' . $needle ) !== false ) {
				$template = WC_ABSPATH . 'templates/' . $needle;
			}
			return $template;
		}, 999 );
	} 

	/**
	 *  replace multiple woocommerce templates  .
	 * alternative function for wc_template_part_filter_by_match, wc_template_filter_by_match, wc_template_part_filter,wc_template_filter
	 *
	 * @param $needles
	 * @param string $filter_tag
	 */
	public function wc_template_replace_multiple( $needles, $filter_tag = 'wc_get_template' ) {
		add_filter($filter_tag, function ($template) use($needles){

			foreach ($needles as $needle){
				if(strpos($template, 'woocommerce/'.$needle) !== false) {
					$template = WC_ABSPATH . 'templates/'.$needle;
					break;
				}
			} 
			return $template;
		}, 999);
	} 
  
	public function wc_template_filter() {

		add_filter('wc_get_template', function ($template, $template_name = '', $args = '', $template_path = '', $default_path = '') {

			if(strpos($template, 'woocommerce/global/breadcrumb.php') !== false) {

				$template = WC_ABSPATH . 'templates/global/breadcrumb.php';

			} elseif(strpos($template, 'single-product/up-sells.php') !== false) {

				$template = WC_ABSPATH . 'templates/single-product/up-sells.php';

			} elseif(strpos($template, 'woocommerce/loop/loop-start.php') !== false) {

				$template = WC_ABSPATH . 'templates/loop/loop-start.php';

			} elseif(strpos($template, 'woocommerce/loop/loop-end.php') !== false) {

				$template = WC_ABSPATH . 'templates/loop/loop-end.php';

			} elseif(strpos($template, 'woocommerce/global/wrapper-end.php') !== false) {

				$template = WC_ABSPATH . 'templates/global/wrapper-end.php';

			} elseif(strpos($template, 'woocommerce/global/wrapper-start.php') !== false) {

				$template = WC_ABSPATH . 'templates/global/wrapper-start.php';

			} elseif(strpos($template, 'woocommerce/loop/sale-flash.php') !== false) {

				$template = WC_ABSPATH . 'templates/loop/sale-flash.php';

			} elseif(strpos($template, 'woocommerce/single-product/product-image.php') !== false) {

				$template = WC_ABSPATH . 'templates/single-product/product-image.php';

			} elseif(strpos($template, 'woocommerce/single-product/product-thumbnails.php') !== false) {

				$template = WC_ABSPATH . 'templates/single-product/product-thumbnails.php';

			} elseif(strpos($template, 'woocommerce/global/wrapper-end.php') !== false) {

				$template = WC_ABSPATH . 'templates/global/wrapper-end.php';

			} elseif(strpos($template, 'woocommerce/global/wrapper-start.php') !== false) {

				$template = WC_ABSPATH . 'templates/global/wrapper-start.php';

			} elseif(strpos($template, 'woocommerce/loop/result-count.php') !== false) {

				$template = WC_ABSPATH . 'templates/loop/result-count.php';

			} elseif(strpos($template, 'woocommerce/loop/rating.php') !== false) {

				$template = WC_ABSPATH . 'templates/loop/rating.php';

			} elseif(strpos($template, 'woocommerce/loop/add-to-cart.php') !== false) {

				$template = WC_ABSPATH . 'templates/loop/add-to-cart.php';

			} elseif(strpos($template, 'woocommerce/single-product/product-thumbnails.php') !== false) {

				$template = WC_ABSPATH . 'templates/single-product/product-thumbnails.php';

			} elseif(strpos($template, 'woocommerce/single-product/product-image.php') !== false) {

				$template = WC_ABSPATH . 'templates/single-product/product-image.php';

			} elseif(strpos($template, 'woocommerce/single-product/related.php') !== false) {

				$template = WC_ABSPATH . 'templates/single-product/related.php';

			} elseif(strpos($template, 'woocommerce/single-product/up-sells.php') !== false) {

				$template = WC_ABSPATH . 'templates/single-product/up-sells.php';

			} elseif(strpos($template, 'woocommerce/cart/cross-sells.php') !== false) {

				$template = WC_ABSPATH . 'templates/cart/cross-sells.php';

			} elseif(strpos($template, 'woocommerce/cart/cart-shipping.php') !== false) {

				$template = WC_ABSPATH . 'templates/cart/cart-shipping.php';

			} elseif(strpos($template, 'woocommerce/myaccount/my-address.php') !== false) {

				$template = WC_ABSPATH.'templates/myaccount/my-address.php';
 
			} elseif(strpos($template, 'woocommerce/myaccount/dashboard.php') !== false) {

        		$template = WC_ABSPATH.'templates/myaccount/dashboard.php';
        
			} elseif(strpos($template, 'woocommerce/order/order-details.php') !== false) {

				$template = WC_ABSPATH.'templates/order/order-details.php';

			} elseif(strpos($template, 'woocommerce/order/order-downloads.php') !== false) {
        
        		$template = WC_ABSPATH.'templates/order/order-downloads.php';
        
			} elseif(strpos($template, 'woocommerce/content-product.php') !== false) {

				$template = WC_ABSPATH . 'templates/content-product.php'; 
        
			} elseif(strpos($template, 'woocommerce/order/order-details-customer.php') !== false) {

				$template = WC_ABSPATH.'templates/order/order-details-customer.php';

			} elseif(strpos($template, 'woocommerce/loop/pagination.php') !== false) {

				$template = WC_ABSPATH.'templates/loop/pagination.php';

			} elseif(strpos($template, 'woocommerce/myaccount/orders.php') !== false) {

				$template = WC_ABSPATH.'templates/myaccount/orders.php';

			} elseif(strpos($template, 'woocommerce/myaccount/downloads.php') !== false) {

				$template = WC_ABSPATH.'templates/myaccount/downloads.php';

			} elseif(strpos($template, 'woocommerce/checkout/terms.php') !== false) {

				$template = WC_ABSPATH.'templates/checkout/terms.php';

			} elseif(strpos($template, 'woocommerce/myaccount/payment-methods.php') !== false) {

				$template = WC_ABSPATH.'templates/myaccount/payment-methods.php';

			}
			return $template;
		}, 999);
	}


	public function wc_breadcrumb_default_filter($iconClass) {

		add_filter('woocommerce_breadcrumb_defaults', function ($param) use ($iconClass) {

			$param['delimiter'] = '<i class="' . esc_attr($iconClass) . '" aria-hidden="true"></i>';
			$param['wrap_before'] = '<nav class="woocommerce-breadcrumb">';
			$param['wrap_after'] = '</nav>';

			return $param;
		}, 999);
	}

	public function comment_template_filter_checker() {

		$this->comment_shortcode_guard();

		add_filter('comments_template', function ($template) {

			if(strpos($template, '/single-product-advanced-reviews.php') !== false) {

				/**
				 * Fix for electro theme.................
				 */

				$template = WC_ABSPATH . 'templates/single-product-reviews.php';

			} elseif(strpos($template, '/woocommerce/single-product-reviews.php') !== false) {

				/**
				 * Fix for all other theme.................
				 */

				$template = WC_ABSPATH . 'templates/single-product-reviews.php';
			}

			return $template;
		}, 999);
	}

	/**
	 * Tracks whether the comment-text escaping filters are already registered,
	 * so repeated widget renders on one page do not stack duplicates.
	 *
	 * @var bool
	 */
	private $comment_shortcode_guard_added = false;

	/**
	 * Neutralise shortcode brackets in user generated comment/review text.
	 *
	 * Review text is kses filtered for HTML at storage, but square brackets
	 * survive, so any renderer that feeds widget output back through
	 * do_shortcode() will execute a shortcode a customer wrote into a review.
	 *
	 * ShopEngine's own template renderer sidesteps that by rendering after
	 * core's do_shortcode (see Base_Content::CONTENT_FILTER_PRIORITY), but that
	 * only covers the template system. On an Elementor built product page the
	 * builder substitutes widget output into the_content at priority 9 and
	 * core's do_shortcode runs at priority 11, so the planted shortcode
	 * executes for every visitor.
	 *
	 * Two layers are needed, because the review markup is rendered more than
	 * once per request:
	 *
	 *   1. The comment-text filters, which cover the copies rendered through
	 *      the normal comment display path.
	 *   2. `elementor/frontend/the_content`, Elementor's own filter on the
	 *      assembled builder output. The widget's review markup is produced
	 *      inside Elementor's output buffer, so it reaches the_content at
	 *      priority 9 already built as HTML - the comment-text filters cannot
	 *      retroactively reach that buffered copy, and core's do_shortcode at
	 *      priority 11 would otherwise parse it. Encoding there, scoped to the
	 *      review list markup, is what actually stops execution on this path.
	 *
	 * Shortcodes authored by the merchant in the template's own stored content
	 * are untouched; only comment text and the review list markup are encoded.
	 *
	 * @return void
	 */
	public function comment_shortcode_guard() {

		if($this->comment_shortcode_guard_added) {
			return;
		}

		$this->comment_shortcode_guard_added = true;

		$escape_brackets = function ($text) {

			if(!is_string($text) || '' === $text) {
				return $text;
			}

			if(false === strpos($text, '[') && false === strpos($text, ']')) {
				return $text;
			}

			return str_replace(['[', ']'], ['&#91;', '&#93;'], $text);
		};

		/**
		 * Layer 1 - encode at the source comment filters (priority 0), so the
		 * text is already safe before any display formatting runs.
		 */
		add_filter('get_comment_text', $escape_brackets, 0);
		add_filter('comment_text', $escape_brackets, 0);
		add_filter('get_comment_excerpt', $escape_brackets, 0);
		add_filter('comment_excerpt', $escape_brackets, 0);

		/**
		 * Layer 2 - encode brackets inside the review list of Elementor's
		 * assembled builder output, before core's do_shortcode (the_content
		 * priority 11) can parse it.
		 *
		 * Scoped to the `commentlist` markup so merchant shortcodes placed
		 * elsewhere in the Elementor layout keep working.
		 */
		add_filter('elementor/frontend/the_content', function ($content) {

			if(!is_string($content) || '' === $content) {
				return $content;
			}

			if(false === stripos($content, 'commentlist')) {
				return $content;
			}

			/**
			 * Walk each review list by hand instead of with one regex.
			 *
			 * A non greedy `(.*?)</ol>` would stop at the first closing tag,
			 * so anything after a nested list inside a review would keep its
			 * raw brackets. Tracking the nesting depth closes that gap, and
			 * keeps the encoding inside the review list either way.
			 */
			$offset = 0;

			while(preg_match('#<ol\b[^>]*\bcommentlist\b[^>]*>#i', $content, $open, PREG_OFFSET_CAPTURE, $offset)) {

				$open_tag    = $open[0][0];
				$open_at     = $open[0][1];
				$body_starts = $open_at + strlen($open_tag);

				// Find this list's own closing tag, honouring nested <ol>s.
				$depth  = 1;
				$cursor = $body_starts;
				$close_at = false;

				while($depth > 0 && preg_match('#</?ol\b[^>]*>#i', $content, $tag, PREG_OFFSET_CAPTURE, $cursor)) {

					$is_closing = ('/' === substr($tag[0][0], 1, 1));
					$depth     += $is_closing ? -1 : 1;
					$cursor     = $tag[0][1] + strlen($tag[0][0]);

					if(0 === $depth) {
						$close_at = $tag[0][1];
					}
				}

				if(false === $close_at) {
					// Unbalanced markup - encode to the end and stop.
					$close_at = strlen($content);
				}

				$body    = substr($content, $body_starts, $close_at - $body_starts);
				$encoded = str_replace(['[', ']'], ['&#91;', '&#93;'], $body);

				$content = substr($content, 0, $body_starts) . $encoded . substr($content, $close_at);

				$offset = $body_starts + strlen($encoded);
			}

			return $content;
		}, 5);
	}
}
