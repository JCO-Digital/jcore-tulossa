<?php
/**
 * Removes everything the plugin stored when it is deleted.
 *
 * @package Jcore\Tulossa
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Deletes the plugin's options on the current site.
 *
 * Names are spelled out rather than read from the classes so this file stands
 * alone, as uninstall.php runs without the plugin loaded. Add every option,
 * transient, table and meta key the plugin creates.
 *
 * @return void
 */
function jcore_tulossa_uninstall_site(): void {
	delete_option( 'jcore_tulossa_settings' );
	delete_option( 'jcore_tulossa_links' );
	delete_option( 'jcore_tulossa_links_used' );
	wp_clear_scheduled_hook( 'jcore_tulossa_launch' );
}

if ( is_multisite() ) {
	$jcore_tulossa_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $jcore_tulossa_site_ids as $jcore_tulossa_site_id ) {
		switch_to_blog( (int) $jcore_tulossa_site_id );
		jcore_tulossa_uninstall_site();
		restore_current_blog();
	}
} else {
	jcore_tulossa_uninstall_site();
}
