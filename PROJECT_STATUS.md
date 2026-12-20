# PROJECT_STATUS — ShohozDashboard (formerly "Arifi Business Manager")

Updated: 2026-12-19 | Phases 1-5 retained; Phase 6A, 6B, 6C and initial Phase 6D implemented (code = v0.8.5). PHP/JS syntax and translation catalogue checks pass; full WordPress/WooCommerce runtime and browser tests are still required. Product name is ShohozDashboard; folder/slug/text domain remain unchanged.

## Permanent UX Design Guideline
1. Smart Defaults: sensible defaults should handle routine setup without requiring technical decisions.
2. Progressive Disclosure: advanced controls stay collapsed/hidden until the user needs them.
3. Bangla-first plain language: explain technical terms briefly; respect the selected dashboard language.
4. Step-by-step workflows: organize long forms into clear stages rather than exposing every field at once.
5. Role-based access: Owner, Manager and Staff see and perform only the actions allowed by their capabilities.
These principles apply to product creation and every future dashboard module.

## Phase 6D — Variable Products (v0.8.5)
- Product create/edit now supports Simple and Variable product types. Existing Grouped/External types remain read-only.
- Added global WooCommerce attribute discovery and custom attributes. Global attribute values are validated against existing taxonomy terms; no global attribute terms are fabricated.
- Added variation combination generation with a 100-variation safety cap and a 10-attribute cap.
- Each variation supports regular/sale price, SKU, stock management/quantity/status, enabled/disabled state, image upload, weight and dimensions.
- Variation data is stored through `WC_Product_Variation` CRUD; parent attributes through `WC_Product_Attribute` and `WC_Product_Variable`. No parallel product data storage.
- Product editor now groups routine information, stock/shipping, and optional advanced settings into progressive sections. Product type-specific controls are shown only when Variable is selected.
- Important limitation: this is an initial implementation. Global attribute values must already exist in WooCommerce; live validation, combination edge cases, variation stock behavior, SKU uniqueness, and theme/plugin compatibility must be tested on staging before production.
- Automated checks cover PHP/JS syntax, translation catalogue parsing and ZIP integrity only; no live WooCommerce runtime test is claimed.

## Phase 6C — Product Shipping, Linked Products & Advanced Settings (v0.8.4)
- Product shipping data: weight, length, width, height, and store-defined shipping class; unit labels come from WooCommerce settings.
- Linked products: searchable product picker for upsells and cross-sells; server validates IDs, rejects self-links, missing products, trashed products and variations; max 50 IDs per relation.
- Advanced fields: purchase note, menu order, and product review enable/disable.
- All values use WooCommerce product CRUD methods; shipping classes are read from the native `product_shipping_class` taxonomy. No parallel product storage.

## Goal
Standalone WP plugin. Auto-connects to WP + WooCommerce, serves a frontend business dashboard (owners never need wp-admin). Bangla-first, English-ready.

## Architecture (decided)
- Slug/folder: `arifi-business-manager`; text domain `arifi-business-manager`; PHP prefix `ABM_` / functions `abm_`; DB prefix `{$wpdb->prefix}abm_`.
- Requires: WP 6.4+, PHP 8.0+, WooCommerce 8.2+ (HPOS declaration), WooCommerce active (admin notice + no-op if missing). Dev target = audited env below.
- Route: `/business/` (filterable, setting later) via `add_rewrite_rule` + query var; `template_redirect` outputs own HTML shell. No theme header/footer/wp_head, so theme-independent.
- Frontend: single shell + vanilla JS (ES modules, no build step, no npm libs) + one CSS file with CSS variables for the design system. REST-driven views.
- REST: namespace `arifi-bm/v1`; every route has `permission_callback` with custom capability + nonce (`X-WP-Nonce`); input via `sanitize_callback`/`validate_callback`.
- Auth: server-rendered login at `/business/login/` (nonce + `wp_signon`), cookie session, REST uses cookie + `X-WP-Nonce`; dashboard-only users are kept out of wp-admin; wp-admin untouched for admins.
- Roles/caps: custom caps `abm_*` per module (view/manage). Roles: `abm_owner`, `abm_manager`, `abm_staff`. Administrators receive all caps. Created on activation, versioned.
- WooCommerce: CRUD only (`wc_get_orders`, `WC_Order`, `WC_Product`, `wc_get_product`), never direct SQL on orders/posts => HPOS-safe. Declare HPOS + custom_order_tables compatibility on `before_woocommerce_init`.
- Custom tables only for business data WooCommerce lacks (finance entries, courier consignments, COD reconciliation, staff activity). Created in Phase 2 via `dbDelta`.
- Migrations: option `abm_db_version`; ordered migration classes run on `plugins_loaded` if version is lower.
- Lifecycle: activate = check WC, add roles/caps, create tables, flush rewrite; deactivate = flush rewrite only; uninstall = keep data unless "delete data" setting is on.
- i18n: all strings via `__()` with text domain; default Bangla strings shipped in `languages/` (.po/.mo) later; source strings English.
- Design tokens: primary #172B25, secondary #FFF6E3, accent #C6A36A, bg #F7F7F4, card #FFFFFF.

## Planned file structure
```
arifi-business-manager/
  arifi-business-manager.php   (bootstrap, constants, WC check)
  includes/ class-abm-loader, -activator, -deactivator, -db, -roles, -router, -rest, -auth
  includes/modules/ orders, products, inventory, customers, delivery, finance, reports, staff, website, settings
  assets/css/app.css  assets/js/app.js (+ modules/)
  templates/shell.php  templates/login.php
  languages/  uninstall.php  PROJECT_STATUS.md  DEVELOPMENT_LOG.md
```

## Audited environment (test site commerce.arifiemporium.com, 2026-12-04)
WP 7.1.5, PHP 8.2.36, MariaDB 11.4.14 (utf8mb4_unicode_520_ci), prefix `wpur_`, single site, HTTPS, permalinks `/%year%/%monthnum%/%day%/%postname%/`, memory 256M, exec 300s, WP-Cron on, theme Twenty Twenty-Five (block), WooCommerce 11.3.1, HPOS ENABLED (compat sync off), currency BDT, gateways bacs/cheque/cod, stock mgmt on, roles incl. `shop_manager`, no `business` page slug, no MU plugins, only WooCommerce active.

