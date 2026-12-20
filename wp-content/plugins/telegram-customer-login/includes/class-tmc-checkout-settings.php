<?php
defined( 'ABSPATH' ) || exit;

final class TMC_Checkout_Settings {
	const OPTION = 'tmc_checkout_features';
	private const FEATURES = array(
		'names' => 'Copy Telegram names to billing and shipping',
		'phone' => 'Show Share Telegram Phone Number button',
		'cities' => 'Show Cambodia town / city suggestions',
		'avatar' => 'Use the Telegram profile photo',
	);

	public static function init() {
		add_action( 'admin_footer', array( __CLASS__, 'panel' ) );
		add_action( 'admin_post_tmc_save_checkout_features', array( __CLASS__, 'save' ) );
	}

	public static function enabled( $feature ) {
		$settings = (array) get_option( self::OPTION, array() );
		return isset( self::FEATURES[ $feature ] ) && ( ! array_key_exists( $feature, $settings ) || ! empty( $settings[ $feature ] ) );
	}

	private static function page_url() {
		return admin_url( 'admin.php?page=checkout_form_designer&section=billing&tab=fields&c_type=classic' );
	}

	public static function panel() {
		$screen = get_current_screen();
		if ( ! $screen || '_page_checkout_form_designer' !== substr( $screen->id, -28 ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'fields';
		if ( 'fields' !== $tab ) {
			return;
		}
		?>
		<div id="tmc-checkout-feature-panel" style="background: #fff; border: 1px solid #c3c4c7; border-left: 4px solid #2271b1; padding: 12px 16px; margin: 16px 20px 16px 0;">
			<h2 style="margin: 0 0 8px;">Telegram Mini App &amp; Cambodia</h2>
			<p>Enable or disable the additional features here. The field editor below controls which checkout fields are displayed, including Province / Capital. When Country / Region is disabled, checkout automatically uses the store country for payment, tax, and delivery.</p>
			<?php if ( isset( $_GET['tmc_saved'] ) ) : ?>
				<p><strong>Telegram checkout settings saved.</strong></p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="tmc_save_checkout_features">
				<?php wp_nonce_field( 'tmc_save_checkout_features' ); ?>
				<div style="display: flex; flex-wrap: wrap; gap: 12px 24px; margin: 12px 0;">
					<?php foreach ( self::FEATURES as $key => $label ) : ?>
						<label><input type="checkbox" name="tmc_features[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( self::enabled( $key ) ); ?>> <?php echo esc_html( $label ); ?></label>
					<?php endforeach; ?>
				</div>
				<?php submit_button( 'Save Telegram settings', 'primary', 'submit', false ); ?>
			</form>
		</div>
		<script>
		(function () {
			var panel = document.getElementById('tmc-checkout-feature-panel');
			var editor = document.getElementById('thwcfd-checkout-form-revamp-root') || document.querySelector('#wpbody-content > .wrap');
			if (panel && editor) editor.parentNode.insertBefore(panel, editor);
		}());
		</script>
		<?php
	}

	public static function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'You do not have permission to change checkout settings.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'tmc_save_checkout_features' );
		$submitted = isset( $_POST['tmc_features'] ) && is_array( $_POST['tmc_features'] ) ? wp_unslash( $_POST['tmc_features'] ) : array();
		$settings = array();
		foreach ( self::FEATURES as $key => $label ) {
			$settings[ $key ] = isset( $submitted[ $key ] ) && '1' === $submitted[ $key ] ? 1 : 0;
		}
		update_option( self::OPTION, $settings );
		wp_safe_redirect( add_query_arg( 'tmc_saved', '1', self::page_url() ) );
		exit;
	}
}
