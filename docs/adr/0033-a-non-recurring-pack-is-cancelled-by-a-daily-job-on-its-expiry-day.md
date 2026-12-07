---
id: wpuf-adr-0033
title: "A non-recurring pack is cancelled by a daily job on its expiry day"
status: "Accepted (retroactive: documents existing code)"
version: 5.0.0
as_of: "free 6f5b6dec"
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

# A non-recurring pack is cancelled by a daily job on its expiry day

Status: Accepted (retroactive: documents existing code)

## Summary

A one-time pack expires on its expiry date: the daily `non_recur_subs_daily` job compares the current time with the stored expiry (midnight of that date) and sets the user pack to `cancel` on the expiry day itself, one day before `expired()` reports it, and unsticks the user's featured posts when the pack says so.

## Context

- One-time packs last a set period; recurring packs are kept alive by the gateway.

## Rule

- **[Free]** `add_pack()` sets `expire` from the pack's expiration period, or `unlimited` when the period is empty or `-1`; recurring packs store an empty expiry (`free:includes/User_Subscription.php::add_pack()`).
- **[Free]** `expired()` is false for `unlimited`, empty or `-1`, and for a date that is today or later; otherwise true (`::expired()`).
- **[Free]** `Payment_Flow::cancel_non_recurring_subscription()` runs daily on `non_recur_subs_daily`: every user pack with `recurring` = `no` and `expire` in the past becomes `cancel`; packs with `remove_feature_item` = `on` also unstick that user's posts (`free:includes/Admin/Subscriptions/Payment_Flow.php::cancel_non_recurring_subscription()`).

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| Pack expiration (`expiration_number`, `expiration_period`) | Subscriptions > pack | (per pack) | How long a one-time pack lasts. |
| `_remove_feature_item` | same | (off) | Unstick featured posts when the pack expires. |

## Worked example

- A 30-day pack bought on 1 March has expiry 31 March. The daily job on 31 March cancels it; `expired()` would only say "expired" from 1 April.

## Edge cases

- The job depends on WP-Cron; on a site with cron off the pack still reads as expired, but the user pack is not cancelled until cron runs.

## Why

- Expiry without gateway callbacks for one-time payments.

## Consequences and risks

- Expired packs keep their remaining counts until cancelled.

## Recommendations

- None for 5.0.0.

## Known gaps

- The daily job cancels on the last valid day (wpuf-pro#2019).

## Rules for agents

- Do use `expired()` for expiry checks.
- Do not compare expiry strings by hand.

## Related

- ADR 0030, ADR 0035.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
