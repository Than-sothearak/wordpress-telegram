<?php
/**
 * MetForm uninstall routine.
 *
 * Runs only when the plugin is deleted from the Plugins screen.
 *
 * Always removed: MetForm's own settings, internal state and cached data
 * (options and transients prefixed `metform_`, `metform-`, `__mf_`, plus a
 * few legacy `mf_` keys that only MetForm uses).
 *
 * Removed only when the site owner opted in: forms, entries (posts of the
 * `metform-form` / `metform-entry` post types and their meta) and uploaded
 * entry files in `wp-content/uploads/metform-uploads`. To opt in, either
 * enable the `mf_delete_data_on_uninstall` key in MetForm's settings, or
 * define `METFORM_REMOVE_ALL_DATA` as true in wp-config.php.
 *
 * Options shared with other Wpmet plugins (`wpmet_*`) are left untouched.
 *
 * @package MetForm
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Whether the site owner asked for forms and entries to be deleted too.
 *
 * @return bool
 */
function metform_uninstall_should_remove_content() {
	if ( defined( 'METFORM_REMOVE_ALL_DATA' ) && true === METFORM_REMOVE_ALL_DATA ) {
		return true;
	}

	$settings = get_option( 'metform_option__settings', [] );

	return is_array( $settings )
		&& ! empty( $settings['mf_delete_data_on_uninstall'] )
		&& in_array( (string) $settings['mf_delete_data_on_uninstall'], [ '1', 'yes', 'on', 'true' ], true );
}

/**
 * Deletes all posts (and their meta, via wp_delete_post) of a post type.
 *
 * @param string $post_type Post type name.
 */
function metform_uninstall_delete_posts( $post_type ) {
	do {
		$ids = get_posts(
			[
				'post_type'        => $post_type,
				'post_status'      => 'any',
				'numberposts'      => 200,
				'fields'           => 'ids',
				'suppress_filters' => true,
			]
		);

		foreach ( $ids as $id ) {
			wp_delete_post( $id, true );
		}
	} while ( ! empty( $ids ) );
}

/**
 * Removes MetForm data for the current site.
 */
function metform_uninstall_site() {
	global $wpdb;

	// Must be read before the settings option itself is deleted below.
	$remove_content = metform_uninstall_should_remove_content();

	if ( $remove_content ) {
		metform_uninstall_delete_posts( 'metform-entry' );
		metform_uninstall_delete_posts( 'metform-form' );

		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['basedir'] ) ) {
			$dir = trailingslashit( $uploads['basedir'] ) . 'metform-uploads';
			if ( is_dir( $dir ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
				if ( WP_Filesystem() ) {
					global $wp_filesystem;
					$wp_filesystem->delete( $dir, true );
				}
			}
		}
	}

	// Options with MetForm-only prefixes (also covers transients stored as options).
	$like_patterns = [
		$wpdb->esc_like( 'metform_' ) . '%',
		$wpdb->esc_like( 'metform-' ) . '%',
		$wpdb->esc_like( '__mf_' ) . '%',
		$wpdb->esc_like( '_transient_metform_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_metform_' ) . '%',
		$wpdb->esc_like( '_transient_metform-' ) . '%',
		$wpdb->esc_like( '_transient_timeout_metform-' ) . '%',
		$wpdb->esc_like( '_transient_mf_icon_rest_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_mf_icon_rest_' ) . '%',
		// Per-form integration settings written by MetForm.
		$wpdb->esc_like( 'mf_hubspot_form_' ) . '%',
		$wpdb->esc_like( 'mf_mailster_form_data_' ) . '%',
		$wpdb->esc_like( 'mf_mailerlite_field_mapping_' ) . '%',
		$wpdb->esc_like( 'mf_aweber_form_data_' ) . '%',
		$wpdb->esc_like( 'mf_post_submission_' ) . '%',
		$wpdb->esc_like( 'mf_auth_reg_settings_' ) . '%',
		$wpdb->esc_like( 'mf_auth_login_settings_' ) . '%',
	];

	// Options owned by MetForm Pro (licence, package info). Pro may still be
	// installed and is responsible for its own cleanup, so they are kept.
	// Package info now lives in 'metform_pro_package_info' ('__mf_package_info__' is legacy).
	$pro_owned_like = $wpdb->esc_like( 'metform_pro_' ) . '%';

	foreach ( $like_patterns as $pattern ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name NOT LIKE %s AND option_name NOT IN ( %s, %s, %s )",
				$pattern,
				$pro_owned_like,
				'__mf_license_key__',
				'__mf_oppai__',
				'__mf_package_info__'
			)
		);
	}

	// Individual MetForm options and transients without one of the prefixes above.
	$options = [
		'met_form_onboard_status',
		'mf_helpscout_mailboxes',
		'mf_helpscout_access_token',
		'mf_hubspot_saved_forms',
		'mf_layout_client_key',
		'mf_dropbox_access_token',
		// Legacy name; now 'metform_google_access_token' (covered by the 'metform_' pattern).
		'wf_google_access_token',
	];
	foreach ( $options as $option ) {
		delete_option( $option );
	}

	$transients = [
		'mf_hubsopt_token_transient',
		'mf_aweber_token_transient',
		'mf_dropbox_token',
		'mf_google_sheet_token',
	];
	foreach ( $transients as $transient ) {
		delete_transient( $transient );
	}
}

if ( is_multisite() ) {
	$metform_site_ids = get_sites(
		[
			'fields' => 'ids',
			'number' => 0,
		]
	);
	foreach ( $metform_site_ids as $metform_site_id ) {
		switch_to_blog( $metform_site_id );
		metform_uninstall_site();
		restore_current_blog();
	}
} else {
	metform_uninstall_site();
}
