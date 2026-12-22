---
name: elementor-build-facts
description: Verified Elementor and Solace settings on this WordPress site.
---

# Verified build facts

- Elementor 4.4.4; installed Solace free and Solace Extra free.
- Active breakpoints: tablet 1024, mobile 767.
- Use native heading, image, button, text-editor, flex containers; Solace nav menu is Solace_Extra_Nav_Menu, form is Solaceform\Widgets\SolaceFormBuilder. No Promotion classes.
- Elementor 4.4 lazily registers style controls. Set breakpoints manager responsive duplication to on and Core\Frontend\Performance::set_use_style_controls(true) before validating controls. Inspect get_controls(key), use only confirmed responsive keys.
- Container anchor uses _element_id (css_id does not exist). Container css_classes and widget _css_classes. For flex rows set content_width full, width (%), explicit flex_gap (column,row,unit,isLinked). Responsive flex_direction, flex_wrap, width, padding, typography_font_size validated.
- Menu uses slug, layout horizontal/vertical, dropdown tablet for header, burger, toggle_align right, full_width yes, toggle_size_mobile. Footer vertical menus use dropdown none to expose all links.
- Form fields repeater field_type Email, field_name, field_required yes, field_label, field_placeholder, email_to, email_subject, button_position none.
- Kit global IDs primary, secondary, text, accent for color and typography. SORENNE uses explicit design values.
- Site Builder part post type solace-sitebuilder; _solace_template header/footer, matching status 1 and conditions [['type'=>'include','value'=>'basic-global']]; _elementor_template_type wp-post. Global one active part each.
- Pages: _elementor_edit_mode builder, _elementor_template_type wp-page, _elementor_version current, _wp_page_template elementor_header_footer, _elementor_page_settings hide_title yes. Store inner content array via wp_slash(wp_json_encode(...)); read back JSON.
- Call files_manager->clear_cache() after writes.
- Archive: wp-content/novamira-sandbox/sorenne.
