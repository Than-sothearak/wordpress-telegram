<?php
/**
 * Disabled placeholder fields for locked sections of the settings page.
 *
 * Kept out of settings.php because that file is namespaced, and MetForm Pro
 * calls these as global functions from its own settings sections.
 *
 * @package MetForm
 */

defined('ABSPATH') || exit;

if (!function_exists('metform_dummy_settings_simple_input')) {
	/**
	 * Renders a simple input field with a label, placeholder and description
	 *
	 * @param string $label The label for the input field
	 * @param string $placeholder The placeholder text for the input field
	 * @param string $description The description for the input field
	 */
	function metform_dummy_settings_simple_input($label = 'Label', $placeholder = 'Placeholder', $description = 'Description')
	{
		?>
		<div class="mf-setting-input-group">
			<label class="mf-setting-label mf-setting-input-heading"><?php echo esc_html($label); ?></label>
			<div class="mf-setting-disabled-input-wrapper">
				<input disabled type="text" class="mf-setting-input attr-form-control mf-setting-disabled-input" placeholder="<?php echo esc_attr($placeholder); ?>">
			</div>
			<p class="description">
				<?php echo esc_html($description); ?>
			</p>
		</div>
		<?php
	}
}

if (!function_exists('metform_dummy_settings_checkbox_input')) {
	/**
	 * Renders a simple checkbox input field with a label and description
	 *
	 * @param string $label The label for the checkbox field
	 * @param string $description The description for the checkbox field
	 */
	function metform_dummy_settings_checkbox_input($label = 'Label', $description = 'Description')
	{
		?>
		<div class="attr-row" style="margin: 0 -10px;">
			<div class="attr-col-lg-12">
				<div class="mf-setting-input-group">
					<label class="mf-setting-label mf-setting-switch mf-setting-input-heading">
						<div class="mf-setting-disabled-input-wrapper">
							<input disabled type="checkbox" class="attr-form-control" />
							<span><?php echo esc_html($label); ?></span>
						</div>
					</label>
				</div>
			</div>
		</div>
		<p class="description ts-tf">
			<?php echo esc_html($description); ?>
		</p>
		<?php
	}
}
