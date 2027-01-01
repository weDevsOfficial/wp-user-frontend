---
id: wpuf-adr-0049
title: "Free keeps pack expiry reminder flags and clears them on a new purchase while an add-on sends the reminders"
status: "Accepted (retroactive: documents existing code; amended 2026-12-31 for every new pack)"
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
last_verified: 2026-12-31
---

# Free keeps pack expiry reminder flags and clears them on a new purchase while an add-on sends the reminders

Status: Accepted (retroactive: documents existing code; amended 2026-12-31 for every new pack)

## Summary

Free stores per-user flags that a pre-expiry or post-expiry reminder was sent (`wpuf_pre_sub_exp`, `wpuf_post_sub_exp`) and clears them when the user gets another pack or another end date, so the next period gets new reminders; free itself sends no reminder mails.

## Context

- Reminder mails are an add-on feature; the data lives with the user pack in free.

## Rule

- **[Free]** `UserPackStore::notice_sent()` and `::mark_notice_sent()` read and write the flags (`free:includes/Platform/Stores/UserPackStore.php::notice_sent()`).
- **[Free] Amended 2026-12-31, both UIs.** `UserPackStore::write()` clears the flags when the stored pack id or end date changes, however the pack came: a payment, a free pack, an administrator, Paid Memberships Pro or Razorpay (`free:includes/Platform/Stores/UserPackStore.php::write()`, wpuf-pro#2118). Before, only a one-time payment did.

## Settings that change it

None. The rule holds on every site.

## Worked example

- A member renews a 30-day one-time pack: the old reminder flags are cleared and the add-on can remind again before the new expiry.

## Edge cases

- A renewal of a recurring pack changes neither pack nor end date, so the flags stay. The same holds for a post that uses up a part of the pack, and for a cancelled pack.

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
