---
id: wpuf-ref-security-model
title: "Security model"
status: Accepted
version: 5.0.0
as_of: "free 6be7d1af"
scope: free
ui: both
areas: [security, permissions, privacy]
related: [wpuf-adr-0005, wpuf-adr-0012, wpuf-adr-0041]
code_paths:
  - wp-user-frontend/includes/Platform/Caps.php includes/Platform/REST/ includes/Platform/Http/ includes/functions/users.php includes/WPUF_Privacy.php
last_verified: 2026-12-07
---

# Security model

## 1. Purpose and ownership
**[Free]** How free decides who may do what, and how it keeps output and input safe.

## 2. Entry points and bootstrap
REST permission callbacks (`Caps`), nonces on forms and actions, the `authenticate` filters, shortcode handlers.

## 3. Key classes
`Caps` (`free:includes/Platform/Caps.php::can()`), `RestController::permission()`, `Rate_Limit`, `JsonOutputGuard`, `wpuf_is_role_allowed_for_registration()` (`free:includes/functions/users.php::wpuf_is_role_allowed_for_registration()`), `wpuf_user_can_edit_post()`, `wpuf_is_same_origin_request()`, `WPUF_Privacy`.

## 4. Execution flow
Authenticate the user, check the capability or the per-object rule, validate and sanitise input with the route schema or `sanitize_*`, act through a store, escape output.

## 5. Hooks
`wpuf_capability`, `wpuf_registration_forbidden_capabilities`, `wp_privacy_personal_data_exporters`, `wp_privacy_personal_data_erasers`.

## 6. Data storage
Two-factor secrets are encrypted (`TwoFactor\Crypto`); settings secrets are masked in REST answers.

## 7. REST and AJAX endpoints
All new-UI writes go through `wpuf/v1` with `Caps` or per-object checks (ADR 0012).

## 8. Permissions
| Action | Check |
|---|---|
| Admin screens and admin routes | `wpuf_admin_role()` via `Caps`; site settings save needs `manage_options` |
| Frontend edit | author or `edit_post`, plus settings and locks (ADR 0019) |
| Frontend delete | author or `delete_post` (ADR 0020) |
| New post | form rules and gate (ADR 0023, ADR 0031) |
| Registration role | never a site-control role (ADR 0041) |
| Auto login | same-origin only (ADR 0041) |
| Public auth routes | rate limited (ADR 0012, ADR 0027) |
| Subscription cancel | nonce, owner or admin, on both UIs (ADR 0036) |
| Captcha | verified on the server, solved on a host of this site (ADR 0055) |
| AI provider calls | 20 a minute per user (ADR 0043) |

## 9. Classic UI
The 4.x checks plus security fixes in the copy; a security fix must cover both UIs in one PR (ADR 0010).

## 10. Dependencies
WordPress capabilities and nonces.

## 11. Extension points
`wpuf_capability`, `wpuf_registration_forbidden_capabilities`, the `Rate_Limiter` contract.

## Known gaps
- Guest submissions and uploads are rate limited per address on the new UI only; the classic admin-ajax paths are not (ADR 0012).
- Fixed before release (2026-12-07), on both UIs where both run the code: wpuf-pro#1997 (ADR 0036), #1998 and #2008 (ADR 0055), #2003 (ADR 0053), #2005 (ADR 0005), #2006 (ADR 0043), #2029 (ADR 0015).
- Open: whether a visibility rule may hide a reCAPTCHA field (ADR 0055, wpuf-pro#2008); the classic free directory module's keyword search also matches the e-mail column (ADR 0015).

_Verified against free `6be7d1af` on 2026-12-07; checks are listed in [verification-5.0.0.md](verification-5.0.0.md)._
