# DEVELOPMENT_LOG

## 2026-12-04 — Phase 1
- Defined architecture (see PROJECT_STATUS.md).
- Created: PROJECT_STATUS.md, DEVELOPMENT_LOG.md, ../arifi-env-audit/arifi-env-audit.php (temporary read-only audit plugin).
- Tests: no PHP runtime in the build sandbox, so audit plugin NOT yet executed or linted. Pending: run on the live site and review the report.
- Pending: audit report -> confirm PHP/WP/WC versions, HPOS state, theme type, route conflicts, plugin conflicts.

## 2026-12-04 — Phase 1 closed
- Audit plugin ran on commerce.arifiemporium.com without errors (executed = basic test passed); report reviewed.
- All required conditions OK (WP, PHP, WC, HPOS, permalinks, route free).
- Issues recorded: timezone UTC, locale en_US, test data unknown. Handled by Phase 2/3 decisions in PROJECT_STATUS.md.
- Pending: delete audit plugin from test site.

## 2026-12-04 — Phase 2
- Created plugin skeleton v0.2.0 (see PROJECT_STATUS.md for file list).
- Built a real test rig (WordPress core + WooCommerce 11.3.1 + MariaDB + WP-CLI in the build sandbox) and ran 18 activation/route/migration/uninstall checks. One defect found and fixed: with WooCommerce missing, the stored `/business/` rule stayed and the homepage was served at that URL; fixed with `ABM_Router::cleanup()`.
- A first lock test was invalid (every WP-CLI command boots WordPress and auto-migrates); redone in a single process, all pass.
- Not yet run on the live test site: upload the zip and activate there.

## 2026-12-04 — Phase 3
- Phase 2 confirmed passing on the live test site (user).
- Implemented login/logout, route protection, roles/caps, wp-admin separation, redirect validation, `/me` REST endpoint, Bangla strings (v0.3.0).
- First test run: 33 failures, all rig problems (test site `home` option had a stray `/site`, php -S router did not serve `/wp-admin/`, throttle state left from a previous run, two wrong expectations). Fixed the rig, not the plugin. Final: 69/69 HTTP, 249/249 capability/unit, lifecycle checks pass.
- Design decisions: business roles hold only `read` + `abm_*` (supersedes the "reuse shop_manager" note); logout is POST+nonce; one generic login error; added `abm_client_ip` filter after reviewing the proxy risk.
- Pending: run on the live test site; check real REMOTE_ADDR behind Cloudflare.

