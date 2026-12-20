<?php
defined( 'ABSPATH' ) || exit;

/**
 * Business roles and their capabilities. Roles hold only "read" plus abm_* caps,
 * so they cannot reach WooCommerce or WordPress admin features.
 * Administrators receive every abm_* capability.
 */
final class ABM_Roles {

	const VERSION = '1'; // Bump when the matrix changes so it re-syncs.
	const OPTION  = 'abm_roles_version';

	public static function label( string $role ): string {
		switch ( $role ) {
			case 'abm_owner':
				return __( 'Business Owner', 'shohozdashboard' );
			case 'abm_manager':
				return __( 'Business Manager', 'shohozdashboard' );
			case 'abm_staff':
				return __( 'Business Staff', 'shohozdashboard' );
		}
		return $role;
	}

	private static function build( array $view, array $manage ): array {
		$caps = array( ABM_Access::CAP_ACCESS );
		foreach ( $view as $m ) {
			$caps[] = ABM_Access::cap( 'view', $m );
		}
		foreach ( $manage as $m ) {
			$caps[] = ABM_Access::cap( 'manage', $m );
		}
		return $caps;
	}

	/** role slug => abm capabilities. */
	public static function matrix(): array {
		return array(
			'abm_owner'   => ABM_Access::all_caps(),
			'abm_manager' => self::build(
				array( 'overview', 'orders', 'products', 'inventory', 'customers', 'delivery', 'finance', 'reports', 'website' ),
				array( 'orders', 'products', 'inventory', 'customers', 'delivery', 'website' )
			),
			'abm_staff'   => self::build(
				array( 'overview', 'orders', 'products', 'inventory', 'customers', 'delivery' ),
				array( 'orders', 'delivery' )
			),
		);
	}

	public static function role_names(): array {
		return array_keys( self::matrix() );
	}

	public static function sync(): void {
		foreach ( self::matrix() as $slug => $caps ) {
			$role = get_role( $slug );
			if ( ! $role ) {
				$names = array(
					'abm_owner'   => 'Business Owner',
					'abm_manager' => 'Business Manager',
					'abm_staff'   => 'Business Staff',
				);
				$role  = add_role( $slug, $names[ $slug ], array( 'read' => true ) );
			}
			if ( ! $role ) {
				continue;
			}
			foreach ( array_keys( $role->capabilities ) as $cap ) {
				if ( 0 === strpos( $cap, 'abm_' ) && ! in_array( $cap, $caps, true ) ) {
					$role->remove_cap( $cap );
				}
			}
			foreach ( $caps as $cap ) {
				if ( empty( $role->capabilities[ $cap ] ) ) {
					$role->add_cap( $cap );
				}
			}
		}

		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( ABM_Access::all_caps() as $cap ) {
				if ( empty( $admin->capabilities[ $cap ] ) ) {
					$admin->add_cap( $cap );
				}
			}
		}
		update_option( self::OPTION, self::VERSION, false );
	}

	public static function maybe_sync(): void {
		if ( get_option( self::OPTION ) !== self::VERSION ) {
			self::sync();
		}
	}

	/** Human label for the user's main business role (falls back to the WordPress role name). */
	public static function label_for_user( WP_User $user ): string {
		foreach ( self::role_names() as $slug ) {
			if ( in_array( $slug, (array) $user->roles, true ) ) {
				return self::label( $slug );
			}
		}
		$first = reset( $user->roles );
		return $first ? translate_user_role( wp_roles()->roles[ $first ]['name'] ?? $first ) : '';
	}
}
