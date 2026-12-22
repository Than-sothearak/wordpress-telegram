=== Solace Extra ===
Contributors: solacewp
Donate link: https://solacewp.com/
Tags: solace, import, template, kit
Requires at least: 6.2
Tested up to: 7.1.5
Stable tag: 1.8.1
Requires PHP: 7.4
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Solace Extra: A WordPress plugin with one-click demo import feature, effortlessly giving users a professional website look in an instant.

== Description ==

The Solace Extra plugin is designed to enhance the user experience for Solace Theme users by facilitating the selection and importation of pre-designed Elementor templates. With this plugin, users can effortlessly browse through a variety of templates and seamlessly import them into their WordPress website, simplifying the process of building stunning pages with Elementor.

This plugin uses external services provided by SolaceWP and Google reCAPTCHA. These services include fetching demo content, retrieving plugin information, and providing security features to prevent spam and abuse. Data will be sent to and retrieved from `https://solacewp.com/api` (which is operated by the plugin author) and `https://www.google.com/recaptcha`.

For more details, please refer to the service terms of use and privacy policies:
- SolaceWP: [Terms of Use](https://solacewp.com/api/terms-of-service/), [Privacy Policy](https://solacewp.com/api/privacy-policy/)
- Google reCAPTCHA: [Terms of Use](https://www.google.com/recaptcha/intro/v3.html), [Privacy Policy](https://policies.google.com/privacy)
- Sendy API: [Terms of Use](https://sendy.co/end-user-license-agreement), [Privacy Policy](https://sendy.co/privacy-policy)

== Installation ==

1. Open WordPress Dashboard:
- Log in to your WordPress dashboard.
2. Access Plugin Menu:
On the left panel, click "Plugins" and select "Add New."
3. Search for "Solace Extra":
-On the Add Plugin page, locate the search box in the top right corner.
-Type "Solace Extra" in the search box.
4.Install the Plugin:
-After finding the "Solace Extra" plugin, click the "Install" button below it.
5. Activate the Plugin:
Once the installation is complete, click the "Activate" button that appears.

== Frequently Asked Questions ==

= Can this plugin run on all WordPress themes? =

No, this plugin is a plugin supporting the Solace Theme, so this plugin will run properly only with the Solace Theme. 

= Does this plugin use any external services? =

Yes, this plugin interacts with external services provided by SolaceWP (operated by the plugin author) to fetch demo content and plugin information, and by Google reCAPTCHA to provide security features.

= What data is sent to these services? =

Data such as demo names, plugin versions, and other necessary information for plugin operation may be sent to `https://solacewp.com`. Additionally, information required for reCAPTCHA verification will be sent to `https://www.google.com/recaptcha`.

= Where can I find the service terms of use and privacy policy? =

You can find the service terms of use and privacy policies at the following links:
- SolaceWP: [Terms of Use](https://solacewp.com/api/terms-of-service/), [Privacy Policy](https://solacewp.com/api/privacy-policy/)
- Google reCAPTCHA: [Terms of Use](https://www.google.com/recaptcha/intro/v3.html), [Privacy Policy](https://policies.google.com/privacy)
- This plugin provides additional functionality for the Solace theme. To view the uncompressed source code of the JavaScript used, please visit the following link: https://github.com/LottieFiles/lottie-player/tree/master/src and 
https://www.google.com/recaptcha/api.js
- This plugin uses the Sendy API for managing newsletter subscriptions. The data sent includes user email addresses and optional names during the subscription process. For more information, please refer to their [Terms of Use](https://sendy.co/end-user-license-agreement), [Privacy Policy](https://sendy.co/privacy-policy)

== Screenshots ==

1. **Dashboard**
2. **Starter Templates**
3. **Change Colors & Fonts**
2. **Import Process**


== Changelog ==

= 1.8.1 - 11 December 2026 =

* fix: Starter Templates: images already imported by the Elementor kit are reused instead of downloaded again
* fix: Starter Templates: imported images keep the demo's caption, description and alt text
* fix: Starter Templates: imported posts keep the demo's slugs and dates
* fix: Starter Templates: the untouched "Hello world!" post is moved to the trash on a fresh site
* fix: Starter Templates: sale products keep the demo's regular price, and the on-sale products list is refreshed after import
* tweak: Starter Templates: the Image License note explains how to contact us about using the demo images

= 1.8.0 - 29 October 2026 =

* feat: Site Builder: Cart, Checkout and My Account parts get their own page, kept in sync with WooCommerce settings (on/off, rename, slugs, redirects)
* feat: Site Builder: page URL shown under the Cart, Checkout and My Account parts
* feat: Site Builder: Elementor Pro badge, Site Settings and Theme Builder notices for WooCommerce pages
* feat: Shop widget: responsive Products per Page (desktop, tablet, mobile)
* fix: Shop widget: hidden product cards, pagination and arrow colour
* fix: Starter Templates: fonts in step 5 keep the demo's font pairing
* fix: Starter Templates: product categories in Elementor widgets point to the imported categories
* fix: Starter Templates: restore product galleries, grouped products, variations and attributes from the demo
* fix: Starter Templates: menu links, posts page, thumbnails and demo colours/fonts follow the live demo
* fix: Starter Templates: import queue and wizard data scoped per site on multisite; import no longer runs twice
* fix: palette keeps rgb/rgba colours
* fix: Form Builder notifications and hover animation
* fix: security hardening (nonces, capability checks, escaping) and Plugin Check findings

= 1.7.3 - 25 September 2026 =

* fix: activate atomic elementor
* fix: remove error_log calls and translate remaining Indonesian comments

= 1.7.2 - 14 September 2026 =

* fix(widget): let the Related Products / Upsells "Products to Show" mobile value exceed the tablet value instead of being capped by it.
* feat(sitebuilder): add display conditions to the Shop Product Archive part with Elementor-style options (Shop Page, Search Results, Product Brand, Product Category, Product Tag) and a searchable term dropdown per taxonomy.
* fix(sitebuilder): wrap Elementor "WordPress Widgets" in the shop archive sidebar with the standard `.widget` classes so the theme's WooCommerce widget styling (price slider, category/rating/brand lists, tag pills, search) applies.
* fix(widget): make the Shop widget honour active WooCommerce URL filters (min_price/max_price, rating_filter, layered nav attributes) and the product search keyword (?s=…&post_type=product) in its product query.
* feat(sitebuilder): add display conditions to the Shop Single Product part (Products, In Brand, In Child Product Brand, In Category, In Child Product Category, In Tag, Product by Author) with searchable term/author dropdowns.
* fix(sitebuilder): use the captured site-builder post ID for the Edit Conditions button so Single Product templates save conditions to the right post.
* fix(sitebuilder): allow multiple Shop Single Product and Shop Product Archive templates to be active at once (each with its own conditions).
* fix(sitebuilder): make the Shop Product Archive "Shop Page" condition cover the whole shop archive surface (shop page, all product taxonomy archives incl. attributes and shipping class, and the product post-type archive) so filtered browsing keeps showing the template.
* fix(sitebuilder): stop the blog archive override from clobbering product taxonomy archives, and scope the Shop widget to the current term on every product taxonomy.

= 1.7.1 - 2 September 2026 =
* fix(elementor): resolve Plugin Check issues.
* fix(widget): add image sizing controls to the Product Featured Image widget.
* fix(widget): keep Related Products and Product Upsells working when no products are available.
* fix(widget): correct the Shop widget pagination arrow color.
* fix(elementor): deactivate the atomic editor while Solace Extra is active.
* fix(import): disable the atomic editor before importing a demo.
* fix(single-product): show a placeholder when no products are available.
* fix(admin): skip the deprecated setAccessible() call on PHP 8.1+.

= 1.7.0 - 26 August 2026 =
* feat(admin): redesign the Solace dashboard with responsive metrics, feature cards, and new assets.
* feat(admin): add live Google PageSpeed testing, API settings, and a Google Cloud Console link.
* feat(widget): add a product featured image widget as an alternative to Elementor Pro Dynamic Tags.
* feat(widget): add Custom CSS controls to all Solace Extra widgets.
* feat(shop): add a product description element with excerpt length control.
* fix(security): restrict privileged AJAX actions to authenticated administrators and add nonce checks.
* fix(widget): resolve product data from the main query on Site Builder single product pages.
* fix(widget): show related products only on single product pages, not shop archives.
* fix(widget): add a sale badge to the product featured image and restore shop category display.
* fix(widget): restore blog title line-height and Elementor site logo handling.
* fix(import): upload the logo to the Elementor site logo widget during import.
* fix(sitebuilder): clear cache so the header logo updates correctly.
* fix(elementor): resolve Plugin Check issues and CSS regeneration.
* fix(admin): show accurate theme update and site availability statuses, including when the Solace theme is inactive.
* fix(admin): refine PageSpeed layout, pause the hero slider during tests, and move Upgrade to the bottom.
* style(admin): improve dashboard slider padding and two-column layout.

= 1.6.2 - 12 August 2026 =
* fix: issue upsell widget not working on cart page

= 1.6.1 - 30 July 2026 =
* style(admin): redesign the final import opt-in form, progress experience, and congratulations screen.
* style(admin): refine the import flow header, opt-in link, success animation, and background styling.
* fix(security): restrict import and other privileged AJAX actions to authorized administrators.
* fix(security): enforce nonce and capability checks for Customizer imports and Site Builder status updates.
* fix(security): prevent direct access to the WXR regex parser.
* fix(elementor): correct the front-end stylesheet name and callback, and clean up duplicate assets and hooks.
* fix(sitebuilder): restore Site Builder loading and remove delayed header and footer rendering.
* fix(sitebuilder): show preview settings when creating content through Claude Prompt.
* fix(widget): ensure Archive Posts title typography and spacing work with configurable HTML tags.

= 1.6.0 - 2 July 2026 =
* feat(sitebuilder): make "All Products" condition cover the whole WooCommerce surface.
* feat(site-logo): sync site logo with the Customizer.
* fix(customizer): sync logo preview across controls without reload.
* fix(site-logo): sync logo on widget save.
* fix(site-builder): improve demo preview.
* fix(sitebuilder): only suppress header/footer in editor when editing a header/footer part.
* fix(sitebuilder): resolve Site Builder exclude condition issue.
* fix(widget): blog - add pagination option.
* fix(widget): blog - fix thumbnail background.
* fix(widget): blog - set posts_per_page without responsive and set default padding.
* fix(import): normalize custom menu URLs from the demo domain to the local site.
* fix(import): resolve delete_previously_imported issue.

= 1.5.3 - 28 May 2026 =
* feat(archive-posts): add responsive default values for column controls
* style(starter-templates): improve checked checkbox styling
* fix(starter-templates): resolve issue preventing template selection clicks
* style(wp7): improve sidebar component styling
* style(wp7): improve popup header and footer styling
* fix(site-logo): prioritize custom_logo_url and clear stale IDs for URL-only defaults
* fix(sitebuilder): load header and footer atomic CSS in Elementor v4 editor
* fix(site-logo): improve alignment control behavior

= 1.5.2 - 4 May 2026 =
* feat(sitebuilder): bridge atomic assets in Elementor preview; align Elementor kit styles for demo preview.
* fix(sitebuilder): demo header/footer preview stability; atomic editor CSS; typography accent; remove obsolete preview helper output.
* fix(layout): sync Elementor page layout with Customizer (default, canvas, full width); improve single-product and single-post template handling.
* fix(import): resolve demo Home menu item to the local front page.
* fix(starter-templates): load-more behavior; remove unwanted header/footer gap on free templates.
* fix(woocommerce): product gallery border styling.
* feat(widget): site logo border and border-radius controls.
* fix(widget): site logo default value and height; featured image wrapper overflow for border-radius; nav menu submenu icon; product rating undefined error; social icons styling.
* feat(widget): archive/blog featured image border controls and thumbnail border-radius option.
* fix(widget): blog archive pagination column; shop pagination alignment, icons, and number styling.
* refactor(icons): breadcrumb-related icons (SVG conversion and Font Awesome handling).

= 1.5.1 - 27 March 2026 =
* feat: add a product-tag element to the Shop widget.
* fix: improve Shop pagination alignment, behavior, and category product queries.
* fix: resolve double padding/margin in the Product Add to Cart widget.
* fix: ensure Elementor SVG toggle icons are imported
* fix: improve Site Builder templates (multiple header/footer parts, header fade-in, and product template preview).
* fix: resolve Cart coupon box rendering and fix a typo in Related Products.
* fix: apply global form field settings and refine Form Builder field and spacing (normal field type, icon button, and field gap).
* refactor: remove library code.

= 1.5.0 - 24 February 2026 =
* Feat: Added pagination and products-per-page options to the Shop widget.
* Feat: Added label color and typography settings to the Form Builder widget.
* Feat: Integrated all input styles with Elementor Form Field Site Settings for better global consistency.
* Feat: Added product card reordering functionality in the Shop widget.
* Feat: Added button animation options to Shop, Related Products, Product Tab, Add to Cart, Mini Cart, and Post Comment widgets.
* Fix: Resolved plugin check (VIP/Standard) compatibility issues.
* Fix: Fixed PHP notice during Elementor front-page enqueue.
* Fix: Resolved image visibility issues during demo import.
* Fix: Fixed layout synchronization issues with Elementor Page Layout.
* Fix: Fixed template preview functionality in Site Builder.
* Fix: Resolved various issues in Checkout, Cart, Mini Cart, and My Account widgets.
* Fix: Fixed navigation menu and Blog Archive widget glitches.
* Fix: General bug fixes and performance improvements.

= 1.4.0 - 8 September 2025 =
* Feat: Added Separator Elementor widget
* Feat: Added Social Share Elementor widget
* Feat: Added Blog Elementor widget for Blog page
* Feat: Added Shop Elementor widget for Shop page
* Feat: Added Cart Elementor widget for Cart page
* Feat: Added Checkout Elementor widget for Checkout page
* Feat: Added Purchase Summary Elementor widget for Purchase Summary page
* Feat: Added My Account Elementor widget for My Account page
* Feat: Added Related Posts Elementor widget for Single Post
* Feat: Added Post Author Elementor widget for Single Post
* Feat: Added Post Categories Elementor widget for Single Post
* Feat: Added Post Excerpt Elementor widget for Single Post
* Feat: Added Post Title Elementor widget for Single Post
* Feat: Added Featured Image Elementor widget for Single Post
* Feat: Added Full Content Elementor widget for Single Post
* Feat: Added Post Tags Elementor widget for Single Post
* Feat: Added Post Date Time Elementor widget for Single Post
* Feat: Added Post Comments Elementor widget for Single Post
* Feat: Added Post Breadcrumb Elementor widget for Single Post
* Feat: Added Post Navigation Elementor widget for Single Post
* Feat: Added Related Posts Elementor widget for Single Post
* Feat: Added Additional Information Elementor widget for Single Product
* Feat: Added Product Breadcrumbs Elementor widget for Single Product
* Feat: Added Product Categories Elementor widget for Single Product
* Feat: Added Product Gallery Elementor widget for Single Product
* Feat: Added Product Long Description Elementor widget for Single Product
* Feat: Added Product Meta Elementor widget for Single Product
* Feat: Added Product Price Elementor widget for Single Product
* Feat: Added Product Rating Elementor widget for Single Product
* Feat: Added Product Short Description Elementor widget for Single Product
* Feat: Added Product SKU Elementor widget for Single Product
* Feat: Added Product Stock Elementor widget for Single Product
* Feat: Added Product Tags Elementor widget for Single Product
* Feat: Added Product Title Elementor widget for Single Product
* Feat: Added Product Upsells Elementor widget for Single Product
* Feat: Added Related Products Elementor widget for Single Product
* Feat: Added Product Add to Cart Elementor widget for Single Product
* Feat: Added Product Tabs Elementor widget for Single Product

= 1.3.3 - 25 August 2025 =
* Fix: Resolved the Patchstack Server Side Request Forgery (SSRF) vulnerability reported by Que Thanh Tuan - Blue Rock.
* Fix: Resolved the Patchstack Server Side Request Forgery (SSRF) vulnerability reported by stealthcopter.
* Fix: Resolved the Patchstack Arbitrary File Upload issue reported by theviper17.

= 1.3.2 - 3 March 2025 =
* Fix: Resolved the Patchstack trusted domain issue.
* Fix: Fixed the vulnerability in Patchstack's "Get Logo from API" function.
* Fix: Corrected the console error related to the adjustWidth issue.
* Fix: Changed the order to descending (DESC) on the frontend.
* Fix: Fixed the alert issue when one part has the same conditions.
* Fix: Styled the popup.
* Style: Applied automatic styling to the widget navigation menu.

= 1.3.0 - 14 February 2025 =
* Feat: Site Builder
* Fix: Solace Nav Menu widget issues
* Fix: Generate thumbnails for imported images

= 1.2.3 - January 24 2025 =
* Fix: The Border color issue in the template preview
* Fix: The Color palette issue in the template preview
* Fix: The Padding and margin issues in the Solace Form Widget
* Fix: Plugin check issue
* Refactor: File upload message in the Solace Form widget
* Style: Label padding in the Solace Form widget
* Fix: Default file type and file extension validation in the Solace Form widget
* Fix: Issue with allowed file types in the Solace Form widget
* Refactor: File input functionality in the Solace Form widget
* Fix: Single image size issue
* Refactor: Default button value in the Solace Form widget
* Fix: Button stretch position in the Solace Form widget
* Fix: Full-width button style in the Solace Form widget
* Feat: Button position adjustment in the Solace Form widget

= 1.2.2 =
* fix: customizer can't back to solace dashboard when clossing customizer
* fix: customization submenu trigger an error when clicking on it
* fix: loading issue in elementor editor in Elementor 3.26
* fix: plugin check
* fix: submenu dashboard customization link redirect
* feat: activate and deactivate plugin litespeed
* fix: change alert control to raw_html for security
* fix: when menus is null or not array
* feat: add wpfc clear cache to wp config
* fix: page blog import menu
* fix: import menu shop link
* fix: toggle admin banner
* fix: add http_build_query and esc_url_raw for secure starterlink submenu
* fix: error submenu link, change to JS instead wp_redirect
* feat: If the plugin is deactivated, display an admin notice
* refactor: Solace Form Builder Widget placeholder default
* fix: Solace Form Builder Widget Radio button issue
* fix: Solace Form Builder Widget select issue
* refactor: Solace Form Builder Widget email format
* fix: Solace Form Builder Widget form message issue

= 1.0.0 =
* Initial Release.

== Upgrade Notice ==

= 1.0 =
Initial Release.
