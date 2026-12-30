---
id: wpuf-adr-0036
title: "Cancelling a subscription ends a bank pack at once and asks the gateway for other packs"
status: "Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes; amended 2026-12-30 for a second cancel; amended 2026-12-30 for failed renewals)"
version: 5.0.0
as_of: "free 6be7d1af"
scope: free
ui: both
areas: [subscriptions, cancel, payments]
related: [wpuf-adr-0033, wpuf-adr-0038]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Admin/Subscriptions/Payment_Flow.php
  - wp-user-frontend/Lib/Gateway/Paypal.php
last_verified: 2026-12-30
---

# Cancelling a subscription ends a bank pack at once and asks the gateway for other packs

Status: Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes; amended 2026-12-30 for a second cancel; amended 2026-12-30 for failed renewals)

## Summary

A member (or an admin for them) cancels a subscription with a nonce-checked request: a bank pack is set to `Cancel` at once; any other gateway gets `wpuf_cancel_subscription_<gateway>` to cancel at the provider; in both cases the subscriber row is marked cancelled.

## Context

- Recurring packs are billed by the gateway, so the gateway must stop billing.

## Rule

- **[Free]** `Payment_Flow::user_subscription_cancel()` checks the nonce `wpuf-sub-cancel-<user_id>` (a legacy nonce works only for the user's own pack) and refuses other users unless the actor has `wpuf_admin_role()` (`free:includes/Admin/Subscriptions/Payment_Flow.php::user_subscription_cancel()`).
- **[Free]** Gateway `bank` (or `bank/manual`): the user pack becomes `Cancel`. Other gateways: `do_action( "wpuf_cancel_subscription_{$gateway}" )`; PayPal listens with `Paypal::cancel_subscription()` (`free:Lib/Gateway/Paypal.php::cancel_subscription()`), registered once by the `Paypal` class (`free:Lib/Gateway/Paypal_Gateway.php::setup_hooks()` adds no hooks of its own).
- **[Free]** Then `Subscription::subscriber_cancel()` marks the subscriber row.
- **[Free]** A second cancel path exists: the `wpuf_cancel_pay` form posts to `Payment::handle_cancel_payment()` on `init`, which fires `wpuf_cancel_payment_<gateway>` (`free:includes/Frontend/Payment.php::handle_cancel_payment()`). It needs the nonce action `wpuf_cancel_pay`, which the account cancel form prints (`free:includes/User_Subscription.php`), and cancels for another user only when the actor has `manage_options`; the classic copy has the same checks since the pre-release fixes (`free:includes/Legacy/Frontend/Payment.php::handle_cancel_payment()`). Add-on gateways decide whether a cancel takes effect at once or at the end of the period.
- **[Free] Amended 2026-12-30, both UIs.** A second cancel of the same pack, for example from another tab, changes nothing and shows no error (`Payment_Flow::user_subscription_cancel()`) (wpuf-pro#2101).
- **[Free] Decided 2026-12-30, both UIs.** A failed renewal does not end the pack while the gateway retries the charge; the pack ends when the gateway cancels or suspends the subscription. No code changed for this. PayPal suspends after three failed payments, and that event ends the pack (`free:Lib/Gateway/Paypal.php::handle_subscription_revoked()`). For Stripe (an add-on) the site owner's setting "Retry Failed Payment" (`failed_retry`) can end it earlier, after that number of failed payments (decision of 2026-12-30, wp-user-frontend#1993).

## Settings that change it

None. The rule holds on every site.

## Worked example

- A member with a recurring PayPal pack clicks Cancel on the account page. PayPal is asked to cancel the agreement, and the subscriber row shows cancelled.

## Edge cases

- A gateway without a listener for its cancel action leaves billing running at the provider.

## Why

- Stop billing where it happens.

## Consequences and risks

- Gateways added by add-ons must implement their cancel action.

## Recommendations

- None for 5.0.0.

## Known gaps

- Fixed before release (2026-12-07): the classic payment cancel checks the nonce action and the owner (wpuf-pro#1997); PayPal cancel and webhook hooks were registered twice and now run once (wpuf-pro#2014).

## Rules for agents

- Do implement `wpuf_cancel_subscription_<gateway>` for every recurring gateway.
- Do not cancel locally only for a gateway that bills on its own.

## Related

- ADR 0033, ADR 0038.

_Verified against free `6be7d1af` (WP User Frontend 5.0.0 release candidate with the pre-release fixes) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
