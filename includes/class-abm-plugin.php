<?php
defined( 'ABSPATH' ) || exit;

/**
 * Main bootstrap: WooCommerce detection, HPOS declaration, migrations, router.
 */
final class ABM_Plugin {

	private static $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function boot(): void {
		add_action( 'before_woocommerce_init', array( $this, 'declare_hpos_compatibility' ) );
		add_action( 'init', array( $this, 'load_textdomain' ), 1 );
		add_action( 'plugins_loaded', array( $this, 'init' ), 20 );
	}

	public static function woocommerce_active(): bool {
		return class_exists( 'WooCommerce' ) && defined( 'WC_VERSION' );
	}

	public function declare_hpos_compatibility(): void {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', ABM_FILE, true );
		}
	}

	public function load_textdomain(): void {
		load_plugin_textdomain( 'shohozdashboard', false, dirname( plugin_basename( ABM_FILE ) ) . '/languages' );
	}

	public function init(): void {
		ABM_Settings::maybe_migrate();
		ABM_Admin::register();

		// Own tables do not depend on WooCommerce, so migrations always run.
		ABM_DB::maybe_migrate();

		add_action( 'admin_notices', array( $this, 'admin_notices' ) );
		add_action( 'init', array( 'ABM_Roles', 'maybe_sync' ), 5 );

		if ( ! self::woocommerce_active() ) {
			// No routes or modules without WooCommerce; drop a previously stored route.
			add_action( 'init', array( 'ABM_Router', 'cleanup' ), 99 );
			return;
		}

		ABM_Access::register();
		ABM_REST::register();
		ABM_Router::instance()->register();
	}

	public function admin_notices(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		if ( ! self::woocommerce_active() ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'ShohozDashboard needs WooCommerce to be installed and active. The dashboard is disabled until then.', 'shohozdashboard' ) . '</p></div>';
		}
		$error = get_option( ABM_DB::ERROR_OPTION );
		if ( $error ) {
			echo '<div class="notice notice-error"><p>' . esc_html(
				sprintf(
					/* translators: %s: error message */
					__( 'ShohozDashboard database update failed: %s', 'shohozdashboard' ),
					is_string( $error ) ? $error : 'unknown'
				)
			) . '</p></div>';
		}
	}
}
