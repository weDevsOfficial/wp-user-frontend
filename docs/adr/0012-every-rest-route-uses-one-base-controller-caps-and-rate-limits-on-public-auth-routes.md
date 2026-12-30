---
id: wpuf-adr-0012
title: "Every REST route uses one base controller Caps and rate limits on public auth routes"
status: "Accepted (amended 2026-12-09 for the week's changes; amended 2026-12-30 for where a limit is counted)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [rest, security, permissions]
related: [wpuf-adr-0005, wpuf-adr-0011, wpuf-adr-0015]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Platform/REST/
  - wp-user-frontend/includes/Platform/Caps.php
  - wp-user-frontend/includes/AI/RestController.php
last_verified: 2026-12-09
---

# Every REST route uses one base controller Caps and rate limits on public auth routes

Status: Accepted (amended 2026-12-09 for the week's changes; amended 2026-12-30 for where a limit is counted)

## Summary

Every free REST route lives under `wpuf/v1`, extends `Platform\REST\RestController`, is registered once by `Platform\REST\Manager` on `rest_api_init`, and checks permissions through `Platform\Caps`; public login, password and directory search routes are rate limited, and so are guest post submissions and uploads on the new UI. 4.x had two REST controllers and most logic on admin-ajax.

## Context

- The new admin and frontend need many routes. Without one base class, permission checks, argument schemas and pagination drift, and a route can ship with `__return_true` by mistake.

## Rule

- **[Free]** Base `RestController` (`free:includes/Platform/REST/RestController.php`): namespace `wpuf/v1`, helpers `::permission()`, `::route()`, `::collection_args()`, `::paginate()`, `::account_attempt_allowed()`.
- **[Free]** `Manager::register_hooks()` adds `register_routes()` on `rest_api_init` (`free:includes/Platform/REST/Manager.php::register_hooks()`). `Manager::controllers()` collects the frozen controllers from `wpuf()->api`, every container service tagged `RestRoute`, and the `wpuf_rest_controllers` filter (`::controllers()`). Add-on controllers join through the tag or the filter.
- **[Free]** Permissions: `Caps::MANAGE_FORMS`, `MANAGE_SUBSCRIPTIONS` and `MANAGE_SETTINGS` map to `wpuf_admin_role()`; `MANAGE_SITE` maps to `manage_options`; filter `wpuf_capability`; check with `Caps::can()` (`free:includes/Platform/Caps.php::can()`).
- **[Free]** Rate limits: `Rate_Limit::allow()` (`free:includes/Platform/REST/Rate_Limit.php::allow()`, transient based) behind the `Platform\Contracts\Rate_Limiter` contract, applied to login, two-factor, lost and reset password (`free:includes/Platform/REST/Controllers/LoginController.php::sign_in()`, `::verify_code()`, `::choose_method()`, `::lost_password()`, `::reset_password()`; `free:includes/Platform/REST/Controllers/AuthController.php::login()`, `::lost_password()`) and directory search (`free:includes/Platform/REST/Controllers/UserDirectoryMembersController.php::get_members()`), and to guest post submissions (5 a minute and 30 an hour per address) and guest uploads (30 a minute and 200 an hour) on the new UI through `Rate_Limit::allow_guest()` (`free:includes/Platform/REST/Controllers/FormsPublicController.php::create_submission()`, `free:includes/Platform/REST/Controllers/UploadsController.php::create()`; HTTP 429, signed-in users not counted, a submission counts only when it carries a valid form nonce (`wpuf_nonce`, `wpuf_form_add`) so junk posts cannot use up the limit, each limit filterable with `wpuf_rate_limit` under `guest_submit`, `guest_submit_hour`, `guest_upload`, `guest_upload_hour`, 0 turns it off); the classic UI's admin-ajax submit and upload stay as in 4.x, without a limit.
- **[Free]** Free controllers in `includes/Platform/REST/Controllers/`: Account, AdminDashboard, Auth, Dashboard, FormList, Forms, FormsPublic, FreeModules, Login, Notices, Onboarding, PostLock, Settings, Setup, Subscribers, Subscription, Tools, Transactions, Uploads, UserDirectories, UserDirectoryMembers; plus `free:includes/AI/RestController.php`.
- **[Free] classic UI.** The 4.x code uses admin-ajax and the frozen controllers (`FormListController`, `SubscriptionController`, `SettingsController`), which `Manager` still registers because 4.x code calls them.
- **[Free and Pro] Amended 2026-12-30.** A limit is counted in the route's callback, never in its `permission_callback`: WordPress asks the permission callback again for every method of the route to build the `Allow` header, so one request would count several times. Moved for save progress, Pro's username check and Pro's Stripe route (wpuf-pro#2104).

## Settings that change it

None. The rule holds on every site.

## Worked example

- A visitor posts wrong passwords to `wpuf/v1/login` repeatedly. After the per-account and per-address limit, `account_attempt_allowed()` refuses further attempts with an error until the window passes.

## Edge cases

- The guest limits count per client address (`REMOTE_ADDR`): behind a proxy or CDN that hides visitors' addresses, every guest shares one count unless `wpuf_rate_limit_client_address` returns the real address.

## Why

- One permission model and one schema style for every route.

## Consequences and risks

- A route without the base class is a review failure.

## Recommendations


## Known gaps

- The classic UI's guest submit and upload (admin-ajax) have no rate limit; the classic copy is not changed (owner, 2026-12-07).

## Rules for agents

- Do extend `RestController` and register through the provider tag `RestRoute`.
- Do use `Caps::*` constants for permissions.
- Do rate limit any new public route that sends mail, checks credentials, searches users or takes guest content (`Rate_Limit::allow_guest()`).
- Do not use `__return_true` on a route that writes or returns non-public data.
- Do not count, write or send anything in a `permission_callback`.

## Related

- ADR 0005, ADR 0011, ADR 0015, [reference/rest-api-and-permissions.md](reference/rest-api-and-permissions.md), [reference/security-model.md](reference/security-model.md).

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
