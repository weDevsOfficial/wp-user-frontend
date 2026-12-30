---
id: wpuf-adr-0001
title: "Every admin screen is one React app and old admin URLs redirect to its routes"
status: "Accepted (amended 2026-12-07 for the classic UI, 2026-12-09 for WordPress 7.2 and the plugin menu; amended 2026-12-29 for the media window sheets; amended 2026-12-30 for the loading line and lazy screen bundles)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [admin, routing, screens]
related: [wpuf-adr-0002, wpuf-adr-0010, wpuf-adr-0012]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Admin/App/AppPage.php
  - wp-user-frontend/includes/Admin/Screens/
  - wp-user-frontend/src/admin/app/
last_verified: 2026-12-09
---

# Every admin screen is one React app and old admin URLs redirect to its routes

Status: Accepted (amended 2026-12-07 for the classic UI, 2026-12-09 for WordPress 7.2 and the plugin menu; amended 2026-12-29 for the media window sheets; amended 2026-12-30 for the loading line and lazy screen bundles)

## Summary

On a new-UI site every User Frontend admin screen is one React app on `admin.php?page=wp-user-frontend` with hash routes, and every old admin URL runs its load step and then redirects to the matching route. 4.x had one WordPress admin page per screen; 5.0.0 has one page.

## Context

- 4.x loaded each screen (forms list, builder, subscriptions, settings, tools, transactions) as its own admin page with its own scripts and a full page load.
- Bookmarks, e-mails, third parties and add-ons link to the old slugs (`page=wpuf-post-forms`, `page=wpuf_subscription`, `page=wpuf-settings`), and some hook their `load-` actions.

## Rule

- **[Free] new UI.** One page with slug `AppPage::SLUG` = `wp-user-frontend` (`free:includes/Admin/App/AppPage.php::SLUG`).
- **[Free] new UI.** Routes come from every screen's `app_routes()` (`free:includes/Admin/Screens/Screen.php::app_routes()`), collected by `AppPage::routes()` and filtered by `wpuf_admin_app_routes` (`free:includes/Admin/App/AppPage.php::routes()`). An add-on adds routes through the same filter or its own screens.
- **[Free] new UI.** `AppPage::load()` runs the load step of every in-app screen on the one page and enqueues the bundles; stylesheets are held per route (`::route_style_tag()`), except WordPress's core admin sheets (`colors` and what it needs, such as `buttons`), which every admin page prints and which stay loaded for all routes (`::resolved_styles()`). Amended 2026-12-29: the sheets of the media window (`media-views`, `imgareaselect`) are never held, since `wp_enqueue_media()` works once a request and only the first screen that asks would own them.
- **[Free] new UI.** Old slugs stay registered. Their `load-` hook calls `Screens\Registry::load()` (`free:includes/Admin/Screens/Registry.php::load()`), which runs the old load step, so `wpuf_load_*` hooks fire, then redirects with `wp_safe_redirect()` (`::load_and_redirect()`).
- **[Free] new UI.** `wpuf_admin_app_enabled()` returns `true` and `wpuf_is_admin_app()` tells code it runs on the app page (`free:includes/functions/admin-app.php::wpuf_admin_app_enabled()`, `::wpuf_is_admin_app()`).
- **[Free] new UI.** A route switch loads the new route's held sheets first (`free:src/admin/app/index.js::preloadStyles()`), then swaps the screen inside a view transition where the browser has one (old screen out in 90ms, new one in 160ms, the page header stays put); without the View Transitions API, or with reduced motion, the swap is instant. An error while mounting inside the transition is logged and shows the not-found card.
- **[Free] new UI.** Every screen with the shared `PageHeader` offers two menus (`free:src/admin/shared/ui/MenuBar.jsx`): WordPress's admin menu (default) or the plugin menu (a left icon rail listing every item, then the way back to WordPress's menu; the header row keeps its logo, name and buttons, without pills). The choice is per browser (`localStorage` key `wpuf-admin-menu`), nothing is stored on the server; from 783px wide the plugin menu hides WordPress's menu (body class `wpuf-menu-plugin`), on smaller screens WordPress's menu stays. With WordPress's menu collapsed (folded, auto-folded or on a phone) the header shows every item as a pill instead, the rest under "More" (`free:src/admin/shared/ui/PageHeader.jsx`, `top` = `! plugin && collapsed`). Screens without the page header keep WordPress's menu; the form builder and the AI form builder fold it to its icon rail on open and open it again on leave (`free:src/admin/apps/form-builder/skeleton.js::foldMenu()`, `::unfoldMenu()`).
- **[Free] classic UI.** `Registry` asks `Admin\Ui_Switch` (`free:includes/Admin/Screens/Registry.php::classic()`) and renders the frozen 4.x screen from `includes/Legacy/Screens/` instead of redirecting. Screens with no classic version (Modules, Help, Premium) still open the app route (ADR 0010).
- **[Free] Amended 2026-12-30, new UI.** A screen's bundle is not loaded with the page: its script tag is held back and the app loads it when one of the screen's routes opens (`free:includes/Admin/App/AppPage.php::route_script_tag()`, `::is_screen_script()`; `free:src/admin/app/index.js::loadScripts()`). A bundle that an add-on's script depends on still loads with the page. The bundles of Subscriptions and the AI builder load with the page.
- **[Free] Amended 2026-12-30, new UI.** A thin line at the top (`#wpuf-top-line`) runs until the screen has what it asked for, and the old screen stays until the new one is ready. A bundle that does not arrive shows a card with "Try again"; the app never reloads the page by itself.
- **[Free] Amended 2026-12-30, new UI.** A route added with `wpuf_admin_app_routes` that names no `mode` opens its own page (`mode` is `page`); one that runs in the app says `'mode' => 'app'`.

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `wpuf_general[admin_ui]` | Settings > General Options > Interface, the Settings notice, the footer link | `new` (nothing stored means new) | `classic` renders the frozen 4.x admin pages instead of the app routes. |

