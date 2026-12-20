<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'abm_rewrite_hash' );
delete_option( 'abm_db_lock' );

// Business data is kept unless the owner explicitly opted in to deletion.
$abm_settings = get_option( 'abm_settings', array() );
if ( ( is_array( $abm_settings ) && 'yes' === ( $abm_settings['delete_on_uninstall'] ?? 'no' ) ) || 'yes' === get_option( 'abm_delete_data_on_uninstall', 'no' ) ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}abm_activity_log" );
	delete_option( 'abm_db_version' );
	delete_option( 'abm_db_error' );
	delete_option( 'abm_delete_data_on_uninstall' );
	delete_option( 'abm_roles_version' );
	delete_option( 'abm_language' );
	delete_option( 'abm_settings' );
	delete_metadata( 'user', 0, 'abm_language', '', true );

	foreach ( array( 'abm_owner', 'abm_manager', 'abm_staff' ) as $abm_role ) {
		remove_role( $abm_role );
	}
	foreach ( wp_roles()->role_objects as $abm_role_obj ) {
		foreach ( array_keys( $abm_role_obj->capabilities ) as $abm_cap ) {
			if ( 0 === strpos( $abm_cap, 'abm_' ) ) {
				$abm_role_obj->remove_cap( $abm_cap );
			}
		}
	}
}
