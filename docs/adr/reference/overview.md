---
id: wpuf-ref-overview
title: "WP User Frontend 5.0.0 architecture (free plugin)"
status: Accepted
version: 5.0.0
as_of: "free 6be7d1af"
scope: free
ui: both
areas: [overview, boot, admin, frontend, rest, storage, build]
related: [wpuf-adr-0001, wpuf-adr-0009, wpuf-adr-0010, wpuf-adr-0011, wpuf-adr-0012, wpuf-adr-0016, wpuf-adr-0017]
code_paths:
  - wp-user-frontend/wpuf.php
  - wp-user-frontend/includes/Platform/
  - wp-user-frontend/includes/Legacy/
  - wp-user-frontend/src/
last_verified: 2026-12-07
---

# WP User Frontend 5.0.0 architecture (free plugin)

## 1. Purpose and ownership

WP User Frontend (WPUF) lets site members and visitors create and edit content, register, log in, manage an account and buy subscription packs from the site frontend. This page is the one-page picture of the free plugin in 5.0.0 on both UIs: the new UI (React admin and frontend, the default) and the classic UI (a frozen copy of the 4.x code, chosen site-wide, ADR 0010). Each section names the ADR or reference document that holds the detail. The Pro add-on is named only where free offers a public seam for it.

## 2. System context

```mermaid
flowchart LR
    WP["WordPress 6.6+, PHP 8.0+"] --> Free["WP User Frontend (free)"]
    Free --> AddOn["Add-ons, for example the Pro add-on, through public seams"]
    Free --> TP["Third-party plugins: Dokan, WC Vendors, WCMp, ACF, Events Calendar, WP Job Manager, Elementor"]
    Free --> Svc["Services: PayPal, AI providers, n8n"]
    Free -. "release by tag CI" .-> Org["wordpress.org"]
```

In text: WordPress loads free after the PHP and WordPress gate (ADR 0016). Free talks to third-party plugins through `includes/Integrations/` and to outside services through gateways, the AI builder and n8n. An add-on joins through hooks, the container, the shared admin layer and the frontend kit (section 8). Free is released to wordpress.org by tag CI (ADR 0017).

## 3. Boot flow, both UIs

```mermaid
flowchart TD
    A["wpuf.php loads"] --> B{"PHP 8.0 and WP 6.6?"}
    B -- no --> B1["Notice, deactivate, stop"]
    B -- yes --> C["Composer autoload, constants, WPUF_PLATFORM_VERSION"]
    C --> D["plugins_loaded priority 1: VersionGuard stops an outdated add-on"]
    D --> E["instantiate: services from the container"]
    E --> F{"Ui_Switch is_classic_site?"}
    F -- new --> G["New frontend service"]
    F -- classic --> H["Legacy Bootstrap frontend: the 4.x copy"]
    G --> I["Bootstrap boot: register_hooks on Hookable services"]
    H --> I
    I --> J["do_action wpuf_platform_loaded: add-ons register providers"]
    J --> K["init, AJAX requests only: new Ajax service or Legacy Bootstrap ajax"]
```

In text:
1. `wpuf_check_environment()` stops on old PHP or WordPress (ADR 0016).
2. Constants and the autoloader load; `WPUF_PLATFORM_VERSION` is defined.
3. On `plugins_loaded` priority 1 `VersionGuard::stop_outdated_pro()` removes an outdated add-on's boot (ADR 0006).
4. `instantiate()` builds services from the container; `frontend()` picks the new frontend or `Legacy\Bootstrap::frontend()` (ADR 0010). Two services are created directly: `two_factor` and `subscription_packs_block`.
5. `Bootstrap::boot()` calls `register_hooks()` on every `Hookable` service and fires `wpuf_platform_loaded` (ADR 0011).
6. Later, on `init` and only for AJAX requests, `init_ajax()` builds the new `Ajax` service or `Legacy\Bootstrap::ajax()`.

Details: [bootstrap-and-container.md](bootstrap-and-container.md).

## 4. Layers on the new UI

```mermaid
flowchart TD
    UI["React apps: src/admin/apps, src/frontend"] --> REST["REST wpuf/v1: RestController subclasses, Manager"]
    REST --> CAPS["Caps, Rate_Limit on public auth and search routes"]
    REST --> SVC["Services: FormSave, Submission_Service, Account_Service, MemberService, TransactionService, ToolsService, AI services"]
    SVC --> ST["Stores::forms, fields, subscriptions, transactions, subscribers, user_packs, submissions, users, user_directories, settings"]
    ST --> DB["WordPress APIs and wpdb: posts, meta, options, user meta, wpuf_transaction, wpuf_subscribers"]
    SCR["PHP Screens and Renderer: boot data"] --> UI
```

