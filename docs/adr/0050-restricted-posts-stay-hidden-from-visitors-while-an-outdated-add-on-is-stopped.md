---
id: wpuf-adr-0050
title: "Restricted posts stay hidden from visitors while an outdated add-on is stopped"
status: "Accepted (retroactive: documents existing code)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [content-restriction, compatibility]
related: [wpuf-adr-0006, wpuf-adr-0045]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Platform/VersionGuard.php
last_verified: 2026-12-07
---

# Restricted posts stay hidden from visitors while an outdated add-on is stopped

Status: Accepted (retroactive: documents existing code)

## Summary

While the version guard keeps an outdated add-on stopped, free filters `the_content` and replaces a post the add-on restricted with "This content is available to members only.", except for site managers and, for posts limited to logged-in users, for logged-in visitors.

## Context

- A stopped add-on cannot enforce its own restrictions; content must not become public because of an update order.

## Rule

- **[Free]** `VersionGuard::keep_restricted_content()` on `the_content` (priority 99) does nothing unless an add-on needs an update; managers (`Caps::MANAGE_SITE`) see the content; a logged-in-only restriction stays open to logged-in users; any other restriction shows the members-only notice (`free:includes/Platform/VersionGuard.php::keep_restricted_content()`).

## Settings that change it

None. The rule holds on every site.

## Worked example

- Free is updated first; the add-on is stopped. A visitor opens a members-only post and sees the notice instead of the text.

## Edge cases

- Logged-in members can read logged-in-only posts; subscription-limited posts stay closed to everyone but managers.

## Why

- Fail closed during a partial update.

## Consequences and risks

- Subscribers lose access until both plugins match.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do keep the filter while the guard can stop an add-on.
- Do not print restricted content when its owner is not running.

## Related

- ADR 0006, ADR 0045.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
