<?php
defined( 'ABSPATH' ) || exit;

/** Deactivation removes the route only. Tables, options and data are kept. */
final class ABM_Deactivator {

	public static function deactivate(): void {
		add_filter(
			'rewrite_rules_array',
			static function ( $rules ) {
				unset( $rules[ ABM_Router::rule_regex() ] );
				return $rules;
			}
		);
		flush_rewrite_rules( false );
		delete_option( ABM_Router::HASH_OPTION );
		delete_option( ABM_DB::LOCK_OPTION );
	}
}
