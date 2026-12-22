<?php
/**
 * Outdated MetForm Pro notice.
 *
 * @package MetForm\Core\Compatibility
 */

namespace MetForm\Core\Compatibility;

use MetForm\Traits\Singleton;

defined( 'ABSPATH' ) || exit;

/**
 * Since 4.3.5, Pro features (conditional logic, analytics dashboard, Pro form
 * and settings controls) are supplied by MetForm Pro through new hooks. An
 * older MetForm Pro does not hook them, so those features stop until Pro is
 * updated. This tells the admin instead of letting them disappear silently.
 *
 * Detection is by feature, not version: MetForm Pro builds that support this
 * free version ship `MetForm_Pro\Core\Compatibility\Free_Version`.
 *
 * Mirrors MetForm_Pro\Core\Compatibility\Free_Version in MetForm Pro.
 */
class Pro_Version {

	use Singleton;

	/**
	 * @return void
	 */
	public function init() {
		add_action( 'admin_notices', [ $this, 'render_notice' ] );
	}

	/**
	 * Whether an active MetForm Pro predates this free version.
	 *
	 * @return bool
	 */
	public function is_outdated() {
		return defined( 'METFORM_PRO_VERSION' ) && ! class_exists( '\MetForm_Pro\Core\Compatibility\Free_Version' );
	}

	/**
	 * @return void
	 */
	public function render_notice() {
		if ( ! current_user_can( 'update_plugins' ) || ! $this->is_outdated() ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
			esc_html__( 'Please update MetForm Pro.', 'metform' ),
			esc_html(
				sprintf(
					/* translators: %s: installed MetForm Pro version */
					__( 'MetForm Pro %s is older than this MetForm version. Conditional logic, the analytics dashboard and Pro form settings are unavailable until MetForm Pro is updated. Your forms, entries and settings are safe.', 'metform' ),
					METFORM_PRO_VERSION
				)
			),
			esc_url( admin_url( 'plugins.php' ) ),
			esc_html__( 'Update MetForm Pro', 'metform' )
		);
	}
}