## Historical audit findings (2026-12-05; status updated in later phases)
- HPOS on and sync off: use WC CRUD only; never query posts/postmeta for orders.
- Timezone is +00:00 but business is in Bangladesh (UTC+6): plugin reads `wp_timezone()` for all date grouping and shows a warning in Settings until it is Asia/Dhaka. Daily reports depend on this.
- Locale en_US, no bn_BD installed: plugin ships its own Bangla strings and picks UI language from a plugin setting (default bn), independent of site locale.
- CHANGED in Phase 3: business roles are NOT based on `shop_manager`. They hold only `read` + `abm_*` caps so they cannot reach wp-admin/WooCommerce back office; WooCommerce data is accessed server-side through CRUD after our own cap checks. Core roles only gain `abm_*` caps (administrator). `shop_manager` gets none.
- Order statuses are standard; COD reconciliation (Phase 9) will use order meta + custom table, no custom statuses before Phase 9.
- `/business/` route is free.

## Reusability audit (commercial, multi-client) — 2026-12-05, no code changed
Goal from user: turn the plugin into a reusable commercial WordPress + WooCommerce plugin installed independently on many client sites. Phases 1-4 must be preserved, no unnecessary rewrites. Method: grep of all 1,913 lines of source + four real tests in the rig (plain permalinks, existing page with slug `business`, custom order status, HPOS off).

### A. Already compatible (verified unless marked "by design")
- No client data in code: no Arifi domains, URLs, IDs, products, prices or user names. "Arifi" appears only in plugin header (name, Plugin URI arifiemporium.com, Author), REST namespace `arifi-bm/v1`, text domain/.po filename and one translatable string (the product name).
- Every URL is built at runtime (`home_url`, `rest_url`, `plugin_dir_url`); DB tables use `$wpdb->prefix`; no shared state between installs; each site has its own options, roles, tables, transients. Single-site only (network activation refused, multisite untested).
- Standalone dashboard page independent of the theme (verified with a block theme); no CDN, fonts, telemetry or external requests.
- WooCommerce: CRUD APIs only. VERIFIED on a real store with HPOS ON and OFF (legacy posts storage, 13 orders synced): identical overview numbers and API output. Currency symbol, timezone and statuses' labels are read from the site at runtime, not assumed.
- Security model is generic (capability based, nonces, redirect validation, throttle); extension filters exist: `abm_route_slug`, `abm_client_ip`.
- Design tokens are CSS variables (easy to theme per client). Bangla + English both work; all dashboard strings are translatable.
- Syntax is PHP 7.4-compatible (no match, nullsafe, str_contains, constructor promotion); NOT tested on 7.4, header still says 8.0.

### B. Hardcoded values and assumptions that block reuse (severity: H high, M medium, L low)
| # | Finding | Where | Sev | Evidence |
|---|---|---|---|---|
| 1 | No settings layer at all (no option page, no `register_setting`, no license/updater). Only two loose options (`abm_language`, `abm_delete_data_on_uninstall`) with no UI; everything else is constants in code | whole plugin | H | grep |
| 2 | Brand is fixed: product name in sidebar, login, `<title>`, role-badge area; logo is the literal text "ABM"; Bangla string hardcodes "আরিফি বিজনেস ম্যানেজার". Client's shop name/logo never shown (`get_bloginfo('name')` used 0 times) | `class-abm-ui.php`, `shell.php`, `login.php`, `.po` | H | grep |
| 3 | Colors fixed to the Arifi palette in two places (inline `:root` in `partials/head.php` for login/no-access, and `app.css` for the dashboard) plus `theme-color` meta in `shell.php`; duplicated tokens | `head.php`, `app.css`, `shell.php` | H | grep |
| 4 | Order statuses hardcoded to the 7 WooCommerce defaults. VERIFIED BUG for reuse: with a custom status (e.g. courier "Shipped") the overview showed today=2 while 4 orders existed, status panel omitted it, and the orders were missing from "Recent orders" | `class-abm-overview.php` `STATUSES` | H | test (c) |
| 5 | Route `/business/` is hijacked silently when a page/post with that slug exists: client page became unreachable, no warning. Slug configurable only by PHP filter | `class-abm-router.php` | H | test (b) |
| 6 | Plain permalinks: `/business/` silently serves the home page (HTTP 200, wrong content), no admin notice, no readiness check anywhere in the code | router/plugin | H | test (a), grep |
| 7 | Default UI language forced to Bangla for every install (`get_option('abm_language','bn')`) regardless of site locale; timezone warning and its text are Bangladesh-specific ("Asia/Dhaka") and shown only when Bangla is on | `class-abm-i18n.php`, `class-abm-overview.php`, `class-abm-ui.php` | M | grep |
| 8 | No cache protection beyond headers: no `DONOTCACHEPAGE` or equivalent; REST/dashboard exclusions for LiteSpeed/WP Rocket/Cloudflare are not set or documented | router | M | grep |
| 9 | No wp-admin entry point for the installer/owner: no Plugins-list action links, no settings page, no setup/health check (WooCommerce, permalinks, timezone, HTTPS, cache) | plugin | M | grep |
| 10 | Role/capability matrix is fixed in code (`ABM_Roles::matrix()`); `sync()` rewrites role caps whenever the version changes, so any future owner-edited permissions would be overwritten | `class-abm-roles.php` | M | code |
| 11 | "Customers" = users with role `customer` only (guest buyers and stores with other roles not counted); products = `publish` status only; both are fine for a default but undocumented | overview | L | code |
| 12 | Generic identifiers (`abm_*` options/roles/caps/tables, `ABM_` classes) could collide with another plugin using the same short prefix; REST namespace and file names carry the Arifi name | everywhere | M | grep |
| 13 | Distribution/ownership: GPL header, no license key, no update channel; product name currently equals a client's brand (Arifi). Business decisions, not code | header | decision | — |
| 14 | Login throttle uses `REMOTE_ADDR`; behind Cloudflare/proxy a shared IP can lock many users (already documented; per-site filter exists but needs a setting/auto-detect) | `class-abm-auth.php` | M | Phase 3 |
| 15 | Staff/user management UI, uninstall-data choice UI and language switch UI are missing (owners can only be created in wp-admin) | — | M | Phase plan |

