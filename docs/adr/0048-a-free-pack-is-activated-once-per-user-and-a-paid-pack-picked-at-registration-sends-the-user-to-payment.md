---
id: wpuf-adr-0048
title: "A free pack is activated once per user and a paid pack picked at registration sends the user to payment"
status: "Accepted (amended 2026-12-10, security pass; amended 2026-12-18 for security pass 3)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [subscriptions, registration]
related: [wpuf-adr-0030]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Frontend/Checkout/Checkout_Service.php
  - wp-user-frontend/includes/Admin/Subscriptions/Pack_Post_Type.php
  - wp-user-frontend/includes/User_Subscription.php
last_verified: 2026-12-24
---

# A free pack is activated once per user and a paid pack picked at registration sends the user to payment

Status: Accepted (amended 2026-12-10, security pass; amended 2026-12-18 for security pass 3)

## Summary

A pack with no billing amount is free: buying it assigns it at once with status `Free`, records it as used for that user and adds a subscriber row; a second activation of the same free pack is refused. A pack picked on the WordPress or WPUF registration form is assigned at once when free, and sends the new user to the payment page when paid.

## Context

- Sites offer free starter packs and pack choice at sign-up.

## Rule

- **[Free]** `Checkout_Service::activate_free_pack()` refuses a pack the user already used ("You already have activated a Free package previously.", filter `wpuf_fp_activated_error`), otherwise calls `add_pack()` with status `Free` and `add_free_pack()` (`free:includes/Frontend/Checkout/Checkout_Service.php::activate_free_pack()`).
- **[Free]** `User_Subscription::is_free_pack()` treats a missing or zero billing amount as free; `used_free_pack()` reads the used list (`free:includes/User_Subscription.php::is_free_pack()`).
- **[Free]** `Pack_Post_Type::after_registration()` on `user_register` accepts only a published pack posted with `wpuf_sub=yes`; free packs are assigned, paid packs redirect to the payment page (`free:includes/Admin/Subscriptions/Pack_Post_Type.php::after_registration()`).
- **[Free] Amended 2026-12-10.** A user with no active pack, or the same pack, gets the free pack from its pay page link as before. A user who holds another active pack switches only from the plans list: its button carries a nonce (`_wpuf_free`, `wpuf_free_pack_link_args()`), checked by `wpuf_free_pack_switch_allowed()` with filter of the same name, in both UIs (`Checkout_Service`, classic `Payment`). Without it the page says to choose the plan from the plans page and nothing changes, so a link sent by someone else cannot replace a member's paid pack.
- **[Free] Amended 2026-12-18, both UIs.** A free plan is activated only by the rules above, never through a gateway: the pay page refuses a pack with no price with "This plan is free: choose it from the plans page." (`free:includes/Frontend/Payment.php::send_to_gateway()`, `free:includes/Legacy/Frontend/Payment.php::send_to_gateway()`).

## Settings that change it

None. The rule holds on every site.

## Worked example

- A member activates the free Starter pack: assigned. They try again a month later: refused with the message above.

## Edge cases

- A free pack still writes a subscriber row with gateway `Free`.

## Why

- Stop repeated free packs.

## Consequences and risks

- Support cannot re-grant a used free pack without changing user data.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do check `used_free_pack()` before assigning a free pack.
- Do not assign a draft or private pack at registration.

## Related

- ADR 0030.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
