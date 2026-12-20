<?php
defined( 'ABSPATH' ) || exit;

final class ABM_Activator {

	public static function activate( $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			wp_die(
				esc_html__( 'ShohozDashboard supports single-site activation only. Activate it on each site separately.', 'shohozdashboard' ),
				'',
				array( 'back_link' => true )
			);
		}

		// Failure is recorded in ABM_DB::ERROR_OPTION and shown as an admin notice.
		ABM_Settings::maybe_migrate();
		ABM_DB::maybe_migrate();
		ABM_Roles::sync();

		if ( ABM_Plugin::woocommerce_active() ) {
			ABM_Router::add_rules();
			flush_rewrite_rules( false );
			update_option( ABM_Router::HASH_OPTION, ABM_Router::current_hash(), false );
		}
	}
}
