<?php
defined( 'ABSPATH' ) || exit;
include ABM_PATH . 'templates/partials/head.php';
?>
<main class="abm-card">
<?php echo ABM_UI::brand_mark(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>
<h1><?php echo esc_html( ABM_Settings::brand_name() ); ?></h1>
<p class="sub"><?php echo esc_html__( 'Sign in to continue to your business dashboard.', 'shohozdashboard' ); ?></p>
<?php if ( ! empty( $abm['error'] ) ) : ?>
<p class="err" role="alert"><?php echo esc_html( $abm['error'] ); ?></p>
<?php endif; ?>
<form method="post" action="<?php echo esc_url( ABM_Access::dashboard_url( 'login/' ) ); ?>" autocomplete="on">
<?php wp_nonce_field( 'abm_login', '_abm_nonce', false ); ?>
<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $abm['redirect_to'] ); ?>">
<label for="abm-log"><?php echo esc_html__( 'Username or email', 'shohozdashboard' ); ?></label>
<input type="text" id="abm-log" name="log" value="<?php echo esc_attr( $abm['username'] ); ?>" autocomplete="username" autocapitalize="none" required>
<label for="abm-pwd"><?php echo esc_html__( 'Password', 'shohozdashboard' ); ?></label>
<input type="password" id="abm-pwd" name="pwd" autocomplete="current-password" required>
<div class="check"><input type="checkbox" id="abm-rem" name="rememberme" value="1"><label for="abm-rem" style="margin:0;font-weight:400"><?php echo esc_html__( 'Keep me signed in', 'shohozdashboard' ); ?></label></div>
<button type="submit" class="full"><?php echo esc_html__( 'Sign in', 'shohozdashboard' ); ?></button>
</form>
</main>
<?php include ABM_PATH . 'templates/partials/foot.php'; ?>
