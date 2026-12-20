<?php
defined( 'ABSPATH' ) || exit;

/**
 * Frontend login/logout and route protection for the dashboard.
 * Routes: /business/login (public), /business/logout (POST), everything else requires login + access capability.
 */
final class ABM_Auth {

	const MAX_USER_FAILS = 5;
	const MAX_IP_FAILS   = 20;
	const LOCK_WINDOW    = 900;

	public static function dispatch(): void {
		ABM_I18n::activate_dashboard_language();

		$route  = ABM_Router::route_path();
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

		if ( 'login' === $route ) {
			self::login_route( $method );
		}
		if ( 'logout' === $route ) {
			self::logout_route( $method );
		}

		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			ABM_Router::send_headers( 405 );
			header( 'Allow: GET, HEAD' );
			exit;
		}
		if ( ! is_user_logged_in() ) {
			nocache_headers();
			wp_safe_redirect( ABM_Access::login_url( self::current_request_path() ) );
			exit;
		}
		if ( ! current_user_can( ABM_Access::CAP_ACCESS ) ) {
			self::render( 'no-access', array(), 403 );
		}
		if ( 'invoice' === $route ) {
			if ( ! ABM_Access::can( 'view', 'orders' ) ) {
				self::render( 'no-access', array(), 403 );
			}
			$segments = ABM_Router::route_segments();
			ABM_Invoice::render( isset( $segments[1] ) ? $segments[1] : '' );
		}
		self::render( 'shell', self::shell_data(), 200 );
	}

	/** Simple message page (used for not-found). Exits. */
	public static function message( string $title, string $link_text, string $link_url, int $status ): void {
		self::render( 'message', array( 'title' => $title, 'link_text' => $link_text, 'link_url' => $link_url ), $status );
	}

	private static function current_request_path(): string {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		return ABM_Access::safe_redirect_path( is_string( $uri ) ? $uri : '' );
	}

	private static function shell_data(): array {
		$user    = wp_get_current_user();
		$labels  = ABM_Access::module_labels();
		$modules = array();
		foreach ( ABM_Access::viewable_modules() as $slug ) {
			$modules[ $slug ] = $labels[ $slug ];
		}
		$config = ABM_UI::config( $modules );
		$route  = ABM_Router::route_path();
		$route  = '' === $route ? 'overview' : $route;

		return array(
			'user_name'   => $user->display_name,
			'role_label'  => ABM_Roles::label_for_user( $user ),
			'modules'     => $modules,
			'icons'       => ABM_UI::icons(),
			'route'       => $route,
			'rest_url'    => $config['rest'],
			'rest_nonce'  => $config['nonce'],
			'strings'     => $config['strings'],
			'config_json' => ABM_UI::config_json( $config ),
		);
	}

	/* ---------- login ---------- */

	private static function login_route( string $method ): void {
		if ( is_user_logged_in() ) {
			if ( current_user_can( ABM_Access::CAP_ACCESS ) ) {
				nocache_headers();
				$target = isset( $_GET['redirect_to'] ) ? wp_unslash( $_GET['redirect_to'] ) : '';
				wp_safe_redirect( ABM_Access::redirect_url( $target ) );
				exit;
			}
			self::render( 'no-access', array(), 403 );
		}

		if ( 'POST' === $method ) {
			self::handle_login_post();
		}
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			ABM_Router::send_headers( 405 );
			header( 'Allow: GET, HEAD, POST' );
			exit;
		}

		$raw = isset( $_GET['redirect_to'] ) ? wp_unslash( $_GET['redirect_to'] ) : '';
		self::render( 'login', array( 'error' => '', 'redirect_to' => ABM_Access::safe_redirect_path( $raw ), 'username' => '' ), 200 );
	}

	private static function handle_login_post(): void {
		$redirect_raw = isset( $_POST['redirect_to'] ) ? wp_unslash( $_POST['redirect_to'] ) : '';
		$redirect     = ABM_Access::safe_redirect_path( $redirect_raw );
		$username     = isset( $_POST['log'] ) && is_string( $_POST['log'] ) ? trim( substr( wp_unslash( $_POST['log'] ), 0, 100 ) ) : '';
		$password     = isset( $_POST['pwd'] ) && is_string( $_POST['pwd'] ) ? substr( wp_unslash( $_POST['pwd'] ), 0, 1000 ) : '';
		$remember     = ! empty( $_POST['rememberme'] );
		$base         = array( 'redirect_to' => $redirect, 'username' => $username );

		$nonce = isset( $_POST['_abm_nonce'] ) && is_string( $_POST['_abm_nonce'] ) ? $_POST['_abm_nonce'] : '';
		if ( ! wp_verify_nonce( $nonce, 'abm_login' ) ) {
			self::render( 'login', $base + array( 'error' => __( 'Your session expired. Please try again.', 'shohozdashboard' ) ), 403 );
		}

		if ( self::is_locked( $username ) ) {
			self::render( 'login', $base + array( 'error' => __( 'Too many failed attempts. Please try again in 15 minutes.', 'shohozdashboard' ) ), 429 );
		}

		if ( '' === $username || '' === $password ) {
			self::record_failure( $username );
			self::render( 'login', $base + array( 'error' => __( 'Invalid username or password.', 'shohozdashboard' ) ), 200 );
		}

		$user = wp_signon(
			array(
				'user_login'    => $username,
				'user_password' => $password,
				'remember'      => $remember,
			),
			is_ssl()
		);

		if ( is_wp_error( $user ) ) {
			self::record_failure( $username );
			// Same message for unknown user and wrong password: no account enumeration.
			self::render( 'login', $base + array( 'error' => __( 'Invalid username or password.', 'shohozdashboard' ) ), 200 );
		}

		if ( ! user_can( $user, ABM_Access::CAP_ACCESS ) ) {
			wp_logout(); // Valid WordPress account but not a dashboard user: end the session again.
			self::render( 'login', $base + array( 'error' => __( 'This account does not have access to the business dashboard.', 'shohozdashboard' ) ), 403 );
		}

		self::clear_failures( $username );
		nocache_headers();
		wp_safe_redirect( ABM_Access::redirect_url( $redirect ) );
		exit;
	}

	/* ---------- logout (POST + nonce only, so it cannot be triggered by a link) ---------- */

	private static function logout_route( string $method ): void {
		nocache_headers();
		if ( 'POST' === $method && is_user_logged_in() ) {
			$nonce = isset( $_POST['_abm_nonce'] ) && is_string( $_POST['_abm_nonce'] ) ? $_POST['_abm_nonce'] : '';
			if ( wp_verify_nonce( $nonce, 'abm_logout' ) ) {
				wp_logout();
				wp_safe_redirect( ABM_Access::login_url() );
				exit;
			}
		}
		wp_safe_redirect( ABM_Access::dashboard_url() );
		exit;
	}

	/* ---------- brute-force throttle (per username and per IP) ---------- */

	private static function keys( string $username ): array {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? filter_var( wp_unslash( $_SERVER['REMOTE_ADDR'] ), FILTER_VALIDATE_IP ) : false;
		// Behind a proxy/CDN REMOTE_ADDR may be the proxy: sites can map the real client IP via this filter.
		$ip = apply_filters( 'abm_client_ip', $ip );
		return array(
			'user' => 'abm_lf_u_' . md5( strtolower( $username ) ),
			'ip'   => 'abm_lf_i_' . md5( $ip ? $ip : 'unknown' ),
		);
	}

	private static function is_locked( string $username ): bool {
		$k = self::keys( $username );
		return (int) get_transient( $k['user'] ) >= self::MAX_USER_FAILS || (int) get_transient( $k['ip'] ) >= self::MAX_IP_FAILS;
	}

	private static function record_failure( string $username ): void {
		foreach ( self::keys( $username ) as $key ) {
			set_transient( $key, (int) get_transient( $key ) + 1, self::LOCK_WINDOW );
		}
	}

	private static function clear_failures( string $username ): void {
		$k = self::keys( $username );
		delete_transient( $k['user'] );
	}

	/* ---------- rendering ---------- */

	private static function render( string $template, array $abm, int $status ): void {
		ABM_Router::send_headers( $status );
		$abm['lang'] = ABM_I18n::html_lang();
		include ABM_PATH . 'templates/' . $template . '.php';
		exit;
	}
}
