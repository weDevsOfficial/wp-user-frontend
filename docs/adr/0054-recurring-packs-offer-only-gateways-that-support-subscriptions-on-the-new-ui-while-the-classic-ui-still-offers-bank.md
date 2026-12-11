---
id: wpuf-adr-0054
title: "Recurring packs offer only gateways that support subscriptions on the new UI while the classic UI still offers Bank"
status: "Accepted (retroactive: documents existing code)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [payments, gateways, subscriptions]
related: [wpuf-adr-0038]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Frontend/Checkout/Checkout_Service.php
  - wp-user-frontend/includes/Abstracts/Payment_Gateway.php
last_verified: 2026-12-07
---

# Recurring packs offer only gateways that support subscriptions on the new UI while the classic UI still offers Bank

Status: Accepted (retroactive: documents existing code)

## Summary

On the new UI the checkout of a recurring pack keeps only gateways whose `supports_subscription()` is true, so Bank is not offered (a site with only Bank shows "No Payment gateway found"); gateways added only through `wpuf_payment_gateways` keep their place. The classic checkout still offers Bank for recurring packs, as 4.x did.

## Context

- A bank transfer cannot renew a subscription by itself.

## Rule

- **[Free] new UI.** `Checkout_Service::recurring_gateways()` filters the gateways when the pack has `recurring_pay` on (`free:includes/Frontend/Checkout/Checkout_Service.php::recurring_gateways()`).
- **[Free] classic UI.** The 4.x payment page lists every active gateway.

## Settings that change it

None. The rule holds on every site.

## Worked example

- Live check: a recurring pack with Bank as the only gateway shows "No Payment gateway found" on the new UI and Bank Payment on the classic UI.

## Edge cases

- A one-time pack still offers Bank on both UIs.

## Why

- Avoid recurring packs that can never renew.

## Consequences and risks

- New-UI and classic sites differ here.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do declare `supports_subscription()` on every gateway.
- Do not offer Bank for recurring packs on the new UI.

## Related

- ADR 0038.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
