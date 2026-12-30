---
id: wpuf-adr-0026
title: "An account that has not been activated by e-mail cannot log in"
status: "Accepted (retroactive: documents existing code; amended 2026-12-09 for the activated mail text)"
version: 5.0.0
as_of: "free 82466c49"
scope: free
ui: both
areas: [login, registration, verification]
related: [wpuf-adr-0025, wpuf-adr-0041]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Free/Simple_Login.php
last_verified: 2026-12-09
---

# An account that has not been activated by e-mail cannot log in

Status: Accepted (retroactive: documents existing code; amended 2026-12-09 for the activated mail text)

## Summary

A user whose WPUF account is not verified is refused at login with a message and a link to resend the activation mail; opening the activation link verifies the account, and an account that also waits for admin approval stays unable to log in until approved.

## Context

- Registration can require an e-mail activation link before the first login.

## Rule

- **[Free]** `Simple_Login::successfully_authenticate()` runs on `authenticate` (priority 30) and returns an error "Your account is not active" with a resend link when `WPUF_User::is_verified()` is false (`free:includes/Free/Simple_Login.php::successfully_authenticate()`).
- **[Free]** `activation_user_registration()` checks the activation key, marks the user verified, removes the key and sends the activated mail or a password-setup mail. When `wpuf_user_status` is `pending` or `denied` it shows that the account still waits for approval, and it logs the user in only when `autologin_after_registration` is `on` and the status is empty or `approved` (`::activation_user_registration()`).
- **[Free]** The activated mail (`::send_activation_email()`) uses the Pro add-on's Settings > E-Mails > Account Activated Email subject and body when Pro is active, that setting is `on` and both texts are filled in, with or without the HTML Email Templates module (wpuf-pro#2041). Otherwise it sends the default "[site] Account has been activated" text. Both go through `wpuf_mail_after_confirmation_subject` / `_body`.
- **[Free] classic UI.** The 4.x copy has the same checks and the same mail choice (marked "Changed in develop's copy") (`free:includes/Legacy/Frontend/Simple_Login.php::successfully_authenticate()`, `::activation_user_registration()`).

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `wpuf_profile[autologin_after_registration]` | Settings > Login / Registration | `on` | Log the user in after activation (only when approved or no approval is used). |
| `wpuf_mails[account_activated_user_email_notification]`, `_subject`, `_body` | Settings > E-Mails > Account Activated Email (added by Pro) | `on`, empty texts | `on` with both texts filled in sends that text as the activated mail; `off` or an empty text sends the default. Before 5.0.0 these were used only while the HTML Email Templates module was on, and `off` counted as on. |

## Worked example

- A user registers on a form with e-mail verification and tries to log in at once: login fails with the resend link. They open the activation link: the account is verified and they are logged in.

## Edge cases

- An activation link opened twice says "User already verified".
- Users created outside WPUF are verified by default.

## Why

- A real e-mail before the first login.

## Consequences and risks

- Support must resend activation mails for users who lose them; the login error offers it.

## Recommendations

- None for 5.0.0.

## Known gaps

- Fixed before release (2026-12-07): wpuf-pro#1996.

## Rules for agents

- Do keep the check on the `authenticate` filter so every login path is covered.
- Do apply the same check in any sign-in path that sets the login cookie without running `authenticate`.
- Do not log in a pending or denied user from the activation link.

## Related

- ADR 0025, ADR 0041.

_Verified against free `6be7d1af` (WP User Frontend 5.0.0 release candidate with the pre-release fixes) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
