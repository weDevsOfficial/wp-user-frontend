---
id: wpuf-adr-0040
title: "Free checkout has no tax or coupon logic of its own and shows them only when an add-on provides them"
status: "Accepted (retroactive: documents existing code)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [payments, tax, coupons, checkout]
related: [wpuf-adr-0039]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Frontend/Checkout/Checkout_Service.php
  - wp-user-frontend/includes/Frontend/Payment.php
  - wp-user-frontend/includes/Free/Settings_Preview.php
last_verified: 2026-12-07
---

# Free checkout has no tax or coupon logic of its own and shows them only when an add-on provides them

Status: Accepted (retroactive: documents existing code)

## Summary

The free checkout prints a tax row only when an add-on object with `wpuf_tax_enabled()` says tax is on, and has no coupon box of its own; on a free-only site checkout charges the plain price.

## Context

- Tax and coupons are paid features; free must keep a seam for them without the logic.

## Rule

- **[Free] new UI.** `Checkout_Service` shows tax only when the coupon/tax object exists, has `wpuf_tax_enabled()` and it returns true (`free:includes/Frontend/Checkout/Checkout_Service.php`).
- **[Free] classic UI.** `Payment::render_tax_row()` applies the same check (`free:includes/Frontend/Payment.php::render_tax_row()`).
- **[Free]** The Settings screen shows locked previews of add-on settings (`free:includes/Free/Settings_Preview.php`); they store nothing.

## Settings that change it

None. The rule holds on every site.

## Worked example

- A free-only site sells a pack for 20.00: checkout shows 20.00 with no tax row and no coupon box.

## Edge cases

- A preview setting has no effect on a free-only site.

## Why

- Keep a stable seam for paid features in free.

## Consequences and risks

- Tax and coupon rules are documented with the add-on.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do keep the `method_exists` guard when calling add-on tax methods.
- Do not add tax maths to free.

## Related

- ADR 0039.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
