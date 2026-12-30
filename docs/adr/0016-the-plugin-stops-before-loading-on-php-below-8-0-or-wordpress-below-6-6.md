---
id: wpuf-adr-0016
title: "The plugin stops before loading on PHP below 8.0 or WordPress below 6.6"
status: "Accepted (amended 2026-12-09: tested up to WordPress 7.2)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [boot, compatibility, requirements]
related: [wpuf-adr-0006]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/wpuf.php
last_verified: 2026-12-09
---

# The plugin stops before loading on PHP below 8.0 or WordPress below 6.6

Status: Accepted (amended 2026-12-09: tested up to WordPress 7.2)

## Summary

Free 5.0.0 needs PHP 8.0 and WordPress 6.6; it checks both in its main file before the autoloader, shows a notice and deactivates itself when the site is older, with no fatal error. 4.x supported older PHP; 5.0.0 drops it.

## Context

- The 5.0.0 code uses PHP 8 syntax and libraries. On older PHP, loading the autoloader would fatal and lock the admin out.

## Rule

- **[Free]** `WPUF_MIN_PHP` `8.0` and `WPUF_MIN_WP` `6.6` (`free:wpuf.php`, top-level constants); `wpuf_check_environment()` compares both and, on failure, adds an admin notice, calls `deactivate_plugins()` and stops loading (`free:wpuf.php::wpuf_check_environment()`). Header: `Requires at least: 6.6`, `Requires PHP: 8.0`; `readme.txt` says `Tested up to: 7.2` (checked 2026-12-09: every admin screen and the frontend pages with `WP_DEBUG` on logged no notice from the plugin, and every 4.x admin URL redirects on WordPress 7.2).
- **[Free] both UIs.** The gate runs first; neither UI loads on an older PHP or WordPress.

## Settings that change it

None. The rule holds on every site.

## Worked example

- A site on PHP 7.4 updates to 5.0.0. On the next admin load it sees the notice, the plugin is deactivated, and the admin keeps working.

## Edge cases

- The `composer.json` platform is pinned to PHP 8.0 so dependencies stay installable there.

## Why

- A clear notice instead of a fatal error on old hosts.

## Consequences and risks

- Sites on PHP 7.4 stay on 4.x until they upgrade PHP.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do keep the gate before `vendor/autoload.php` and any PHP 8-only syntax.
- Do change the header and the constants together.
- Do not use PHP 8 syntax in `wpuf.php` above the gate.

## Related

- ADR 0006.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
