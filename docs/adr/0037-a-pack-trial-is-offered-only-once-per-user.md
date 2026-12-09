---
id: wpuf-adr-0037
title: "A pack trial is offered only once per user"
status: "Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes; amended 2026-12-09 for the week's changes)"
version: 5.0.0
as_of: "free 6be7d1af"
scope: free
ui: both
areas: [subscriptions, trial]
related: [wpuf-adr-0030]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Admin/Subscriptions/Payment_Flow.php
  - wp-user-frontend/includes/Platform/Stores/UserPackStore.php
last_verified: 2026-12-09
---

# A pack trial is offered only once per user

Status: Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes; amended 2026-12-09 for the week's changes)

## Summary

When a user has already used a trial, the pack data shown and charged for them drops `trial_status`, `trial_duration` and `trial_duration_type`, so a second purchase starts paid.

## Context

- Recurring packs can start with a trial period.

## Rule

- **[Free]** The trial is marked used (user meta `_wpuf_used_trial`) when the gateway reports the subscription active: for PayPal, when the subscription webhook says `ACTIVE`, in `Paypal::create_trial_payment_record()` (`free:Lib/Gateway/Paypal.php::create_trial_payment_record()`) and, for every activated trial, in `::handle_subscription_activated()`, not when checkout starts. Add-on gateways set the same flag.
- **[Free]** `Payment_Flow::reset_trial()` unsets the three trial keys when `Stores::user_packs()->used_trial( get_current_user_id() )` is true (`free:includes/Admin/Subscriptions/Payment_Flow.php::reset_trial()`).

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| Pack trial (`trial-period`, `trial-period-value`, `trial-period-unit`) | Subscriptions > pack > Payment | (off) | Trial before the first charge. |

## Worked example

- A member takes a 7-day trial, cancels, and buys the same pack again: no trial this time.

## Edge cases

- The check is per user, not per pack.
- A buyer who opens the PayPal approval page and leaves keeps the trial: nothing is marked until PayPal reports the subscription active.

## Why

- Stop repeated free trials.

## Consequences and risks

- Support cannot grant a second trial without changing user data.

## Recommendations

- None for 5.0.0.

## Known gaps

- Fixed before release (2026-12-07): PayPal marked the trial used when checkout started, so an abandoned checkout used it up (wpuf-pro#2014).

## Rules for agents

- Do run pack data through `reset_trial()` before showing or charging.
- Do not offer a trial without the check.
- Do mark the trial used only when the gateway confirms the subscription.

## Related

- ADR 0030.

_Verified against free `6be7d1af` (WP User Frontend 5.0.0 release candidate with the pre-release fixes) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
