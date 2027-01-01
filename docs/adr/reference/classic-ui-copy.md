---
id: wpuf-ref-classic-ui-copy
title: "The classic UI copy"
status: Accepted
version: 5.0.0
as_of: "free 6be7d1af"
scope: free
ui: both
areas: [classic-ui]
related: [wpuf-adr-0010, wpuf-adr-0005, wpuf-adr-0003]
code_paths:
  - wp-user-frontend/includes/Legacy/ assets/legacy/ includes/Admin/Ui_Switch.php bin/build.sh
last_verified: 2026-12-07
---

# The classic UI copy

## 1. Purpose and ownership
**[Free] classic UI.** A frozen copy of the 4.x admin and frontend code that a site can choose instead of the new UI (ADR 0010).

## 2. Entry points and bootstrap
`free:includes/Admin/Ui_Switch.php::is_classic_site()` decides; `free:wpuf.php::init_ajax()` and `::frontend()` build `Legacy\Bootstrap::ajax()` and `::frontend()`; `Screens\Registry::classic()` renders `Legacy\Screens\*`.

## 3. Key classes
`includes/Legacy/`: `Bootstrap.php`, `Admin/` (form builder, tools, list tables, AI handler), `Frontend/` (Frontend_Form_Ajax, Simple_Login, Registration, Payment, Frontend_Account, Frontend_Dashboard, Login_Widget, Render_Form and fields), `Screens/` (Post_Forms, Settings, Subscribers, Subscriptions, Tools, Transactions, User_Directories), `Lib/Settings_API.php`, `functions/`, `root/` (4.x templates and views), `DEVELOP_REF`.

## 4. Execution flow
`wpuf_general[admin_ui]` = `classic` (or filter `wpuf_ui`), then on every request the classic services, screens and admin-ajax actions load instead of the new ones; data is shared (ADR 0003).

## 5. Hooks
The 4.x hooks fire from the copy; `wpuf_admin_ui_switched` fires on a switch.

## 6. Data storage
Same keys and shapes as the new UI. The classic Settings save keeps new-only keys (`free:includes/Legacy/Screens/Settings.php::keep_unknown_keys()`).

## 7. REST and AJAX endpoints
4.x admin-ajax actions from `free:includes/Legacy/Frontend/Ajax.php`; the three frozen REST controllers.

## 8. Permissions
As in 4.x, plus the 4.x security fixes up to 4.3.16 and the 5.0.0 security fixes marked "Changed in develop's copy".

## 9. Classic UI
This document.

## 10. Dependencies
Built assets in `assets/legacy/` (committed); `bin/build.sh --legacy=<ref>` rebuilds the copy.

## 11. Extension points
`wpuf_ui`, `wpuf_admin_ui_screens`.

## Known gaps
- Frozen at 4.3.16: later new-UI fixes are not in the copy, except the security fixes and the pre-release fixes of 2026-12-07, each marked "Changed in develop's copy" (checkout and payment cancel wpuf-pro#2005 and #1997, login captcha #1998 and #2008, Delete link #2028; ADR 0005, ADR 0020, ADR 0055).
- Classic Bank accept sends no payment mails, as in 4.x (ADR 0038, wpuf-pro#2033); classic checkout offers Bank for recurring packs (ADR 0054).
- The free directory module's keyword search also matches the user e-mail column; a separate finding, not changed (ADR 0015).

_Verified against free `6be7d1af` on 2026-12-07; checks are listed in [verification-5.0.0.md](verification-5.0.0.md)._
