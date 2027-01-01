---
id: wpuf-adr-0009
title: "Shortcodes render React on the new UI except theme overrides blocks and Elementor"
status: "Accepted (amended 2026-12-07 for the classic UI; amended 2026-12-30 for fonts in blocks)"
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

Status: Accepted (amended 2026-12-07 for the classic UI; amended 2026-12-30 for fonts in blocks)

## Summary

On a new-UI site each WPUF shortcode mounts a React app through `Frontend\Renderer`, unless a theme overrides that part's template or the call comes from the post form block or an Elementor widget, which keep the PHP render. 4.x rendered every shortcode in PHP with jQuery; 5.0.0 renders React by default and the classic UI runs the 4.x frontend site-wide.

## Context

- The revamp moved post, edit and profile forms, login, lost and reset password, plans, checkout, the member dashboard, the account page and the user directory to React apps.
- Themes override WPUF templates, and the block and Elementor widgets render forms in contexts the React apps were not built for.

## Rule

- **[Free] new UI.** No setting and no filter turns React off. `Frontend\Renderer::mounts()` decides (`free:includes/Frontend/Renderer.php::mounts()`): a known part, not admin, called from a shortcode, the app bundle built, and no theme override of the part's templates.
- **[Free] new UI.** Parts in `Renderer::PARTS` (`free:includes/Frontend/Renderer.php::PARTS`): `post_form`, `edit_form`, `registration`, `profile`, `login`, `logged_in`, `lost_password`, `reset_password`, `plans`, `checkout`, `plan_info`, `dashboard`, `user_directory`, `account`.
- **[Free] new UI.** A logged-in visitor on `[wpuf-login]` or a registration form gets the React "You are logged in" card (`logged_in` part, `free:includes/Frontend/Renderer.php::logged_in_card()`, called from `free:includes/Free/Simple_Login.php` and `free:includes/Frontend/Registration.php` when `mounts( 'logged_in' )` is true); a theme override of `logged-in.php` keeps the PHP template.
- **[Free] new UI.** A form or user directory that is gone, in the trash or not published shows a notice in the frontend notice look instead of the part (`free:includes/Frontend/Renderer.php::notice()`, `::unavailable_message()`): visitors read "This form / user directory is not available right now.", users who can edit it read what to do ("in the trash, restore it" or "not published, publish it"). Used by the post form, Pro's registration and profile forms and the directory (`free:includes/Frontend/Frontend_User_Directory.php::render()`). The classic UI keeps develop's messages.
- **[Free] new UI.** `?wpuf_ud_preview=<id>` on the home URL renders one published directory alone on a bare page for site admins (`manage_options`); the User Directories list opens it in a full-screen dialog from the member count (`free:includes/Frontend/Frontend_User_Directory.php::preview()`). Anyone else gets the normal page.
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

## Amendments

- **[Free+Pro] Amended 2026-12-30.** The blocks keep their classic render and have the block editor's own Font control (`supports.typography.__experimentalFontFamily` in the `block.json` of the post form, registration form, plans and directory blocks, and of the profile's tabs, posts, comments and files; the profile had it). `free:assets/css/block-font.css`, loaded with the blocks by `free:includes/Blocks/Block_Font.php`, hands the font down to all text and fields; it weighs one id, so a font picked for the labels, fields or buttons of a form wins. On the new UI a block without a picked font has the font of the site or of Styles > Blocks, where it had a system font before, and a Heading block in it keeps the heading font of the theme; on a classic site it looks as before. The directory and profile blocks print the width picked in the editor (`alignwide`, `alignfull`), which had no effect on the page. A new text part in a block needs no font of its own.

## Rules for agents

- Do change a frontend part in its React app under `src/frontend/` and keep the classic render paths working.
- Do keep wrapper classes, ids and `data-*` hooks the classic markup had.
- Do not add a setting or filter to turn React off; the site-wide classic UI is the way back.

## Related

- ADR 0005, ADR 0010, ADR 0013, ADR 0015, [reference/frontend-render-and-styling.md](reference/frontend-render-and-styling.md).

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
