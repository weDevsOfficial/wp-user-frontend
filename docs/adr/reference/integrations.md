---
id: wpuf-ref-integrations
title: "Third-party integrations"
status: Accepted
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [integrations]
related: [wpuf-adr-0009]
code_paths:
  - wp-user-frontend/includes/Integrations/
last_verified: 2026-12-07
---

# Third-party integrations

## 1. Purpose and ownership
**[Free]** Compatibility with other plugins, loaded only when they are active.

## 2. Entry points and bootstrap
The `integrations` service (`includes/Integrations.php`) loads the classes in `includes/Integrations/`.

## 3. Key classes
| Class or folder | Third party |
|---|---|
| `WPUF_Dokan_Integration.php` | **[Third-party: Dokan]** vendor dashboard and registration |
| `WPUF_WC_Vendors_Integration.php` | **[Third-party: WC Vendors]** |
| `WPUF_WCMp_Integration.php` | **[Third-party: WCMp]** |
| `WPUF_ACF_Compatibility.php` | **[Third-party: ACF]** field compatibility and migration (`admin/integrations/acf/*` routes) |
| `WPUF_N8N_Integration.php` | **[Third-party: n8n]** webhooks after submission (`n8n` settings group, `enable_n8n` form key) |
| `Events_Calendar/` | **[Third-party: The Events Calendar]** event post type submission |
| `WP_Job_Manager/` | **[Third-party: WP Job Manager]** meta mapping |
| `Elementor/` | **[Third-party: Elementor]** widgets: form (`Widget.php`), account, subscription plans, user directory |

## 4. Execution flow
Each class hooks only when its plugin is present.

## 5. Hooks
Each integration consumes WPUF hooks such as `wpuf_add_post_after_insert`; see the class files.

## 6. Data storage
Integration settings live in the form settings and the `n8n` option group ([settings.md](settings.md)).

## 7. REST and AJAX endpoints
`admin/integrations/acf/(compatible|migrate)`.

## 8. Permissions
Admin routes use `Caps`.

## 9. Classic UI
The same classes run on both UIs; Elementor widgets keep the PHP render on the new UI (ADR 0009).

## 10. Dependencies
The third-party plugins.

## 11. Extension points
WPUF hooks.

## Known gaps
Hooks of each integration are listed in the class files, not here.

_Verified against free `6f5b6dec` on 2026-12-07; checks are listed in [verification-5.0.0.md](verification-5.0.0.md)._
