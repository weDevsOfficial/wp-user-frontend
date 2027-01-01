---
id: wpuf-adr-0003
title: "Stored data keeps its 4.x shape and an untouched save writes nothing new"
status: "Accepted (amended 2026-12-10, security pass)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [storage, forms, settings, subscriptions]
related: [wpuf-adr-0004, wpuf-adr-0010, wpuf-adr-0011]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Platform/Stores/FieldStore.php
  - wp-user-frontend/includes/Platform/Stores/FormStore.php
  - wp-user-frontend/includes/Platform/Stores/SettingsStore.php
last_verified: 2026-12-10
---

# Stored data keeps its 4.x shape and an untouched save writes nothing new

Status: Accepted (amended 2026-12-10, security pass)

## Summary

5.0.0 keeps the existing post types, meta keys, option keys and value shapes of 4.x, adds only storage that 4.x ignores, runs no data migration for the revamp, and an untouched save keeps stored values as they are. A site can switch between the new and the classic UI, or go back to 4.3.x, and its data still reads.

## Context

- Sites hold years of forms, fields, packs and settings saved by the 4.x builder and settings screen.
- In 4.x, saving a form without edits rewrote its settings with about 30 defaults.

## Rule

- **[Free]** Existing post types, meta keys, option keys and value shapes keep their 4.x form; no migration for the revamp. 5.0.0 only adds storage that 4.x ignores (the `wpuf_webhook_log` table, the `wpuf_form_template` post type, the `wpuf_db_schema_version` option, the post meta `_wpuf_pack_featured` of ADR 0035), and the schema sync adds missing table columns (`free:includes/Admin/Upgrades.php::maybe_sync_schema()`).
- **[Free] new UI.** `FieldStore::save()` inserts new fields and updates stored ones in place, and leaves unchanged fields alone (`free:includes/Platform/Stores/FieldStore.php::save()`).
- **[Free] new UI.** `FormStore::save()` keeps `wpuf_form_settings` when no settings payload is posted (`free:includes/Platform/Stores/FormStore.php::save()`).
- **[Free] new UI.** `SettingsStore::save()` writes only changed fields of known sections (`free:includes/Platform/Stores/SettingsStore.php::save()`).
- **[Free]** Defaults are shown when a key is missing; stored empty values are shown as stored.
- **[Free] classic UI.** The 4.x code writes the same keys and shapes. Its Settings save keeps keys only the new screen knows (`free:includes/Legacy/Screens/Settings.php::keep_unknown_keys()`).
- **[Free] Amended 2026-12-10 (reading toggles).** On/off values are read in every stored shape (`'on'`, `'yes'`, `'true'`, `'1'`, `true`, `1`) through `wpuf_is_checkbox_or_toggle_on()`, never by comparing one shape; writes keep the shape the screen always wrote (`'off'` checks stay explicit: on unless set to off). Before, React-saved packs (`'on'`) listed no recurring, trial or expiry features and classic-saved ones (`'yes'`) sent no expiry mail.

## Settings that change it

None. The rule holds on every site.

## Worked example

- A form saved in 4.x with 12 settings keys is opened in the new builder and saved with no edits. Its `wpuf_form_settings` meta is byte for byte the same afterwards.

## Edge cases

- A form never opened in the new builder keeps its sparse 4.x settings; readers fall back to defaults.
- A builder request that carries no settings payload never wipes settings.

## Why

- Updating and switching UI must not change data, so a site can always go back.

## Consequences and risks

- Readers must handle missing keys forever.
- Updating to 5.0.0 changes no existing stored values; the schema sync only adds missing tables and columns and records the version.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do test an untouched save: the stored bytes before and after must match.
- Do not change a stored key, shape or type without a migration and a new ADR.
- Do not fill defaults on save.

## Related

- ADR 0004, ADR 0010, ADR 0011, [reference/settings.md](reference/settings.md).

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