## 2026-12-04/05 — Phase 4
- Built the dashboard UI (v0.4.0): sidebar/topbar/overview/navigation, Bangla-first, real WooCommerce data via `/overview`.
- Test method: seeded real WooCommerce data in the rig and compared API output with independent SQL; ran a real Chromium at desktop/tablet/phone sizes.
- Found and fixed two genuine bugs (refund records counted as today's orders; login redirect loop risk). Rig-only issues fixed separately (see PROJECT_STATUS.md).
- Final: REST/HTML 26/26, browser 45/45, Phase 3 regression 69/69 + 249/249.
- Pending: run Phases 3-4 on the live test site; check Cloudflare bypass and real REMOTE_ADDR.

## 2026-12-05 — Reusability audit (no code changed)
- Requested by user before Phase 5: audit for a commercial multi-client plugin. Plugin code is still v0.4.0; zip unchanged.
- Method: grep/inventory of all source (1,913 lines) and four rig tests, all restored afterwards (permalinks, test page deleted, custom status mu-plugin and its orders removed, HPOS re-enabled).
- Results: HPOS on/off both pass identically; plain permalinks silently serve the wrong page; an existing page with slug `business` is hijacked silently; a custom order status causes undercounting and hidden orders (today 2 vs 4 real). Findings, UI changes, breaking-change register and a gated plan are in PROJECT_STATUS.md.
- Waiting for the user's approval; no change will be made before it.

## 2026-12-05 — Phase 4B gate 1 (v0.5.0)
- User approved Phase 4B. Implemented settings layer, white-label (name/logo/colors), language setting, wp-admin settings page, neutral REST namespace `abm/v1`.
- Bugs found by tests and fixed: (1) English mode still showed Bangla under a Bangla site locale (lazy translation loading); (2) `lang`/Intl locale followed the site locale instead of the shown language; (3) light primary colors would have made page text unreadable (contrast rule added); (4) "Arifi" leaked into client-visible HTML through the REST URL (namespace renamed). Media picker now opens on the library tab.
- Final: unit 72/72, HTTP 39/39, admin+brand browser 28/28; regression 69/69, 249/249, 26/26, 45/45.
- Next: wait for go-ahead for gate 2; final product name still open.

## 2026-12-05 — User feedback
- v0.5.0 confirmed working by the user. Recorded requirement: in-dashboard language switch in the next version. No code changed. Waiting for the user's next instructions.

## 2026-12-06 — Phase 5 (v0.6.0)
- Implemented orders list/search/filters/pagination/detail/status update/invoice and the per-user language button; core JS split into app.js + orders.js.
- Verified against independent SQL in HPOS ON and OFF. Real bugs found and fixed: HPOS search returned max 10 ids; out-of-range page showed total 0; invoice button styling.
- Test-rig lessons: background processes die when a tool call returns (run suites in the foreground, <300 s per call); never pkill -f a pattern that appears in the same command line; each test run adds order notes (UI shows newest 50).
- Final: API 150/150 (x2 storage modes), invoice/lang 32/32, orders UI 50/50, regressions 69, 249, 26, 45, 72, 39, 28 all green.
- Next: wait for the user's instruction.

## 2026-12-07 — v0.6.1 patch
- User pasted order notes from his live test site showing a PHPMailer/mail() failure (host-level). Reproduced the situation in the rig with a `pre_wp_mail` mu-plugin that throws; found my status-update endpoint reported failure although WooCommerce had saved the change. Fixed and tested (API 155/155 in both storage modes, browser 51/51, other suites green).
- Test-rig notes: tests that create orders with the stock product shift its stock baseline (use dynamic baselines); order counts in UI tests must be dynamic.

## 2026-12-07 — v0.7.0 rename to ShohozDashboard
- User gave the final name. Renamed folder, main file, text domain, language files, headers and visible product strings; internal `abm_` prefixes and REST namespace untouched. Verified data survives the swap on the rig and all ten suites pass (see PROJECT_STATUS.md).
- User also sent a screenshot of the WP Mail SMTP wizard on the live test site (fields still empty): advised the cPanel mailbox settings (SSL 465, full e-mail as username, From Email = the mailbox, not admin@commerce...).


## 2026-12-16 — Phase 6 Products (v0.8.0, first implementation)
- Added product REST API and frontend module for paginated product listing, name search, status/category/stock filters, simple product create/edit, featured image upload, and move-to-trash.
- Uses WooCommerce CRUD APIs; module routes enforce `abm_view_products` / `abm_manage_products` through the existing permission factory. Product activity events use the existing activity log.
- Simple products are editable. Variable/grouped/external products are visible but read-only in this release.
- Added Bangla translations and bumped plugin version to 0.8.0.
- Checks: all PHP files pass `php -l`; `products.js` passes `node --check`.
- NOT YET TESTED: full WordPress/WooCommerce runtime, REST CRUD requests, media upload on target host, and real-browser responsive tests. User must test on staging before production.

## Phase 6 follow-up patch (v0.8.1)
- Added `POST /products/categories` with products-manage capability check, input validation, duplicate detection, optional parent support in the API, and activity logging.
- Product form now supports creating a category inline and immediately selecting it for the current product.
- Product serializer now includes `image_id`; existing featured images are retained when editing a product.
- Image upload validates uploaded-file status, 8 MB maximum, allowed image MIME types, attachment insertion, metadata generation, and returns a preview URL.
- Product form spacing/layout refined: wider form, compact field gaps, responsive price/status grids, improved category creator and image preview layout.
- Bumped plugin version to 0.8.1.
- Automated checks: all PHP files pass `php -l`; `products.js`, `app.js`, and `orders.js` pass `node --check`; Bangla PO catalog compiles successfully. Live WordPress/WooCommerce media/category flow is not tested in this environment.


## 2026-12-19 — Phase 6A (v0.8.2)
- Added product slug, featured status, and catalog visibility fields.
- Added hierarchical product category list and parent-category selection for new categories.
- Added product tag listing, creation and assignment.
- Added optional brand taxonomy discovery and brand term selection/creation for registered product taxonomies containing `brand`. No brand taxonomy is fabricated if none is installed.
- Added REST taxonomy endpoints with existing product capability checks.
- Added responsive taxonomy UI styling and translations. Added bulk publish/draft/trash actions using WooCommerce CRUD, capped at 100 selected IDs.
- Runtime tests on the target WooCommerce site remain pending.


## 2026-12-19 — Phase 6B Product Media & Pricing (v0.8.3)
- Used the user's uploaded v0.8.2 Phase 6A ZIP as the source of truth.
- Added gallery image upload/retention/removal for simple products, separate from the featured image; gallery attachment IDs are persisted with WooCommerce CRUD.
- Added sale scheduling fields, price/date validation, tax status and store-configured tax class fields.
- Updated version to 0.8.3 and synchronized PROJECT_STATUS.md.
- Automated checks: `php -l` passed for every plugin PHP file; `node --check` passed for products.js, app.js and orders.js; ZIP integrity check passed. No live WordPress/WooCommerce staging test has been performed in this environment.
- Known limitation: existing Media Library selection is not yet available; gallery images are uploaded from the device.


## 2026-12-19 — Phase 6C Product Shipping, Linked Products & Advanced Settings (v0.8.4)
- Used the user's uploaded v0.8.3 ZIP as the source of truth; preserved prior modules and Phase 6A/6B behavior.
- Added weight, dimensions and native WooCommerce shipping class selection. Unit labels reflect the store's configured weight/dimension units.
- Added searchable product pickers for upsells and cross-sells. Server validates linked product IDs and rejects self-links, missing/trashed products and variation IDs; each relation is limited to 50 products.
- Added purchase note, menu order and review enable/disable fields.
- All product data is persisted with WooCommerce CRUD methods; no parallel product database or direct product meta writes introduced.
- Updated Bangla PO translations and version to 0.8.4; synchronized PROJECT_STATUS.md.
- Automated checks: all plugin PHP files pass `php -l`; all JS files pass `node --check`; translation catalog is parsed/compiled; ZIP integrity passes. Live WordPress/WooCommerce staging and browser tests remain pending.


## 2026-12-19 — Phase 6D initial Variable Products (v0.8.5)
- Used the user's uploaded v0.8.4 Phase 6C ZIP as the source of truth.
- Added Simple/Variable product type selection; Grouped and External products remain view-only.
- Added global attribute discovery from WooCommerce attribute taxonomies and support for custom product attributes. Global values are resolved against existing terms.
- Added attribute combination generation, capped at 100 variations and 10 attributes.
- Added per-variation regular/sale price, SKU, stock management/quantity/status, enabled/disabled, image upload, weight and dimensions. Parent and variation data use WooCommerce CRUD classes.
- Added progressive product-editor sections: product basics, stock/shipping, and collapsed optional settings. The permanent five UX principles are documented in PROJECT_STATUS.md. Existing role/capability checks remain on REST endpoints.
- Updated plugin version to 0.8.5 and synchronized PROJECT_STATUS.md.
- Automated checks: all plugin PHP files pass `php -l`; all JavaScript files pass `node --check`; Bangla PO catalogue parsed/compiled; ZIP integrity check passes.
- Not tested in live WordPress/WooCommerce: product type conversion, attribute taxonomy term resolution, variation generation/edit/delete, variation stock/SKU/image behavior, and front-end purchase flow. Staging tests are mandatory before production.
