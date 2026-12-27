---
id: wpuf-adr-0027
title: "Lost and reset password run on the WPUF login page and are rate limited on the new UI"
status: "Accepted (retroactive: documents existing code)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [login, password, security]
related: [wpuf-adr-0025, wpuf-adr-0012]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Platform/REST/Controllers/LoginController.php
  - wp-user-frontend/includes/Free/Simple_Login.php
last_verified: 2026-12-27
---

# Lost and reset password run on the WPUF login page and are rate limited on the new UI

Status: Accepted (retroactive: documents existing code)

## Summary

The `[wpuf-login]` page also serves the lost password and reset password steps; on the new UI the React screens call `wpuf/v1` login routes that are rate limited per account and per address, and on the classic UI the 4.x PHP form handles them.

## Context

- Password reset sends mail and checks keys, so it attracts abuse.

## Rule

- **[Free] new UI.** `LoginController::lost_password()` and `::reset_password()` are public routes with rate limits (`free:includes/Platform/REST/Controllers/LoginController.php::lost_password()`, `::reset_password()`).
- **[Free] Amended 2026-12-27, new UI.** The same forms posted without JavaScript (`Simple_Login::process_login()`, `::process_reset_password()`, `Registration::process_registration()` on `init`) use the same limiter: per account and, six times looser, per address (`Simple_Login::attempt_allowed()`); registration 5 a minute and 30 an hour per address. The classic copies are unchanged (owner, 2026-12-07).
- **[Free]** `Simple_Login::retrieve_password()` and `::reset_password()` keep WordPress's key checks; the reset mail can be filtered (`free:includes/Free/Simple_Login.php::retrieve_password()`, `::email_reset_pass()`).
- **[Free] classic UI.** The 4.x copy handles `?action=lostpassword` and `?action=rp` in PHP (`free:includes/Legacy/Frontend/Simple_Login.php::process_reset_password()`), without the REST rate limit.

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `wpuf_profile[register_link_override]` | Settings > Login / Registration | code fallback `off`; Settings screen default `on` | Sends WordPress lost-password links to the WPUF page (ADR 0025). |

## Worked example

- A visitor asks for a reset ten times in a minute on a new-UI site: after the limit the route refuses further requests until the window passes, and no more mails are sent.

## Edge cases

- The response does not reveal whether an account exists beyond what WordPress itself reveals.

## Why

- Stop mail flooding and key guessing.

## Consequences and risks

- Classic sites rely on WordPress and server limits.

## Recommendations

- None for 5.0.0.

## Known gaps

- Classic UI has no WPUF rate limit on password reset (4.x behaviour).

## Rules for agents

- Do keep new public auth routes rate limited.
- Do not send a reset mail without a limit.

## Related

- ADR 0012, ADR 0025.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
