---
id: wpuf-adr-0041
title: "The free registration shortcode honours the site registration setting and never grants a site-control role"
status: "Accepted (amended 2026-12-10, security pass; amended 2026-12-18 for security pass 3)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [registration, roles, security]
related: [wpuf-adr-0026, wpuf-adr-0025]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Frontend/Registration.php
  - wp-user-frontend/includes/functions/users.php
  - wp-user-frontend/includes/Legacy/Frontend/Registration.php
  - wp-user-frontend/includes/functions/shortcodes.php
last_verified: 2026-12-27
---

# The free registration shortcode honours the site registration setting and never grants a site-control role

Status: Accepted (amended 2026-12-10, security pass; amended 2026-12-18 for security pass 3)

## Summary

`[wpuf-registration]` creates an account only when WordPress "Anyone can register" is on; the role comes from the shortcode `role` attribute, falls back to the default role when that role is empty or holds a site-control capability, and auto login happens only for a same-origin submission with `autologin_after_registration` on.

## Context

- Free offers a simple registration form; full registration forms come from an add-on.

## Rule

- **[Free]** `Registration::process_registration()` returns early when `users_can_register` is off (`free:includes/Frontend/Registration.php::process_registration()`).
- **[Free]** The `role` attribute is encrypted into the form; on submit it is decrypted and, when empty or refused by `wpuf_is_role_allowed_for_registration()`, replaced by `default_role`.
- **[Free]** `wpuf_is_role_allowed_for_registration()` refuses `administrator`, unknown roles, and roles holding `manage_options`, `activate_plugins`, `install_plugins`, `update_plugins`, `edit_plugins`, `edit_themes`, `update_core`, `edit_files`, `promote_users` or `manage_network`, filterable by `wpuf_registration_forbidden_capabilities` (`free:includes/functions/users.php::wpuf_is_role_allowed_for_registration()`).
- **[Free]** Auto login only when `autologin_after_registration` is `on` and `wpuf_is_same_origin_request()` is true; then redirect to the posted `redirect_to` or the registration URL with `?success=yes`, filter `wpuf_registration_redirect`.
- **[Free] classic UI.** The 4.x copy has the same checks (`free:includes/Legacy/Frontend/Registration.php::process_registration()`).
- **[Free] Amended 2026-12-10.** The shortcode's `role` is honoured only when the post holding the shortcode was written by a user who may promote users (`promote_users`); on other posts, and as before when the role is refused, the default role applies. `wpuf_registration_shortcode_role( $role )` does this in both UIs, filter `wpuf_registration_shortcode_role( $role, $post )` (`free:includes/functions/users.php`). Before, an Author could put `role="editor"` on their own post and hand out Editor accounts.
- **[Free] Amended 2026-12-18, both UIs.** The role must also be written on the page itself: `wpuf_registration_shortcode_role()` keeps it only when the post's saved content, or its Elementor (`_elementor_data`) or Beaver Builder (`_fl_builder_data`) data, holds a `[wpuf-registration]` shortcode with that role. Text printed into the page from elsewhere, such as a comment or an excerpt shown by a block, never sets a role. Protected shortcodes are also escaped in comment text and comment excerpts (`free:includes/functions/shortcodes.php::wpuf_escape_protected_shortcodes_in_comment()` on `comment_text`, `get_comment_excerpt` and `comment_excerpt`) (wpuf-pro#2079).
- **[Free] Amended 2026-12-27, both UIs.** With no post loaded the role is dropped while a content, widget or comment filter runs (`wpuf_registration_shortcode_role()`), and a comment author's name is escaped like the comment text (`get_comment_author`). Output of every `wpuf` shortcode except the two restriction shortcodes has the brackets of registered shortcodes escaped as hex entities, so a second `do_shortcode()` pass (block themes, page builders) does not run member text (`wpuf_escape_own_shortcode_output()` on `do_shortcode_tag`).

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| WordPress `users_can_register` | Settings > General (WordPress) | (off) | Off: no account is created. |
| `wpuf_profile[autologin_after_registration]` | Settings > Login / Registration | `on` | Log the new user in (same-origin only). |

## Worked example

- A page has `[wpuf-registration role="editor"]`. A visitor registers: the account is an editor, because `editor` holds none of the refused capabilities. With `role="administrator"` the account gets the default role.

## Edge cases

- A cross-site POST still creates the account but gets no login cookie (CVE-2026-17564).
- A theme template or widget calls the shortcode outside a post: no post author to check, the role stays as given (the site owner wrote it).
- A `[wpuf-registration role="..."]` kept outside the post itself (a synced pattern, a template part, a page builder other than Elementor or Beaver Builder that stores its content elsewhere) gets the default role; return the role from the filter `wpuf_registration_shortcode_role` for such a page.

## Why

- A public form must never hand out site control.

## Consequences and risks

- Sites that need a refused role must add it by other means.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do run every public role assignment through `wpuf_is_role_allowed_for_registration()`.
- Do not log a user in from a cross-site request.

## Related

- ADR 0025, ADR 0026.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
