---
id: wpuf-adr-0038
title: "Free offers PayPal and bank transfer and a bank order completes only when an admin accepts it"
status: "Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes; amended 2026-12-09 for the week's changes; amended 2026-12-14 for the PayPal Orders v2 fields; amended 2026-12-18 for security pass 3)"
version: 5.0.0
as_of: "free 6be7d1af"
scope: free
ui: both
areas: [payments, gateways, transactions]
related: [wpuf-adr-0032, wpuf-adr-0039]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/Lib/Gateway/
  - wp-user-frontend/includes/Frontend/Payment.php
  - wp-user-frontend/includes/Platform/Transactions/TransactionService.php
last_verified: 2026-12-24
---

# Free offers PayPal and bank transfer and a bank order completes only when an admin accepts it

Status: Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes; amended 2026-12-09 for the week's changes; amended 2026-12-14 for the PayPal Orders v2 fields; amended 2026-12-18 for security pass 3)

## Summary

Free registers PayPal and bank transfer through `wpuf_payment_gateways`; a bank payment creates a `wpuf_order` post that stays pending until an admin accepts it, which inserts the transaction and fires the payment-received flow, or rejects it, which deletes the order.

## Context

- Sites take online payments and offline bank transfers.

## Rule

- **[Free]** Gateways come from `apply_filters( 'wpuf_payment_gateways', [] )` (`free:includes/Frontend/Payment.php::get_payment_gateways()`); the Gateway Manager registers PayPal and Bank and fires `wpuf_register_payment_gateways` for more (`free:Lib/Gateway/Gateway_Manager.php::register_gateway()`). An add-on adds gateways through that action or the filter.
- **[Free]** Bank: `Bank::prepare_to_send()` creates a `wpuf_order` post with the order info (`free:Lib/Gateway/Bank.php::prepare_to_send()`).
- **[Free] new UI.** Accept: `TransactionService::accept()` fires `wpuf_gateway_bank_order_complete`, inserts a `completed` transaction with `Payment::insert_payment()` (which fires `wpuf_payment_received`), records coupon use and deletes the order (`free:includes/Platform/Transactions/TransactionService.php::accept()`). Reject fires `wpuf_<gateway>_bank_order_reject` and deletes the order (`::reject()`).
- **[Free] classic UI.** The 4.x Transactions page accepts and rejects with `wpuf_gateway_bank_order_complete` and the reject hook, and records the payment through the shared `Payment::insert_payment()`, which fires `wpuf_payment_received` (`free:includes/Legacy/Admin/List_Table_Transactions.php`). Its accept sends no "Payment Received" mails: on a classic-UI site the mail listeners belong to the frontend payment service, which is not built in wp-admin requests. This is the 4.x behaviour, kept by the frozen-copy rule (wpuf-pro#2033).
- **[Free] both UIs.** `Payment::insert_payment()` records each payment once: the check for the transaction id and the insert run under a MySQL named lock (`GET_LOCK`) per id, `wpuf_payment_received` fires only when the row is first inserted (never on an update), and a payment without a transaction id (a pack given from the user profile) is always a new row and is never matched against earlier rows (`free:includes/Frontend/Payment.php::insert_payment()`). Where the database refuses `GET_LOCK` the check runs without the lock, as in 4.x.
- **[Free] both UIs.** PayPal webhooks: each signed event is handled once (`::claim_event()` claims its id atomically with an `INSERT IGNORE` into the options table, so two deliveries at the same moment cannot both run; claims older than 30 days are pruned, a claim is released when handling throws, and an event older than 30 days is acknowledged and skipped), and the body is verified once per request (`free:Lib/Gateway/Paypal.php::process_webhook()`). PayPal subscriptions carry this site's key (option `wpuf_paypal_site_key`, made on first use) as `s` in their `custom_id`; subscription events with another key are ignored, and a subscription started before the key existed is taken only when this site knows its subscription id for the same user (`::is_event_for_this_site()`). One-time orders carry the same key as `s` in their `custom_id` when it fits PayPal's 127 characters (`::one_time_custom_id()`); a capture whose key belongs to another site is ignored and logged. The amounts in `custom_id` are rounded to 2 decimals so the key fits; a very large order that still does not fit goes without it. A staging copy made from a live database shares the key: clear the `wpuf_paypal_site_key` option on the copy. A capture must match the currency, and the amount, that checkout stored for the order in `wpuf_paypal_order_amount_<order id>` (30 days); when that record has expired and the order carries this site's key, the amount must equal the pack or form price recomputed from `custom_id` (subtotal minus discount plus tax) (wpuf-pro#2014, `::process_payment_capture()`). A trial subscription sets the trial-used flag on activation, for every trial (wpuf-pro#2012). A renewal is never refused because the price changed (owner decision on wpuf-pro#2012).
- **[Free] Amended 2026-12-14, both UIs.** One-time PayPal orders send the buyer settings (return and cancel URLs, brand name, `PAY_NOW`, `NO_SHIPPING`) in `payment_source.paypal.experience_context`, the Orders v2 field that replaced `application_context`; a `wpuf_paypal_order_data` filter that still sets `application_context` has its values moved over, so PayPal never gets both. The buyer goes to the `payer-action` link PayPal returns for such orders, or to the `approve` link. Webhook signatures are verified on `api-m.paypal.com` (sandbox: `api-m.sandbox.paypal.com`). Subscriptions keep `application_context` (`free:Lib/Gateway/Paypal.php`).
- **[Free] Amended 2026-12-18, both UIs.** Bank orders are limited to 10 a minute per signed-in user or address through the `Rate_Limiter` contract, key `bank_order` (filter `wpuf_rate_limit`); over the limit the request answers 429 (`free:Lib/Gateway/Bank.php::prepare_to_send()`). A bank order's transaction records the coupon the order was accepted with, not a coupon id posted with a later request (`free:includes/Platform/Transactions/TransactionService.php`).

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `wpuf_payment[active_gateways]` | Settings > Payments | (none) | Gateways shown at checkout. |
| `wpuf_payment[enable_payment]` | same | `on` | Payments on or off. |

## Worked example

- A member pays a pack by bank transfer: the order is pending in Transactions. The admin accepts it: the transaction is completed and the pack is assigned.

## Edge cases

- A repeated notice for a recorded payment (a webhook and the buyer's return arriving together, a retried renewal) only updates the row and does not grant again.
- Recurring packs: the new-UI checkout hides gateways that cannot take subscriptions, so Bank is not offered (ADR 0054).

## Why

- Offline payments need a human check.

## Consequences and risks

- Pending bank orders are posts, not transaction rows, until accepted.

## Recommendations

- None for 5.0.0.

## Known gaps

- Fixed before release (2026-12-07): duplicate payment records and repeated grants (wpuf-pro#2010); PayPal subscription events of another site on a shared PayPal account (wpuf-pro#2011); PayPal hooks registered twice, replayed webhook events and an unchecked capture currency (wpuf-pro#2014).
- Fixed before release (2026-12-07): one-time orders carry the site key when it fits in `custom_id` (wpuf-pro#2011).
- A capture whose stored order amount has expired (after 30 days) and that has no site key (an order made before 5.0.0) is checked for currency only (wpuf-pro#2014).
- Classic accept sends no payment mails: documented 4.x behaviour, not changed (wpuf-pro#2033).

## Rules for agents

- Do fire the same hooks on every accept path.
- Do record payments only through `Payment::insert_payment()`, and give an add-on gateway its own per-site check for webhooks.
- Do not assign a pack for a bank order before an admin accepts it.

## Related

- ADR 0032, ADR 0039.

_Verified against free `6be7d1af` (WP User Frontend 5.0.0 release candidate with the pre-release fixes) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
