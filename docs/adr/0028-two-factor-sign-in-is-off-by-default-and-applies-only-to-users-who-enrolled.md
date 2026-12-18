---
id: wpuf-adr-0028
title: "Two-factor sign-in is off by default and applies only to users who enrolled"
status: "Accepted (retroactive: documents existing code)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [login, two-factor, security]
related: [wpuf-adr-0025, wpuf-adr-0012]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/TwoFactor/
last_verified: 2026-12-07
---

# Two-factor sign-in is off by default and applies only to users who enrolled

Status: Accepted (retroactive: documents existing code)

## Summary

WPUF two-factor sign-in runs only when `wpuf_2fa[enable_2fa]` is `on` and at least one method is active, and then only for users who enrolled in an active method; everyone else signs in with the password alone.

## Context

- 4.3.16 added two-factor sign-in (TOTP) to the WPUF login; an add-on can add methods.

## Rule

- **[Free]** `Login_Controller::maybe_require_2fa_challenge()` runs on `authenticate` (priority 40). It returns the user unchanged when 2FA is off globally, when no method is active, or when the user enrolled in none of the active methods (`free:includes/TwoFactor/Login_Controller.php::maybe_require_2fa_challenge()`, `::is_2fa_enabled_globally()`).
- **[Free]** An application-password request skips the second step only for the account the application password belongs to.
- **[Free]** Settings: `enable_2fa` (default `off`), `active_2fa_methods`, `totp_issuer_label` (default the site name) (`free:includes/TwoFactor/Two_Factor_Manager.php::add_settings_fields()`). Methods register through `Method_Registry`.
- **[Free] both UIs.** The manager is built on every site, new or classic (`free:wpuf.php`, container key `two_factor`).

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `wpuf_2fa[enable_2fa]` | Settings > 2FA | `off` | Turns two-factor sign-in on. |
| `wpuf_2fa[active_2fa_methods]` | same | `[]` | Methods members may enrol in. |

## Worked example

- 2FA is on with TOTP active. A member who scanned the QR code on the account page signs in and is asked for the 6-digit code; a member who never enrolled signs in with the password only.

## Edge cases

- Turning 2FA off keeps enrolment data; turning it on again asks enrolled users for codes again.

## Why

- Opt-in security that never locks out members who did not set it up.

## Consequences and risks

- Admins cannot force enrolment in 5.0.0.

## Recommendations

- None for 5.0.0.

## Known gaps

- No forced enrolment per role in 5.0.0.

## Rules for agents

- Do keep the challenge on the `authenticate` filter.
- Do not challenge users who have no enrolled method.

## Related

- ADR 0012, ADR 0025.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
