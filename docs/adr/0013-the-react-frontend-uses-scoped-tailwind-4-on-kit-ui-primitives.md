---
id: wpuf-adr-0013
title: "The React frontend uses scoped Tailwind 4 on kit ui primitives"
status: "Accepted"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: new
areas: [frontend, css, design]
related: [wpuf-adr-0008, wpuf-adr-0009]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/tools/admin-css/frontend.mjs
  - wp-user-frontend/src/frontend/kit/ui/
  - wp-user-frontend/includes/Frontend/Bundles.php
  - wp-user-frontend/includes/Frontend.php
last_verified: 2026-12-07
---

# The React frontend uses scoped Tailwind 4 on kit ui primitives

Status: Accepted

## Summary

The React frontend apps use plain Tailwind 4 class names with no prefix, the build scopes every utility under `html .wpuf-frontend` so classes act only inside a WPUF app, looks live in variant maps of the `kit/ui` primitives, and colours come from the Appearance tokens. 4.x frontend CSS was hand-written plus Tailwind 3 with daisyUI; 5.0.0 keeps CSS only where Tailwind cannot reach.

## Context

- The React frontend started on hand-written CSS per app, which drifted in sizes and spacing between apps.
- A prefix would make every class long; no scope would collide with theme classes such as `.flex` or `.hidden`.

## Rule

- **[Free]** `free:tools/admin-css/frontend.mjs` writes `assets/css/frontend/tw.css` and `tw-rtl.css` with scope `SCOPE = 'html .wpuf-frontend'` (`::SCOPE`), specificity 0,2,1, no preflight, `--spacing: 4px`. Part of `pnpm run build:frontend`.
- **[Free]** Style handle `wpuf-frontend-tw-style` (`free:includes/Frontend/Bundles.php::styles()`); `Frontend::enqueue_kit_utilities()` adds it wherever only the kit sheet was queued (`free:includes/Frontend.php::enqueue_kit_utilities()`).
- **[Free]** Primitives in `src/frontend/kit/ui/` (Avatar, Badge, Button, IconButton, Card, EmptyState, Input, Notice, Pagination, Select, Skeleton, Spinner, Tabs, dialog, cn), exported through `@wpuf/frontend-kit` (`window.wpuf.frontend`). One control size: 40px controls, 32px small, 8px corners.
- **[Free]** Colours, radius and shadow only through `fe` tokens mapped to `--wpuf-fe-*`, which Settings > Appearance overrides.
- **[Free]** Stays CSS: `kit.css` base and tokens, server-printed markup, the post form templates (`forms.css`, the 4.x template look), third-party widgets, the login screens, most of the user directory.
- **[Free]** Free's sheet holds only free's classes; an add-on builds its own scoped sheet that depends on `wpuf-frontend-tw-style`.
- **[Free] classic UI.** The 4.x frontend CSS from `assets/legacy/` and the two Tailwind 3 Grunt sheets; no `tw.css`.

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `wpuf_appearance[*]` colours | Settings > Appearance (new UI only) | theme colours (`color_source`) | Overrides the `--wpuf-fe-*` tokens on every React frontend part. |

## Worked example

- A theme styles `.hidden { display: block }`. The React account page still hides its panel, because the WPUF rule is `html .wpuf-frontend .hidden`, which outranks the theme rule.

## Edge cases

- A class used only in an add-on is not in free's sheet.

## Why

- One control size across apps, short class names, and no collision with theme classes.

## Consequences and risks

- The form templates and login screens keep their 4.x look in CSS.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do style React frontend parts with Tailwind classes on the kit primitives; add a variant for a repeated look.
- Do use `fe` tokens for colour, radius and shadow.
- Do keep `wpuf-` classes, ids and `data-*` attributes on rendered elements.
- Do not add a `wpuf:` prefix or unscoped utilities.
- Do not move the form templates or the login markup to Tailwind without a new ADR.

## Related

- ADR 0008, ADR 0009, [reference/frontend-render-and-styling.md](reference/frontend-render-and-styling.md).

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
