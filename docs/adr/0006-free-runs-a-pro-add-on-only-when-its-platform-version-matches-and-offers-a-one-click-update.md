---
id: wpuf-adr-0006
title: "Free runs a Pro add-on only when its platform version matches and offers a one-click update"
status: "Accepted (amended 2026-12-03)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [boot, compatibility, updates]
related: [wpuf-adr-0002, wpuf-adr-0016]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Platform/VersionGuard.php
  - wp-user-frontend/wpuf.php
last_verified: 2026-12-07
---

# Free runs a Pro add-on only when its platform version matches and offers a one-click update

Status: Accepted (amended 2026-12-03)

## Summary

Free 5.0.0 does not start a Pro add-on whose platform version is missing or lower than the one free needs; it shows a notice with an "Update now" button and keeps running as the free plugin. 4.x let any free and Pro versions run together; 5.0.0 pairs them by a platform version, not by the plugin version.

## Context

- Since 5.0.0 the Pro add-on is built on free's public platform seams (ADR 0002, ADR 0011).
- A 4.x add-on hooks a builder that free 5.0.0 removed.
- Sites update the two plugins at different times.

## Rule

- **[Free]** Free defines `WPUF_PLATFORM_VERSION` `1.0` (`free:wpuf.php`, top-level constants).
- **[Free]** `Platform\VersionGuard` holds the platform and version the add-on must have (`free:includes/Platform/VersionGuard.php::REQUIRED_PRO_PLATFORM`, `::REQUIRED_PRO_VERSION` = `5.0.0`). `::is_outdated_pro()` is true when the add-on has no platform constant or an older one; it compares only the platform version. `REQUIRED_PRO_VERSION` (`5.0.0`) is used only in the notice text.
- **[Free]** `::stop_outdated_pro()` runs on `plugins_loaded` at priority 1 (`free:wpuf.php::init_hooks()`) and removes the add-on's boot before it runs, keeping only what the add-on needs to be updated (`free:includes/Platform/VersionGuard.php::start_outdated_pro_updater()`). Free then runs alone, `wpuf_is_pro_active()` is false, and `free:includes/Platform/VersionGuard.php::pro_update_notice()` shows the notice.
- **[Free]** The notice button posts `admin-post.php?action=wpuf_update_pro_now` (`free:includes/Platform/VersionGuard.php::update_pro_now()`, nonce checked). It asks WordPress for a fresh update offer and runs WordPress's plugin upgrade. Nothing updates without that click; when WordPress auto-updates are on for the add-on, a `wp_maybe_auto_update` run is scheduled within a minute (`free:includes/Platform/VersionGuard.php::schedule_pro_update()`).
- **[Free] both UIs.** The guard runs before either UI loads, so a stopped add-on loads neither its new nor its classic code.
- The add-on runs the mirror check against free; that side is documented with the add-on.
- **[Free]** While an outdated add-on is stopped, posts the add-on restricted stay hidden from visitors (ADR 0050).

## Settings that change it

None. The rule holds on every site.

## Worked example

- A site updates free to 5.0.0 and keeps a 4.2.x add-on. On the next load free stops the add-on before it boots and shows "Update now". The admin clicks it, WordPress updates the add-on, and on the next load both run.

## Edge cases

- An add-on without the platform constant counts as outdated.
- Paid features pause until the add-on is updated; free features keep working.

## Why

- No half-working pair: each plugin runs with a matching partner or alone with a notice, never with a fatal error.

## Consequences and risks

- Raising `WPUF_PLATFORM_VERSION` forces a matching add-on release.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do raise the platform constant on the side that provides a new requirement and the matching required constant on the side that needs it.
- Do not add compatibility code for a 4.x add-on to free 5.x; the guard stops it.
- Do not force-update a plugin.

## Related

- ADR 0002, ADR 0016, [reference/upgrades-and-version-guards.md](reference/upgrades-and-version-guards.md).

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
