---
id: wpuf-adr-0051
title: "Users without the admin area access capability are sent to the home page from wp-admin"
status: "Accepted (retroactive: documents existing code)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [admin, permissions]
related: [wpuf-adr-0012]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Admin.php
last_verified: 2026-12-07
---

# Users without the admin area access capability are sent to the home page from wp-admin

Status: Accepted (retroactive: documents existing code)

## Summary

On `admin_init` free redirects any user who lacks the capability in `wpuf_general[admin_access]` (default `read`, so nobody is blocked by default) to the home page, except for `admin-ajax.php`, `admin-post.php`, `async-upload.php`, `media-upload.php` and WP-CLI.

## Context

- Membership sites keep members out of wp-admin.

## Rule

- **[Free]** `Admin::block_admin_access()` (`free:includes/Admin.php::block_admin_access()`).
- **[Free] both UIs.** Shared admin class.

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `wpuf_general[admin_access]` | Settings > General Options > Admin area access | `read` | Capability needed to open wp-admin, for example `manage_options` for admins only. |

## Worked example

- Set to Admin Only: a subscriber opening `/wp-admin/` lands on the home page; uploads and AJAX still work.

## Edge cases

- REST requests are not affected.

## Why

- Keep members on the frontend.

## Consequences and risks

- Members manage everything through the account page.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do keep the allowed pages list for uploads and AJAX.
- Do not block admin-ajax.php.

## Related

- ADR 0012.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
