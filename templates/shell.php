<?php
defined( 'ABSPATH' ) || exit;
$abm_labels = $abm['modules'];
$abm_title  = isset( $abm_labels[ $abm['route'] ] ) ? $abm_labels[ $abm['route'] ] : $abm['strings']['brand'];
$abm_ver    = rawurlencode( ABM_VERSION );
?><!DOCTYPE html>
<html lang="<?php echo esc_attr( $abm['lang'] ); ?>">
<head>
<meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="<?php echo esc_attr( ABM_Settings::colors()['color_primary'] ); ?>">
<title><?php echo esc_html( $abm_title . ' — ' . $abm['strings']['brand'] ); ?></title>
<link rel="stylesheet" href="<?php echo esc_url( ABM_URL . 'assets/css/app.css?ver=' . $abm_ver ); ?>">
<style id="abm-theme"><?php echo ABM_UI::theme_css(); // phpcs:ignore WordPress.Security.EscapeOutput -- validated hex values only. ?></style>
</head>
<body class="abm-app">
<div class="abm-shell" id="abm-root" data-rest-url="<?php echo esc_url( $abm['rest_url'] ); ?>" data-rest-nonce="<?php echo esc_attr( $abm['rest_nonce'] ); ?>">

<aside class="abm-sidebar" id="abm-sidebar" aria-label="<?php echo esc_attr__( 'Main navigation', 'shohozdashboard' ); ?>">
	<div class="abm-brand">
		<?php echo ABM_UI::brand_mark(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>
		<span class="abm-brand-name"><?php echo esc_html( $abm['strings']['brand'] ); ?></span>
	</div>
	<nav>
		<ul class="abm-nav">
		<?php foreach ( $abm_labels as $slug => $label ) : ?>
			<li>
				<a href="<?php echo esc_url( 'overview' === $slug ? ABM_Access::dashboard_url() : ABM_Access::dashboard_url( $slug . '/' ) ); ?>" data-route="<?php echo esc_attr( $slug ); ?>" data-module="<?php echo esc_attr( $slug ); ?>"<?php echo $slug === $abm['route'] ? ' aria-current="page"' : ''; ?>>
					<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?php echo $abm['icons'][ $slug ]; // phpcs:ignore WordPress.Security.EscapeOutput -- static markup from ABM_UI::icons(). ?></svg>
					<span><?php echo esc_html( $label ); ?></span>
				</a>
			</li>
		<?php endforeach; ?>
		</ul>
	</nav>
</aside>
<div class="abm-overlay" id="abm-overlay" hidden></div>

<div class="abm-main">
	<header class="abm-topbar">
		<button type="button" class="abm-menu-btn" id="abm-menu" aria-controls="abm-sidebar" aria-expanded="false" aria-label="<?php echo esc_attr__( 'Open menu', 'shohozdashboard' ); ?>" data-open-label="<?php echo esc_attr__( 'Open menu', 'shohozdashboard' ); ?>" data-close-label="<?php echo esc_attr__( 'Close menu', 'shohozdashboard' ); ?>">
			<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
		</button>
		<h1 class="abm-title" id="abm-title"><?php echo esc_html( $abm_title ); ?></h1>
		<?php $abm_to_bn = ! ABM_I18n::is_bangla(); ?>
		<button type="button" class="abm-btn ghost abm-lang" id="abm-lang" data-lang="<?php echo $abm_to_bn ? 'bn' : 'en'; ?>" lang="<?php echo $abm_to_bn ? 'bn' : 'en'; ?>" aria-label="<?php echo esc_attr__( 'Change language', 'shohozdashboard' ); ?>"><?php echo $abm_to_bn ? 'বাংলা' : 'English'; ?></button>
		<div class="abm-user">
			<div class="abm-user-text">
				<span class="abm-user-name"><?php echo esc_html( $abm['user_name'] ); ?></span>
				<span class="abm-role"><?php echo esc_html( $abm['role_label'] ); ?></span>
			</div>
			<form method="post" action="<?php echo esc_url( ABM_Access::dashboard_url( 'logout/' ) ); ?>">
				<?php wp_nonce_field( 'abm_logout', '_abm_nonce', false ); ?>
				<button type="submit" class="abm-btn ghost"><?php echo esc_html__( 'Sign out', 'shohozdashboard' ); ?></button>
			</form>
		</div>
	</header>
	<main class="abm-view" id="abm-view" tabindex="-1">
		<noscript><p class="abm-note"><?php echo esc_html__( 'JavaScript is required to use the dashboard.', 'shohozdashboard' ); ?></p></noscript>
	</main>
</div>
</div>
<script type="application/json" id="abm-config"><?php echo $abm['config_json']; // phpcs:ignore WordPress.Security.EscapeOutput -- encoded with JSON_HEX_* flags. ?></script>
<script src="<?php echo esc_url( ABM_URL . 'assets/js/app.js?ver=' . $abm_ver ); ?>" defer></script>
<script src="<?php echo esc_url( ABM_URL . 'assets/js/orders.js?ver=' . $abm_ver ); ?>" defer></script>
<script src="<?php echo esc_url( ABM_URL . 'assets/js/products.js?ver=' . $abm_ver ); ?>" defer></script>
</body>
</html>
