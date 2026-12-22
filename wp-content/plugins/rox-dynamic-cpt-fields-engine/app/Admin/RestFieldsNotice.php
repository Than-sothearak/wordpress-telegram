<?php
/**
 * Admin notice: fields whose "Show in REST API" switch was turned off by the update.
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Admin;

use RDCFE\Config\ConfigRepository;
use RDCFE\Fields\MetaRegistration;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lists the fields, so the site owner can turn on the ones to share. Stays until closed.
 */
final class RestFieldsNotice {

	/**
	 * Action name and nonce of the close button.
	 */
	private const CLOSE = 'rdcfe_close_rest_notice';

	/**
	 * Admin page of each config type that has fields.
	 */
	private const PAGES = array(
		'post_type'   => 'post-types',
		'taxonomy'    => 'taxonomies',
		'field_group' => 'metaboxes',
	);

	/**
	 * Wire the hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_notices', array( self::class, 'render' ) );
		add_action( 'admin_post_' . self::CLOSE, array( self::class, 'close' ) );
	}

	/**
	 * Print the notice.
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$switched_off = MetaRegistration::switched_off();
		if ( array() === $switched_off ) {
			return;
		}

		$repository = new ConfigRepository();
		?>
		<div class="notice notice-info">
			<p>
				<strong><?php esc_html_e( 'Dynamic Fields Engine: choose which fields to show in the REST API', 'rox-dynamic-cpt-fields-engine' ); ?></strong><br />
				<?php esc_html_e( 'The "Show in REST API" option of a field now works. It was on for the fields below, so the update turned it off to keep their values private. Turn it on for the fields you want to share.', 'rox-dynamic-cpt-fields-engine' ); ?>
			</p>
			<ul class="ul-disc">
				<?php
				foreach ( $switched_off as $id => $labels ) :
					$config = $repository->get( (int) $id );
					if ( null === $config ) {
						continue;
					}
					$page = self::PAGES[ $config['config_type'] ] ?? self::PAGES['field_group'];
					?>
					<li>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . AdminMenu::MENU_SLUG . '-' . $page . '#/' . $page . '/' . $id ) ); ?>"><?php echo esc_html( $config['title'] ); ?></a>:
						<?php echo esc_html( implode( ', ', $labels ) ); ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::CLOSE ); ?>" />
				<?php wp_nonce_field( self::CLOSE ); ?>
				<p><button type="submit" class="button"><?php esc_html_e( 'OK, got it', 'rox-dynamic-cpt-fields-engine' ); ?></button></p>
			</form>
		</div>
		<?php
	}

	/**
	 * Close the notice for good.
	 *
	 * @return void
	 */
	public static function close(): void {
		check_admin_referer( self::CLOSE );

		if ( current_user_can( 'manage_options' ) ) {
			MetaRegistration::forget_switched_off();
		}

		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url() );
		exit;
	}
}
