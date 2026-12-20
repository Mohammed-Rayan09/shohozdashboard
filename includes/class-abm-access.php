<?php
defined( 'ABSPATH' ) || exit;

/**
 * Capability helpers, dashboard URLs, redirect validation and wp-admin separation.
 */
final class ABM_Access {

	const CAP_ACCESS = 'abm_access_dashboard';

	/** Modules that have a "manage" capability. Overview and reports are view-only. */
	const MANAGEABLE = array( 'orders', 'products', 'inventory', 'customers', 'delivery', 'finance', 'staff', 'website', 'settings' );

	public static function module_slugs(): array {
		return array( 'overview', 'orders', 'products', 'inventory', 'customers', 'delivery', 'finance', 'reports', 'staff', 'website', 'settings' );
	}

	/** Translated module labels (call after the dashboard language is loaded). */
	public static function module_labels(): array {
		return array(
			'overview'  => __( 'Overview', 'shohozdashboard' ),
			'orders'    => __( 'Orders', 'shohozdashboard' ),
			'products'  => __( 'Products', 'shohozdashboard' ),
			'inventory' => __( 'Inventory', 'shohozdashboard' ),
			'customers' => __( 'Customers', 'shohozdashboard' ),
			'delivery'  => __( 'Delivery & Courier', 'shohozdashboard' ),
			'finance'   => __( 'Finance & Accounts', 'shohozdashboard' ),
			'reports'   => __( 'Reports & Analytics', 'shohozdashboard' ),
			'staff'     => __( 'Staff & Permissions', 'shohozdashboard' ),
			'website'   => __( 'Website Management', 'shohozdashboard' ),
			'settings'  => __( 'Settings', 'shohozdashboard' ),
		);
	}

	public static function cap( string $action, string $module ): string {
		return 'abm_' . $action . '_' . $module;
	}

	/** Every capability this plugin defines. */
	public static function all_caps(): array {
		$caps = array( self::CAP_ACCESS );
		foreach ( self::module_slugs() as $module ) {
			$caps[] = self::cap( 'view', $module );
			if ( in_array( $module, self::MANAGEABLE, true ) ) {
				$caps[] = self::cap( 'manage', $module );
			}
		}
		return $caps;
	}

	/** $action is 'view' or 'manage'. Always requires dashboard access too. */
	public static function can( string $action, string $module, ?int $user_id = null ): bool {
		if ( ! in_array( $action, array( 'view', 'manage' ), true ) || ! in_array( $module, self::module_slugs(), true ) ) {
			return false;
		}
		$cap = self::cap( $action, $module );
		if ( null === $user_id ) {
			return current_user_can( self::CAP_ACCESS ) && current_user_can( $cap );
		}
		return user_can( $user_id, self::CAP_ACCESS ) && user_can( $user_id, $cap );
	}

	/** Slugs of modules the current user may view. */
	public static function viewable_modules(): array {
		return array_values(
			array_filter(
				self::module_slugs(),
				static function ( $m ) {
					return self::can( 'view', $m );
				}
			)
		);
	}

	/* ---------- URLs and redirects ---------- */

	public static function dashboard_url( string $path = '' ): string {
		return home_url( '/' . ABM_Router::slug() . '/' . ltrim( $path, '/' ) );
	}

	public static function login_url( string $redirect_path = '' ): string {
		$url = self::dashboard_url( 'login/' );
		if ( '' !== $redirect_path ) {
			$url = add_query_arg( 'redirect_to', rawurlencode( $redirect_path ), $url );
		}
		return $url;
	}

	private static function origin(): string {
		$parts = wp_parse_url( home_url() );
		return $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
	}

	/**
	 * Returns a safe relative path (+query) inside the dashboard, or '' when the input is not acceptable.
	 * Only same-site paths under the dashboard slug are allowed. The login page itself is never a target.
	 */
	public static function safe_redirect_path( $raw ): string {
		if ( ! is_string( $raw ) || '' === $raw || strlen( $raw ) > 500 ) {
			return '';
		}
		$decoded = rawurldecode( $raw );
		foreach ( array( $raw, $decoded ) as $candidate ) {
			if ( preg_match( '/[\x00-\x1f\x7f\\\\]/', $candidate ) || false !== strpos( $candidate, '..' ) ) {
				return '';
			}
		}
		if ( '/' !== $raw[0] || ( isset( $raw[1] ) && '/' === $raw[1] ) ) {
			return '';
		}
		$parts = wp_parse_url( $raw );
		if ( ! is_array( $parts ) || isset( $parts['scheme'] ) || isset( $parts['host'] ) || empty( $parts['path'] ) ) {
			return '';
		}
		$home_path = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		$prefix    = $home_path . '/' . ABM_Router::slug();
		$path      = $parts['path'];
		if ( $path !== $prefix && 0 !== strpos( $path, $prefix . '/' ) ) {
			return '';
		}
		$relative = trim( substr( $path, strlen( $prefix ) ), '/' );
		if ( 'login' === strtolower( strtok( $relative, '/' ) ) ) {
			return '';
		}
		return $path . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
	}

	/** Absolute URL for a validated redirect input, falling back to the dashboard home. */
	public static function redirect_url( $raw ): string {
		$path = self::safe_redirect_path( $raw );
		return '' === $path ? self::dashboard_url() : self::origin() . $path;
	}

	/* ---------- wp-admin separation ---------- */

	/** Dashboard users who are not WordPress back-office users. */
	public static function is_dashboard_only( $user = null ): bool {
		$user = $user ? $user : wp_get_current_user();
		if ( ! $user instanceof WP_User || ! $user->exists() ) {
			return false;
		}
		return user_can( $user, self::CAP_ACCESS )
			&& ! user_can( $user, 'manage_options' )
			&& ! user_can( $user, 'manage_woocommerce' )
			&& ! user_can( $user, 'edit_posts' );
	}

	public static function register(): void {
		add_action( 'admin_init', array( __CLASS__, 'keep_out_of_admin' ), 1 );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 10, 3 );
		add_filter( 'show_admin_bar', array( __CLASS__, 'admin_bar' ) );
	}

	public static function keep_out_of_admin(): void {
		if ( wp_doing_ajax() || wp_doing_cron() || ! self::is_dashboard_only() ) {
			return;
		}
		wp_safe_redirect( self::dashboard_url() );
		exit;
	}

	public static function login_redirect( $redirect_to, $requested, $user ) {
		if ( $user instanceof WP_User && self::is_dashboard_only( $user ) ) {
			return self::dashboard_url();
		}
		return $redirect_to;
	}

	public static function admin_bar( $show ) {
		return self::is_dashboard_only() ? false : $show;
	}
}
