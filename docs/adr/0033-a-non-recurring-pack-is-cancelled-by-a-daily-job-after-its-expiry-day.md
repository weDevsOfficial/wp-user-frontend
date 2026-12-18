---
id: wpuf-adr-0033
title: "A non-recurring pack is cancelled by a daily job after its expiry day"
status: "Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes)"
version: 5.0.0
as_of: "free 6be7d1af"
scope: free
ui: both
areas: [subscriptions, expiry, cron]
related: [wpuf-adr-0030, wpuf-adr-0035]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Admin/Subscriptions/Payment_Flow.php
  - wp-user-frontend/includes/User_Subscription.php
last_verified: 2026-12-07
---

# A non-recurring pack is cancelled by a daily job after its expiry day

Status: Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes)

## Summary

A one-time pack is valid through its expiry date: the daily `non_recur_subs_daily` job sets the user pack to `cancel` once the expiry date is before today, the same rule `expired()` uses, and unsticks the user's featured posts when the pack says so.

## Context

- One-time packs last a set period; recurring packs are kept alive by the gateway.

## Rule

- **[Free]** `add_pack()` sets `expire` from the pack's expiration period, or `unlimited` when the period is empty or `-1`; recurring packs store an empty expiry (`free:includes/User_Subscription.php::add_pack()`).
- **[Free]** `expired()` is false for `unlimited`, empty or `-1`, and for a date that is today or later; otherwise true (`::expired()`).
- **[Free]** `Payment_Flow::cancel_non_recurring_subscription()` runs daily on `non_recur_subs_daily`: every user pack with `recurring` = `no` whose expiry date is before today (dates compared as UTC calendar days, like `expired()`) becomes `cancel`; an `unlimited`, empty or `-1` expiry never ends; packs with `remove_feature_item` = `on` also unstick that user's posts (`free:includes/Admin/Subscriptions/Payment_Flow.php::cancel_non_recurring_subscription()`).

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| Pack expiration (`expiration_number`, `expiration_period`) | Subscriptions > pack | (per pack) | How long a one-time pack lasts. |
| `_remove_feature_item` | same | (off) | Unstick featured posts when the pack expires. |

## Worked example

- A 30-day pack bought on 1 March has expiry 31 March. It is valid all of 31 March; the first daily run on 1 April cancels it, the day `expired()` starts saying "expired".

## Edge cases

- The job depends on WP-Cron; on a site with cron off the pack still reads as expired, but the user pack is not cancelled until cron runs.

## Why

- Expiry without gateway callbacks for one-time payments.

## Consequences and risks

- Expired packs keep their remaining counts until cancelled.

## Recommendations

- None for 5.0.0.

## Known gaps

- Fixed before release (2026-12-07): the daily job compared the time with the stored midnight and cancelled the pack on its last valid day (wpuf-pro#2019).

## Rules for agents

- Do use `expired()` for expiry checks.
- Do not compare expiry strings by hand.

## Related

- ADR 0030, ADR 0035.

_Verified against free `6be7d1af` (WP User Frontend 5.0.0 release candidate with the pre-release fixes) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
