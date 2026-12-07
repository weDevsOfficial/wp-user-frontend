---
id: wpuf-adr-0049
title: "Free keeps pack expiry reminder flags and clears them on a new purchase while an add-on sends the reminders"
status: "Accepted (retroactive: documents existing code)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [subscriptions, email]
related: [wpuf-adr-0033]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Platform/Stores/UserPackStore.php
  - wp-user-frontend/includes/Admin/Subscriptions/Payment_Flow.php
last_verified: 2026-12-07
---

# Free keeps pack expiry reminder flags and clears them on a new purchase while an add-on sends the reminders

Status: Accepted (retroactive: documents existing code)

## Summary

Free stores per-user flags that a pre-expiry or post-expiry reminder was sent (`wpuf_pre_sub_exp`, `wpuf_post_sub_exp`) and clears them when a one-time pack payment is received, so the next period gets new reminders; free itself sends no reminder mails.

## Context

- Reminder mails are an add-on feature; the data lives with the user pack in free.

## Rule

- **[Free]** `UserPackStore::notice_sent()` and `::mark_notice_sent()` read and write the flags (`free:includes/Platform/Stores/UserPackStore.php::notice_sent()`).
- **[Free]** `Payment_Flow::payment_received()` calls `clear_expiry_notices()` for a non-recurring pack (`free:includes/Admin/Subscriptions/Payment_Flow.php::payment_received()`).

## Settings that change it

None. The rule holds on every site.

## Worked example

- A member renews a 30-day one-time pack: the old reminder flags are cleared and the add-on can remind again before the new expiry.

## Edge cases

- Recurring packs do not clear the flags on renewal.

## Why

- Keep user pack data in free's store.

## Consequences and risks

- Free-only sites keep empty flags.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do read and write the flags through the store.
- Do not send reminders from free.

## Related

- ADR 0033.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
