---
id: wpuf-adr-0005
title: "WPUF scripts use wpuf/v1 REST on the new UI and admin-ajax only on the classic UI"
status: "Accepted (amended 2026-12-07 for the classic UI)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [rest, ajax, security]
related: [wpuf-adr-0004, wpuf-adr-0009, wpuf-adr-0010, wpuf-adr-0012]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Ajax.php
  - wp-user-frontend/wpuf.php
  - wp-user-frontend/includes/Platform/Http/JsonOutputGuard.php
  - wp-user-frontend/includes/Legacy/Frontend/Ajax.php
last_verified: 2026-12-07
---

# WPUF scripts use wpuf/v1 REST on the new UI and admin-ajax only on the classic UI

Status: Accepted (amended 2026-12-07 for the classic UI)

## Summary

On a new-UI site every WPUF script talks to `wpuf/v1` REST routes and the 4.x admin-ajax actions are not registered; what stays on admin-ajax are two account actions for theme overrides and the four two-factor enrolment actions, which run on both UIs. 4.x registered about 38 free admin-ajax actions; 5.0.0 registers them only on a classic-UI site.

## Context

- The 4.x `register_ajax()` helper registered admin actions for logged-out visitors too, and several actions had nonce gaps.
- The new admin and the React frontend use REST with capability checks and schemas; two transports on one site double the attack surface.

## Rule

- **[Free] new UI.** React apps and the classic-render scripts that remain (block, Elementor, theme overrides, Login widget, billing, profile screen, notices) call `wpuf/v1` through `apiFetch` or `assets/js/wpuf-rest.js`.
- **[Free] new UI.** Only `wpuf_account_update_profile` and `wpuf_account_change_password` stay, logged-in only, for older theme copies of the account templates (`free:includes/Ajax.php::__construct()`). The two-factor enrolment actions `wpuf_2fa_method_start`, `_confirm`, `_issue` and `_disable` are registered on every site, both UIs, logged-in only (`free:includes/TwoFactor/Enrollment_Controller.php::__construct()`).
- **[Free] new UI.** Old handler methods stay as deprecated public methods; hooks that fired inside a handler fire from the service the route calls. `Upload_Ajax` is a deprecated `class_alias` of `Frontend\Forms\Upload_Handler` (`free:includes/Ajax/Upload_Ajax.php`).
- **[Free] new UI.** `Platform\Http\JsonOutputGuard` drops stray output printed before a JSON answer (`free:includes/Platform/Http/JsonOutputGuard.php`).
- **[Free] classic UI.** `WP_User_Frontend::init_ajax()` builds `Legacy\Bootstrap::ajax()` instead of the new `Ajax` service (`free:wpuf.php::init_ajax()`), which registers the 4.x admin-ajax actions from `free:includes/Legacy/Frontend/Ajax.php`. These copies carry the 4.x security fixes; not every 5.0.0 security fix has been copied into them yet (see Known gaps).

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `wpuf_general[admin_ui]` | Settings > General Options > Interface | `new` | `classic` registers the 4.x admin-ajax actions instead of the REST-only setup. |

## Worked example

- A visitor submits a post form on a new-UI site: the React form posts to `wpuf/v1` and `admin-ajax.php?action=wpuf_submit_post` answers `0` because the action is not registered. On a classic-UI site the 4.x form posts to that admin-ajax action.

## Edge cases

- Outside code that posted to a removed action gets `0`.
- Pages cached with an older WPUF script fail until the cache is purged.

## Why

- One transport and one permission model per site.

## Consequences and risks

- The migration table for outside code is `docs/hooks/migration-vue-to-react.md`.

## Recommendations

- None for 5.0.0.

## Known gaps

- A security fix is tracked before release (wpuf-pro#2005).
- A security fix is tracked before release (wpuf-pro#1997).

## Rules for agents

- Do add new server calls as `wpuf/v1` REST routes.
- Do keep a hook that fired inside a removed AJAX handler firing from the service.
- Do fix a security issue in a classic AJAX handler in the `Legacy` copy too, in the same PR.
- Do not register a new admin-ajax action.

## Related

- ADR 0004, ADR 0009, ADR 0010, ADR 0012.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
