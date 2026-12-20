<?php
defined( 'ABSPATH' ) || exit;

/**
 * Database installer with versioned, ordered migrations.
 * To add a migration: add 'x.y.z' => 'method' to migrations(), add the method,
 * and bump ABM_DB_VERSION. A migration returns true or a WP_Error.
 */
final class ABM_DB {

	const VERSION_OPTION = 'abm_db_version';
	const ERROR_OPTION   = 'abm_db_error';
	const LOCK_OPTION    = 'abm_db_lock';
	const LOCK_TTL       = 300;

	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'abm_' . $name;
	}

	/** Ordered map of version => method. */
	private static function migrations(): array {
		return array(
			'1.0.0' => 'migrate_1_0_0',
		);
	}

	public static function installed_version(): string {
		return (string) get_option( self::VERSION_OPTION, '0' );
	}

	/** Run pending migrations. Returns true when up to date, false on failure or lock. */
	public static function maybe_migrate(): bool {
		if ( version_compare( self::installed_version(), ABM_DB_VERSION, '>=' ) ) {
			return true;
		}
		if ( ! self::acquire_lock() ) {
			return false;
		}

		$ok = true;
		foreach ( self::migrations() as $version => $method ) {
			if ( version_compare( self::installed_version(), $version, '>=' ) ) {
				continue;
			}
			$result = self::$method();
			if ( true !== $result ) {
				$message = is_wp_error( $result ) ? $result->get_error_message() : 'migration ' . $version . ' failed';
				update_option( self::ERROR_OPTION, $message, false );
				$ok = false;
				break;
			}
			update_option( self::VERSION_OPTION, $version, false );
		}
		if ( $ok ) {
			delete_option( self::ERROR_OPTION );
		}

		delete_option( self::LOCK_OPTION );
		return $ok;
	}

	private static function acquire_lock(): bool {
		// add_option is atomic: it fails if the row already exists.
		if ( add_option( self::LOCK_OPTION, time(), '', false ) ) {
			return true;
		}
		$started = (int) get_option( self::LOCK_OPTION, 0 );
		if ( $started && ( time() - $started ) > self::LOCK_TTL ) {
			delete_option( self::LOCK_OPTION );
			return add_option( self::LOCK_OPTION, time(), '', false );
		}
		return false;
	}

	/** 1.0.0: shared activity log used by all modules. Dates stored in UTC. */
	private static function migrate_1_0_0() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table( 'activity_log' );
		$collate = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  module varchar(40) NOT NULL DEFAULT '',
  action varchar(60) NOT NULL DEFAULT '',
  object_type varchar(40) NOT NULL DEFAULT '',
  object_id bigint(20) unsigned NOT NULL DEFAULT 0,
  details longtext NULL,
  ip_address varchar(45) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY created_at (created_at),
  KEY user_id (user_id),
  KEY module_action (module,action),
  KEY object_ref (object_type,object_id)
) {$collate};"
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return new WP_Error( 'abm_table_missing', 'Could not create table ' . $table );
		}
		return true;
	}

	/** Names of all custom tables (used by uninstall). */
	public static function all_tables(): array {
		return array( self::table( 'activity_log' ) );
	}
}
