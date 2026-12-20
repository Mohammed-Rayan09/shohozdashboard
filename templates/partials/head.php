<?php
defined( 'ABSPATH' ) || exit;
?><!DOCTYPE html>
<html lang="<?php echo esc_attr( $abm['lang'] ); ?>">
<head>
<meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( ABM_Settings::brand_name() ); ?></title>
<style>
<?php echo ABM_UI::theme_css(); // phpcs:ignore WordPress.Security.EscapeOutput -- validated hex values only. ?>
:root{--card:#FFFFFF;--danger:#9b2c2c}
*{box-sizing:border-box}
html,body{min-height:100%;margin:0}
body{display:flex;align-items:center;justify-content:center;padding:24px;background:var(--bg);color:var(--p);font-family:system-ui,-apple-system,"Segoe UI","Noto Sans Bengali","Kalpurush",sans-serif;line-height:1.5}
.abm-card{width:100%;max-width:440px;background:var(--card);border-top:4px solid var(--a);border-radius:12px;padding:32px;box-shadow:0 4px 24px rgba(23,43,37,.08)}
.abm-card.wide{max-width:640px}
h1{margin:0 0 6px;font-size:22px}h2{margin:24px 0 8px;font-size:16px}
.sub{margin:0 0 20px;opacity:.7;font-size:14px}
label{display:block;margin:14px 0 6px;font-size:14px;font-weight:600}
input[type=text],input[type=password]{width:100%;padding:11px 12px;border:1px solid #d9d6cc;border-radius:8px;font-size:15px;background:#fff;color:inherit}
input:focus{outline:2px solid var(--a);outline-offset:1px}
.check{display:flex;align-items:center;gap:8px;margin:14px 0;font-size:14px}
.check input{margin:0}
button{cursor:pointer;border:0;border-radius:8px;padding:11px 18px;font-size:15px;font-weight:600;background:var(--p);color:var(--s)}
button.full{width:100%}
button.ghost{background:transparent;color:var(--p);border:1px solid #d9d6cc;padding:8px 14px;font-size:14px}
.abm-logo{display:inline-grid;place-items:center;min-width:38px;height:38px;padding:0 6px;border-radius:10px;background:var(--a);color:var(--p);font-weight:800;font-size:12px;margin-bottom:12px;overflow:hidden}.abm-logo.has-img{background:var(--s)}.abm-logo img{max-width:120px;max-height:38px;object-fit:contain}
.err{margin:0 0 16px;padding:10px 12px;border-radius:8px;background:#fbeaea;color:var(--danger);font-size:14px}
.bar{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:8px}
.role{display:inline-block;padding:2px 10px;border-radius:999px;background:var(--s);font-size:13px}
ul.mods{list-style:none;margin:0;padding:0;display:flex;flex-wrap:wrap;gap:8px}
ul.mods li{padding:6px 12px;border-radius:8px;background:var(--s);font-size:14px}
</style>
</head>
<body>
