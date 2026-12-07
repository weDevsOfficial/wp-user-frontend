---
id: wpuf-adr-0039
title: "Gateways store transaction cost before tax with tax in its own column"
status: "Accepted (retroactive: documents existing code)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [payments, transactions, tax]
related: [wpuf-adr-0038, wpuf-adr-0040]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/Lib/Gateway/Paypal.php
  - wp-user-frontend/includes/Platform/Transactions/TransactionService.php
  - wp-user-frontend/includes/functions/payments.php
last_verified: 2026-12-07
---

# Gateways store transaction cost before tax with tax in its own column

Status: Accepted (retroactive: documents existing code)

## Summary

Gateways write `cost` to `wpuf_transaction` as the price after any discount and before tax, and `tax` in its own column; one PayPal path (the first payment of an activated subscription) still stores the full amount as cost with tax 0.

## Context

- Earlier versions mixed tax into cost for some gateways, so reports double-counted tax.

## Rule

- **[Free]** PayPal one-time and IPN payments store `cost` = amount minus tax (`free:Lib/Gateway/Paypal.php`, the transaction arrays in the payment handlers); `Paypal::handle_subscription_activated()` stores `cost` = the paid amount and `tax` = 0.
- **[Free]** A bank accept stores `cost` = the order `price`, which is after the coupon and before tax (`free:includes/Platform/Transactions/TransactionService.php::accept()`).
- **[Free]** Pending bank orders shown in lists use the same rule (`free:includes/functions/payments.php`, pending list builder).
- **[Free]** Add-on gateways follow the same rule.

## Settings that change it

None. The rule holds on every site.

## Worked example

- A pack costs 100.00 with a 10.00 coupon and 9.00 tax. The transaction row: subtotal 100.00, discount 10.00, cost 90.00, tax 9.00.

## Edge cases

- A row without tax has cost equal to the paid amount.

## Why

- One meaning of cost across gateways so totals add up.

## Consequences and risks

- Revenue is cost plus tax only where the gateway follows the rule.
- The new-UI invoice list shows cost before tax, while the classic list and the PDF show the paid amount (wpuf-pro#2032).

## Recommendations

- None for 5.0.0.

## Known gaps

- PayPal subscription activation stores tax inside cost (wpuf-pro#2014).
- Invoice amounts differ between the new and classic lists (wpuf-pro#2032).

## Rules for agents

- Do store cost before tax in every new gateway.
- Do not put tax into cost.

## Related

- ADR 0038, ADR 0040.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
