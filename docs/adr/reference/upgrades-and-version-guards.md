---
id: wpuf-ref-upgrades-and-version-guards
title: "Upgrades, version guard and PHP gate"
status: Accepted
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [upgrades, compatibility]
related: [wpuf-adr-0003, wpuf-adr-0006, wpuf-adr-0016]
code_paths:
  - wp-user-frontend/includes/Admin/Upgrades.php includes/upgrades/ includes/Platform/VersionGuard.php wpuf.php
last_verified: 2026-12-09
---

# Upgrades, version guard and PHP gate

## 1. Purpose and ownership
**[Free]** Data upgrades between versions, the add-on version pairing (ADR 0006) and the PHP and WordPress gate (ADR 0016).

## 2. Entry points and bootstrap
`free:includes/Admin/Upgrades.php::needs_update()`, `::perform_updates()`, `::maybe_sync_schema()` (hooked on `init` priority 5 by `free:wpuf.php::plugin_upgrades()`); `free:includes/Platform/VersionGuard.php::stop_outdated_pro()`; `free:wpuf.php::wpuf_check_environment()`.

## 3. Key classes
`Admin\Upgrades` with scripts in `includes/upgrades/` for 2.1.9, 2.6.0, 2.7.0, 2.8.0, 2.8.2, 2.8.5, 2.9.2, 3.6.0, 4.0.4, 4.0.8, 4.0.11, 4.1.0, 4.1.7 and 4.3.9. There is no 5.0.0 data upgrade (ADR 0003).

## 4. Execution flow
1. Gate (ADR 0016). 2. Version guard on `plugins_loaded` priority 1 (ADR 0006). 3. On every request, once per plugin version, `maybe_sync_schema()` brings the tables to the current schema with dbDelta and records `wpuf_db_schema_version`. With no data upgrade pending it also sets `wpuf_version`. 4. Upgrades compare `wpuf_version` with the script list and run every upgrade above the installed version from the admin (`::needs_update()`).

## 5. Hooks
`wpuf_update_pro_now` (admin-post action), `wp_maybe_auto_update` scheduling.

## 6. Data storage
`wpuf_version`, `wpuf_db_schema_version` options.

## 7. REST and AJAX endpoints
`admin-post.php?action=wpuf_update_pro_now` (nonce checked).

## 8. Permissions
The update button needs the WordPress capability to update plugins.

## 9. Classic UI
Same code on both UIs.

## 10. Dependencies
WordPress plugin upgrader.

## 11. Extension points
`WPUF_PLATFORM_VERSION` tells an add-on which platform free provides.

## Known gaps
None found.

_Verified against free `6f5b6dec` on 2026-12-07; checks are listed in [verification-5.0.0.md](verification-5.0.0.md)._
