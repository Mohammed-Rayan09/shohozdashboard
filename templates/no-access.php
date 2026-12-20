<?php
defined( 'ABSPATH' ) || exit;
include ABM_PATH . 'templates/partials/head.php';
?>
<main class="abm-card">
<h1><?php echo esc_html__( 'Access denied', 'shohozdashboard' ); ?></h1>
<p class="sub"><?php echo esc_html__( 'This account does not have access to the business dashboard.', 'shohozdashboard' ); ?></p>
<form method="post" action="<?php echo esc_url( ABM_Access::dashboard_url( 'logout/' ) ); ?>">
<?php wp_nonce_field( 'abm_logout', '_abm_nonce', false ); ?>
<button type="submit" class="ghost"><?php echo esc_html__( 'Sign out', 'shohozdashboard' ); ?></button>
</form>
</main>
<?php include ABM_PATH . 'templates/partials/foot.php'; ?>
