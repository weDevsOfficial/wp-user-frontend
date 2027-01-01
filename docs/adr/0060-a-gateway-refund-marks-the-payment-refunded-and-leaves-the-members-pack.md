---
id: wpuf-adr-0060
title: "A gateway refund marks the payment refunded and leaves the member's pack; a replaced subscription never comes back"
status: "Accepted"
version: 5.0.0
as_of: "free 96ced01e"
scope: free
ui: both
areas: [payments, subscriptions]
related: [wpuf-adr-0030, wpuf-adr-0031, wpuf-adr-0054]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Frontend/Payment.php
  - wp-user-frontend/Lib/Gateway/Paypal.php
  - wp-user-frontend/includes/User_Subscription.php
  - wp-user-frontend/includes/Admin/Subscriptions/Payment_Flow.php
  - wp-user-frontend/includes/Admin/Subscription.php
  - wpuf-pro/modules/stripe/includes/stripe.php
last_verified: 2026-12-11
---

# A gateway refund marks the payment refunded and leaves the member's pack; a replaced subscription never comes back

Status: Accepted

## Summary

Refunds made in PayPal or Stripe reach the site through the gateway's verified webhook and mark the payment `refunded` (owner decision 2026-12-11); access is the admin's call. Gateways get the billing limit and whole-unit amounts they require, a member who switches packs never gets the old one back from a late renewal, and a deleted member's subscription is cancelled.

## Context

- Before 5.0.0 refunds were ignored (a refunded payment stayed "completed" and counted as revenue), a renewal of a replaced subscription put the old pack back, the "for N installments" limit was never sent to PayPal or Stripe, JPY / HUF / TWD orders carried decimals PayPal refuses, and deleting a member left the gateway charging. Found in the bug sweep of 2026-12-11 (wpuf-pro#2063).

## Rule

- **[Free] Refunds.** `Payment::record_refund()` finds the payment row by the gateway id it stored (PayPal capture or sale, Stripe payment intent or invoice). A full refund sets `refunded` (excluded from revenue totals, which count `completed` only); a partial one changes nothing stored. Both fire `wpuf_payment_refunded` once per state; repeats do nothing; an id no row carries is ignored. The member's pack is not changed.
- **[Free] PayPal** handles `PAYMENT.CAPTURE.REFUNDED` and `PAYMENT.SALE.REFUNDED` (completed refunds only). **[Pro] Stripe** handles `charge.refunded` (both copies) and adds it to the webhook endpoint it registers.
- **[Free] Replaced subscriptions.** `User_Subscription::add_pack()` remembers the id of a recurring subscription replaced by another pack (`_wpuf_superseded_subscriptions`, action `wpuf_subscription_superseded`). A later payment for it is recorded but never re-grants the old pack (`Payment_Flow::payment_received()`, action `wpuf_superseded_subscription_payment`); PayPal cancels that subscription by its own id.
- **[Free] Billing limit.** A recurring pack with a billing limit creates a PayPal plan with `total_cycles` = the limit (a cached plan with another count is replaced); **[Pro]** Stripe sets `cancel_at` an hour before the payment after the last one.
- **[Free] Whole-unit currencies.** PayPal amounts for HUF, JPY and TWD are whole numbers, the order total is the sum of its rounded parts, and the capture check compares at that precision.
- **[Free] Deleted members.** Deleting a user with a recurring pack fires `wpuf_cancel_subscription_{gateway}` for the gateway whose subscription id the user carries (PayPal, Stripe, Razorpay); a failure never stops the deletion.

## Settings that change it

- The pack's recurring, billing limit and cycle settings; the site currency; the PayPal webhook events selected in the PayPal dashboard (the refund events must be included; the settings help says so). Stripe updates its own endpoint's events.

## Worked example

- A member pays $11.50 by PayPal; the admin refunds it in PayPal. The webhook marks the payment Refunded on the Transactions screen and it leaves the revenue total; the member keeps the pack until the admin removes it.

## Edge cases

- Several partial refunds that add up to the full amount: PayPal sends a running total, so the last one marks the row refunded; Stripe reports `refunded` itself.
- A refund of a payment recorded before 5.0.0 works the same (the row carries the same gateway id).

## Why

- A refund is a money event; taking access away is a business decision some sites make and others do not (goodwill refunds), so it is a hook, not a default.