In text: React apps get boot data from PHP screens (admin) or `Renderer` (frontend) and call `wpuf/v1` routes. Each route checks `Caps` and, where public, a rate limit, calls a service, and the service reads and writes only through a store (ADR 0011, ADR 0012).

## 5. Admin app

```mermaid
flowchart LR
    Old["Old URL, for example admin.php?page=wpuf-post-forms"] --> Reg["Screens Registry load: old load step"]
    Reg --> Q{"Classic site and the screen has a classic version?"}
    Q -- no --> R["Redirect to admin.php?page=wp-user-frontend#/post-forms"]
    Q -- yes --> S["Render the 4.x screen from Legacy Screens"]
    R --> App["AppPage: one page, hash routes from every Screen and wpuf_admin_app_routes"]
```

In text: an old admin URL runs its load step in `Screens\Registry::load()`; on a new-UI site it redirects to the app route, on a classic site it renders the 4.x screen when one exists (ADR 0001). Details: [admin-app-and-screens.md](admin-app-and-screens.md).

## 6. Frontend rendering, both UIs

```mermaid
flowchart TD
    SC["Shortcode, block or Elementor widget"] --> Q{"Site UI"}
    Q -- classic --> CL["Legacy Frontend: 4.x PHP templates and jQuery"]
    Q -- new --> R["Frontend Renderer"]
    R --> M{"mounts: known part, shortcode source, bundle built, no theme override?"}
    M -- yes --> APP["React app with boot data, Tailwind kit, REST"]
    M -- no --> PHP["PHP render: block, Elementor, theme override"]
    APP --> SUB["Submit: REST, Submission_Context runs the classic handlers and hooks"]
```

In text: on a classic site every shortcode renders the 4.x PHP. On a new-UI site `Renderer::mounts()` decides; the block, Elementor widgets and theme overrides keep the PHP render; submissions run the classic handlers inside `Submission_Context`, so hooks fire (ADR 0009, ADR 0013). Details: [frontend-render-and-styling.md](frontend-render-and-styling.md).

## 7. New UI and classic UI side by side

```mermaid
flowchart LR
    V["wpuf_general admin_ui, filter wpuf_ui; nothing stored means new"] --> N["New UI"]
    V --> C["Classic UI"]
    N --> N1["Admin: React app on page wp-user-frontend"]
    N --> N2["Frontend: Renderer and React apps"]
    N --> N3["Server: REST wpuf/v1, stores"]
    C --> C1["Admin: Legacy Screens, Vue builder, Settings_API"]
    C --> C2["Frontend: Legacy PHP and jQuery"]
    C --> C3["Server: 4.x admin-ajax actions"]
    N3 --> D["Shared: posts, meta, options, tables, gateways"]
    C3 --> D
```

In text: one value picks the UI for the whole site (ADR 0010). Both UIs read and write the same data (ADR 0003). Details: [classic-ui-copy.md](classic-ui-copy.md).

## 8. Extension seams (free side)

```mermaid
flowchart TD
    F["Free"] --> X1["PHP hooks wpuf_*, kept from 4.x"]
    F --> X2["Container and wpuf_platform_loaded"]
    F --> X3["window.wpuf shared admin layer and @wpuf/frontend-kit"]
    F --> X4["JS hooks and slots in src/admin/shared/filters.js"]
    F --> X5["Contracts: App_Renderer, Form_Schema_Provider, Rate_Limiter"]
    F --> X6["Filters: wpuf_admin_app_routes, wpuf_rest_controllers, wpuf_settings_sections, wpuf_settings_fields, wpuf_payment_gateways, wpuf_account_sections, wpuf_ud_*"]
    A["An add-on"] --> X1
    A --> X2
    A --> X3
    A --> X4
    A --> X5
    A --> X6
```

In text: an add-on registers providers on `wpuf_platform_loaded`, builds admin screens against `window.wpuf` (ADR 0002), extends React screens through JS hooks and slots, resolves free services by contract, adds routes, REST controllers, settings, gateways and account sections through filters, and hooks the kept PHP hooks (ADR 0014). Details: [hooks-slots-and-extension-seams.md](hooks-slots-and-extension-seams.md).

