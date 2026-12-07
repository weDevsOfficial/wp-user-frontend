---
id: wpuf-adr-0009
title: "Shortcodes render React on the new UI except theme overrides blocks and Elementor"
status: "Accepted (amended 2026-12-07 for the classic UI)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [frontend, shortcodes, forms, account, login, checkout, user-directory]
related: [wpuf-adr-0005, wpuf-adr-0010, wpuf-adr-0013, wpuf-adr-0015]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Frontend/Renderer.php
  - wp-user-frontend/includes/Platform/Http/Submission_Context.php
  - wp-user-frontend/src/frontend/
  - wp-user-frontend/includes/Legacy/Frontend/
last_verified: 2026-12-07
---

# Shortcodes render React on the new UI except theme overrides blocks and Elementor

Status: Accepted (amended 2026-12-07 for the classic UI)

## Summary

On a new-UI site each WPUF shortcode mounts a React app through `Frontend\Renderer`, unless a theme overrides that part's template or the call comes from the post form block or an Elementor widget, which keep the PHP render. 4.x rendered every shortcode in PHP with jQuery; 5.0.0 renders React by default and the classic UI runs the 4.x frontend site-wide.

## Context

- The revamp moved post, edit and profile forms, login, lost and reset password, plans, checkout, the member dashboard, the account page and the user directory to React apps.
- Themes override WPUF templates, and the block and Elementor widgets render forms in contexts the React apps were not built for.

## Rule

- **[Free] new UI.** No setting and no filter turns React off. `Frontend\Renderer::mounts()` decides (`free:includes/Frontend/Renderer.php::mounts()`): a known part, not admin, called from a shortcode, the app bundle built, and no theme override of the part's templates.
- **[Free] new UI.** Parts in `Renderer::PARTS` (`free:includes/Frontend/Renderer.php::PARTS`): `post_form`, `edit_form`, `registration`, `profile`, `login`, `lost_password`, `reset_password`, `plans`, `checkout`, `plan_info`, `dashboard`, `user_directory`, `account`.
- **[Free] new UI.** The post form block (`free:includes/templates/blocks/post-form.php`) and the Elementor widgets (`free:includes/Integrations/Elementor/Widget.php::render()`) call through `Renderer::with_source()` and keep the PHP render.
- **[Free] new UI.** React submissions run the classic handlers inside `Platform\Http\Submission_Context::run()` (`free:includes/Platform/Http/Submission_Context.php::run()`) after `boot_submission_hooks()` fires `wpuf_frontend_submission_hooks` (`free:wpuf.php::boot_submission_hooks()`), so every 4.x submission hook fires.
- **[Free] classic UI.** `WP_User_Frontend::frontend()` builds `Legacy\Bootstrap::frontend()` instead (`free:wpuf.php::frontend()`), which runs the 4.x PHP shortcodes, templates and jQuery from `includes/Legacy/Frontend/` and `assets/legacy/`.

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `wpuf_general[admin_ui]` | Settings > General Options > Interface | `new` | `classic` renders every shortcode with the 4.x PHP and jQuery code. |

## Worked example

- A theme ships `wp-user-frontend/dashboard.php` in its folder. `[wpuf_dashboard]` then renders the PHP template with that override instead of the React dashboard, while `[wpuf_form]` on the same site still mounts React.

## Edge cases

- A missing build of an app falls back to the PHP render.
- Theme CSS written for 4.x markup may not match React markup; kept wrapper classes soften this.

## Why

- One renderer per part per site, with a safe path for overrides and page builders.

## Consequences and risks

- Classic markup stays only for overrides, block and Elementor on new-UI sites.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do change a frontend part in its React app under `src/frontend/` and keep the classic render paths working.
- Do keep wrapper classes, ids and `data-*` hooks the classic markup had.
- Do not add a setting or filter to turn React off; the site-wide classic UI is the way back.

## Related

- ADR 0005, ADR 0010, ADR 0013, ADR 0015, [reference/frontend-render-and-styling.md](reference/frontend-render-and-styling.md).

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
