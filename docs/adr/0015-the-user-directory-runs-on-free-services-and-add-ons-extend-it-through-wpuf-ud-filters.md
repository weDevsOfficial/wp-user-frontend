---
id: wpuf-adr-0015
title: "The user directory runs on free services and add-ons extend it through wpuf_ud filters"
status: "Accepted (amended 2026-12-07 for the pre-release fixes; amended 2026-12-09 for the week's changes; amended 2026-12-14 for the classic directory e-mail search)"
version: 5.0.0
as_of: "free 6be7d1af"
scope: free
ui: both
areas: [user-directory, frontend, rest, performance]
related: [wpuf-adr-0009, wpuf-adr-0011, wpuf-adr-0012]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Platform/UserDirectory/
  - wp-user-frontend/includes/Platform/Stores/UserDirectoryStore.php
  - wp-user-frontend/includes/Platform/REST/Controllers/UserDirectoriesController.php
  - wp-user-frontend/includes/Platform/REST/Controllers/UserDirectoryMembersController.php
  - wp-user-frontend/src/admin/apps/user-directories/
  - wp-user-frontend/src/frontend/user-directory/
  - wp-user-frontend/modules/user-directory/
last_verified: 2026-12-24
---

# The user directory runs on free services and add-ons extend it through wpuf_ud filters

Status: Accepted (amended 2026-12-07 for the pre-release fixes; amended 2026-12-09 for the week's changes; amended 2026-12-14 for the classic directory e-mail search)

## Summary

In the new UI the user directory, admin setup and frontend, is free code: `DirectoryService`, `MemberService`, `UserDirectoryStore`, two REST controllers and two React apps; add-ons extend it only through the `wpuf_ud_*` filters. 4.x had a small free directory module; 5.0.0 keeps it as the classic UI and for blocks.

## Context

- The directory must list many users fast, respect field visibility, and look the same across its layouts, with or without an add-on.

## Rule

- **[Free]** Directories are `wpuf_user_listing` posts with settings as JSON in `post_content` (`free:includes/Platform/Stores/UserDirectoryStore.php::POST_TYPE`). Defaults come from `DirectoryService::defaults()` (`free:includes/Platform/UserDirectory/DirectoryService.php::defaults()`) with filters `wpuf_ud_free_default_settings` and `wpuf_ud_directory_defaults`.
- **[Free]** Members: `MemberService` (`free:includes/Platform/UserDirectory/MemberService.php`) with `::settings()`, `::members()`, `::member()`, `::sort_meta()` (offers only fields the viewer may see) and `::avatars()` (batched).
- **[Free]** REST: `admin/user-directories` for admins (`free:includes/Platform/REST/Controllers/UserDirectoriesController.php`) and public `user-directories/{id}/members` with member and tab routes (`free:includes/Platform/REST/Controllers/UserDirectoryMembersController.php::register_routes()`); public search is rate limited (`::get_members()`).
- **[Free]** Free offers only the 128 avatar size and new free directories default to 128 (`free:includes/Platform/UserDirectory/DirectoryService.php::options()`, `::defaults()`). A directory saved with another size shows 128 on free and keeps its stored size for when Pro is active (`::free_avatar_size()`).
- **[Free]** React: admin app `src/admin/apps/user-directories/`, frontend app `src/frontend/user-directory/` (part `user_directory` of `Renderer`, ADR 0009).
- **[Free]** Extension seams for an add-on: `wpuf_ud_directory_layouts`, `wpuf_ud_profile_layouts`, `wpuf_ud_profile_tabs`, `wpuf_ud_directory_defaults`, `wpuf_ud_admin_options`, `wpuf_ud_member_profile`, `wpuf_ud_member_row`, `wpuf_ud_free_user_query_args`, `wpuf_ud_sanitize_settings`, `wpuf_ud_member_query_params`, `wpuf_ud_boot_query`.
- **[Free] classic UI.** The 4.x free directory module renders from `modules/user-directory/`. Amended 2026-12-14: its keyword search matches the user e-mail column, and it sorts by e-mail, only for viewers who may see contact details (`wpuf_ud_show_contact_info()` when an add-on defines it, otherwise logged-in users) (`modules/user-directory/Shortcode.php`, wpuf-pro#2065).
- **[Free]** Search, sort and filter choices must only offer fields the viewer may see; the same rule as reading a member. On the new UI, Search By lists only fields the visitor may see (`free:includes/Platform/UserDirectory/MemberService.php::search_fields()`), and `::members()` accepts a `search_by` only from that list. Without the add-on's field access check (`wpuf_ud_check_field_viewer_access()`), restricted fields are never offered for search or sort.

## Settings that change it

None. The rule holds on every site.

## Worked example

- A directory with 20 members per page loads its first page from boot data and later pages from `user-directories/{id}/members`, in a fixed number of queries (`QueryCountUserDirectoryTest`).

## Edge cases

- Directory blocks keep their PHP render.

## Why

- One directory engine for free and add-ons in the new UI.

## Consequences and risks

- Add-on features attach only through the `wpuf_ud_*` filters.

## Recommendations

- None for 5.0.0.

## Known gaps

- Fixed before release (2026-12-07): Search By offered fields hidden from the visitor (wpuf-pro#2029).
- Fixed before release (2026-12-14): the classic free directory's keyword search and sort used the user e-mail column for every visitor (wpuf-pro#2065).

## Rules for agents

- Do check field visibility for the viewer in every member read, sort and search path.
- Do keep member lists in a fixed number of queries.
- Do not query users from a React-facing service without `MemberService`.

## Related

- ADR 0009, ADR 0011, ADR 0012, [reference/user-directory.md](reference/user-directory.md).

_Verified against free `6be7d1af` (WP User Frontend 5.0.0 release candidate with the pre-release fixes) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
