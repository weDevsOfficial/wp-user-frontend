---
id: wpuf-ref-admin-app-and-screens
title: "Admin app, screens and the classic admin pages"
status: Accepted
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [admin, routing]
related: [wpuf-adr-0001, wpuf-adr-0002, wpuf-adr-0008, wpuf-adr-0010]
code_paths:
  - wp-user-frontend/includes/Admin/App/ includes/Admin/Screens/ includes/Admin/Ui_Switch.php src/admin/ includes/Legacy/Screens/
last_verified: 2026-12-31
---

# Admin app, screens and the classic admin pages

## 1. Purpose and ownership
**[Free]** Every admin screen of the new UI runs in one React app on `admin.php?page=wp-user-frontend` (ADR 0001); the classic UI renders the 4.x pages (ADR 0010).

## 2. Entry points and bootstrap
- `free:includes/Admin/App/AppPage.php::load()`: loads every in-app screen and the bundles.
- `free:includes/Admin/Screens/Registry.php::load()`: old slugs; redirects or renders the classic page (`::classic()`).
- `free:src/admin/app/client.js` (`registerScreen`): JS screen registry.

## 3. Key classes
- `Admin\Screens\Screen` (`free:includes/Admin/Screens/Screen.php::app_routes()`) and its screens in `includes/Admin/Screens/`: AiFormBuilder, CouponsPromo, Dashboard, Help, ModulesPreview, Onboarding, PostFormsList, Premium, RegistrationPromo, Settings, Subscribers, Subscriptions, Tools, Transactions, UserDirectories, Welcome.
- `Admin\Screens\ModulesPreview` (free without Pro, route `#/modules`): the free modules with a switch and the Pro modules as a preview (`free:includes/Free/Modules_Preview.php::pro_modules_info()`, filled by hand, not from Pro's `pack.json`).
- `Admin\Ui_Switch` (`free:includes/Admin/Ui_Switch.php::screens()`).

## 4. Execution flow
1. The admin opens any WPUF admin URL.
2. An old slug runs `Registry::load()`: on a new-UI site, the old load step then a redirect to the hash route; on a classic site with a classic version, the 4.x page.
3. `AppPage` prints the app root with boot data from every screen; the React router mounts the route's screen.

## 5. Hooks
- Fired: `wpuf_admin_app_routes` (`free:includes/Admin/App/AppPage.php::routes()`), `wpuf_admin_ui_screens`, `wpuf_admin_ui_switched`, the 4.x `wpuf_load_*` hooks.
- JS: hook and slot names in `free:src/admin/shared/filters.js`.

## 6. Data storage
Screens read and write through stores (ADR 0011); the UI value is `wpuf_general[admin_ui]`.

## 7. REST and AJAX endpoints
Each screen calls its `wpuf/v1/admin/*` routes ([rest-api-and-permissions.md](rest-api-and-permissions.md)).

## 8. Permissions
Menu pages use `wpuf_admin_role()`; routes use `Caps` (ADR 0012).

## 9. Classic UI
`includes/Legacy/Screens/` holds the 4.x Post_Forms, Settings, Subscribers, Subscriptions, Tools, Transactions and User_Directories pages; they load only when `Ui_Switch::is_classic_site()` is true.

## 10. Dependencies
`@wedevs/plugin-ui` through the shared layer (ADR 0002); Tailwind 4 sheets (ADR 0008).

## 11. Extension points
`wpuf_admin_app_routes`, `wpuf_admin_ui_screens`, `window.wpuf` registries and slots; an add-on adds its own `Screen` classes from its providers.

## Known gaps
- The Pro preview on the Modules page has 19 modules: Razorpay is missing (User Directory is there as a free module).
- Two texts of the preview say more than the Pro modules do: Zapier "form submissions" (it sends sign-ups only) and SEO Settings.

_Verified against free `6f5b6dec` on 2026-12-07; checks are listed in [verification-5.0.0.md](verification-5.0.0.md)._
