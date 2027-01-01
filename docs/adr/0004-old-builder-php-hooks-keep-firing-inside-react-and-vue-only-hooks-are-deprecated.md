---
id: wpuf-adr-0004
title: "Old builder PHP hooks keep firing inside React and Vue-only hooks are deprecated"
status: "Accepted"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [form-builder, hooks, extensibility]
related: [wpuf-adr-0003, wpuf-adr-0005, wpuf-adr-0014]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Builder/HookBridge.php
  - wp-user-frontend/includes/Builder/HookDeprecations.php
  - wp-user-frontend/includes/Platform/Classic/Hook_Fields.php
  - wp-user-frontend/src/admin/apps/form-builder/
last_verified: 2026-12-07
---

# Old builder PHP hooks keep firing inside React and Vue-only hooks are deprecated

Status: Accepted

## Summary

On the new builder the 4.x PHP hooks that printed builder markup still fire and their output is shown inside React; the Vue-only hooks fire as deprecated, only when outside code listens, and their output is dropped. 4.x builder extensions were Vue mixins and x-templates; 5.0.0 extensions are `window.wpuf` registries, `wp.hooks` filters and slots.

## Context

- The 4.x Vue builder had PHP hooks that print settings rows and tabs, and Vue-only hooks for mixins, x-templates and script dependencies.
- A React builder cannot run Vue mixins, and deleting hooks silently would break add-ons with no signal.

## Rule

- **[Free] new UI.** PHP view hooks fire with their 4.x arguments and order. `Builder\HookBridge` captures the output, sanitises it with kses and hands it to React as legacy slots (`free:includes/Builder/HookBridge.php`); `LegacySlot` renders it and posts its inputs back with the save (`free:src/admin/apps/form-builder/common/LegacySlot.jsx`).
- **[Free] new UI.** Vue-only hooks are retired. `Builder\HookDeprecations` lists them in `HOOKS` and `BRIDGED` (`free:includes/Builder/HookDeprecations.php::HOOKS`, `::BRIDGED`); each fires through `apply_filters_deprecated()` / `do_action_deprecated()` only when a callback from outside WPUF is attached, is recorded in option `wpuf_retired_builder_hooks` (`::OPTION`), and gets one dismissible admin notice naming the hook and the plugin.
- **[Free] new UI.** Replacements: `window.wpuf.registerFieldPreview`, `registerFieldSettingInput`, `registerFieldValidator`, the `wp.hooks` names in `src/admin/shared/filters.js`, and SlotFill slots under scope `wpuf-form-builder`.
- **[Free] new UI.** The 4.x pack editor markup hooks render inside React the same way (`free:includes/Platform/Classic/Hook_Fields.php`).
- **[Free] classic UI.** The 4.x Vue builder runs unchanged; every 4.x hook fires natively and is not deprecated.

## Settings that change it

None. The rule holds on every site.

## Worked example

- An add-on prints a settings row on `wpuf_after_post_form_settings_field` (a PHP view hook). On the new builder its `<input>` appears in the matching panel and its value is saved with the form. An add-on that registered a Vue mixin gets a notice naming the hook and the add-on.

## Edge cases

- Bridged markup runs without its original scripts; only plain form controls round-trip.

## Why

- Keep third-party PHP settings rows working and give Vue add-ons a named notice instead of a silent break.

## Consequences and risks

- Bridge and deprecation code stays for at least one major release.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do fire every PHP hook the 4.x builder fired, from the React path, with the same arguments.
- Do add new builder extension points as `window.wpuf.register*`, `wp.hooks` names or slots.
- Do not delete a retired hook; list it in `HookDeprecations::HOOKS`.

## Related

- ADR 0003, ADR 0005, ADR 0014, `docs/hooks/migration-vue-to-react.md`.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
