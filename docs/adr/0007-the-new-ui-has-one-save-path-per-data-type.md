---
id: wpuf-adr-0007
title: "The new UI has one save path per data type"
status: "Superseded in part by ADR 0010 (governs the new UI only)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: new
areas: [settings, subscriptions, admin]
related: [wpuf-adr-0001, wpuf-adr-0003, wpuf-adr-0004, wpuf-adr-0010]
supersedes: []
superseded_by: [wpuf-adr-0010]
code_paths:
  - wp-user-frontend/includes/Platform/REST/Controllers/SettingsController.php
  - wp-user-frontend/includes/Admin/Subscriptions/Pack_Post_Type.php
last_verified: 2026-12-07
---

# The new UI has one save path per data type

Status: Superseded in part by ADR 0010 (governs the new UI only)

## Summary

Inside the new UI settings save only through `wpuf/v1/settings` and packs only through the React route; there is no per-user classic settings mode and no WordPress post editor for packs. The classic UI came back in 5.0.0 as a separate site-wide choice (ADR 0010).

## Context

- The 2026-10-02 plan kept the 4.x settings screen as a per-user fallback inside the new admin and left the pack post editor reachable.
- Two screens for the same options on one site meant two save paths with different sanitising.

## Rule

- **[Free] new UI.** `wpuf/v1/settings` is the only settings save path (`free:includes/Platform/REST/Controllers/SettingsController.php::save_items()`); the old `?wpuf_settings_ui=legacy` switch is gone.
- **[Free] new UI.** Kept for outside code: option names, the `wpuf_settings_sections` / `wpuf_settings_fields` filters, `wsa_form_top_*` / `wsa_form_bottom_*` output captured into the REST payload, and a notice for third-party field types the React screen cannot render.
- **[Free] new UI.** `wpuf_subscription` is registered with `show_ui` false (`free:includes/Admin/Subscriptions/Pack_Post_Type.php::register_post_type()`); packs are edited on the React route.
- **[Free] classic UI.** The whole site runs the 4.x Settings screen and pack editor; there is still one save path per data type on that site.

## Settings that change it

None. The rule holds on every site.

## Worked example

- An add-on registers a settings field with an unknown `type`. On the new UI the Settings screen lists it in a notice; on the classic UI it renders as in 4.x.

## Edge cases

- A custom field type renders on the new screen only when registered as a React component `wpuf.settings.field.<type>`.

## Why

- One sanitising path per data type per site.

## Consequences and risks

- Add-ons with custom settings field types need a React component for the new screen.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do register custom settings field types as a React component for the new screen.
- Do not add a second settings save path inside the new UI.

## Related

- ADR 0001, ADR 0003, ADR 0004, ADR 0010, [reference/settings.md](reference/settings.md).

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