## 9. Data model

```mermaid
flowchart LR
    FP["wpuf_forms posts: post forms"] --> FM["meta wpuf_form_settings, notifications, integrations"]
    FP --> FI["wpuf_input child posts: fields"]
    SP["wpuf_subscription posts: packs"] --> SM["pack meta"]
    UD["wpuf_user_listing posts: directories"] --> UDJ["settings JSON in post_content"]
    OR["wpuf_order posts: pending bank payments"]
    O["options: wpuf_general, wpuf_payment and the other groups"]
    T["tables: wpuf_transaction, wpuf_subscribers"]
    U["user meta: _wpuf_subscription_pack, billing, profile fields, verification"]
```

In text: post forms are `wpuf_forms` posts with `wpuf_input` child posts and `wpuf_form_settings` meta. Packs are `wpuf_subscription` posts with meta. Directories are `wpuf_user_listing` posts with JSON settings. Pending bank payments are `wpuf_order` posts. Plugin settings are option groups. Payments use the `wpuf_transaction` and `wpuf_subscribers` tables. Details: [data-stores-and-database.md](data-stores-and-database.md), [settings.md](settings.md).

## 10. Build and release

```mermaid
flowchart LR
    T["Tag vX.Y.Z on the organisation repository"] --> FC["deploy-org.yml"]
    FC --> F1["version-replace check, pnpm build, POT, composer no-dev, verify-build, zip.mjs"]
    F1 --> F2["GitHub Release and deploy to wordpress.org"]
```

In text: a `v*` tag stamps and checks placeholders, builds with pnpm, makes the POT, verifies the build and zips, then publishes and deploys (ADR 0017). Details: [build-release-and-testing.md](build-release-and-testing.md).

## 11. Coverage table

Every area of the free plugin, how it runs on each UI, and where it is documented. "Verified" means the row's code paths were opened at free `6f5b6dec`.