## Worked example

- An admin opens a bookmark `admin.php?page=wpuf-settings` on a new-UI site. `Registry::load()` runs the old load step, then redirects to `admin.php?page=wp-user-frontend#/settings`. On a classic-UI site the same URL shows the 4.x Settings page.

## Edge cases

- A third party that printed markup on an old WPUF admin page has nothing to print on: the page redirects before output. Its `load-` hook still fires.
- All in-app bundles download on the first visit to the app page.

## Why

- One page removes the page load between screens and gives one place for notices, titles, menu highlight and unsaved-change guards.

## Consequences and risks

- Add-on routes that share a path with a free promo route replace it (for example a registration forms screen replaces the promo).
- Deep links must use the hash route; `wpuf_admin_app_url()` builds them.
- WordPress 7.2 ends a request for an admin page that no menu registers in a 404 ("The requested page does not exist.") and fires `wp_admin_page_not_found` before `admin_page_access_denied`. Free's old slugs stay registered, so they are not affected; an old URL whose page is no longer registered must redirect on `wp_admin_page_not_found` as well (the Pro add-on's old mail-module pages do, on both actions).

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do add an admin screen as a `Screen` subclass with `app_routes()`, registered in `Screens\Registry`.
- Do keep an old slug registered and redirecting when you move a screen.
- Do not print markup on an old admin page.
- Do not reload the page between routes; use the app router.
- Do add a new admin screen to the menu through its route, so the plugin menu's rail (and the pills shown with WordPress's menu collapsed) list it; do not hard-code a second menu.
- Do not store the menu choice on the server; it is a per-browser preference.
- Do redirect an unregistered old admin page on `wp_admin_page_not_found` (WordPress 7.2+) and on `admin_page_access_denied` (older WordPress); hooking only the second shows a 404 on 7.2.
- Do enqueue a screen's scripts again when a load step runs a second time; a guard that skips them makes the app think the bundle is missing.

## Related

- ADR 0002, ADR 0010, [reference/admin-app-and-screens.md](reference/admin-app-and-screens.md).

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07, menu and WordPress 7.2 parts against free `9653f9a8` on 2026-12-09; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
