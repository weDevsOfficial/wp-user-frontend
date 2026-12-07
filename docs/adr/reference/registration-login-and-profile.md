---
id: wpuf-ref-registration-login-and-profile
title: "Registration, login, password, two-factor and account"
status: Accepted
version: 5.0.0
as_of: "free 6be7d1af"
scope: free
ui: both
areas: [login, registration, account, two-factor]
related: [wpuf-adr-0025, wpuf-adr-0026, wpuf-adr-0027, wpuf-adr-0028, wpuf-adr-0029, wpuf-adr-0041]
code_paths:
  - wp-user-frontend/includes/Free/Simple_Login.php includes/Frontend/Registration.php includes/TwoFactor/ includes/Frontend/Account/ includes/Platform/REST/Controllers/LoginController.php includes/Platform/REST/Controllers/AccountController.php
last_verified: 2026-12-07
---

# Registration, login, password, two-factor and account

## 1. Purpose and ownership
**[Free]** The `[wpuf-login]` screens (login, lost and reset password), e-mail activation, two-factor sign-in, the simple `[wpuf-registration]` form and the `[wpuf_account]` page. Full registration forms come from an add-on through its own shortcode; free prints a stand-in when the add-on is off (ADR 0045).

## 2. Entry points and bootstrap
- `free:includes/Free/Simple_Login.php::login_form()` (shortcode `wpuf-login`), `::process_login()`, `::activation_user_registration()`.
- `free:includes/Frontend/Registration.php::registration_form()`, `::process_registration()`.
- `free:includes/TwoFactor/Two_Factor_Manager.php`, `Login_Controller`, `Enrollment_Controller`, `Account_Section`.
- `free:includes/Frontend/Account/Account_Service.php::sections()`.

## 3. Key classes
`Simple_Login`, `Registration`, `TwoFactor\Login_Controller` (`free:includes/TwoFactor/Login_Controller.php::maybe_require_2fa_challenge()`), `TwoFactor\TOTP_Method`, `Method_Registry`, `Rate_Limiter`, `Account_Service`, `Login\Login_Schema`.

## 4. Execution flow
```mermaid
sequenceDiagram
    participant U as User
    participant L as wpuf/v1/login or classic form
    participant A as WordPress authenticate filters
    U->>L: user name and password
    L->>A: wp_signon
    A->>A: priority 30 activation check, priority 40 two-factor check
    A-->>L: user or error
    L-->>U: redirect_to, Redirect After Login page, previous page or home
```
In text: login runs WordPress's `authenticate` filters; WPUF refuses unverified accounts (ADR 0026), checks the login captcha, on wp-login.php too when `login_form_recaptcha` is on (ADR 0055), and asks enrolled users for a second factor (ADR 0028); the redirect follows a fixed order (ADR 0025).

## 5. Hooks
Fired: `wpuf_registration_redirect`, `wpuf_default_reg_mail_subject`, `wpuf_default_reg_mail_body`, `wpuf_default_reg_admin_mail_subject`, `wpuf_default_reg_admin_mail_body`, `wpuf_password_info_mail_subject`, `wpuf_password_info_mail_body`, `wpuf_account_sections`, `wpuf_registration_forbidden_capabilities`. Consumed: `authenticate`, `wp_authenticate_user`, `login_url`, `lostpassword_url`, `register_url`, `login_redirect`.

## 6. Data storage
User meta for activation and verification, `wpuf_user_status` (set by an add-on's approval feature), two-factor secrets (`TwoFactor\User_Storage`, encrypted by `Crypto`); settings in `wpuf_profile`, `wpuf_my_account`, `wpuf_2fa`.

## 7. REST and AJAX endpoints
`login`, `login/2fa`, `login/2fa/method`, `login/lost-password`, `login/reset-password`, `auth/logout`, `account/*`.

## 8. Permissions
Public auth routes are rate limited per account and per address (ADR 0012, ADR 0027); account routes need a login.

## 9. Classic UI
`includes/Legacy/Frontend/Simple_Login.php`, `Registration.php`, `Frontend_Account.php` and `Login_Widget.php` render the 4.x screens; two-factor is shared. The Account > Security tab (`templates/dashboard/security.php` and the method cards) is the same markup in both UIs and uses the account look: black primary buttons (`gray-900`, like Edit Profile) and grey input focus, no green. On the classic account it also gets the classic tabs' page title (32px heading and grey subtitle); in the new UI the React account already titles the tab, so it keeps its compact card.

## 10. Dependencies
WordPress authentication and password reset keys.

## 11. Extension points
`wpuf_account_sections`, two-factor `Method_Registry`, the hooks above.

## Known gaps
- No forced two-factor enrolment; classic password reset has no WPUF rate limit.
- `wpuf_profile[register_link_override]`: the code falls back to `off`, the Settings screen default is `on`, onboarding stores `on` with a registration page; the override also covers the logout link (ADR 0025).
- Fixed before release (2026-12-07): the wp-login.php reCAPTCHA is required on every login there (`Simple_Login::check_wp_login_recaptcha()`), and captcha answers must come from a host of this site (`wpuf_captcha_hostname_matches()`, filter `wpuf_captcha_allowed_hostnames`) (ADR 0055, wpuf-pro#1998, wpuf-pro#2008).
- Whether a visibility rule may hide a reCAPTCHA field is an open owner decision (ADR 0055, wpuf-pro#2008).

_Verified against free `6be7d1af` on 2026-12-07; checks are listed in [verification-5.0.0.md](verification-5.0.0.md)._
