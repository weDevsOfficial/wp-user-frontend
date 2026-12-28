---
id: wpuf-adr-0055
title: "Captcha fields are checked on the server for the forms that show them"
status: "Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes; amended 2026-12-09 for the week's changes)"
version: 5.0.0
as_of: "free 6be7d1af"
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
  - wp-user-frontend/includes/functions/forms.php
  - wp-user-frontend/includes/Traits/FieldableTrait.php
  - wp-user-frontend/Lib/recaptchalib_noCaptcha.php
  - wp-user-frontend/Lib/invisible_recaptcha.php
last_verified: 2026-12-27
---

# Captcha fields are checked on the server for the forms that show them

Status: Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes; amended 2026-12-09 for the week's changes)

## Summary

reCAPTCHA (v2 or invisible) and Cloudflare Turnstile fields are verified on the server with the site keys from `wpuf_general` when a form that shows them is submitted, including the first Submit of a saved draft; an answer counts only when it was solved on a host of this site. The WPUF login form can show them through `wpuf_profile[login_form_recaptcha]` and `[login_form_turnstile]`, and with `login_form_recaptcha` on every login on wp-login.php needs a solved reCAPTCHA too.

## Context

- Captcha only helps when the server checks the answer.

## Rule

- **[Free]** Keys: `wpuf_general[recaptcha_public]`, `[recaptcha_private]`, `enable_turnstile` and its keys (`free:includes/functions/settings-options.php::wpuf_settings_fields()`).
- **[Free] both UIs.** Host check: a verify answer counts only when its `hostname` (lower case) is the host of `home_url()` or `site_url()`, or a host added through the filter `wpuf_captcha_allowed_hostnames`; otherwise it fails with `hostname-mismatch` (`free:includes/functions/forms.php::wpuf_captcha_hostname_matches()`). Both reCAPTCHA libraries (`free:Lib/recaptchalib_noCaptcha.php`, `free:Lib/invisible_recaptcha.php`), the post form Turnstile check (`free:includes/Traits/FieldableTrait.php::validate_cloudflare_turnstile()` and its classic copy) and the login Turnstile check (`free:includes/Free/Simple_Login.php::default_turnstile_verify()` and its classic copy) apply it.
- **[Free]** Post forms check the captcha for new submissions only (ADR 0022); edits skip it. The reCAPTCHA field is looked up among all form fields, including one stored as a meta field; a captcha field (reCAPTCHA, Turnstile, Pro Really Simple Captcha and Math Captcha, whose empty-answer check in `pro:includes/Fields/Field_Math_Captcha.php::validate_submission()` and its classic copy no longer skips on visibility) ignores its visibility rule: it is shown and checked for everyone, so a rule such as "logged-in users only" cannot switch it off for guests (wpuf-pro#2008, `free:includes/Admin/Forms/Field_Manager.php::check_field_visibility()`); without both reCAPTCHA keys there is nothing to solve and nothing is checked (`free:includes/Traits/FieldableTrait.php::on_edit_no_check_recaptcha()`, classic `free:includes/Legacy/Frontend/FieldableTrait.php::on_edit_no_check_recaptcha()`).
- **[Free]** WPUF login form: with `login_form_recaptcha` on and both keys set, the form's reCAPTCHA is checked before `wp_signon()`; on the classic UI a sign-in without the token now fails instead of skipping the check, and a failed Turnstile stops the login (`free:includes/Legacy/Frontend/Simple_Login.php::process_login()`). While the form signs in, `Simple_Login::$form_sign_in` is true so the wp-login.php check below does not run a second time (`free:includes/Free/Simple_Login.php::sign_in()`).
- **[Free] both UIs.** wp-login.php: `Simple_Login::check_wp_login_recaptcha()` runs on `wp_authenticate_user` through `validate_custom_fields()` (the classic copy calls the same method). On wp-login.php, while `login_form_recaptcha` is on and both keys are set, a login without a token fails with "Empty reCaptcha Field." and a failed or foreign-host token with "noCaptcha reCAPTCHA validation failed"; each token is verified once per request. A posted `wpuf_login` field does not skip it. Core's `wp_login_form()` (theme and widget login boxes posting to wp-login.php) gets the same widget through its `login_form_middle` filter, so those logins carry the token (`free:includes/Free/Simple_Login.php::add_custom_fields_to_login_form()`, the classic copy adds the same filter). A site whose third-party login form posts to wp-login.php without the widget returns false from the filter `wpuf_wp_login_recaptcha_required`. Logins elsewhere (XML-RPC, application passwords, other plugins' forms) never showed this captcha and are not checked (`free:includes/Free/Simple_Login.php::check_wp_login_recaptcha()`).
- **[Free] Amended 2026-12-27, both UIs.** The Ajax Login widget shows the login form's reCAPTCHA and Turnstile (`Simple_Login::add_turnstile_to_widget()` on `login_form_middle`) and its sign-in checks them before `wp_signon()` (`Simple_Login::check_widget_captcha()`, called by `Widgets\Login_Widget::login()` behind `POST wpuf/v1/auth/login` and by the classic `Login_Widget::ajax_login()`). In the new UI the widget enqueues its script under the registered handle `wpuf-ajax_login` (the old name loaded nothing, so the form posted to wp-login.php); the classic copy keeps develop's behaviour: its script does not load, the form posts to wp-login.php, and there only the reCAPTCHA is checked; the Turnstile box it shows is not, as for any other login posted to wp-login.php.

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `wpuf_profile[login_form_recaptcha]`, `[login_form_turnstile]` | Settings > Login / Registration | `off` | Show a captcha on the WPUF login form; `login_form_recaptcha` also adds reCAPTCHA to wp-login.php and requires it there (both reCAPTCHA keys needed). |
| filter `wpuf_captcha_allowed_hostnames` | code | the hosts of `home_url()` and `site_url()` | Hosts a captcha may be solved on, for a site served on more than one domain. |

## Worked example

- A bot posts to a form with reCAPTCHA and no token: the submission is refused.
- A token solved on another site that uses the same keys is refused with `hostname-mismatch`.
- With `login_form_recaptcha` on, a login on wp-login.php without a solved reCAPTCHA fails, whatever other fields the request carries.

## Edge cases

- Edits do not show or check the captcha.
- A site that answers on a second domain must add that host through `wpuf_captcha_allowed_hostnames`, or captchas solved there fail.
- A reCAPTCHA field hidden from the visitor by its visibility rule is not checked for that visitor.

## Why

- Stop automated posts and logins.

## Consequences and risks

- Keys must be valid for the site domain, and every domain the site answers on must be an allowed host.

## Recommendations

- None for 5.0.0.

## Known gaps

- Fixed before release (2026-12-07): the wp-login.php reCAPTCHA is required on every login there and the classic login requires the token (wpuf-pro#1998); the host check, a reCAPTCHA stored as a meta field, and the classic login stopping after a failed Turnstile (wpuf-pro#2008).

## Rules for agents

- Do verify every captcha on the server.
- Do not trust a client-side captcha.
- Do check the answer's host with `wpuf_captcha_hostname_matches()` in any new captcha check.

## Related

- ADR 0022, ADR 0025.

_Verified against free `6be7d1af` (WP User Frontend 5.0.0 release candidate with the pre-release fixes) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
