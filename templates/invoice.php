<?php
defined( 'ABSPATH' ) || exit;
$o   = $abm['o'];
$cur = $o['currency_code'];
$t   = $o['totals'];
$m   = static function ( $n ) use ( $cur ) {
	return esc_html( ABM_Invoice::money( (float) $n, $cur ) );
};
$qty = static function ( $n ) {
	return esc_html( rtrim( rtrim( number_format( (float) $n, 2, '.', '' ), '0' ), '.' ) );
};
$status_label = isset( $abm['statuses'][ $o['status'] ] ) ? $abm['statuses'][ $o['status'] ] : $o['status'];
$colors       = ABM_Settings::colors();
$addr         = static function ( $a ) {
	$out = array_filter( array_merge( array( $a['name'], $a['company'] ), $a['lines'] ) );
	foreach ( $out as $line ) {
		echo '<div>' . esc_html( $line ) . '</div>';
	}
	if ( ! empty( $a['phone'] ) ) {
		echo '<div>' . esc_html( $a['phone'] ) . '</div>';
	}
	if ( ! empty( $a['email'] ) ) {
		echo '<div>' . esc_html( $a['email'] ) . '</div>';
	}
};
?><!DOCTYPE html>
<html lang="<?php echo esc_attr( $abm['lang'] ); ?>">
<head>
<meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( sprintf( /* translators: %s: order number */ __( 'Invoice #%s', 'shohozdashboard' ), $o['number'] ) . ' — ' . ABM_Settings::brand_name() ); ?></title>
<style>
<?php echo ABM_UI::theme_css(); // phpcs:ignore WordPress.Security.EscapeOutput -- validated hex only. ?>

