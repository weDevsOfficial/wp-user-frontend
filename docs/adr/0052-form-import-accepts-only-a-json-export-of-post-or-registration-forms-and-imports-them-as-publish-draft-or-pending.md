---
id: wpuf-adr-0052
title: "Form import accepts only a JSON export of post or registration forms and imports them as publish draft or pending"
status: "Accepted (retroactive: documents existing code; amended 2026-12-18 for security pass 3)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [tools, import-export]
related: [wpuf-adr-0003]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Platform/Tools/ToolsService.php
last_verified: 2026-12-24
---

# Form import accepts only a JSON export of post or registration forms and imports them as publish draft or pending

Status: Accepted (retroactive: documents existing code; amended 2026-12-18 for security pass 3)

## Summary

Tools export writes the chosen forms as JSON; import accepts one `.json` file within the size limit, refuses names that look executable, decodes it and creates forms only as `wpuf_forms` or `wpuf_profile`, with status `publish`, `draft` or `pending` (anything else becomes `publish`).

## Context

- Sites move forms between installs.

## Rule

- **[Free] new UI.** `ToolsService::export()` and `::import()` / `::import_forms()` behind `admin/tools/export` and `admin/tools/import` (`free:includes/Platform/Tools/ToolsService.php::import()`).
- **[Free] classic UI.** The 4.x Tools page imports and exports through its own handlers.
- **[Free] Amended 2026-12-18, both UIs.** Imported fields pass through `wpuf_kses_custom_html_fields()`, as a builder save does: the markup of a Custom HTML field is kept raw only for a user with `unfiltered_html`, otherwise it is filtered with `wp_kses_post()` (`free:includes/Platform/Tools/ToolsService.php::import_forms()`, `free:includes/Legacy/Admin/Admin_Tools.php::import_json_file()`).

## Settings that change it

None. The rule holds on every site.

## Worked example

- An admin imports a file with a form of type `page`: it is created as a `wpuf_forms` post.

## Edge cases

- Errors return 400, 413, 415 or 422 with a message.

## Why

- Safe import of untrusted files.

## Consequences and risks

- Packs and settings are not part of form import.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do validate type and status of every imported post.
- Do not import arbitrary post types.

## Related

- ADR 0003.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