### C. Dashboard UI: changes needed (no layout rewrite)
1. Brand block (sidebar, login, no-access, `<title>`): name and optional logo from settings, defaulting to the site title; keep "Powered by <product>" optional.
2. One source of design tokens: inject `--p/--s/--a/--bg` from settings (validated hex) into every page; delete the duplicated inline `:root`; `theme-color` meta from the same value.
3. Overview: status panel and "today" must follow the site's real statuses (dynamic list from WooCommerce, labels from WooCommerce when we have no translation; cards for processing/on-hold stay). Remove the Bangladesh wording from the timezone notice (generic message, expected timezone configurable).
4. Show the shop name in the topbar so staff of different clients see their own business.
Everything else (layout, navigation, drawer, tables, REST usage, accessibility) stays as is.

### D. Potential breaking changes if the plan is approved (and mitigation)
- Renaming plugin folder/slug/text domain/main file: WordPress treats it as a new plugin (deactivates old one, language file name changes). Only the test site has it today, so do this now or never. Decide the final product name first.
- REST namespace `arifi-bm/v1` -> neutral name: breaks any external caller (none known); bundled `app.js` updated in the same release.
- Moving `abm_language` and `abm_delete_data_on_uninstall` into one `abm_settings` array: keep reading the old options as fallback for one release; no data loss.
- Default language "auto" instead of forced Bangla: would change existing installs; mitigate by a migration that writes the current effective language explicitly (existing sites keep Bangla).
- Slug setting: changing it changes URLs/bookmarks; keep `/business/` as default and add a redirect from the old slug.
- Editable permissions: change `ABM_Roles::sync()` to merge defaults with stored customizations (bump `ABM_Roles::VERSION` carefully) so updates never overwrite owner edits.
- Dynamic statuses: payload gets more keys (additive); "today" can increase on stores with custom statuses (more correct).
- No DB schema change is needed for any of the above.

### E. Recommended plan (approved by user on 2026-12-05; gate 1 done, others waiting for go-ahead; new step called Phase 4B "Productization foundation", before Phase 5)
1. Decide: final product name/brand and ownership of the "Arifi" name (this started as a client project: confirm in writing with the client before selling; not legal advice), distribution model (own site + manual updates / license server / marketplace), minimum PHP (keep 8.0 until 7.4 is actually tested).
2. `ABM_Settings` (one autoload-off option `abm_settings`, defaults, sanitizers, getter) + migration from the two legacy options. Keys: brand name/short name/logo, 3 colors, language (auto|bn|en), route slug, expected timezone (optional), uninstall-delete, client-IP header mode.
3. White-label UI per section C (CSS variable injection, brand from settings, shop name in topbar).
4. Readiness check (wp-admin page + Plugins-list links "Open dashboard", "Settings", "Setup check"): WooCommerce active/version, HPOS state, pretty permalinks, route conflict (page/post/term/other rewrite rule), timezone, HTTPS, cache exclusions detected, PHP/WP versions. Block or warn instead of failing silently (findings 5, 6).
5. Cache compatibility: `DONOTCACHEPAGE` and related constants/headers on dashboard and REST responses; documented exclusions for Cloudflare/LiteSpeed/WP Rocket.
6. Dynamic order statuses (finding 4) and a generic timezone notice.
7. Frontend Settings module (owner-only, `abm_manage_settings`) exposing the safe subset of settings; wp-admin settings page limited to installer-level items.
8. Test matrix before any external install: HPOS on/off (done), custom statuses, plain permalinks, slug conflict, a classic theme, a caching plugin, a security plugin that restricts REST, WP/WC minimum and latest, PHP versions, English-only site, multisite (decide: unsupported).
9. Only then Phase 5 (Orders). Phase 5+ code must read brand/language/statuses/route from `ABM_Settings` and never from constants.
Approval gates: steps 2-3 first (settings + white-label), then 4-6, then 7; each with tests, no Phase 1-4 rewrite.

## User requirements recorded after v0.5.0 (2026-12-05)
- User confirmed v0.5.0 works on his test site.
- REQUIREMENT for the next version: a language switch button (Bangla / English) INSIDE the dashboard (topbar), not only in wp-admin Settings. Open design question for the user: switch per user (stored in user meta, falls back to the site-wide setting) or one switch that changes the whole site. Recommendation: per user with the site setting as default. Needs: topbar control, a safe REST/POST endpoint with nonce, no full-page reload surprises (reload or re-render strings), tests for bn/en/auto fallback and for users without access.
- The user will give the next step's instructions himself; do not start gate 2 or Phase 5 until he does.

## v0.7.0: plugin renamed to ShohozDashboard (2026-12-07) — DECIDED BY THE USER ("shohozdashboard plugin name")
- Public name `ShohozDashboard`; folder/slug `shohozdashboard`; main file `shohozdashboard.php`; text domain `shohozdashboard`; language files `languages/shohozdashboard-bn_BD.{po,mo}`; zip `shohozdashboard.zip`. Plugin URI and the Arifi author line were removed; the brand shown to end users still comes from Settings (site title by default, fallback text now "ShohozDashboard"); wp-admin menu: Settings > ShohozDashboard.
- UNCHANGED on purpose (internal, keeps all data and avoids a migration): option/role/capability/table/transient prefix `abm_`, PHP prefix `ABM_`, REST namespace `abm/v1`, CSS/JS identifiers `abm-`.
- The word "Arifi" no longer appears anywhere in the code, assets, translations or served pages (also not in asset URLs). Role title "Business Manager" is just the manager role label, not the product name.
- Upgrade on an existing site (done and tested on the rig, 63 orders, settings, roles, users all kept): deactivate the old plugin, delete it, upload `shohozdashboard.zip`, activate. Do NOT tick "Delete all plugin data" before deleting the old plugin. A direct "replace" upload does not work because the folder name changed.
- Tests after the rename (same rig): Phase 3 HTTP 69/69, capability 249/249, Phase 4 REST/HTML 26/26, Phase 4 browser 45/45, settings unit 72/72, settings HTTP 39/39, admin/brand browser 28/28, invoice/language 32/32, orders API 155/155 in HPOS ON and 155/155 in HPOS OFF, orders browser 51/51. Test-only fixes: names/versions, data-dependent overview assertions made dynamic.
- Ownership/legal: the Arifi name is gone from the product; still confirm in writing with the client who owns the code before selling (not legal advice). Distribution model still undecided.

