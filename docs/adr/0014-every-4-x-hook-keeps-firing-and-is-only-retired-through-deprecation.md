---
id: wpuf-adr-0014
title: "Every 4.x hook keeps firing and is only retired through deprecation"
status: "Accepted"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [hooks, extensibility, testing]
related: [wpuf-adr-0002, wpuf-adr-0004, wpuf-adr-0005]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/tests/contracts/
  - wp-user-frontend/docs/hooks/
  - wp-user-frontend/src/admin/shared/filters.js
last_verified: 2026-12-07
---

# Every 4.x hook keeps firing and is only retired through deprecation

Status: Accepted

## Summary

Every PHP action and filter WPUF fired in 4.x still fires in 5.0.0 at the equivalent point with the same arguments, on both UIs, and a hook can only be retired through a deprecation (ADR 0004). 4.x had no hook check; 5.0.0 records hook call sites, REST routes, AJAX actions, admin pages and runtime hooks with contract tools.

## Context

- Add-ons and site code hook WPUF heavily (submission, registration, payment, e-mail, builder).
- The revamp moved code between classes and transports, which can drop a hook without any test failing.

## Rule

- **[Free]** A React screen or REST route calls every PHP hook the old screen or handler called, at the equivalent point, with the same arguments.
- **[Free]** Contract tools in `tests/contracts/` (see its README): `static-hooks.php` (every `do_action` / `apply_filters` call with argument count and location), `endpoints.php` (REST routes, `wp_ajax_*` actions, admin pages), `runtime-recorder.php` (per admin screen: hooks fired, script and style handles, localized globals), `diff.php` (losses from develop to the branch, with an allow list).
- **[Free]** Admin JS hook and slot names live in `free:src/admin/shared/filters.js`; the React frontend apps call `wp.hooks` in their own files under `src/frontend/`.
- **[Free]** Retired hooks fire as deprecated through `Builder\HookDeprecations` (ADR 0004).
- **[Free]** Hook documentation: `docs/hooks/` (`php.md`, `php-index.md`, `actions.md`, `filters.md`, `js.md`, `migration-vue-to-react.md`).
- **[Free] classic UI.** The 4.x code fires its own hooks unchanged.

## Settings that change it

None. The rule holds on every site.

## Worked example

- A refactor moves the submission redirect into a service. `static-hooks.php` before and after still lists `wpuf_add_post_redirect` with four arguments, so the contract diff is empty.

## Edge cases

- A hook fired from a new place must keep its argument order; new arguments go at the end.

## Why

- Add-ons keep working across the revamp.

## Consequences and risks

- Bridge and deprecation code is kept for at least one major release.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do run `static-hooks.php` before and after a refactor and diff the output.
- Do prefix new hooks `wpuf_` and document them in `docs/hooks/`.
- Do not remove or rename a hook; deprecate it with `apply_filters_deprecated()` / `do_action_deprecated()`.

## Related

- ADR 0002, ADR 0004, ADR 0005, [reference/hooks-slots-and-extension-seams.md](reference/hooks-slots-and-extension-seams.md).

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
