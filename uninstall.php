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
	// The coming soon and maintenance pages, with their translations (Polylang).
	$jcore_tulossa_pages = get_option( 'jcore_tulossa_pages', array() );
	foreach ( is_array( $jcore_tulossa_pages ) ? $jcore_tulossa_pages : array() as $jcore_tulossa_page_id ) {
		$jcore_tulossa_page_ids = function_exists( 'pll_get_post_translations' ) ? pll_get_post_translations( (int) $jcore_tulossa_page_id ) : array();
		foreach ( array_unique( array_merge( array( (int) $jcore_tulossa_page_id ), array_map( 'intval', $jcore_tulossa_page_ids ) ) ) as $jcore_tulossa_id ) {
			if ( 'page' === get_post_type( $jcore_tulossa_id ) ) {
				wp_delete_post( $jcore_tulossa_id, true );
			}
		}
	}
	delete_option( 'jcore_tulossa_pages' );
	delete_option( 'jcore_tulossa_settings' );
	delete_option( 'jcore_tulossa_links' );
	delete_option( 'jcore_tulossa_links_used' );
	delete_option( 'jcore_tulossa_mode_seen' );
	wp_clear_scheduled_hook( 'jcore_tulossa_launch' );
	wp_clear_scheduled_hook( 'jcore_tulossa_close' );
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
