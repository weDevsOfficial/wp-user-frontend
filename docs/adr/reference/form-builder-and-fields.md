---
id: wpuf-ref-form-builder-and-fields
title: "Form builder and field types"
status: Accepted
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [form-builder, fields]
related: [wpuf-adr-0003, wpuf-adr-0004]
code_paths:
  - wp-user-frontend/src/admin/apps/form-builder/ includes/Builder/ includes/Fields/ includes/Platform/REST/Controllers/FormsController.php
last_verified: 2026-12-07
---

# Form builder and field types

## 1. Purpose and ownership
**[Free]** Builds post forms: fields, settings, notifications and integrations, and renders each field on the frontend.

## 2. Entry points and bootstrap
- React app `src/admin/apps/form-builder/`, route of the post forms screen.
- Save: `wpuf/v1/admin/forms/{id}` (`free:includes/Platform/REST/Controllers/FormsController.php`) calls `free:includes/Builder/FormSave.php::save()`, then `FormStore::save()` and `FieldStore::save()`.

## 3. Key classes
- `Builder\FormSave`, `Builder\HookBridge` (`free:includes/Builder/HookBridge.php`), `Builder\HookDeprecations` (`free:includes/Builder/HookDeprecations.php::HOOKS`).
- Field classes in `includes/Fields/`, each extending `Field_Contract`: Checkbox, Cloudflare Turnstile, Column, Dropdown, Email, Featured Image, HTML, Hidden, Image, MultiDropdown, Post Content, Post Excerpt, Post Tags, Post Taxonomy, Post Title, Radio, Section Break, Text, Textarea, URL, reCaptcha; `Form_Field_Pro` and `Form_Pro_Upgrade_Fields` show locked add-on fields.
- Settings panels: `free:includes/functions/forms.php::wpuf_get_post_form_builder_setting_menu_contents()`.

## 4. Execution flow
1. The screen boots with the form, fields, settings and bridged PHP hook output.
2. The builder posts the whole form; `FormSave::save()` validates and calls the stores.
3. Unchanged fields stay; settings are written only when a settings payload is sent (ADR 0003).

## 5. Hooks
Fired: the 4.x PHP view hooks through the bridge (for example `wpuf_before_post_form_settings_field`, `wpuf_after_post_form_settings_field`); retired Vue hooks as deprecated (ADR 0004). JS: `window.wpuf.registerFieldPreview`, `registerFieldSettingInput`, `registerFieldValidator`; slots under scope `wpuf-form-builder`.

## 6. Data storage
`wpuf_forms` posts, `wpuf_input` child posts, `wpuf_form_settings` meta ([settings.md](settings.md), post form settings).

## 7. REST and AJAX endpoints
`admin/forms` routes; classic UI: admin-ajax `wpuf_form_builder_save_form`.

## 8. Permissions
`Caps::MANAGE_FORMS`.

## 9. Classic UI
The 4.x Vue builder from `includes/Legacy/Admin/Form_Builder*.php` and `includes/Legacy/root/admin/form-builder/`.

## 10. Dependencies
React, plugin-ui, the shared admin layer.

## 11. Extension points
Field registries, `wp.hooks` filters, slots, PHP view hooks; the field contract is described in `includes/Fields/CLAUDE.md`.

## Known gaps
Bridged PHP markup runs without its original scripts.

_Verified against free `6f5b6dec` on 2026-12-07; checks are listed in [verification-5.0.0.md](verification-5.0.0.md)._
