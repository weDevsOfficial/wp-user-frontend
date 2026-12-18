---
id: wpuf-ref-bootstrap-and-container
title: "Bootstrap, PHP gate, container and providers"
status: Accepted
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [boot, container]
related: [wpuf-adr-0011, wpuf-adr-0016, wpuf-adr-0006]
code_paths:
  - wp-user-frontend/wpuf.php includes/Platform/Bootstrap.php includes/Platform/Container.php includes/Platform/Providers/
last_verified: 2026-12-09
---

# Bootstrap, PHP gate, container and providers

## 1. Purpose and ownership
**[Free]** Loads the plugin, refuses old PHP and WordPress, builds every service in one container and hands add-ons a place to register theirs (ADR 0011, ADR 0016).

## 2. Entry points and bootstrap
- `free:wpuf.php::wpuf_check_environment()`: PHP 8.0 and WordPress 6.6 gate, before the autoloader.
- `free:wpuf.php::init_hooks()`: hooks `plugins_loaded`; priority 1 runs the version guard (`free:includes/Platform/VersionGuard.php::stop_outdated_pro()`).
- `free:wpuf.php::instantiate()`: builds the legacy service keys from the container; `::init_ajax()` and `::frontend()` pick new or classic services (ADR 0010).
- `free:wpuf.php::boot_submission_hooks()`: fires `wpuf_frontend_submission_hooks` for React submissions.

## 3. Key classes
- `Platform\Container` (`free:includes/Platform/Container.php::share()`, `::get()`, `::tagged()`).
- `Platform\ServiceProvider` (`free:includes/Platform/ServiceProvider.php::share_tagged()`).
- `Platform\Bootstrap` (`free:includes/Platform/Bootstrap.php::providers()`, `::boot()`): providers Plugin, Core, Admin, Frontend, Store, Rest, Ai in `includes/Platform/Providers/`.
- `Platform\Contracts\Hookable` (`free:includes/Platform/Contracts/Hookable.php`).

## 4. Execution flow
1. `wpuf.php` checks the environment and loads `vendor/autoload.php`.
2. Constants: `WPUF_VERSION`, `WPUF_FILE`, `WPUF_ROOT`, `WPUF_PLATFORM_VERSION`, and others.
3. `wpuf()` creates the `WP_User_Frontend` singleton.
4. On `plugins_loaded` the guard runs, then `instantiate()` builds services from the providers.
5. `Bootstrap::boot()` calls `register_hooks()` on every `Hookable` service, then fires `wpuf_platform_loaded`.

## 5. Hooks
- Fired: `wpuf_platform_loaded`, `wpuf_frontend_submission_hooks`.
- Consumed: `plugins_loaded`, `init` (gateway manager).

## 6. Data storage
None of its own; `wpuf_version` and `wpuf_installed` options are written by the installer (`free:includes/Installer.php::install()`); `Admin\Upgrades::maybe_sync_schema()` also updates `wpuf_version` and `wpuf_db_schema_version` once per version (`free:includes/Admin/Upgrades.php::maybe_sync_schema()`).

## 7. REST and AJAX endpoints
None; see [rest-api-and-permissions.md](rest-api-and-permissions.md).

## 8. Permissions
Not applicable.

## 9. Classic UI
The same bootstrap runs; only `init_ajax()` and `frontend()` build `Legacy\Bootstrap` services instead (`free:wpuf.php::init_ajax()`, `::frontend()`).

## 10. Dependencies
Composer autoload; `wedevs/wp-utils` (`SingletonTrait`).

## 11. Extension points
- `wpuf_platform_loaded`: register providers.
- Legacy keys: `wpuf()->key` returns the container instance (`free:wpuf.php::legacy()`).

## Known gaps
None found.

_Verified against free `6f5b6dec` on 2026-12-07; checks are listed in [verification-5.0.0.md](verification-5.0.0.md)._