## v0.6.1 patch (2026-12-07): status update when the site's e-mail is broken
Trigger: the user's live test site showed an order note "Checkout could not be completed after payment was taken: Call to undefined function PHPMailer\PHPMailer\mail()". That note comes from WooCommerce's checkout, not from this plugin (the plugin never sends mail): the host has PHP `mail()` disabled, so every WooCommerce notification e-mail fails; the COD order itself was created (status Processing). Customers may see a checkout error although the order exists.
- Bug in my Phase 5 code, reproduced with a simulated broken `mail()`: WooCommerce saves the new status and THEN fires its e-mails; the exception made the dashboard answer HTTP 500 "could not update" although the status had changed, and no activity-log row/note was written. Fixed in `ABM_Orders::rest_update_status`: after an exception the in-memory order is checked; if the new status was saved the call succeeds with `warning: "notify_failed"`, the audit row gets `notify_failed: true`, the private note is kept, and the UI shows a warning ("Status updated, but a notification email could not be sent. Please check your site's email settings." + Bangla). If the status really was not saved it is still an error.
- Tests: API suite 155/155 in HPOS ON and 155/155 in HPOS OFF (new: email failure -> 200 + warning + DB status + audit row + note; normal update -> no warning), orders browser suite 51/51 (new: warning shown, status really changed), invoice/language 32/32, capability 249/249, settings unit 72/72, Phase 4 REST/HTML 26/26. No plugin lines in debug.log.
- Not a plugin issue but must be fixed by the site owner: configure working e-mail (free options: SMTP through a cPanel mailbox with a free SMTP plugin, or ask the host to enable `mail()`, or a free SMTP relay such as Brevo). Until then WooCommerce e-mails are not delivered and the checkout may show an error.
- Idea for gate 2 (setup check): detect and warn when `mail()` is unavailable or a test e-mail fails.

## Phase 5 (v0.6.0): Orders module + in-dashboard language button — DONE
User instructions followed: WooCommerce order listing, search, filters, pagination, order details, status updates, invoice printing; WooCommerce CRUD only; HPOS compatibility tested. Language button: per USER (each owner/staff picks his own language; site setting is only the default).
- Backend `ABM_Orders` (`includes/class-abm-orders.php`): `statuses()` comes from WooCommerce (custom statuses such as "Shipped" included, drafts excluded; Bangla label for the 7 standard ones, WooCommerce label otherwise); `settable_statuses()` = all except `refunded` (refunds must be created in WooCommerce); list via `wc_get_orders` (type `shop_order`, newest first, `paginate`); order detail via `wc_get_order` + WC getters (totals shown exactly as WooCommerce stored them; the only check done is a reconciliation in tests); status update via `$order->update_status()` so WooCommerce stock, emails and its own note run (verified: cancelling restores stock, re-processing reduces it again); optional note added as a private order note; every change is written to `abm_activity_log` (user, from/to, IP). Concurrency guard: client sends `from`; a different current status returns 409 and the UI reloads the latest data.
- REST (namespace `abm/v1`): `GET /orders` (params page, per_page max 100, search, status, date_from, date_to in site timezone, payment_method; returns items, total, total_pages, meta.counts per status incl. `all`, meta.payment_methods; a page past the end returns real total/total_pages and the UI jumps to the last page), `GET /orders/<id>`, `POST /orders/<id>/status` (needs `abm_manage_orders`; view endpoints need `abm_view_orders`), `POST /me/language` (bn|en, any dashboard user). Validation: unknown status/bad date -> 400, unknown/refund/non-order id -> 404, no permission -> 403, anonymous -> 401, cookie without nonce -> denied.
- SEARCH (important): in HPOS mode the term is passed to `wc_get_orders( 's' )`; WooCommerce's `search_orders()` helper silently returns at most 10 ids under HPOS, so it is only used in legacy mode (then results go through `post__in`). Search covers order number/id, billing/shipping name, address, email, phone and product names in the order (WooCommerce's own search fields; not SKU).
- Invoice: `/business/invoice/<id>/` (login + `abm_view_orders`; 404 for unknown/refund/non-order ids; no-store, noindex, X-Frame-Options DENY); brand name/logo/colors from settings, store address from WooCommerce, items with SKU, WooCommerce-formatted money, subtotal/discount/shipping/fees/tax/total/refunded as stored, customer note, print button + print CSS (A4), "Save as PDF" through the browser. Invoice number = order number (no legal sequential numbering yet).
- Language: `ABM_I18n::mode()` = user meta `abm_language` (bn|en) else site setting. Button in the topbar offers the other language; POST then reload. Login page and users without a choice follow the site setting. Uninstall with data deletion also removes the user meta.
- UI: `assets/js/app.js` is now the core (router with sub-paths and query strings, module registry `window.ABM.views`, API helper, SPA links, language button, overview view); `assets/js/orders.js` is the Orders module (status tabs with counts, search box, date/payment filters, table that stacks into cards on phones, pagination, detail with customer/payment/addresses/items/totals/notes/activity, status form, print-invoice button). URL state (`?s=&status=&from=&to=&pay=&page=`) supports Back/Forward and deep links; "Back to orders" restores the previous search. Future modules just register `ABM.views.<route>`.
- Files added: `class-abm-orders.php`, `class-abm-activity.php`, `class-abm-invoice.php`, `templates/invoice.php`, `templates/message.php`, `assets/js/orders.js`; changed: `class-abm-rest.php`, `-auth.php`, `-router.php` (route_segments), `-i18n.php`, `-ui.php`, `templates/shell.php`, `app.js` (rewritten core), `app.css`, `uninstall.php`, bn_BD .po/.mo (58 new strings; coverage check shows no untranslated dashboard/invoice string).
- Tests (sandbox, real WordPress + WooCommerce 11.3.1, real Chromium; 51 seeded orders incl. Bangla names, hostile names, custom status, discount/fees/shipping, stock-managed product): independent SQL oracles read straight from the ACTIVE order store. API suite 150/150 in HPOS ON and 150/150 in HPOS OFF (legacy posts): totals, pages, ordering, every status filter, counts, payment filter, date ranges in Asia/Dhaka, search by email/phone/partial phone/first name/Bangla name/Bangla city/product/#id, hostile search strings (DB intact), detail vs DB, status update paths, 409 conflicts, forbidden targets, permission combinations, nonce checks, stock side effects, activity log. Invoice/language 32/32. Orders browser suite 50/50 (list, tabs, search, Bangla search, filters, pagination, stale page jump, hostile names as text, detail, status update, conflict, staff view-only and no-access, language switch bn<->en, invoice in a new tab, real PDF generation, phone layout without horizontal scroll). Regression after the core JS refactor: Phase 3 HTTP 69/69, capability 249/249, Phase 4 REST/HTML 26/26, Phase 4 browser 45/45, settings unit 72/72, settings HTTP 39/39, admin/brand browser 28/28. Screenshots reviewed by eye.
- Bugs found by these tests and fixed in Phase 5: (1) HPOS `search_orders()` returned only 10 ids so search silently dropped results (now native `s`); (2) a page past the end reported total 0 (now real total + automatic jump to the last page); (3) invoice-print button looked like an underlined link (CSS). Test-only fixes: oracle time zone, shared-name data, refund records in item SQL, race after the language click, repeatable test state.
- NOT tested: live site; Safari/Firefox/real phones; large stores (search is LIKE-based inside WooCommerce, per_page max 100); concurrent edits beyond the stale-status check; PHP 8.2/7.4 specifically; real payment gateways and WooCommerce emails (they fire per WooCommerce settings, the sandbox has no mail server).
- Known limits / decisions: order notes show the newest 50; "refunded" cannot be chosen (use WooCommerce refunds; the dashboard has no refund screen); orders are viewed and their status changed, not edited (items/addresses); the Overview (Phase 4) still counts only the 7 standard statuses (dynamic statuses planned in gate 2) while the Orders list shows all statuses; invoices have no tax-ID/phone/footer fields yet (to come with the Settings module); the activity log stores the user IP (note for privacy policies); date inputs follow the browser locale format.

