---
id: wpuf-ref-hooks-slots-and-extension-seams
title: "Hooks, slots and extension seams"
status: Accepted
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [hooks, extensibility]
related: [wpuf-adr-0002, wpuf-adr-0004, wpuf-adr-0011, wpuf-adr-0014]
code_paths:
  - wp-user-frontend/includes/ src/admin/shared/filters.js tests/contracts/ docs/hooks/
last_verified: 2026-12-07
---

# Hooks, slots and extension seams

## 1. Purpose and ownership
**[Free]** Every public way to extend free: PHP hooks, the container, the shared admin layer, JS hooks and slots, contracts and filters (ADR 0014).

## 2. Entry points and bootstrap
`wpuf_platform_loaded` (providers), `window.wpuf` (admin), `window.wpuf.frontend` (frontend kit).

## 3. Key classes
`Builder\HookBridge`, `Builder\HookDeprecations`, `Platform\Classic\Hook_Fields`, contracts in `includes/Platform/Contracts/` (`Hookable`, `App_Renderer`, `Form_Schema_Provider`, `Rate_Limiter`, `RestRoute`).

## 4. Execution flow
Free fires the 4.x hooks at the same points on both UIs; React screens apply JS filters and render slots from `filters.js`.

## 5. Hooks
| Seam | Use |
|---|---|
| `wpuf_platform_loaded` | register providers and services |
| `wpuf_admin_app_routes`, `wpuf_admin_ui_screens` | add admin routes and classic screens |
| `wpuf_rest_controllers`, provider tag `RestRoute` | add REST controllers |
| `wpuf_settings_sections`, `wpuf_settings_fields` | add settings tabs and fields (both UIs) |
| `wpuf_payment_gateways`, `wpuf_register_payment_gateways` | add gateways |
| `wpuf_account_sections` | add account sections |
| `wpuf_ud_*` | extend the user directory |
| `wpuf_capability` | change capabilities behind `Caps` |
| `wpuf_ui` | override the site UI per request |
| submission hooks (`wpuf_add_post_after_insert` and others) | act on posts; `wpuf_add_post_after_insert` also fires after edits |
| `wpuf_can_post` | change who may post (free hooks it at priority 20) |
| `wpuf_notification_placeholders` | add mail placeholders |
| `wpuf_after_post_submit_expiration_settings`, `wpuf_remove_expired_post_hook` | post expiration processing |

Hook lists: `docs/hooks/php.md`, `php-index.md`, `actions.md`, `filters.md`, `js.md`; slots: `docs/slots/README.md`.

## 6. Data storage
`wpuf_retired_builder_hooks` records retired hook use.

## 7. REST and AJAX endpoints
See [rest-api-and-permissions.md](rest-api-and-permissions.md).

## 8. Permissions
Seams inherit the caller's checks.

## 9. Classic UI
The 4.x code fires its own hooks; JS slots do not exist there.

## 10. Dependencies
`@wordpress/hooks`, SlotFill.

## 11. Extension points
This document.

## Known gaps
None found.

_Verified against free `6f5b6dec` on 2026-12-07; checks are listed in [verification-5.0.0.md](verification-5.0.0.md)._
