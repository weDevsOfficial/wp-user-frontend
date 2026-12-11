---
id: wpuf-adr-0008
title: "Admin CSS is Tailwind 4 scoped to the WPUF screens"
status: "Accepted (amended 2026-12-07)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: new
areas: [admin, css, build]
related: [wpuf-adr-0002, wpuf-adr-0013]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/tools/admin-css/
  - wp-user-frontend/package.json
last_verified: 2026-12-07
---

# Admin CSS is Tailwind 4 scoped to the WPUF screens

Status: Accepted (amended 2026-12-07)

## Summary

New-UI admin screens get one Tailwind 4 sheet per screen group, built by `tools/admin-css`, with every utility scoped under `.wpuf-admin-screen`, and plugin-ui's CSS rebuilt from source with its theme variables on `.pui-root`. 4.x loaded several Tailwind 3 sheets per screen, some unscoped; 5.0.0 scopes every admin rule.

## Context

- plugin-ui is written for Tailwind 4 and ships CSS with layered rules and a global preflight.
- Inside wp-admin the layered rules lose to wp-admin CSS and the preflight leaks into other admin pages.

## Rule

- **[Free]** `tools/admin-css` is a separate package with Tailwind 4 (`free:tools/admin-css/package.json`) that builds one sheet per screen group; the root package keeps Tailwind 3 only for the two classic Grunt sheets (`free:package.json`).
- **[Free]** Utilities are wrapped for `.wpuf-admin-screen` (`free:tools/admin-css/build.mjs`, entry list); plugin-ui theme variables move from `:root` to `.pui-root` (`free:tools/admin-css/build.mjs::flatten()`); plugin-ui's `dist/index.css` is never loaded.
- **[Free]** `node tools/admin-css/build.mjs <entry>` rebuilds one sheet (entries: settings, subscriptions, forms, forms-list, onboarding, pages, ai-form-builder). An add-on builds its own sheet for its screens.
- **[Free] new UI.** Shared admin UI used on every screen (`free:src/admin/shared/ui/MenuBar.jsx::MENU_CSS`, `free:src/admin/shared/ui/UsedOn.jsx`) ships its few rules with the component (an inline `<style>` added once, or inline styles), because each screen's sheet holds only the utilities that screen's own files use. Those rules use only `wpuf-` prefixed classes or `body.wpuf-menu-plugin`.
- **[Free] classic UI.** The 4.x sheets from `assets/legacy/css/`, unchanged.

## Settings that change it

None. The rule holds on every site.

## Worked example

- A developer adds `gap-6` to a Settings component. Without a rebuild the class has no rule, because each sheet holds only the classes its screens use. `node tools/admin-css/build.mjs settings` adds it.

## Edge cases

- plugin-ui `!important` utilities beat app classes inside `[data-slot]`; put look changes in wrapper variants.

## Why

- WPUF admin CSS must not leak into other admin pages.

## Consequences and risks

- Two Tailwind majors remain: 4 for admin and the React frontend, 3 for the two classic Grunt sheets.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do rebuild the screen sheet after adding Tailwind classes to admin JSX.
- Do not load plugin-ui `dist/index.css`.
- Do not add unscoped utilities.
- Do not rely on a utility class in a shared component unless every screen's sheet has it; ship the rule with the component under a `wpuf-` class instead.

## Related

- ADR 0002, ADR 0013.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
