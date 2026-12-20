<?php
defined( 'ABSPATH' ) || exit;
include ABM_PATH . 'templates/partials/head.php';
?>
<main class="abm-card">
<h1><?php echo esc_html( $abm['title'] ); ?></h1>
<?php if ( ! empty( $abm['link_url'] ) ) : ?>
<p class="sub"><a href="<?php echo esc_url( $abm['link_url'] ); ?>"><?php echo esc_html( $abm['link_text'] ); ?></a></p>
<?php endif; ?>
</main>
<?php include ABM_PATH . 'templates/partials/foot.php'; ?>
