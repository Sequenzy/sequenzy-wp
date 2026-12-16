<?php
/**
 * Uninstall handler for Sequenzy.
 *
 * Removes all options created by the plugin when uninstalled via WordPress.
 *
 * @package Sequenzy
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Delete plugin options for the current site.
 */
function sequenzy_uninstall_delete_site_options() {
	delete_option( 'sequenzy_settings' );
	delete_transient( 'sequenzy_test_email_notice' );
}

if ( is_multisite() ) {
	$sequenzy_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $sequenzy_site_ids as $sequenzy_site_id ) {
		switch_to_blog( (int) $sequenzy_site_id );
		sequenzy_uninstall_delete_site_options();
		restore_current_blog();
	}
} else {
	sequenzy_uninstall_delete_site_options();
}
