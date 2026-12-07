---
id: wpuf-adr-0038
title: "Free offers PayPal and bank transfer and a bank order completes only when an admin accepts it"
status: "Accepted (retroactive: documents existing code)"
version: 5.0.0
as_of: "free 6f5b6dec"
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
last_verified: 2026-12-07
---

# Free offers PayPal and bank transfer and a bank order completes only when an admin accepts it

Status: Accepted (retroactive: documents existing code)

## Summary

Free registers PayPal and bank transfer through `wpuf_payment_gateways`; a bank payment creates a `wpuf_order` post that stays pending until an admin accepts it, which inserts the transaction and fires the payment-received flow, or rejects it, which deletes the order.

## Context

- Sites take online payments and offline bank transfers.

## Rule

- **[Free]** Gateways come from `apply_filters( 'wpuf_payment_gateways', [] )` (`free:includes/Frontend/Payment.php::get_payment_gateways()`); the Gateway Manager registers PayPal and Bank and fires `wpuf_register_payment_gateways` for more (`free:Lib/Gateway/Gateway_Manager.php::register_gateway()`). An add-on adds gateways through that action or the filter.
- **[Free]** Bank: `Bank::prepare_to_send()` creates a `wpuf_order` post with the order info (`free:Lib/Gateway/Bank.php::prepare_to_send()`).
- **[Free] new UI.** Accept: `TransactionService::accept()` fires `wpuf_gateway_bank_order_complete`, inserts a `completed` transaction with `Payment::insert_payment()` (which fires `wpuf_payment_received`), records coupon use and deletes the order (`free:includes/Platform/Transactions/TransactionService.php::accept()`). Reject fires `wpuf_<gateway>_bank_order_reject` and deletes the order (`::reject()`).
- **[Free] classic UI.** The 4.x Transactions page accepts and rejects with `wpuf_gateway_bank_order_complete` and the reject hook; in a live check its accept did not send the admin "Payment Received" mail that the new UI sends (wpuf-pro#2033).

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `wpuf_payment[active_gateways]` | Settings > Payments | (none) | Gateways shown at checkout. |
| `wpuf_payment[enable_payment]` | same | `on` | Payments on or off. |

## Worked example

- A member pays a pack by bank transfer: the order is pending in Transactions. The admin accepts it: the transaction is completed and the pack is assigned.

## Edge cases

- `insert_payment()` checks for the transaction id and then inserts, with no lock or unique key, and its update branch fires `wpuf_payment_received` when it has not fired in that request, so a repeated notice can grant twice.
- Recurring packs: the new-UI checkout hides gateways that cannot take subscriptions, so Bank is not offered (ADR 0054).

## Why

- Offline payments need a human check.

## Consequences and risks

- Pending bank orders are posts, not transaction rows, until accepted.

## Recommendations

- None for 5.0.0.

## Known gaps

- Duplicate payment records (wpuf-pro#2010).
- Webhooks accept any signed event of the merchant account (wpuf-pro#2011).
- Classic accept sends no admin mail (wpuf-pro#2033).

## Rules for agents

- Do fire the same hooks on every accept path.
- Do not assign a pack for a bank order before an admin accepts it.

## Related

- ADR 0032, ADR 0039.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
