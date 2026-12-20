<?php
defined( 'ABSPATH' ) || exit;

/**
 * Registers the frontend dashboard route (default /business/) independent of the theme.
 */
final class ABM_Router {

	const QUERY_VAR   = 'abm_dashboard';
	const HASH_OPTION = 'abm_rewrite_hash';
	const RULE_SET    = '1'; // Bump when the rewrite rule format changes.

	private static $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public static function slug(): string {
		$slug = sanitize_title( (string) apply_filters( 'abm_route_slug', 'business' ) );
		return '' === $slug ? 'business' : $slug;
	}

	public static function rule_regex(): string {
		return '^' . preg_quote( self::slug(), '#' ) . '(?:/.*)?$';
	}

	public static function current_hash(): string {
		return md5( self::rule_regex() . '|' . self::RULE_SET );
	}

	public function register(): void {
		add_action( 'init', array( __CLASS__, 'add_rules' ), 10 );
		add_action( 'init', array( $this, 'maybe_flush' ), 99 );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'template_redirect', array( $this, 'render' ), 0 );
	}

	public static function add_rules(): void {
		add_rewrite_rule( self::rule_regex(), 'index.php?' . self::QUERY_VAR . '=1', 'top' );
	}

	public function query_vars( array $vars ): array {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	/** Flush once whenever the rule definition (slug/format) changed or was never stored. */
	public function maybe_flush(): void {
		if ( get_option( self::HASH_OPTION ) !== self::current_hash() ) {
			flush_rewrite_rules( false );
			update_option( self::HASH_OPTION, self::current_hash(), false );
		}
	}

	/** Called when WooCommerce is missing: remove the stored route so /business/ is not left half-working. */
	public static function cleanup(): void {
		if ( false !== get_option( self::HASH_OPTION ) ) {
			delete_option( self::HASH_OPTION );
			flush_rewrite_rules( false );
		}
	}

	public function render(): void {
		if ( ! get_query_var( self::QUERY_VAR ) ) {
			return;
		}
		ABM_Auth::dispatch(); // Always exits.
		exit;
	}

	/** First path segment after the dashboard slug: '' (home), 'login', 'logout', or a view name. */
	public static function route_path(): string {
		global $wp;
		$request = trim( (string) ( $wp->request ?? '' ), '/' );
		$slug    = self::slug();
		if ( 0 !== strpos( $request . '/', $slug . '/' ) ) {
			return '';
		}
		$rest = trim( substr( $request, strlen( $slug ) ), '/' );
		return '' === $rest ? '' : strtolower( (string) strtok( $rest, '/' ) );
	}

	/** All path segments after the dashboard slug, lowercased: /business/orders/12/ -> ['orders','12']. */
	public static function route_segments(): array {
		global $wp;
		$request = trim( (string) ( $wp->request ?? '' ), '/' );
		$slug    = self::slug();
		if ( 0 !== strpos( $request . '/', $slug . '/' ) ) {
			return array();
		}
		$rest = trim( substr( $request, strlen( $slug ) ), '/' );
		return '' === $rest ? array() : array_map( 'strtolower', explode( '/', $rest ) );
	}

	public static function send_headers( int $status ): void {
		status_header( $status );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'X-Frame-Options: DENY' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: same-origin' );
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
	}
}