## Phase 4B gate 1 (v0.5.0): Settings layer + white-label + language setting — DONE
Implemented from the audit plan steps 2-3 (+ language). Plugin identity (folder, text domain, header name/URI) intentionally unchanged until the final name is chosen.
- `ABM_Settings` (`includes/class-abm-settings.php`): single option `abm_settings` (autoload off, `_v` schema 1). Keys: `brand_name` (empty = site title, then "Business Manager"), `brand_short` (empty = auto monogram), `logo_id`, `color_primary/secondary/accent/bg`, `language` (`bn` default | `en` | `auto` = Bangla only when site locale is bn*), `delete_on_uninstall`. Validation on save AND on output: text stripped/capped (60/4 chars, multibyte), hex colors only (normalised #RRGGBB), logo must be an image attachment, contrast rules (secondary on primary >=4.5, primary on accent >=3, primary on white and on page background >=4.5 because primary is also the text color) - an unreadable palette is refused and all four colors keep their previous values; tampered stored values fall back to defaults (no markup injection).
- Migration `maybe_migrate()`: first run creates the option, carries over legacy `abm_language` and `abm_delete_data_on_uninstall` (legacy options are left in place for one release), repairs a corrupt/partial option, idempotent.
- White-label UI: sidebar, login, no-access, `<title>`, `theme-color` use brand name/logo/monogram and the colors via one injected `<style>` (`ABM_UI::theme_css()`); duplicated inline tokens removed (login page now uses the same `--p --s --a --bg` names as `app.css`); JS needed no change (brand comes through config). Default install shows the site title, no vendor/client name (tested).
- Language: `ABM_I18n` reads the setting; English mode now really forces English and `lang="en"` / Intl locale `en`; Bangla mode `bn-BD`. Fixed a bug found by tests: WordPress loads translations lazily, so "English" mode under a Bangla site locale still showed Bangla (now the domain is flagged unloaded).
- wp-admin page Settings > Business Manager (`ABM_Admin`, `manage_options` only, admin-post handler with nonce + capability check, notices for rejected values): business name, short mark, logo (media picker opens on the library tab), 4 colors, language, delete-on-uninstall; plus Plugins-list links "Settings" and "Open dashboard".
- REST namespace renamed `arifi-bm/v1` -> `abm/v1` (planned breaking change; bundled JS reads the URL from config; no external callers known). Client-visible HTML/JS/CSS/JSON no longer contain "Arifi"; the only remaining visible trace is the plugin folder slug in asset URLs (`/plugins/arifi-business-manager/...`) which disappears with the rename after the final name is chosen.
- `uninstall.php` reads `delete_on_uninstall` from `abm_settings` (and the legacy option). Default: data kept; opt-in removes tables, roles, caps, settings.
- Audit findings status: #1 settings layer DONE (frontend Settings module still open), #2 brand DONE, #3 colors DONE, #7 language default/setting DONE (generic timezone notice still open), #12 REST namespace DONE (folder/text domain pending name); OPEN: #4 dynamic order statuses, #5 slug conflict, #6 plain permalinks, #8 cache, #9 setup check/health page, #10 editable permissions, #14 IP header mode, #15 user management UI.
- Tests (sandbox, real WordPress+WooCommerce, real Chromium): settings unit 72/72 (migration cases, sanitisation of text/colors/language/logo/flags, contrast, brand fallbacks incl. entity decoding and Bangla monogram, tampered-option hardening, language modes, admin links); HTTP 39/39 (no "Arifi" anywhere in login/shell/no-access/REST/JS/CSS, brand + colors + logo on every page, hostile brand name escaped, tampered options cannot inject script, language bn/en/auto incl. Bangla site locale, settings endpoint rejects anonymous, dashboard staff, missing/forged nonce and leaves settings untouched); browser admin+brand 28/28 (plugins-list links, settings form, real media-modal logo pick, save/notice/reload, unreadable palette refused, remove logo, dashboard + login restyled on desktop and phone, logo image loads, sidebar/active colors computed, English UI); regression all still green: Phase 3 HTTP 69/69, capability/unit 249/249, Phase 4 REST/HTML 26/26, Phase 4 browser 45/45; uninstall keep/delete and fresh activation verified. Screenshots reviewed by eye.
- NOT tested: live site, other browsers/real phones, multisite, PHP 7.4/8.2 specifically, WordPress-in-Bangla language pack (only a forced locale string), very long brand names beyond the 60-char cap on tiny screens.
- Known limits: the frontend owner-facing Settings module is not built (gate 3); route slug is still only filter-based; timezone notice still Bangladesh-worded and tied to Bangla UI.
- Test-only fixes (not plugin bugs): expectations updated for the new brand/title, version string, trimmed `#fff` input, no-access page requiring a wp-login session, REST namespace.

## Completed modules
- Phase 1: architecture + environment audit.
- Phase 2: foundation (bootstrap, WC detection, HPOS, activation/deactivation, DB + migrations, `/business/` route). Confirmed passing on the live test site by the user.
- Phase 3: authentication and permissions (below).
- Phase 5: Orders module (list, search, filters, pagination, detail, status update, invoice print) + per-user language button.
- Phase 4: responsive dashboard UI (sidebar, topbar, overview with real WooCommerce counts, navigation, Bangla-first).

## Current implementation state (Phase 3, v0.3.0)
Files added: `includes/class-abm-{access,roles,i18n,auth,rest}.php`, `templates/{login,no-access,shell}.php`, `templates/partials/{head,foot}.php`, `languages/arifi-business-manager-bn_BD.{po,mo}`. Changed: router (delegates to `ABM_Auth::dispatch()`, adds `route_path()` and `send_headers()`), plugin (roles sync on `init`@5, registers access/REST), activator (syncs roles), uninstall (removes roles on opt-in), bootstrap (version 0.3.0).
- Routes (slug `business`): `/business/login/` public; `/business/logout/` POST+nonce only (GET just redirects home); every other path requires login AND `abm_access_dashboard`. Not logged in -> 302 to login with `redirect_to`; logged in without access -> 403 page; non-GET/HEAD on views -> 405. All responses: no-store, noindex, `X-Frame-Options: DENY`, nosniff, same-origin referrer.
- Login: nonce `abm_login`; same generic error for unknown user and wrong password; valid WP account without access is logged out again (403); throttle = 5 failures per username or 20 per IP within 15 min (transients) -> 429; success clears the username counter. Filter `abm_client_ip` maps real client IP behind a proxy.
- Redirects: `ABM_Access::safe_redirect_path()` accepts only same-site relative paths under `/business/` (no scheme/host, `//`, backslash, control chars, `..` incl. encoded, never the login page); anything else -> dashboard home.
- Caps: `abm_access_dashboard` + `abm_view_<module>` for 11 modules + `abm_manage_<module>` for orders, products, inventory, customers, delivery, finance, staff, website, settings (overview/reports view-only) = 21 total. `ABM_Access::can($action,$module,$user_id=null)` requires access cap AND the module cap; unknown actions/modules return false.
- Roles (`read` + abm caps only): `abm_owner` all 21; `abm_manager` view overview, orders, products, inventory, customers, delivery, finance, reports, website + manage orders, products, inventory, customers, delivery, website; `abm_staff` view overview, orders, products, inventory, customers, delivery + manage orders, delivery. `administrator` gets all 21. Synced by `ABM_Roles::sync()` on activation and whenever option `abm_roles_version` differs from `ABM_Roles::VERSION` (bump it after any matrix change); sync removes stale/unknown `abm_*` caps and never touches non-abm caps.
- wp-admin separation: dashboard-only users (access cap but no `manage_options`/`manage_woocommerce`/`edit_posts`) are redirected from wp-admin to `/business/` (admin-ajax excluded), get no admin bar, and `login_redirect` sends them to the dashboard. Administrators/shop managers unaffected.
- REST: `GET /wp-json/arifi-bm/v1/me` (dashboard permission) returns id, name, roles, abm caps. `ABM_REST::permission($action,$module)` is the permission_callback factory for all future module routes (401 not signed in, 403 no cap). Cookie requests without a valid `X-WP-Nonce` are treated as signed-out by core (verified).
- i18n: dashboard UI is Bangla by default (`ABM_I18n`), independent of site locale; option `abm_language` = `en` switches to English. Translation covers all Phase 3 strings; add new strings to the .po and recompile .mo with `msgfmt`.
- (Superseded by Phase 4: the shell is now the real dashboard layout.)

## Current implementation state (Phase 4, v0.4.0)
Files added: `includes/class-abm-ui.php` (icons, strings, JSON config), `includes/class-abm-overview.php` (overview data), `assets/css/app.css`, `assets/js/app.js`. Changed: `templates/shell.php` (full layout), `class-abm-auth.php` (`shell_data()` builds config), `class-abm-rest.php` (+ `/overview`), bootstrap (0.4.0), Bangla .po/.mo (all dashboard strings translated; only 3 admin-side English notices are untranslated by design).
- Layout: server-rendered sidebar (links only for modules the user may view, `data-route`/`data-module`, `aria-current`), topbar (menu button, title, user name + role, POST sign-out), main view. Works without JS for navigation (real URLs); content needs JS (noscript note).
- Routing: History API on real paths (`/business/`, `/business/orders/` ...), Back/Forward supported, deep links work via the server route. Known-but-forbidden module -> "no access" message; unknown -> "not found". Only Overview has content; every other module shows a "coming in a later phase" card.
- JS (`app.js`, vanilla, no deps): config from inert `<script type="application/json" id="abm-config">` (JSON_HEX_* encoded); all data inserted with `textContent` (XSS-safe, verified with a hostile customer name); Intl formatting (bn-BD digits, site timezone, currency symbol from WooCommerce); loading skeletons, error + retry, 401 -> login with a loop guard (sessionStorage, 15 s), invalid nonce -> reload.
- REST `GET /wp-json/arifi-bm/v1/overview` (needs `abm_view_overview`; blocks only included if the user also has the matching view cap): `orders` {today, status_counts for 7 statuses, recent 8 (id, number, status, customer, created ts, total as stored)}, `products` {published, out_of_stock}, `customers` {registered}, `timezone_warning`. WooCommerce CRUD only: `wc_orders_count`, `wc_get_orders` (type `shop_order` so refund records are excluded), `wc_get_products`, `count_users`. No money is summed or calculated (finance deferred); payload has no revenue/sales/profit keys (tested).
- "Today" = since local midnight in `wp_timezone()`; statuses counted = pending, processing, on-hold, completed, cancelled, refunded, failed (drafts excluded). A note shows when the site timezone is UTC and the UI is Bangla.
- Responsive: >900px fixed sidebar; <=900px off-canvas drawer (button, overlay, Escape, closes on navigation); <=720px stat cards 2 columns and the orders table becomes stacked labelled cards; <=380px single column. No horizontal scroll at 390px/820px. Design tokens from the brief (#172B25, #FFF6E3, #C6A36A, #F7F7F4, #FFFFFF); system fonts incl. Bengali stacks (no external fonts/CDNs).
- Cards: today's orders, processing, on-hold, out-of-stock, published products, registered customers (customer role users; guests excluded).

## Database changes
- Phase 5: no schema change; `abm_activity_log` now receives rows (module `orders`, action `status_changed`, details JSON from/to/note flag); user meta `abm_language`.
- Phase 4: none (no new tables, options or roles).
- Phase 3: no tables. New options: `abm_roles_version`, optional `abm_language`; transients `abm_lf_u_*`, `abm_lf_i_*` (login throttle). Roles `abm_owner`, `abm_manager`, `abm_staff` created; 21 `abm_*` caps added to `administrator`.
- (Phase 2) table `{prefix}abm_activity_log`; options `abm_db_version`, `abm_db_lock`, `abm_db_error`, `abm_rewrite_hash`.

## Tests performed
Phase 2 (live test site): user confirmed pass.
Phase 3 sandbox (real WordPress master 7.3-alpha + WooCommerce 11.3.1, PHP 8.3, MariaDB, pretty permalinks, WP_DEBUG_LOG on; debug.log empty): 
- HTTP suite 69/69 PASS: unauthenticated -> login redirect (views and REST 401); login page headers + Bangla; wrong password vs unknown user identical message; correct password without/with forged nonce -> 403 and no session; owner/manager/staff see exactly their modules and REST caps; subscriber, customer and shop_manager with valid passwords are refused and left without a session; 11 hostile `redirect_to` values rejected and a valid deep link kept; logout only via POST+nonce; staff kicked out of wp-admin, admin-ajax allowed, no admin bar; administrator keeps wp-admin and sees 11 modules; POST to views 405; 6th attempt with the correct password blocked (429) while other accounts still log in; REST with cookie but no/garbage nonce denied.
- Capability/unit suite 249/249 PASS: hand-written expected matrix for 8 roles x 11 modules x view/manage, abm roles contain no non-abm caps except `read`, abm users cannot manage_options/manage_woocommerce/edit_posts/edit_shop_orders/etc., `can()` edge cases, user-level deny override, sync repairs tampered roles (stale, unknown and missing caps) without touching foreign caps and is a no-op when current, 19 `safe_redirect_path` cases.
- Lifecycle PASS: deactivate keeps roles; activation hook recreates a deleted role and keeps users' assignments; `abm_language=en` gives English UI; WooCommerce inactive -> routes 404, roles kept, no fatal; uninstall keeps roles by default and removes roles + caps + table only with opt-in.
NOT TESTED (Phase 3): live site, PHP 8.2 specifically, multisite, Cloudflare/cache and real `REMOTE_ADDR`.

Phase 4 sandbox (same rig + seeded WooCommerce data: 12 real orders in 7 statuses incl. a refund record, 9 products incl. draft/private/out-of-stock, 3 customers, currency BDT, tz Asia/Dhaka; real Chromium 158 via Playwright at 1366, 820 and 390 px):
- REST/HTML suite 26/26: 401 unauthenticated, cookie without nonce denied; overview numbers equal independent SQL counts (today=2 incl. boundary orders at +60s/+1800s vs -1s/-1800s around midnight, 7 status counts, 7 published, 3 out of stock, 3 customers); recent list newest-first, limited to 8; no money keys; least privilege (user-level denies of customers/orders remove those blocks; without `abm_view_overview` -> 403); nav per role (staff 6, owner 11, no finance/staff/settings links for staff), `aria-current`, config JSON valid, assets versioned and served.
- Browser suite 45/45: cards and Bangla-digit values correct, greeting, 7 status bars, 8 order rows, Bangla status labels, currency symbol, hostile name rendered as text (no `<img>`, script did not run), no console/page errors, pushState navigation without reload, Back/Forward, deep links, not-found and no-access views, sign-out button, staff restricted, error + retry, 401 loop guard and a real expired session -> login, tablet/phone drawer (open, link closes, Escape, overlay), stacked table on phone, two-column cards, no horizontal scroll. Screenshots reviewed by eye.
- Regression: Phase 3 HTTP 69/69 and capability/unit 249/249 still pass; no plugin lines in debug.log (only sandbox WordPress.org update-check warnings).
Bugs found by these tests and fixed in Phase 4: (1) "Today's orders" counted WooCommerce refund records (now `type => shop_order`); (2) possible infinite login redirect when REST returns 401 while the cookie is still valid (now guarded). Test-only problems (stray `/site` home URL, docroot of the test server, throttle state, timing of the drawer animation, XSS order outside the 8 newest) were fixed in the rig, not the plugin.
NOT TESTED: live site (commerce.arifiemporium.com) for Phases 3 and 4, real phones/Safari/Firefox (only Chromium), PHP 8.2 specifically, large stores (counts are not cached; `count_users()` and `wc_orders_count` are fine for small/medium shops but should be profiled on big ones), Cloudflare/cache.

## Known bugs / risks
- Site timezone is UTC, not Asia/Dhaka (see decisions); fix before reports.
- Login throttle IP counter uses `REMOTE_ADDR`; behind Cloudflare/proxy it may be the proxy IP, so 20 failures from anyone could block everyone on that edge for 15 min. Verify the real value on the live site, otherwise map it with the `abm_client_ip` filter or Cloudflare IP restoration on the host.
- Username throttle lets an attacker lock a known account for 15 min (accepted trade-off; admins still use wp-login).
- Role matrix is fixed in code; owner-editable permissions come with the Staff & Permissions module.
- No user management UI yet: create business users in WordPress (Users -> Add New, role Business Owner/Manager/Staff) until the Staff module exists.
- Password reset is not part of the dashboard login (use wp-login.php "Lost your password?").
- `Requires Plugins` header is enforced only on WP 6.5+.
- Only Overview has content; other modules are placeholders until their phases. No low-stock card yet (needs a reliable threshold query; planned with Inventory, Phase 7).
- Overview is computed live on every load (no cache); add short caching if a large store feels slow.
- Dates show Latin AM/PM next to Bangla digits (browser Intl behaviour); acceptable, revisit with Settings.
- Orders list shows customer names to anyone with `abm_view_orders` (staff included) by design.
- Audit plugin `arifi-env-audit` should be deleted from the test site if still there.
- Cloudflare + page cache must bypass `/business/*` and `/wp-json/arifi-bm/*` (verify in Phase 4).

## Phase 6 — Products (v0.8.0, first implementation; 2026-12-16)

### Implemented
- Added `includes/class-abm-products.php`; product reads/writes use WooCommerce CRUD APIs (`wc_get_products`, `wc_get_product`, `WC_Product_Simple`) and do not query product/order tables directly.
- Added REST endpoints: `GET/POST /products`, `GET/PUT/DELETE /products/{id}`, and `POST /products/image`. Each endpoint has product view/manage capability checks.
- Product list: pagination (20 default, max 50), search by product name, status/category/stock-status filters, product counts and category choices.
- Simple product create/edit: name, SKU, regular/sale price, descriptions, category IDs, publish/draft/pending/private status, stock management/quantity/status, featured image.
- Image upload accepts JPG/JPEG, PNG, GIF and WebP, uses WordPress upload/attachment APIs, and returns attachment ID + medium image URL.
- Product delete moves the item to Trash (not permanent deletion). Product save/trash events are written to the existing activity log.
- Variable/grouped/external products appear in the list and detail is view-only; editing those types is deliberately not implemented in this first pass.
- Added `assets/js/products.js`, product form/list styles, Bangla translations and version bump to 0.8.0.

### Checks performed
- `php -l` passed for every PHP file.
- `node --check assets/js/products.js` passed.
- Manual source review of REST route capability gates, CRUD usage, upload MIME checks, and trash behavior.

### Not yet verified (must test before production)
- WordPress + WooCommerce runtime integration for all REST routes and actual product CRUD.
- Browser tests for list filters, add/edit, image upload, category selection, pagination, trash confirmation and responsive layout.
- HPOS is not directly relevant to product storage, but regression test the existing Orders module with HPOS on and off.
- Verify image upload limits on the target hosting and duplicate SKU error handling.
- Product search currently searches product name; SKU search is not promised in this build.
- At the time of the original audit, variations/variable product editing, gallery, downloadable/virtual options, attributes, shipping/tax advanced options and bulk actions were not included. Later Phase 6A–6D sections supersede this snapshot for implemented capabilities.

### Next
Install v0.8.0 on a staging/test WooCommerce site and test the Products module before beginning Phase 7 (Inventory). Do not let Claude edit these same files until this ZIP has been handed off/synced.


## Phase 6A — Product basics and taxonomies (v0.8.2)
- Added product slug, featured flag and catalog visibility to the product edit/create flow using WooCommerce CRUD setters.
- Added hierarchical product category listing with parent/depth metadata and parent selection when creating categories.
- Added product tag selection/creation using the built-in `product_tag` taxonomy.
- Added brand taxonomy discovery: detects a registered, UI-enabled taxonomy attached to products whose taxonomy key contains `brand`; brand UI remains safely unavailable if none is registered.
- Added taxonomy REST endpoints protected by existing product view/manage capabilities. Product term assignments are written after the product has an ID.
- Added responsive taxonomy form styles and UI strings. Added safe bulk publish, draft and trash actions (maximum 100 IDs per request).
- Automated syntax checks and runtime integration tests are pending; this build must be tested on staging, especially brand plugin compatibility and taxonomy term assignment.


## Phase 6B — Product media and pricing (v0.8.3)
- Added product gallery support for simple products: upload multiple gallery images, display existing gallery thumbnails, remove selected gallery images, and persist gallery attachment IDs through WooCommerce CRUD (`get_gallery_image_ids` / `set_gallery_image_ids`). The existing featured image remains separate.
- Added scheduled sale start/end date-time fields and validation that sale price does not exceed regular price and the end is not before the start.
- Added WooCommerce tax status and tax class selection, populated from the store's configured product tax classes.
- Gallery uploads reuse the existing protected image-upload endpoint and its JPG/PNG/GIF/WebP and 8 MB validation. Gallery is limited to 20 images per product.
- No new database tables/options. Product data remains in WooCommerce.
- Automated syntax and ZIP checks are recorded in DEVELOPMENT_LOG.md. This is not a substitute for runtime testing on the target WordPress/WooCommerce site.
- Scope deliberately excludes the WordPress Media Library picker; image selection currently uses file upload. This should be considered a follow-up if the dashboard needs selecting already-uploaded media.


## Next phase
Phase 6D initial variable-product implementation is in v0.8.5. Before Phase 6E or Phase 7, run staging regression tests for all Phase 6A/6B/6C/6D flows: taxonomy and bulk actions, media, pricing/tax, shipping, linked products, attributes, variation generation, per-variation price/SKU/stock/image/dimensions and product-type conversion. Grouped, External/Affiliate, Virtual and Downloadable product types remain outstanding. Earlier Phase 4B setup/readiness work remains backlog; do not silently skip it.
