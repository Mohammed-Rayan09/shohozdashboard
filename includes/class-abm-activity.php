<?php
defined( 'ABSPATH' ) || exit;

/** Audit trail in the shared {prefix}abm_activity_log table (dates stored in UTC). */
final class ABM_Activity {

	public static function log( string $module, string $action, string $object_type, int $object_id, array $details = array() ): void {
		global $wpdb;
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? filter_var( wp_unslash( $_SERVER['REMOTE_ADDR'] ), FILTER_VALIDATE_IP ) : false;
		$ip = apply_filters( 'abm_client_ip', $ip );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			ABM_DB::table( 'activity_log' ),
			array(
				'created_at'  => gmdate( 'Y-m-d H:i:s' ),
				'user_id'     => get_current_user_id(),
				'module'      => substr( $module, 0, 40 ),
				'action'      => substr( $action, 0, 60 ),
				'object_type' => substr( $object_type, 0, 40 ),
				'object_id'   => $object_id,
				'details'     => wp_json_encode( $details ),
				'ip_address'  => $ip ? substr( (string) $ip, 0, 45 ) : '',
			),
			array( '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%s' )
		);
	}

	/** Newest first. */
	public static function for_object( string $module, string $object_type, int $object_id, int $limit = 30 ): array {
		global $wpdb;
		$table = ABM_DB::table( 'activity_log' );
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT id, created_at, user_id, action, details FROM {$table} WHERE module = %s AND object_type = %s AND object_id = %d ORDER BY id DESC LIMIT %d", $module, $object_type, $object_id, $limit ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
		$out = array();
		foreach ( (array) $rows as $row ) {
			$user  = $row->user_id ? get_userdata( (int) $row->user_id ) : false;
			$out[] = array(
				'id'      => (int) $row->id,
				'created' => (int) strtotime( $row->created_at . ' UTC' ),
				'user'    => $user ? $user->display_name : '',
				'action'  => $row->action,
				'details' => json_decode( (string) $row->details, true ) ?: array(),
			);
		}
		return $out;
	}
}
