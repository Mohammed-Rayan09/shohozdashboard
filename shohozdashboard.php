<?php
/**
 * Plugin Name:       ShohozDashboard
 * Description:       Frontend e-commerce business management dashboard for WooCommerce.
 * Version:           0.8.5
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * Author:            ShohozDashboard
 * License:           GPL-2.0-or-later
 * Text Domain:       shohozdashboard
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'ABM_VERSION', '0.8.5' );
define( 'ABM_DB_VERSION', '1.0.0' );
define( 'ABM_MIN_PHP', '8.0' );
define( 'ABM_FILE', __FILE__ );
define( 'ABM_PATH', plugin_dir_path( __FILE__ ) );
define( 'ABM_URL', plugin_dir_url( __FILE__ ) );

if ( version_compare( PHP_VERSION, ABM_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>' . esc_html(
				sprintf(
					/* translators: %s: minimum PHP version */
					__( 'ShohozDashboard requires PHP %s or higher.', 'shohozdashboard' ),
					ABM_MIN_PHP
				)
			) . '</p></div>';
		}
	);
	return;
}

require_once ABM_PATH . 'includes/class-abm-db.php';
require_once ABM_PATH . 'includes/class-abm-settings.php';
require_once ABM_PATH . 'includes/class-abm-access.php';
require_once ABM_PATH . 'includes/class-abm-roles.php';
require_once ABM_PATH . 'includes/class-abm-i18n.php';
require_once ABM_PATH . 'includes/class-abm-ui.php';
require_once ABM_PATH . 'includes/class-abm-overview.php';
require_once ABM_PATH . 'includes/class-abm-activity.php';
require_once ABM_PATH . 'includes/class-abm-orders.php';
require_once ABM_PATH . 'includes/class-abm-products.php';
require_once ABM_PATH . 'includes/class-abm-invoice.php';
require_once ABM_PATH . 'includes/class-abm-auth.php';
require_once ABM_PATH . 'includes/class-abm-rest.php';
require_once ABM_PATH . 'includes/class-abm-router.php';
require_once ABM_PATH . 'includes/class-abm-activator.php';
require_once ABM_PATH . 'includes/class-abm-deactivator.php';
require_once ABM_PATH . 'includes/class-abm-admin.php';
require_once ABM_PATH . 'includes/class-abm-plugin.php';

register_activation_hook( __FILE__, array( 'ABM_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ABM_Deactivator', 'deactivate' ) );

ABM_Plugin::instance()->boot();
