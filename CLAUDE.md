# WP User Frontend: CLAUDE.md

## What This Is

WP User Frontend (WPUF) is a WordPress plugin that enables frontend content management: post submission, user registration/login, dashboards, subscriptions, guest posting, content restriction, and AI form building. Requires PHP 8.0+ and WordPress 6.6+ (`wpuf.php` header, `WPUF_MIN_PHP`, Composer `config.platform.php` 8.0); on an older PHP the plugin shows a notice and switches itself off. Building needs Node from `.nvmrc` (`engines.node`) and the pnpm version pinned in `packageManager`.

Since 5.0.0 free and Pro are released together with the same version: each one refuses an older partner (platform version checks in free's `Platform\VersionGuard` and Pro's `Platform_Guard`, ADR 0006) and shows a notice with a one-click "Update ... now" button (a fresh update check, then WordPress's own plugin upgrade). Nothing is force-updated; in either case free keeps running as the free plugin and Pro stays off until both versions match. Details: `docs/architecture.md`, boot flow step 4.

## Skill Routing (invoke these, don't re-explain them)

The `.claude/skills/` directory has procedural HOW-TOs. **Invoke the matching skill before starting work.**

| When you're about to… | Invoke |
|---|---|
| Write or modify PHP | [`wpuf-backend-dev`](.claude/skills/wpuf-backend-dev/SKILL.md) |
| Write or modify React / JS / CSS | [`wpuf-frontend-dev`](.claude/skills/wpuf-frontend-dev/SKILL.md) |
| Review a PR or code change | [`wpuf-code-review`](.claude/skills/wpuf-code-review/SKILL.md) |
| Write or run tests (PHPUnit, jest, Playwright e2e, REST) | [`wpuf-test-automation`](.claude/skills/wpuf-test-automation/SKILL.md) |
| Cut a free release (with the Pro companion release) | [`wpuf-release`](.claude/skills/wpuf-release/SKILL.md); Pro has `wpuf-pro-release` in its own repo |
| Sharpen a fuzzy plan into a glossary and ADRs | [`grill-with-docs`](.claude/skills/grill-with-docs/SKILL.md) |

## Deeper Docs (read on demand)

| Topic | File | When to read |
|---|---|---|
| Architecture (directory layout, init flow, services, REST, payments, fields) | [`docs/architecture.md`](docs/architecture.md) | New to the codebase, or touching a subsystem you don't know |
| Coding standards & patterns | [`docs/conventions.md`](docs/conventions.md) | Before writing non-trivial code |
| Build & test commands | [`docs/build-and-test.md`](docs/build-and-test.md) | Before running lint/build/tests |
| Hooks (PHP rules, generated index, JS hooks, Vue -> React migration) | [`docs/hooks/`](docs/hooks/php.md) | Before adding, moving or retiring a hook |
| Slots on admin React screens | [`docs/slots/README.md`](docs/slots/README.md) | Before injecting UI into an admin React screen |
| Settings React | [`docs/settings-screen.md`](docs/settings-screen.md) | Before adding or changing a setting |
| Architecture decisions and business rules (5.0.0, free plugin, both UIs) | [`docs/adr/README.md`](docs/adr/README.md) | Before changing a subsystem; start with its "Start here by task" table |

Per-directory `CLAUDE.md` files auto-load when Claude works in that path:
- [`includes/Fields/CLAUDE.md`](includes/Fields/CLAUDE.md): form field contract & conventions
- [`tests/e2e/CLAUDE.md`](tests/e2e/CLAUDE.md): Playwright patterns

## Non-Negotiables

- **Preserve existing behavior.** Hooks, filters, public methods, REST routes, template paths, and shortcodes are contracts: don't change signatures or drop parameters silently.
- **Legacy code stays.** The site frontend, field types and payments coexist with the React admin platform intentionally. (Not the same as `includes/Legacy/`: that folder is the frozen develop copy of the classic UI, see below.) Don't rewrite legacy code without explicit permission; renamed classes keep a `class_alias` stub at the old name.
- **Free/Pro split matters.** Never assume Pro features exist. Detect with `class_exists('WP_User_Frontend_Pro')`.
- **Scope discipline.** No drive-by refactors. Note unrelated issues separately instead of fixing them inline.

## Admin platform (5.x)

Every admin screen runs on a FlyHR-style platform (`includes/Platform/`, `includes/Admin/Screens/`, `src/admin/`, `@wedevs/plugin-ui` with the old Vue look, Dokan-style hooks) as one React app on `admin.php?page=wp-user-frontend`; old admin URLs redirect to their route. Read [`docs/architecture.md`](docs/architecture.md) first (boot flow and the "where is X" map). Rules: stored data frozen (untouched save changes nothing), WPUF keeps firing every hook it owns, Pro modules and User Directory are not edited to fix a core regression, every button is the shared `Button` wrapper, pnpm only (no `package-lock.json` in the root), tracked docs are committed with the work. Planning docs (`docs/CONTEXT.md`, `openspec/`) are local and stay out of git; `docs/adr/` is tracked and never shipped.

**Two UIs: new and classic (ADR 0010).** Every site, fresh or updated from 4.x, runs the new UI unless an admin chose the classic one: `wpuf_general[admin_ui]` = new|classic (nothing stored means new), `Admin\Ui_Switch`, filter `wpuf_ui`. The Settings screen shows a "Switch to the classic design" notice and every User Frontend admin screen has a footer switch; one choice covers the admin and the frontend. The classic code is a frozen copy of develop under `includes/Legacy/` (free and Pro) and `assets/legacy/`; it loads only when `Ui_Switch::is_classic_site()` (Pro `Pro\Legacy\Bootstrap::classic()`), never on a new-UI site, and new code never calls into it. Do not edit the copies except for marked "Added to / Changed in develop's copy" fixes. They were re-synced from every 4.x release with `bin/build.sh --legacy=<tag>` (Pro `tools/build.sh`); the copy is the #110 integration of 4.3.16 / 4.2.21 (`includes/Legacy/DEVELOP_REF`). On 2026-12-15 a security-only 4.3.16 / 4.2.21 shipped from develop; every fix in it came from this branch and is already in both UIs, so the copies were not re-synced. No further 4.x releases are planned, and the copies go away in a later major release.

Where to fix what:
- **Bugs and enhancements**: fix them in the new UI (React under `src/`, PHP under `includes/Platform/`, `includes/Frontend/`, the REST controllers). Touch `includes/Legacy/` only when the bug sits in code both UIs run.
- **Security fixes cover both UIs in the same PR**: find every path (grep both plugins, both UIs: the new code, the shared classes and the `Legacy/` copies) and fix each one.

## Quick Reference

### Entry Point
- `wpuf.php`: Main plugin file, defines constants, loads autoloader, bootstraps `WP_User_Frontend` singleton

### Initialization Flow
1. `wpuf.php` loads Composer autoloader (`vendor/autoload.php`)
2. Defines constants (`WPUF_VERSION`, `WPUF_FILE`, `WPUF_ROOT`, etc.)
3. Creates `WP_User_Frontend` singleton via `wpuf()` helper
4. Includes `wpuf-functions.php` (the `includes/functions/<domain>.php` helpers) and the reCaptcha libs; classes load through Composer
5. On `plugins_loaded`: loads insights tracker, free/pro loader, upgrades, then `instantiate()` builds every core service from the platform container (`Platform\Providers\PluginServiceProvider`, eager, in the old order) into `$this->container[]` and boots the platform (`wpuf_platform_loaded`)
6. Services available via magic getter: `wpuf()->service_name`

### Directory Structure

```
wp-user-frontend/
├── wpuf.php                # Main plugin file & bootstrap class
├── wpuf-functions.php      # Loads the includes/functions/<domain>.php helpers
├── includes/               # PHP backend (323 files outside includes/Legacy/; Legacy/ = classic UI copy, ADR 0010)
│   ├── Admin/              # Admin settings, menus, subscription management
│   ├── Ajax/               # AJAX handlers (forms, uploads, addresses)
│   ├── AI/                 # AI form builder (config, prompts, REST)
│   ├── Blocks/             # Post form block (classic render)
│   ├── Builder/            # Builder boot data, save, hook bridge, retired-hook deprecations
│   ├── Fields/             # Form field types (20+ field classes)
│   ├── functions/          # Global helpers split by domain (loaded by wpuf-functions.php)
│   ├── Free/               # Free version functionality & pro prompts
│   ├── Frontend/           # Frontend forms, dashboard, registration, payments
│   ├── Hooks/              # Form settings cleanup hooks
│   ├── Integrations/       # Third-party integrations (ACF, Dokan, WC Vendors, n8n)
│   ├── Traits/             # Shared traits (FieldableTrait, TaxableTrait)
│   ├── Widgets/            # WordPress widgets
│   ├── Data/               # Data layer classes
│   ├── Platform/           # Container, providers, REST (Manager + Controllers), stores, Caps, Onboarding services
│   ├── upgrades/           # Version migration scripts
│   └── Abstracts/          # Abstract base classes
├── src/                    # React source (no Vue left)
│   ├── admin/              # React admin: app/ (runtime), apps/<screen>/, shared/
│   ├── frontend/           # React frontend: kit, forms, account, login (Renderer)
│   ├── css/                # Admin + frontend source styles
│   └── js/                 # Blocks, user directory
├── templates/              # Overridable PHP templates
│   ├── dashboard/          # User dashboard templates
│   ├── subscriptions/      # Subscription plan templates
│   ├── dokan/              # Dokan marketplace integration templates
│   ├── wc-marketplace/     # WC Marketplace integration templates
│   └── *.php               # Login, registration, account, post submission
├── assets/                 # Compiled CSS/JS output
│   ├── css/                # Compiled stylesheets
│   ├── js/                 # Compiled JS bundles
│   ├── images/             # Static images
│   └── vendor/             # Third-party vendor assets
├── Lib/                    # Third-party libraries
│   ├── Gateway/            # Payment gateways (PayPal, Bank)
│   ├── Appsero/            # License & analytics
│   └── *.php               # reCaptcha, settings API, insights
├── modules/                # Self-contained feature modules
│   └── user-directory/     # User directory module (own npm project)
├── tests/
│   ├── e2e/                # Playwright E2E + parity tests
│   ├── php/                # PHPUnit suite (WordPress test library)
│   └── contracts/          # Hook / endpoint / runtime contract snapshots
├── config/                 # Configuration files
└── languages/              # Translation files
```

### Key PHP Files
- `wpuf-functions.php`: loads the global helpers split by domain under `includes/functions/`
- `includes/Assets.php`: Script/style registration and enqueuing
- `includes/Frontend_Render_Form.php` / `includes/Render_Form.php`: Core form rendering engine
- `includes/User_Subscription.php`: Subscription plan management
- `includes/Installer.php`: Plugin activation, DB table creation
- `includes/API.php`: builds the three frozen REST controllers (`wpuf()->api`); routes are registered by `Platform\REST\Manager`
- `includes/AI_Manager.php`: AI form builder orchestration

### Service Container
The platform container (`WeDevs\Wpuf\Platform\Container`) builds every service: `wpuf()->platform()->get( Class::class )`. Service providers in `includes/Platform/Providers/` (`Plugin`, `Core`, `Store`, `Rest`, `Admin`, `Frontend`, `Ai`) register them; Pro adds its providers on `wpuf_platform_loaded`. Storage goes through the stores (`Platform\Stores\Stores::forms()`, `::fields()`, `::subscriptions()`, `::settings()`, `::transactions()`, `::subscribers()`, `::user_packs()`, `::submissions()`, `::users()`, `::user_directories()`, `::posts()`, `::partials()`).
The legacy keys stay as an array with magic `__get()` (`wpuf()->service_name`), filled from the same container instances (`PluginServiceProvider::SERVICES`):
`assets`, `subscription`, `fields`, `customize`, `bank`, `paypal`, `gateway_manager`, `api`, `integrations`, `ai_manager`, `post_form_block`, `admin`, `frontend`, `ajax`, `setup_wizard`, `pro_upgrades`, `privacy`, `widgets`, `tracker`, `free_loader`, `upgrades`

### Frontend Architecture
- **React** for every admin screen (`webpack.admin.config.js`, wp-scripts) and the frontend shortcodes (`webpack.frontend.config.js`: post / edit / registration / profile forms, login screens, account, plans, checkout; mounted by `Frontend\Renderer`); no Vue is left
- **jQuery** (legacy) for the classic render, which stays where `Frontend\Renderer` does not mount React: a theme template override, the post form block and Elementor widgets, an unbuilt app, and older frontend interactions
- **Grunt** runs the Tailwind CSS 3 CLI for the classic account sheet (`src/css/frontend/account.css` to `assets/css/frontend/account.css`) and `frontend-subscriptions.min.css`, and the POT step; no LESS, Vite or JS minify step (the classic jQuery files and their CSS are served as written). The React plans and checkout CSS come from the frontend webpack build
- **CSS**: admin screens use Tailwind 4 with plain classes, scoped per screen (`tools/admin-css`); the React frontend uses Tailwind 4 plain classes scoped under `.wpuf-frontend` (`tools/admin-css/frontend.mjs` -> `assets/css/frontend/tw.css`) on the kit's UI primitives (`src/frontend/kit/ui/`), with hand-scoped CSS only where a primitive cannot own the look (docs/architecture.md, "Frontend UI (Tailwind)"); Tailwind 3 with DaisyUI is left only in the two classic Grunt sheets above

### REST API
Namespace `wpuf/v1`. Controllers live in `includes/Platform/REST/Controllers/` on the `Platform\REST\RestController` base: the admin routes (`FormsController`, `ToolsController`, `TransactionsController`, `SubscribersController`, `OnboardingController`, `NoticesController` for notice dismiss and ACF tasks, `FreeModulesController` for free module toggles, `PostLockController` for clearing a frontend edit lock, `SetupController` for setup prerequisites, `AdminDashboardController` for the Dashboard numbers, `UserDirectoriesController`), the frontend routes (`FormsPublicController`, `AccountController`, `UploadsController`, `AuthController` for the Login widget, `LoginController` for the `[wpuf-login]` screens, `DashboardController` for the `[wpuf_dashboard]` posts list, `ProgressController` for save progress, `UserDirectoryMembersController`) and the frozen routes (`FormListController`, `SubscriptionController`, `SettingsController`). The AI form builder keeps its controller with its feature (`includes/AI/RestController.php`); Pro adds its own under `wpuf-pro/includes/Platform/<Feature>/`. `Platform\REST\Manager` registers all of them once on `rest_api_init`; permissions come from `Platform\Caps`.

### Payment System
Payment gateways managed through `Lib/Gateway/`:
- `Gateway_Manager.php`: Gateway registration and orchestration
- `Paypal_Gateway.php` / `Paypal.php`: PayPal integration
- `Bank_Gateway.php` / `Bank.php`: Bank transfer support
- Frontend payment handling via `includes/Frontend/Payment.php`

### Form Fields System
20+ form field types under `includes/Fields/`, each extending `Field_Contract.php`:
Text, Textarea, Email, URL, Dropdown, MultiDropdown, Checkbox, Radio, Image, Featured Image, Post Title, Post Content, Post Excerpt, Post Tags, Post Taxonomy, Hidden, HTML, Section Break, Column, reCaptcha, Cloudflare Turnstile

## Coding Standards

- **PHP**: WordPress Coding Standards (WPCS) via PHPCS
- **JS**: `@wordpress/scripts` (webpack), Prettier for formatting; jest for unit tests
- **CSS**: Tailwind 4 (admin screens and the React frontend, `tools/admin-css`; frontend classes scoped under `.wpuf-frontend`, kit primitives in `src/frontend/kit/ui/`), Tailwind 3 with DaisyUI (classic account and subscription sheets only)
- **PHP Namespace**: `WeDevs\Wpuf\` for `includes/`, `WeDevs\Wpuf\Lib\` for `Lib/`

## Key Patterns

- **Singleton pattern** via `WeDevs\WpUtils\SingletonTrait` for main plugin class
- **Platform container**: `wpuf()->platform()->get()`, service providers, Stores for all storage; the legacy `$container[]` keys with magic `__get()` stay for back compat
- **WordPress hooks** extensively used for extensibility (actions & filters)
- **Overridable templates**: themes can override templates from `templates/` directory
- **Free/Pro split**: `includes/Free/Free_Loader.php` loads free-only features; Pro version detected via `WP_User_Frontend_Pro` class
- **Form field contract**: all form fields implement `Field_Contract` for consistent rendering
- **Legacy + modern coexistence**: classic jQuery frontend (plain JS and CSS) alongside the React frontend, Grunt (Tailwind CLI) alongside wp-scripts
- **Third-party integrations**: Dokan, WC Vendors, WC Marketplace, ACF, n8n, Events Calendar

## Testing

- **Playwright** for E2E tests in `tests/e2e/`
  - A single `tests/e2e/playwright.config.ts` with `setup` / `e2e` / `api` / `parity` projects (select via `--project`; `parity` compares a develop site with the branch site, local gate)
  - The `e2e` project is sharded via Playwright's native `--shard=i/n`
- **PHPUnit 9.6** suite in `tests/php`, run on PHP 8.x: `WP_TESTS_DIR=<tests lib> WP_CORE_DIR=<wp core> php vendor/bin/phpunit --filter <Test>`; add `WPUF_TESTS_WITH_PRO=1` to load the sibling `wpuf-pro`. Create the library once with `tests/php/bin/install-wp-tests.sh <db> <user> <pass> [host] [wp-version]` (own scratch database)
- **Jest**: `pnpm run test:shared|test:stores|test:form-builder|test:ai-form-builder|test:frontend`

## Integrations

WPUF integrates with several marketplace and third-party plugins:
- **Dokan**: Vendor registration forms and dashboard integration
- **WC Vendors**: Vendor frontend forms
- **WC Marketplace**: Marketplace compatibility
- **ACF**: Advanced Custom Fields compatibility
- **n8n**: Workflow automation integration
- **Events Calendar**: Event post type support

## Code Review Prevention (MANDATORY)

**Apply these rules to ALL new/modified code. Top causes of review rejection.**

### Zero-Tolerance Rules

1. **Strict comparisons only**: `===`/`!==` always, never `==`/`!=`
2. **`in_array()`/`array_search()` strict**: always pass `true` as 3rd arg
3. **Superglobals**: `wp_unslash()` + sanitize every `$_POST/$_GET/$_REQUEST/$_SERVER` access. Use `sanitize_text_field(wp_unslash(...))`, `absint()`, `sanitize_email(wp_unslash(...))`, `esc_url_raw(wp_unslash(...))`, `sanitize_key(wp_unslash(...))`
4. **Escape all output**: `esc_html()` for text, `esc_attr()` for attributes, `esc_url()` for URLs, `wp_kses_post()` for HTML
5. **SQL safety**: `$wpdb->prepare()` for ALL dynamic values. Allowlist column names for ORDER BY
6. **Nonce + permission**: every form/AJAX: `check_ajax_referer()` + `current_user_can(wpuf_admin_role())`

### Required Standards

7. **snake_case methods**: never camelCase in PHP
8. **DocBlocks**: `@since WPUF_SINCE` on every new public/protected method
9. **Translator comments**: `/* translators: */` before every `sprintf()` with `__()`
10. **Text domain**: `'wp-user-frontend'` (free), `'wpuf-pro'` (pro), never `'wpuf'`
11. **Hook prefix**: all `do_action()`/`apply_filters()` names start with `wpuf_`
12. **WP spacing**: `if ( $x )` not `if($x)`, `! $x` not `!$x`

### Pre-PR Checklist

Run `composer phpcs`: zero violations before submitting. See `wpuf-backend-dev` skill for full examples.
