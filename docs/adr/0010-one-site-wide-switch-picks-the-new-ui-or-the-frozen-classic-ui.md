---
id: wpuf-adr-0010
title: "One site-wide switch picks the new UI or the frozen classic UI"
status: "Accepted (supersedes ADR 0007 for the admin; amended 2026-12-29 for the classic copies of Pro modules)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [admin, frontend, classic-ui, settings]
related: [wpuf-adr-0001, wpuf-adr-0003, wpuf-adr-0005, wpuf-adr-0007, wpuf-adr-0009]
supersedes: [wpuf-adr-0007]
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Admin/Ui_Switch.php
  - wp-user-frontend/includes/Legacy/
  - wp-user-frontend/assets/legacy/
  - wp-user-frontend/bin/build.sh
last_verified: 2026-12-07
---

# One site-wide switch picks the new UI or the frozen classic UI

Status: Accepted (supersedes ADR 0007 for the admin; amended 2026-12-29 for the classic copies of Pro modules)

## Summary

A site runs either the new UI, the default for every site fresh or updated from 4.x, or the classic UI, a frozen copy of the 4.x code for the admin and the frontend; one value, `wpuf_general[admin_ui]`, picks it for the whole site. Data, payments and gateways are shared, so switching never changes data.

## Context

- The revamp deleted the 4.x admin code.
- The owner wanted a way back for sites that hit a problem after the update: site-wide, remembered, and covering the frontend too.

## Rule

- **[Free]** One value: `wpuf_general[admin_ui]` = `new` or `classic`, read through `Ui_Switch::site_ui()` with filter `wpuf_ui` (`free:includes/Admin/Ui_Switch.php::site_ui()`). Nothing stored means `new`. `Ui_Switch::is_classic_site()` is the check every entry point uses (`::is_classic_site()`).
- **[Free]** Ways to switch: the Settings notice "Switch to the classic design" (`free:src/admin/apps/settings/index.jsx`), which each admin can close for good (user meta `wpuf_design_notice_dismissed`), the footer link on every User Frontend admin screen (classic pages say "Try the new design", `free:includes/Admin/Ui_Switch.php::classic_footer_text()`), and Settings > General Options > Interface. The switch request is nonce checked and fires `wpuf_admin_ui_switched` (`free:includes/Admin/Ui_Switch.php::handle_site_switch()`).
- **[Free]** Classic copy: the 4.x code at the commit in `includes/Legacy/DEVELOP_REF`, namespace `WeDevs\Wpuf\Legacy\*`, with its built assets in `assets/legacy/`. Built by `bin/build.sh --legacy=<ref>`. 4.3.16 was the last re-sync; no further 4.x releases are planned.
- **[Free]** Screens with a classic version: `Ui_Switch::screens()`, filter `wpuf_admin_ui_screens` (post forms, settings, tools, transactions, subscriptions, user directories, subscribers). An add-on adds its own screens through that filter. Screens without a classic version keep the new screen.
- **[Free]** Fix policy: bugs and enhancements go to the new UI; a security fix covers the classic copy in the same PR, marked "Changed in develop's copy".

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `wpuf_general[admin_ui]` | Settings > General Options > Interface; Settings notice; footer link | `new` (a first install stores `new`) | Picks the UI for the admin and the frontend of the whole site. |
| filter `wpuf_ui` | code | returns the stored value | Overrides the value per request, for example in a test. |

## Worked example

- An admin clicks "Switch to the classic design" on the Settings notice. The next page load shows the 4.x Settings page, the 4.x builder and the 4.x frontend forms; every form, pack and transaction is the same.

## Edge cases

- New-UI-only settings keys are kept by the classic Settings save (ADR 0003).
- Free's copy is frozen at 4.3.16; bugs fixed later in the new UI are not in it.

## Why

- A remembered, site-wide way back that never touches data.

## Consequences and risks

- The zip carries the classic bundles.
- The classic copies are removed in a later major release.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do fix bugs and add features in the new UI only.
- Do fix a security issue in both UIs in the same PR.
- Do mark any edit to a Legacy copy with a "Changed in develop's copy" comment.
- Do not call Legacy code from new code or load it on a new-UI site.
- Do not change `wpuf_general[admin_ui]` on a test site you do not own; use the `wpuf_ui` filter.

## Related

- ADR 0001, ADR 0003, ADR 0005, ADR 0007, ADR 0009, [reference/classic-ui-copy.md](reference/classic-ui-copy.md).
- **[Pro] modules.** Twelve modules have a classic copy in `pro:includes/Legacy/modules/`; both copies declare the same classes, so only one can be loaded. `pro:functions/modules.php::wpuf_pro_module_path()` names the copy a site runs, for loading and for switching a module on or off. The hooks `wpuf_activate_{file}` and `wpuf_deactivate_{file}` fire with the usual file name on both UIs, and with the classic file as well on a classic site. Amended 2026-12-29 (wpuf-pro#2099).

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