*{box-sizing:border-box}
body{margin:0;background:#eee;color:#1b1b1b;font:14px/1.5 system-ui,-apple-system,"Segoe UI","Nirmala UI","Noto Sans Bengali","Bangla Sangam MN",sans-serif}
.bar{display:flex;gap:10px;justify-content:center;padding:12px;background:var(--p)}
.bar a,.bar button{font:inherit;border:0;border-radius:8px;padding:8px 16px;cursor:pointer;text-decoration:none;background:var(--s);color:var(--p);font-weight:600}
.sheet{max-width:820px;margin:18px auto;background:#fff;padding:36px 40px;box-shadow:0 2px 14px rgba(0,0,0,.12)}
.head{display:flex;justify-content:space-between;gap:20px;border-bottom:3px solid var(--a);padding-bottom:16px;margin-bottom:18px}
.brand{display:flex;align-items:center;gap:12px}
.brand img{max-height:56px;max-width:180px;object-fit:contain}
.brand strong{font-size:20px;color:var(--p)}
.store{font-size:12.5px;color:#555;margin-top:6px}
.doc{text-align:right}
.doc h1{margin:0;font-size:26px;color:var(--p);letter-spacing:.5px}
.meta{display:grid;grid-template-columns:1fr 1fr;gap:18px;margin-bottom:18px}
.meta h3{margin:0 0 4px;font-size:12px;text-transform:uppercase;letter-spacing:.6px;color:#777}
table{width:100%;border-collapse:collapse;margin:8px 0}
th{background:var(--p);color:var(--s);text-align:left;padding:8px 10px;font-size:13px}
td{padding:8px 10px;border-bottom:1px solid #e5e5e5;vertical-align:top}
.n{text-align:right;white-space:nowrap}
.sub{font-size:12px;color:#666}
.tot{margin-left:auto;width:min(100%,320px)}
.tot td{border:0;padding:4px 10px}
.tot tr.grand td{border-top:2px solid var(--p);font-weight:700;font-size:16px;padding-top:8px}
.note{margin-top:14px;padding:10px 12px;background:#f6f6f2;border-radius:6px;font-size:13px}
.thanks{text-align:center;margin-top:26px;color:#666;font-size:13px}
@media print{body{background:#fff}.bar{display:none}.sheet{box-shadow:none;margin:0;max-width:none;padding:0}th{-webkit-print-color-adjust:exact;print-color-adjust:exact}@page{size:A4;margin:14mm}}
</style>
</head>
<body>
<div class="bar">
	<button type="button" id="abm-print"><?php echo esc_html__( 'Print', 'shohozdashboard' ); ?></button>
	<a href="<?php echo esc_url( ABM_Access::dashboard_url( 'orders/' . $o['id'] . '/' ) ); ?>"><?php echo esc_html__( 'Back to order', 'shohozdashboard' ); ?></a>
</div>
<div class="sheet">
	<div class="head">
		<div>
			<div class="brand">
				<?php $logo = ABM_Settings::logo_url(); if ( $logo ) : ?><img src="<?php echo esc_url( $logo ); ?>" alt=""><?php endif; ?>
				<strong><?php echo esc_html( ABM_Settings::brand_name() ); ?></strong>
			</div>
			<?php if ( ! empty( $abm['store'] ) ) : ?><div class="store"><?php echo esc_html( implode( ', ', $abm['store'] ) ); ?></div><?php endif; ?>
		</div>
		<div class="doc">
			<h1><?php echo esc_html__( 'Invoice', 'shohozdashboard' ); ?></h1>
			<div>#<?php echo esc_html( $o['number'] ); ?></div>
			<div class="sub"><?php echo esc_html( ABM_Invoice::date( (int) $o['created'] ) ); ?></div>
			<div class="sub"><?php echo esc_html( $status_label ); ?></div>
		</div>
	</div>
	<div class="meta">
		<div><h3><?php echo esc_html__( 'Bill to', 'shohozdashboard' ); ?></h3><?php $addr( $o['billing'] ); ?></div>
		<div><h3><?php echo esc_html__( 'Ship to', 'shohozdashboard' ); ?></h3><?php $addr( $o['shipping'] ); ?>
			<?php if ( $o['payment_title'] ) : ?><h3 style="margin-top:10px"><?php echo esc_html__( 'Payment method', 'shohozdashboard' ); ?></h3><div><?php echo esc_html( $o['payment_title'] ); ?></div><?php endif; ?>
		</div>
	</div>
	<table>
		<thead><tr><th><?php echo esc_html__( 'Product', 'shohozdashboard' ); ?></th><th class="n"><?php echo esc_html__( 'Qty', 'shohozdashboard' ); ?></th><th class="n"><?php echo esc_html__( 'Price', 'shohozdashboard' ); ?></th><th class="n"><?php echo esc_html__( 'Total', 'shohozdashboard' ); ?></th></tr></thead>
		<tbody>
		<?php foreach ( $o['items'] as $it ) : ?>
			<tr>
				<td><?php echo esc_html( $it['name'] ); ?>
					<?php if ( $it['sku'] ) : ?><div class="sub">SKU: <?php echo esc_html( $it['sku'] ); ?></div><?php endif; ?>
					<?php foreach ( $it['meta'] as $line ) : ?><div class="sub"><?php echo esc_html( $line ); ?></div><?php endforeach; ?></td>
				<td class="n"><?php echo $qty( $it['qty'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in closure. ?></td>
				<td class="n"><?php echo $m( $it['price'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in closure. ?></td>
				<td class="n"><?php echo $m( $it['subtotal'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in closure. ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<table class="tot"><tbody>
		<tr><td><?php echo esc_html__( 'Subtotal', 'shohozdashboard' ); ?></td><td class="n"><?php echo $m( $t['subtotal'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td></tr>
		<?php if ( $t['discount'] > 0 ) : ?><tr><td><?php echo esc_html__( 'Discount', 'shohozdashboard' ); ?><?php echo $o['coupons'] ? ' (' . esc_html( implode( ', ', $o['coupons'] ) ) . ')' : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?></td><td class="n">-<?php echo $m( $t['discount'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td></tr><?php endif; ?>
		<?php if ( $t['shipping'] > 0 || $o['shipping_via'] ) : ?><tr><td><?php echo esc_html__( 'Shipping', 'shohozdashboard' ); ?><?php echo $o['shipping_via'] ? ' (' . esc_html( implode( ', ', $o['shipping_via'] ) ) . ')' : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?></td><td class="n"><?php echo $m( $t['shipping'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td></tr><?php endif; ?>
		<?php if ( $t['fees'] > 0 ) : ?><tr><td><?php echo esc_html__( 'Fees', 'shohozdashboard' ); ?></td><td class="n"><?php echo $m( $t['fees'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td></tr><?php endif; ?>
		<?php if ( $t['tax'] > 0 ) : ?><tr><td><?php echo esc_html__( 'Tax', 'shohozdashboard' ); ?></td><td class="n"><?php echo $m( $t['tax'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td></tr><?php endif; ?>
		<tr class="grand"><td><?php echo esc_html__( 'Total', 'shohozdashboard' ); ?></td><td class="n"><?php echo $m( $t['total'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td></tr>
		<?php if ( $t['refunded'] > 0 ) : ?><tr><td><?php echo esc_html__( 'Refunded', 'shohozdashboard' ); ?></td><td class="n">-<?php echo $m( $t['refunded'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td></tr><?php endif; ?>
	</tbody></table>
	<?php if ( '' !== $o['customer_note'] ) : ?><div class="note"><strong><?php echo esc_html__( 'Customer note', 'shohozdashboard' ); ?>:</strong> <?php echo esc_html( $o['customer_note'] ); ?></div><?php endif; ?>
	<div class="thanks"><?php echo esc_html__( 'Thank you for your order.', 'shohozdashboard' ); ?></div>
</div>
<script>document.getElementById('abm-print').addEventListener('click',function(){window.print();});</script>
</body>
</html>
