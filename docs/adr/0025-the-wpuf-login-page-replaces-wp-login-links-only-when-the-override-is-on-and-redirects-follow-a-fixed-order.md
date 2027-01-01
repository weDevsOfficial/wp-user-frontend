---
id: wpuf-adr-0025
title: "The WPUF login page replaces wp-login links only when the override is on and redirects follow a fixed order"
status: "Accepted (retroactive: documents existing code)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [login, redirects]
related: [wpuf-adr-0026, wpuf-adr-0027]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Free/Simple_Login.php
  - wp-user-frontend/includes/Legacy/Frontend/Simple_Login.php
last_verified: 2026-12-07
---

# The WPUF login page replaces wp-login links only when the override is on and redirects follow a fixed order

Status: Accepted (retroactive: documents existing code)

## Summary

WordPress login, lost password, logout and register links point to WPUF pages only when `wpuf_profile[register_link_override]` is `on`; after a WPUF login the user goes to the `redirect_to` request value, else the "Redirect After Login" page or the previous page, else the home page.

## Context

- Sites want members to sign in on a themed page instead of `wp-login.php`.

## Rule

- **[Free]** `Simple_Login::is_override_enabled()` is true only when `register_link_override` is `on` (`free:includes/Free/Simple_Login.php::is_override_enabled()`). Then `login_url`, `logout_url` and `lostpassword_url` point to the page in `wpuf_profile[login_page]` (`::filter_login_url()`, `::filter_logout_url()`, `::filter_lostpassword_url()`); lost password keeps WordPress's URL when the login page does not render `[wpuf-login]`.
- **[Free]** After a WPUF login: `get_login_redirect_link()` returns the posted `redirect_to` first; else `redirect_after_login_page` = `previous_page` gives the referer, a page id gives its permalink; else `home_url()` (`::get_login_redirect_link()`).
- **[Free]** For logins through `wp-login.php`, `default_login_redirect()` uses the "Redirect After Login" page only when `wp_default_login_redirect` is `on` and the setting is a page (`::default_login_redirect()`).
- **[Free] Amended 2026-12-28.** The Ajax Login widget follows the same rule: `POST wpuf/v1/auth/login` runs WordPress's `login_redirect` filter, as `wp-login.php` does, and answers `redirect` (this site's hosts only, empty when nothing changed the page the form was on); the widget's script opens it, or reloads the page when it is empty (`free:includes/Widgets/Login_Widget.php::login()`). In the classic UI the widget's form posts to `wp-login.php`, which applies it.
- **[Free] classic UI.** The 4.x copy has the same methods (`free:includes/Legacy/Frontend/Simple_Login.php::get_login_redirect_link()`).

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `wpuf_profile[register_link_override]` | Settings > Login / Registration | code fallback `off` when nothing is stored; the Settings screen default is `on`; onboarding stores `on` when a registration page is chosen | Point WordPress login, logout, lost password and register links to WPUF pages. |
| `wpuf_profile[login_page]` | same | (none; onboarding creates one) | The page with `[wpuf-login]`. |
| `wpuf_profile[redirect_after_login_page]` | same | (none) | Page id or `previous_page`. |
| `wpuf_profile[wp_default_login_redirect]` | same | (off) | Apply the redirect to `wp-login.php` logins too. |

## Worked example

- A member opens `/account/` while logged out, is sent to the login page with `redirect_to=/account/`, logs in and lands on `/account/`, whatever the "Redirect After Login" setting says.

## Edge cases

- `previous_page` with no referer redirects to the current request URL.

## Why

- An explicit target in the request is the user's intent and wins.

## Consequences and risks

- With the override off, `[wpuf-login]` still works on its own page but WordPress links stay on `wp-login.php`.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do pass `redirect_to` when sending a user to log in.
- Do not redirect to a URL that has not been through `esc_url_raw()` / `wp_safe_redirect()`.

## Related

- ADR 0026, ADR 0027, [reference/registration-login-and-profile.md](reference/registration-login-and-profile.md).

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
