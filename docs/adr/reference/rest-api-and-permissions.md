---
id: wpuf-ref-rest-api-and-permissions
title: "REST API, Caps and rate limits"
status: Accepted
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [rest, permissions, security]
related: [wpuf-adr-0012, wpuf-adr-0005]
code_paths:
  - wp-user-frontend/includes/Platform/REST/ includes/Platform/Caps.php includes/AI/RestController.php
last_verified: 2026-12-07
---

# REST API, Caps and rate limits

## 1. Purpose and ownership
**[Free]** All WPUF server calls of the new UI go through `wpuf/v1` (ADR 0005, ADR 0012).

## 2. Entry points and bootstrap
`free:includes/Platform/REST/Manager.php::register_hooks()` registers every controller once on `rest_api_init`; `::controllers()` collects them.

## 3. Key classes
- `RestController` (`free:includes/Platform/REST/RestController.php::permission()`, `::route()`, `::collection_args()`, `::paginate()`, `::account_attempt_allowed()`).
- `Caps` (`free:includes/Platform/Caps.php::can()`).
- `Rate_Limit` (`free:includes/Platform/REST/Rate_Limit.php::allow()`).
- Controllers in `includes/Platform/REST/Controllers/` and `free:includes/AI/RestController.php`.

## 4. Execution flow
Request, then the route's permission callback (`Caps` or a public check), then argument validation from the route schema, then a service, then a store, then a `WP_REST_Response`.

## 5. Hooks
Fired: `wpuf_rest_controllers`, `wpuf_capability`. Consumed: `rest_api_init`.

## 6. Data storage
Rate limit counters are transients.

## 7. REST and AJAX endpoints
Main groups (all under `wpuf/v1`):

| Group | Controller | Access |
|---|---|---|
| `admin/forms`, form list | `FormsController`, `FormListController` | `Caps::MANAGE_FORMS` |
| `admin/tools` | `ToolsController` | admin |
| `admin/transactions`, subscribers, subscriptions | `TransactionsController`, `SubscribersController`, `SubscriptionController` | `Caps::MANAGE_SUBSCRIPTIONS` |
| `settings` | `SettingsController` | read `wpuf_admin_role()`, save `Caps::MANAGE_SITE` |
| `admin/user-directories` | `UserDirectoriesController` | admin |
| `admin/dashboard`, `admin/setup/*`, `onboarding`, notices, free modules, post lock | `AdminDashboardController`, `SetupController`, `OnboardingController`, `NoticesController`, `FreeModulesController`, `PostLockController` | admin |
| `forms/{id}/submissions`, `forms/{id}/drafts`, uploads | `FormsPublicController`, `UploadsController` | public or logged in, per form rules |
| `account`, `account/profile`, `account/password`, `account/avatar`, `account/cover`, `account/subscription` | `AccountController` | logged in |
| `login`, `login/2fa`, `login/2fa/method`, `login/lost-password`, `login/reset-password`, `auth/logout` | `LoginController`, `AuthController` | public, rate limited |
| `user-directories/{id}/members` | `UserDirectoryMembersController` | public, search rate limited |
| AI builder routes | `AI\RestController` | ADR 0043 |

AJAX on the new UI: `wpuf_account_update_profile`, `wpuf_account_change_password` and the four two-factor enrolment actions (ADR 0005).

## 8. Permissions
`Caps::MANAGE_FORMS`, `MANAGE_SUBSCRIPTIONS`, `MANAGE_SETTINGS` map to `wpuf_admin_role()`; `MANAGE_SITE` maps to `manage_options`.

## 9. Classic UI
The 4.x code uses admin-ajax (`free:includes/Legacy/Frontend/Ajax.php`) and the three frozen controllers.

## 10. Dependencies
WordPress REST API.

## 11. Extension points
Tag a controller `RestRoute` in a provider, or add it with `wpuf_rest_controllers`; filter capabilities with `wpuf_capability`.

## Known gaps
The classic UI's guest submit and upload (admin-ajax) have no rate limit; the new UI's REST routes do (`Rate_Limit::allow_guest()`, ADR 0012). Behind a proxy that hides visitors' addresses all guests share one count unless `wpuf_rate_limit_client_address` gives the real address.

_Verified against free `6f5b6dec` on 2026-12-07; checks are listed in [verification-5.0.0.md](verification-5.0.0.md)._
