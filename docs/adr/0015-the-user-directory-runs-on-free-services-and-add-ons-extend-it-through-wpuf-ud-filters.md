---
id: wpuf-adr-0015
title: "The user directory runs on free services and add-ons extend it through wpuf_ud filters"
status: "Accepted (amended 2026-12-07 for the pre-release fixes; amended 2026-12-09 for the week's changes; amended 2026-12-14 for the classic directory e-mail search; amended 2026-12-29 for page display, colors, corners, default cover and classic themes; amended 2026-12-30 for the toolbar, the tag list, viewer limits in the list, the card layouts and the icon sets; amended 2026-12-31 for roles that are gone)"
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
last_verified: 2026-12-31
---

# The user directory runs on free services and add-ons extend it through wpuf_ud filters

Status: Accepted (amended 2026-12-07 for the pre-release fixes; amended 2026-12-09 for the week's changes; amended 2026-12-14 for the classic directory e-mail search; amended 2026-12-29 for page display, colors, corners, default cover and classic themes; amended 2026-12-30 for the toolbar, the tag list, viewer limits in the list, the card layouts and the icon sets; amended 2026-12-31 for roles that are gone)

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
- **[Free]** Amended 2026-12-29: each directory decides how its page looks, on the new UI and for the shortcode only. `free:includes/Platform/UserDirectory/PageDisplay.php` is the one definition of the settings (`page_width` theme / full / custom, `page_max_width` 600 to 2400, `page_header`, `page_footer`, `page_title`, `page_profile_title`); `DirectoryService` saves through it and `free:includes/Frontend/Directory/Page_Frame.php` applies it. `Directory_Finder` is the one place that tells which directory a page shows. With several directories on a page the first one decides. A page width applies to the list and to a profile with its cover and tabs; with the theme's width a profile keeps its 1152 px. The page title gets the look of the directory (its font, 22 to 30 px, its text colour) in place of the module's 60 px, which blocks and the classic UI keep. A block theme does not build a header or footer that is off; a classic theme hides it by CSS (`wpuf_ud_page_selectors` names other themes' parts). Never saved: the page as the theme has it, no page title around a profile. Where `Page_Frame` runs, it answers `wpuf_ud_hide_profile_title` with false, so the module's own title rule does not compete with the setting. It answers `wpuf_ud_style_page_title` with false too: the module's 60 px rule is for every post title on the page, a list of posts included. Outside the directory a page with the shortcode changes only what a setting says: its title, header, footer and width.
- **[Free]** Amended 2026-12-29: each directory has its own colours for the list and the profiles, on the new UI and for the shortcode only: the plugin's own (black, also when never saved), the theme's, or picked ones, as in Settings > Appearance, which still leaves the directory out. `free:includes/Platform/UserDirectory/DirectoryStyle.php` defines the settings, `Appearance::palette()` resolves a source for both, and `free:includes/Frontend/Directory/Mount_Style.php` prints the variables on the mount, so two directories on a page can differ. Every colour in `user-directory.css` goes through a `--wpuf-ud-*` variable; do not add a fixed one. Classic themes style every `<button>`, so a rule for a button of the directory starts with `.wpuf-frontend:not(#wpuf-ud)` (a utility class takes `!`); look at the result in a block theme, Twenty Twenty-One and Astra.
- **[Free]** Amended 2026-12-29: the same two classes (`DirectoryStyle`, `Mount_Style`) carry the corner style (square, soft, round; soft is the kit's own) and the default cover of a profile without a cover photo (plain, the primary colour, or an image stored as an attachment id). A corner in the directory uses `--wpuf-fe-radius`, `--wpuf-fe-radius-lg` or `--wpuf-ud-own-radius-sm`; photos that are no circle use `--wpuf-ud-own-photo`, and labels, tags and round icons `--wpuf-ud-own-pill` (amended 2026-12-31: Square and Round did not reach them). A round photo keeps the shape of its design. The settings reach every design (2026-12-31): Pro's Photo Panel and Split Header profiles show the cover only when the directory has a default one (`free:src/frontend/user-directory/tiles.css`). The avatar size is the size of the photo on the card, as far as the card has room; in the three designs whose photo fills the card (`fills` in `free:src/frontend/user-directory/layouts.js`) it is the height of the photo (`free:src/frontend/user-directory/layouts.js::photoShare`).
- **[Free]** Amended 2026-12-29: with the search box off (`enable_search`), a search in the URL or the REST request is ignored too.
- **[Free]** Search, sort and filter choices must only offer fields the viewer may see; the same rule as reading a member. On the new UI, Search By lists only fields the visitor may see (`free:includes/Platform/UserDirectory/MemberService.php::search_fields()`), and `::members()` accepts a `search_by` only from that list. Without the add-on's field access check (`wpuf_ud_check_field_viewer_access()`), restricted fields are never offered for search or sort.
- **[Free] Amended 2026-12-30, new UI.** Search, sort, the Grid / List switch and the filter share one row; the filter panel below has the full width. A list of member tags that names a directory (`[wpuf_user_tags directory="ID"]`) has that directory's colours, and its width on the directory's own page: `Frontend_User_Directory::tag_list_look()` answers Pro's filter `wpuf_ud_tag_list_look`.
- **[Free] Amended 2026-12-30, new UI.** A site header that is off takes the room the theme leaves under it along, and a site footer that is off the room above it: what the page content stands in loses its top or bottom margin and padding, and the page keeps an edge of 32 px, at the bottom plus the margin of the directory itself (`free:includes/Frontend/Directory/Page_Frame.php::space_css()`, `EDGE`). The theme's room stays where something else stands above the content (a title banner, breadcrumbs), where a theme does not use `.entry-content`, `.wp-block-post-content` or `.page-content`, and on every page whose header and footer are on. Check a change here in block and classic themes, with the title on and off, for the list and a profile.
- **[Free] Amended 2026-12-31, new UI.** A chosen role stays in the settings of a directory and of an About field when the site does not have it at the moment (deleted, or its plugin is off). It matches nobody, also when members still hold it (`free:includes/Platform/UserDirectory/DirectoryService.php::roles_of()`), and the setup screen shows it as a missing role, so it can be taken out. Only an empty choice means everybody (`free:includes/Platform/UserDirectory/DirectoryService.php::role_keys()`, wpuf-pro#2117). The classic list and the User Directory block (both designs, `pro:modules/user-directory` `wpuf_ud_get_users()`) still show members who hold a deleted role, as in 4.x; their profiles do not open.
- **[Free+Pro] Amended 2026-12-30, both UIs.** An About field ticked for the list keeps its viewer roles and packs there: other viewers get neither the column nor the value (`free:includes/Platform/UserDirectory/MemberService.php::viewer_may_see()`, `pro:modules/user-directory/functions/users.php::wpuf_ud_viewer_may_see_value()`). Search and sort choices follow the same check, and the role rule holds also with "Require Either", as in the profile.
- **[Free+Pro] Amended 2026-12-30, new UI.** Eight card layouts (`layout-11` to `layout-18`) and four profile layouts (`layout-5` to `layout-8`) are Pro's. Like the older ones they are data and markup of free's app (`free:src/frontend/user-directory/layouts.js`, `components/MemberTile.jsx`, `tiles.css`) and cannot be saved or shown without Pro. The cards show the ticked About fields by their order (line under the name, label, facts; the bio is the text) without a new setting: the page has their labels in `fields`, a member the values in `cells` (`MemberService::FIELD_LAYOUTS`, `fields()`). The older layouts get neither. The classic UI does not offer them and opens a directory saved with one as its table and first profile.
- **[Free+Pro] Amended 2026-12-30, new UI.** A directory sorted by a profile field lists members without a value in it last, in both directions (`free:UserStore::sorted_query()`, also behind Pro's block list). WordPress leaves them out, so a new member was in neither the list nor the search. A member who hid the field stays out of a list sorted by it. The classic UI is unchanged.
- **[Free+Pro] Amended 2026-12-30, new UI.** An icon of a form field or an About field can come from Lucide or Hugeicons besides Font Awesome. It is saved as a class name (`wpuf-icon-<set>-<name>`), so every place that prints a saved icon shows it. The drawings are part of the plugin (`free:assets/css/icons/`, written by `free:bin/build-icon-sets.php` from weDocs' list). A set's stylesheet, Font Awesome included, loads only where one of its icons shows (`free:includes/Icon_Sets.php`); a directory loads the ones a profile shows, an icon in a member's own value included, with that profile (`iconStyles`). The classic UI does not offer the two sets, keeps loading Font Awesome as before, and shows an icon picked in the new UI.
- **[Free+Pro] Amended 2026-12-30, new UI.** A post, registration or profile form has the same page settings in its Display settings: `page_width`, `page_max_width`, `hide_site_header`, `hide_site_footer`, `hide_page_title` (`free:includes/Frontend/Forms/Form_Page.php`, both builders through their `..._settings_display` filter). The toggles hide a part and are off when nothing is stored, so a form saved earlier leaves its page as it is. `Page_Frame` applies them for the first `[wpuf_form]` or `[wpuf_profile]` in the page content that the new UI draws; a directory on the page goes first. With a width of its own the page title lines up with the form; its look, the form templates and their colours stay as they are. A form in a synced pattern is not found, as with a directory. The classic builder does not show the settings. The edit page, the account page, blocks and Elementor widgets are not covered.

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
