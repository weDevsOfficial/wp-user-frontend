---
id: wpuf-adr-0002
title: "Free publishes one shared admin layer on window.wpuf and add-ons build against it"
status: "Accepted"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: new
areas: [admin, javascript, build]
related: [wpuf-adr-0001, wpuf-adr-0006, wpuf-adr-0008, wpuf-adr-0014]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/webpack.admin.config.js
  - wp-user-frontend/webpack.wpuf-externals.js
  - wp-user-frontend/src/admin/shared/
last_verified: 2026-12-07
---

# Free publishes one shared admin layer on window.wpuf and add-ons build against it

Status: Accepted

## Summary

Free ships one shared admin layer (the `admin-runtime` and `admin-ui` bundles) on `window.wpuf`, and every free screen and every add-on screen imports `@wedevs/plugin-ui`, `@wpuf/components`, `@wpuf/api`, `@wpuf/filters`, `@wpuf/hooks` and `recharts` from it as webpack externals. 4.x had no shared JS layer; 5.0.0 has one instance of the UI kit, theme, toaster and charts.

## Context

- `@wedevs/plugin-ui` is one large CommonJS bundle with its own React contexts (theme, toaster, chart sizing). Bundling it into each screen would load it many times and split those contexts.
- Add-ons need free's wrappers, request helper and hook names without copying them.

## Rule

- **[Free]** Two shared entries, `admin-runtime` and `admin-ui` (`free:webpack.admin.config.js`, entry list).
- **[Free]** The externals map in `free:webpack.wpuf-externals.js` maps for example `@wedevs/plugin-ui` to `wpuf.ui` and `@wpuf/components` to `wpuf.components`, both on script handle `wpuf-admin-ui`. An add-on uses the same map in its own webpack config.
- **[Free]** `publish()` only adds members to `window.wpuf` (`free:src/admin/shared/runtime/publish.js::publish()`).
- **[Free]** Every JS hook and slot name lives in `free:src/admin/shared/filters.js`.
- **[Free]** `@wedevs/plugin-ui` is pinned to a commit in `free:package.json` (dependency `@wedevs/plugin-ui`).
- **[Free] classic UI.** Not used: the 4.x screens load their own Vue and jQuery bundles from `assets/legacy/` (ADR 0010).

## Settings that change it

None. The rule holds on every site.

## Worked example

- A screen imports `Button` from `@wpuf/components`. Webpack emits `window.wpuf.components.Button` and adds `wpuf-admin-ui` as a script dependency, so WordPress prints the shared bundle once for every screen on the page.

## Edge cases

- A missing member on `window.wpuf` breaks every screen that imports it; members are never renamed or removed.
- An add-on built against a newer shared layer needs the matching free version (ADR 0006).

## Why

- One plugin-ui instance keeps one theme and one toaster across free and add-on screens.

## Consequences and risks

- The externals map exists in free and in every add-on build and is kept in step by hand.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do import UI parts from `@wpuf/components` or `@wedevs/plugin-ui`.
- Do treat every `window.wpuf` member as public API: add, never rename or remove.
- Do not bundle a second copy of plugin-ui.
- Do not register JS hook names outside `src/admin/shared/filters.js`.

## Related

- ADR 0001, ADR 0006, ADR 0008, ADR 0014.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
