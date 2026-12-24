---
id: wpuf-ref-data-stores-and-database
title: "Stores, post types, options and tables"
status: Accepted
version: 5.0.0
as_of: "free 6be7d1af"
scope: free
ui: both
areas: [storage]
related: [wpuf-adr-0003, wpuf-adr-0011]
code_paths:
  - wp-user-frontend/includes/Platform/Stores/ includes/Installer.php includes/Platform/Models/
last_verified: 2026-12-09
---

# Stores, post types, options and tables

## 1. Purpose and ownership
**[Free]** One store per data type is the only new-UI code that reads and writes WPUF data (ADR 0011); shapes are the 4.x shapes (ADR 0003).

## 2. Entry points and bootstrap
`free:includes/Platform/Stores/Stores.php::forms()` and its siblings return the shared store instances; the Store provider builds them.

## 3. Key classes
| Store | Data |
|---|---|
| `FormStore` (`free:includes/Platform/Stores/FormStore.php::save()`) | `wpuf_forms` posts, `wpuf_form_settings`, notifications, integrations |
| `FieldStore` (`free:includes/Platform/Stores/FieldStore.php::save()`) | `wpuf_input` child posts |
| `SubscriptionStore` | `wpuf_subscription` posts and meta |
| `UserPackStore` (`free:includes/Platform/Stores/UserPackStore.php::read()`, `::write()`, `::used_trial()`) | user meta `_wpuf_subscription_pack` and related flags |
| `SubmissionStore` (`free:includes/Platform/Stores/SubmissionStore.php::form_id()`, `::payment_status()`, `::quota_flag()`, `::lock()`, `::lock_time()`) | post meta of submitted posts |
| `TransactionStore` | `wpuf_transaction` and `wpuf_webhook_log` tables, `wpuf_order` posts |
| `SubscriberStore` | `wpuf_subscribers` table |
| `SettingsStore` (`free:includes/Platform/Stores/SettingsStore.php::save()`) | option groups |
| `UserStore`, `UserDirectoryStore`, `PostStore`, `MemberContentStore` | users, directories, posts, member content |

Models: `free:includes/Platform/Models/Form.php`, `SubscriptionPack.php`, `UserDirectory.php`.

## 4. Execution flow
Controller or service, then a store method, then WordPress APIs or `$wpdb` with prepared statements.

## 5. Hooks
Fired: `wpuf_settings_saved` (`SettingsStore`). Store writes do not add WPUF hooks of their own; the services around them fire the 4.x hooks.

## 6. Data storage
- Post types: `wpuf_forms`, `wpuf_input`, `wpuf_subscription`, `wpuf_order`, `wpuf_user_listing`, `wpuf_form_template` (saved form templates, meta `_wpuf_template_form_type`, `free:includes/Platform/Stores/FormStore.php::TEMPLATE_TYPE`).
- Tables: `wpuf_transaction`, `wpuf_subscribers`, `wpuf_webhook_log` (`free:includes/Installer.php::create_tables()`, table schema; dropped on uninstall).
- Options: one per settings group ([settings.md](settings.md)), plus `wpuf_version`, `wpuf_installed`, `wpuf_db_schema_version` (`free:includes/Admin/Upgrades.php::maybe_sync_schema()`), onboarding options, `wpuf_paypal_site_key` and the `wpuf_paypal_event_*` webhook claims (ADR 0038).
- Submitted post meta: `_wpuf_form_id`, payment status, order id, quota flag, edit locks, `_wpuf_draft_pending`, expiration meta.
- User meta: `_wpuf_subscription_pack`, billing address, activation and verification flags, `wpuf_user_status`.

## 7. REST and AJAX endpoints
None of their own.

## 8. Permissions
Stores do not check permissions; callers do.

## 9. Classic UI
The 4.x copy queries directly, as in 4.x; it writes the same keys.

## 10. Dependencies
WordPress posts, meta, options and `$wpdb`.

## 11. Extension points
Add store methods instead of direct queries; an add-on brings its own stores.

## Known gaps
None found.

_Verified against free `6be7d1af` on 2026-12-07; checks are listed in [verification-5.0.0.md](verification-5.0.0.md)._
