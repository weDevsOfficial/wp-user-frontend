---
id: wpuf-ref-user-directory
title: "User directory"
status: Accepted
version: 5.0.0
as_of: "free 6be7d1af"
scope: free
ui: both
areas: [user-directory]
related: [wpuf-adr-0015]
code_paths:
  - wp-user-frontend/includes/Platform/UserDirectory/ includes/Platform/Stores/UserDirectoryStore.php src/admin/apps/user-directories/ src/frontend/user-directory/ modules/user-directory/
last_verified: 2026-12-29
---

# User directory

## 1. Purpose and ownership
**[Free]** Directories of members with profile pages, built and shown by free services; add-ons extend them through `wpuf_ud_*` filters (ADR 0015).

## 2. Entry points and bootstrap
Admin route `#/user-directories`; frontend part `user_directory` of `Renderer` (ADR 0009); free module `modules/user-directory/` for the classic UI and blocks. Site admins can open a directory alone with `?wpuf_ud_preview=<id>` (`free:includes/Frontend/Frontend_User_Directory.php::preview()`). A trashed or unpublished directory shows a status notice (`free:includes/Frontend/Renderer.php::unavailable_message()`).

## 3. Key classes
`DirectoryService` (`free:includes/Platform/UserDirectory/DirectoryService.php::defaults()`), `MemberService` (`free:includes/Platform/UserDirectory/MemberService.php::members()`, `::member()`, `::sort_meta()`, `::avatars()`), `UserDirectoryStore` (`free:includes/Platform/Stores/UserDirectoryStore.php::POST_TYPE`). Look of a directory (new UI, shortcode): `PageDisplay` and `DirectoryStyle` (`free:includes/Platform/UserDirectory/`) define, clean and read the settings; `Directory_Finder`, `Page_Frame` and `Mount_Style` (`free:includes/Frontend/Directory/`) find the directory of a page, change the page around it and print the style of its mount.

## 4. Execution flow
The page prints the first page of members as boot data; later pages, search and sorting call `user-directories/{id}/members`; a member link opens the profile under the directory page.

## 5. Hooks
Fired: `wpuf_ud_free_default_settings`, `wpuf_ud_directory_defaults`, `wpuf_ud_directory_layouts`, `wpuf_ud_profile_layouts`, `wpuf_ud_profile_tabs`, `wpuf_ud_admin_options`, `wpuf_ud_member_profile`, `wpuf_ud_member_row`, `wpuf_ud_free_user_query_args`, `wpuf_ud_sanitize_settings`, `wpuf_ud_member_query_params`, `wpuf_ud_boot_query`. For the page around a directory: `wpuf_ud_page_selectors`, `wpuf_ud_hide_profile_title`, `wpuf_ud_style_page_title`.

## 6. Data storage
`wpuf_user_listing` posts, settings JSON in `post_content` ([settings.md](settings.md), directory settings). Free offers only the 128 avatar size and new free directories default to 128; a directory saved with another size shows 128 on free and keeps its stored size for when Pro is active (`free:includes/Platform/UserDirectory/DirectoryService.php::free_avatar_size()`). Look settings, all optional: `page_width`, `page_max_width`, `page_header`, `page_footer`, `page_title`, `page_profile_title`, `enable_search`, `search_placeholder`, `color_source` with six colors, `corner_style`, `cover_style`, `cover_image` (attachment id).

## 7. REST and AJAX endpoints
`admin/user-directories` (admin), `user-directories/{id}/members` (public, search rate limited).

## 8. Permissions
Admin routes need the admin role; member reads only show fields the viewer may see. Without the add-on's field access check, restricted fields are never offered for search or sort (`free:includes/Platform/UserDirectory/MemberService.php::search_fields()`).

## 9. Classic UI
The 4.x free module renders the directory.

## 10. Dependencies
WordPress user queries; batched avatars.

## 11. Extension points
The `wpuf_ud_*` filters above.

## Known gaps
- Most directory layouts are CSS, not the Tailwind kit (ADR 0013).
- Fixed before release (2026-12-07): Search By offers only fields the visitor may see (ADR 0015, wpuf-pro#2029).
- Classic UI: the free directory module's keyword search also matches the user e-mail column; a separate finding, not changed (ADR 0015).

_Verified against free `6be7d1af` on 2026-12-07; checks are listed in [verification-5.0.0.md](verification-5.0.0.md)._