| Area | New UI | Classic UI | ADR or document | Verified |
|---|---|---|---|---|
| Boot, PHP and WordPress gate | `wpuf.php` gate, container | same gate, Legacy services | 0016, 0011, [bootstrap](bootstrap-and-container.md) | yes |
| Add-on version pairing | `Platform\VersionGuard` | same | 0006, [upgrades](upgrades-and-version-guards.md) | yes |
| UI switch | `Admin\Ui_Switch` | same value | 0010, [classic copy](classic-ui-copy.md) | yes |
| Container, providers | `includes/Platform/` | not used by Legacy code | 0011 | yes |
| Stores and data access | `includes/Platform/Stores/` | 4.x direct queries | 0011, 0003, [data](data-stores-and-database.md) | yes |
| REST | `Platform\REST\*` | 3 frozen controllers | 0012, 0005, [REST](rest-api-and-permissions.md) | yes |
| admin-ajax | 2 account actions and 4 two-factor enrolment actions | 4.x actions (`Legacy/Frontend/Ajax.php`) and the 4 two-factor actions | 0005 | yes |
| Admin app and screens | `Admin\App\AppPage`, `Admin\Screens\*` | `Legacy\Screens\*` | 0001, [admin](admin-app-and-screens.md) | yes |
| Shared admin JS layer | `admin-runtime`, `admin-ui` | 4.x Vue | 0002 | yes |
| Admin CSS | `tools/admin-css` Tailwind 4 | `assets/legacy/css` | 0008 | yes |
| Post form builder and fields | React `src/admin/apps/form-builder`, `Builder\*`, `includes/Fields/` | 4.x Vue builder | 0004, [builder](form-builder-and-fields.md) | yes |
| Plugin settings | React Settings, `wpuf/v1/settings` | `Settings_API`, `options.php` | 0007, [settings](settings.md) | yes |
| Post submission, guests, edit, delete | `Renderer`, `Submission_Service`, `Post_Form_Handler` | Legacy `Frontend_Form_Ajax` | 0018 to 0024, [posts](post-forms-and-submission.md) | yes |
| Account page, member dashboard | React apps, `Account_Service`, `Dashboard_Service` | Legacy PHP | 0029, 0020 | yes |
| Login, password, two-factor, registration | React login, `LoginController`, `Simple_Login`, `TwoFactor`, `Registration` | Legacy `Simple_Login`, `Registration`; same `TwoFactor` | 0025 to 0028, 0041, [login](registration-login-and-profile.md) | yes |
| Frontend CSS | Tailwind 4 kit, `tw.css` | `assets/legacy` | 0013 | yes |
| Subscriptions, packs, checkout | React plans and checkout, `Payment_Flow`, `Checkout_Service` | Legacy pack screens, `Payment` copy; same `Payment_Flow` | 0030 to 0037, [payments](subscriptions-payments-and-transactions.md) | yes |
| Gateways and transactions | `Gateway_Manager` (PayPal, Bank), `TransactionService`, `wpuf_transaction` | same gateways, Legacy list tables | 0038, 0039, 0040 | yes |
| Notifications | form notifications, `prepare_mail_body()` | Legacy copy | 0042 | yes |
| AI form builder | `includes/AI/`, React `ai-form-builder` | 4.x AI page | 0043 | yes |
| Onboarding | `Platform\Onboarding\*`, React `onboarding` | 4.x wizard | 0044 | yes |
| User directory | free services, REST, React apps | 4.x free module | 0015, [directory](user-directory.md) | yes |
| Add-on shortcode fallbacks | `Shortcode::pro_restriction_fallback()` | same | 0045 | yes |
| Integrations | `includes/Integrations/` | same classes | [integrations](integrations.md) | yes (class list) |
| Blocks and widgets | post form and subscription packs blocks, Login widget | same | 0009 | yes |
| Privacy | `WPUF_Privacy.php` exporters and erasers | same | [security](security-model.md) | listed only |
| Posting lock and `wpuf_can_post` | `Pack_Display::force_pack_permission()` | same | 0046 | yes |
| Edit permission settings | `wpuf_user_can_edit_post()` | same | 0047 | yes |
| Free packs and pack at registration | `Checkout_Service`, `Pack_Post_Type` | 4.x payment page | 0048 | yes |
| Expiry reminder flags | `UserPackStore` | same | 0049 | yes |
| Restricted content while an add-on is stopped | `VersionGuard::keep_restricted_content()` | same | 0050 | yes |
| Admin area access | `Admin::block_admin_access()` | same | 0051 | yes |
| Form import and export | `ToolsService` | 4.x Tools page | 0052 | yes |
| Usage tracking (Appsero) | `WeDevs_Insights` | same | 0053 | yes |
| Recurring pack gateways | `Checkout_Service::recurring_gateways()` | all gateways | 0054 | yes (live) |
| Captcha | reCAPTCHA and Turnstile fields, login captcha | same | 0055 | yes (code) |
| Customizer, dashboard metabox, shortcode button, form preview, `Encryption_Helper`, `includes/Log`, frontend post revisions, edit-link override | listed | listed | none | listed only |
| Hooks contract | kept hooks, bridge, deprecations | 4.x hooks | 0014, 0004, [hooks](hooks-slots-and-extension-seams.md) | yes |
| Security model | `Caps`, nonces, rate limits, escaping, `JsonOutputGuard` | 4.x checks plus security fixes | 0012, 0005, [security](security-model.md) | yes |
| Build, release, tests | pnpm, `bin/*`, `deploy-org.yml`, PHPUnit, jest, Playwright, contracts | `bin/build.sh --legacy` | 0017, [build](build-release-and-testing.md) | yes |
| Upgrades | `includes/upgrades/` (up to 4.3.9), no 5.0.0 data upgrade | same | 0003, [upgrades](upgrades-and-version-guards.md) | yes |

## Known limits in 5.0.0

- Guest post submissions and uploads are rate limited per address on the new UI (5 a minute and 30 an hour; 30 a minute and 200 an hour); the classic UI's are not (ADR 0012).
- A form entry limit counts only published posts; whether pending posts should count is an open owner decision (ADR 0021, wpuf-pro#2020).
- Bank is not offered for recurring packs on the new UI but is on the classic UI (ADR 0054).
- Product bugs found while writing these docs are tracked under wpuf-pro#1994; each affected ADR names its issue in Known gaps, and those fixed before release on 2026-12-07 are marked "Fixed before release".
- The classic copy stays frozen at 4.3.16 and is removed in a later major release (ADR 0010).
- `wpuf_payment[sandbox_mode]` is a setting with no reader, carried from 4.x ([settings.md](settings.md)).
- Free stores post expiration dates but does not apply them (ADR 0034).

_Verified against free `6be7d1af` on 2026-12-07; checks are listed in [verification-5.0.0.md](verification-5.0.0.md)._
