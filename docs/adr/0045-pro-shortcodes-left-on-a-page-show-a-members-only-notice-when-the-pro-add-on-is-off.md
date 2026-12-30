---
id: wpuf-adr-0045
title: "Pro shortcodes left on a page show a members-only notice when the Pro add-on is off"
status: "Accepted (retroactive: documents existing code; amended 2026-12-30 for a directory whose module is off)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [content-restriction, shortcodes]
related: [wpuf-adr-0006]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Frontend/Shortcode.php
last_verified: 2026-12-07
---

# Pro shortcodes left on a page show a members-only notice when the Pro add-on is off

Status: Accepted (retroactive: documents existing code; amended 2026-12-30 for a directory whose module is off)

## Summary

When the Pro add-on is not active, free registers stand-ins for the add-on's restriction shortcodes and its profile form shortcode, so protected text never prints raw: visitors see "This content is available to members only." and admins see the content.

## Context

- A site that switches the add-on off, or is paused by the version guard, still has the add-on's shortcodes in its pages.

## Rule

- **[Free]** When `wpuf_is_pro_active()` is false, `Shortcode` registers `pro_restriction_fallback()` for the add-on's restriction tags and `pro_profile_fallback()` for its profile tag, only when no other plugin registered them (`free:includes/Frontend/Shortcode.php::pro_restriction_fallback()`, `::pro_profile_fallback()`).
- **[Free]** Restriction fallback: users with `manage_options` see the enclosed content; everyone else sees the notice.
- **[Free]** Profile fallback: admins see that the form needs the add-on; others see "This form is not available right now."
- **[Free] Amended 2026-12-30, both UIs.** A User Directory shortcode or block whose Pro module is off tells visitors "This user directory is not available right now."; administrators read which module it needs (`free:includes/functions/shortcodes.php::wpuf_module_off_note()`, `::wpuf_user_directory_block_off()`) (wpuf-pro#2100).

## Settings that change it

None. The rule holds on every site.

## Worked example

- The add-on is paused by the version guard (ADR 0006). A page with restricted content shows visitors the members-only notice instead of the text.

## Edge cases

- Logged-in members without `manage_options` also see the notice until the add-on runs again.

## Why

- Fail closed: never leak restricted content.

## Consequences and risks

- Members lose access to restricted content while the add-on is off.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do keep the fallbacks registered whenever the add-on is not active.
- Do not print shortcode content when its owner is missing.

## Related

- ADR 0006.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
