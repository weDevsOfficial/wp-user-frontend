---
id: wpuf-adr-0055
title: "Captcha fields are checked on the server for the forms that show them"
status: "Accepted (retroactive: documents existing code)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [security, forms, login]
related: [wpuf-adr-0022, wpuf-adr-0025]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Fields/Form_Field_reCaptcha.php
  - wp-user-frontend/includes/Fields/Form_Field_Cloudflare_Turnstile.php
  - wp-user-frontend/includes/Free/Simple_Login.php
last_verified: 2026-12-07
---

# Captcha fields are checked on the server for the forms that show them

Status: Accepted (retroactive: documents existing code)

## Summary

reCAPTCHA (v2 or invisible) and Cloudflare Turnstile fields are verified on the server with the site keys from `wpuf_general` when a form that shows them is submitted, including the first Submit of a saved draft; the WPUF login form can show them through `wpuf_profile[login_form_recaptcha]` and `[login_form_turnstile]`.

## Context

- Captcha only helps when the server checks the answer.

## Rule

- **[Free]** Keys: `wpuf_general[recaptcha_public]`, `[recaptcha_private]`, `enable_turnstile` and its keys (`free:includes/functions/settings-options.php::wpuf_settings_fields()`).
- **[Free]** Post forms check the captcha for new submissions only (ADR 0022); edits skip it.
- **[Free]** Login: `Simple_Login::validate_custom_fields()` runs on `wp_authenticate_user` (`free:includes/Free/Simple_Login.php::validate_custom_fields()`).

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `wpuf_profile[login_form_recaptcha]`, `[login_form_turnstile]` | Settings > Login / Registration | `off` | Show a captcha on the WPUF login form. |

## Worked example

- A bot posts to a form with reCAPTCHA and no token: the submission is refused.

## Edge cases

- Edits do not show or check the captcha.

## Why

- Stop automated posts and logins.

## Consequences and risks

- Keys must be valid for the site domain.

## Recommendations

- None for 5.0.0.

## Known gaps

- A security fix is tracked before release (wpuf-pro#1998).
- A security fix is tracked before release (wpuf-pro#2008).

## Rules for agents

- Do verify every captcha on the server.
- Do not trust a client-side captcha.

## Related

- ADR 0022, ADR 0025.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
