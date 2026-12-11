---
id: wpuf-adr-0020
title: "Deleting a post from the frontend dashboard moves it to the trash and obeys the delete setting"
status: "Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes)"
version: 5.0.0
as_of: "free 6be7d1af"
scope: free
ui: both
areas: [dashboard, post-submission, permissions]
related: [wpuf-adr-0019]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Frontend/Dashboard/Dashboard_Service.php
  - wp-user-frontend/includes/Frontend/Frontend_Dashboard.php
  - wp-user-frontend/includes/Legacy/Frontend/Frontend_Dashboard.php
last_verified: 2026-12-07
---

# Deleting a post from the frontend dashboard moves it to the trash and obeys the delete setting

Status: Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes)

## Summary

A member can delete a post from the frontend dashboard only when `wpuf_dashboard[enable_post_del]` is `yes`, and only their own post unless they may delete it anyway; the post goes to the trash, not away for good.

## Context

- The dashboard lists the member's posts with Edit and Delete actions.

## Rule

- **[Free] new UI.** `Dashboard_Service::delete_post()` refuses a post outside the list's post types, refuses when `enable_post_del` is not `yes`, refuses a non-author without `delete_post`, then calls `wp_trash_post()` (`free:includes/Frontend/Dashboard/Dashboard_Service.php::delete_post()`).
- **[Free] new UI.** An old Delete link (`?action=del`) is handled by `Frontend_Dashboard::delete_post()` with the same setting check; there a non-author needs `delete_others_pages` (`free:includes/Frontend/Frontend_Dashboard.php::delete_post()`). It fires `wpuf_delete_post_redirect`.
- **[Free] new UI.** The dashboard template's own `?action=del` branch checks the setting too and shows "Deleting posts is turned off." when it is not `yes` (`free:templates/dashboard/posts.php`).
- **[Free] classic UI.** The 4.x list hides Delete when the setting is off, and since the pre-release fixes the classic `delete_post()` and the classic posts template re-check the setting as well, and delete only for the signed-in author of an existing post or a user with `delete_others_pages` (`free:includes/Legacy/Frontend/Frontend_Dashboard.php::delete_post()`, `free:includes/Legacy/root/templates/dashboard/posts.php`).

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `wpuf_dashboard[enable_post_del]` | Settings > Dashboard | `yes` | `no` hides Delete and refuses deletes on both UIs. |

## Worked example

- A member clicks Delete on their pending post: it moves to the trash and the list reloads. An admin can restore it from Posts > Trash.

## Edge cases

- A bookmarked Delete link opened while the setting is `no` trashes nothing, on both UIs; the dashboard posts template shows "Deleting posts is turned off.".

## Why

- Trash keeps a way back for mistakes.

## Consequences and risks

- A trashed post no longer counts toward a form entry limit (ADR 0021).

## Recommendations

- None for 5.0.0.

## Known gaps

- Fixed before release (2026-12-07): the classic Delete link now re-checks `enable_post_del` (wpuf-pro#2028).

## Rules for agents

- Do use `wp_trash_post()` for member deletes.
- Do not delete posts permanently from member actions.

## Related

- ADR 0019, ADR 0021.

_Verified against free `6be7d1af` (WP User Frontend 5.0.0 release candidate with the pre-release fixes) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
