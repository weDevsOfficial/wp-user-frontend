---
id: wpuf-adr-0031
title: "A charged form decides between pack pay-per-post and fallback cost before it accepts a post"
status: "Accepted (retroactive: documents existing code)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [subscriptions, payments, post-submission]
related: [wpuf-adr-0030, wpuf-adr-0032, wpuf-adr-0023]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Admin/Forms/Form.php
last_verified: 2026-12-07
---

# A charged form decides between pack pay-per-post and fallback cost before it accepts a post

Status: Accepted (retroactive: documents existing code)

## Summary

When a post form charges (`payment_options` on and a cost above 0), `Form::is_submission_open()` lets a post through only with a valid pack that has posts left, or with pay per post, or with a force pack form whose pack ran out but whose fallback pay-per-post cost is on; otherwise it shows the reason.

## Context

- Forms can be free, pay per post, or need a pack, with an optional fallback cost when the pack runs out.

## Rule

- **[Free]** `is_charging_enabled()` is false when payments are off for the form, or when pay per post is chosen with a cost of 0 or empty (`free:includes/Admin/Forms/Form.php::is_charging_enabled()`).
- **[Free]** Order in `is_submission_open()` (`::is_submission_open()`): (1) a logged-out visitor on a non-guest form is refused with `message_restrict` (only when the form has a `message_restrict` key); (2) admins pass; (3) on a charging form only, a user with a pack and no posts left is refused unless force pack plus fallback is on (a form with payments off ignores the pack, wpuf-pro#2021); (4) a guest on a force-pack form is refused with a link to buy a pack; a guest on a pay-per-post form passes; (5) a logged-in user on a force-pack form passes with posts left or with fallback on; (6) a logged-in user on a pay-per-post form passes; (7) otherwise "Payment type not selected for this form".
- **[Free]** The result passes the filters `wpuf_can_post` and `wpuf_addpost_notice` before use (`free:includes/Frontend/Forms/Post_Form_Handler.php::submit_post()`).
- **[Free] both UIs.** The same method serves both UIs.
- **[Free]** Free hooks its own `wpuf_can_post` filter at priority 20: `Pack_Display::force_pack_permission()` recomputes the answer (admins yes; on a charging form, a pack with no posts left no unless fallback; a locked user no; a charged force-pack or pay-per-post form by its own rules; guests by the guest rules). It can turn step 6 into a yes for a member with posts left on a pay-per-post form (`free:includes/Admin/Subscriptions/Pack_Display.php::force_pack_permission()`). The user posting lock is ADR 0046.

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `payment_options` | Post form > Settings > Payment | (off) | Charge for this form. |
| `choose_payment_option` | same | (none) | `force_pack_purchase` or `enable_pay_per_post`. |
| `pay_per_post_cost` | same | (none) | Cost per post; 0 means free. |
| `fallback_ppp_enable` / `fallback_ppp_cost` | same | (off) | Charge per post when the pack ran out. |

## Worked example

- A force-pack form with fallback cost 2.00. A member with 0 posts left submits: the post is accepted as `pending` and they are sent to pay 2.00 (ADR 0032).

## Edge cases

- Pay per post with cost 0 behaves like a free form: no notice, no pending post, no payment page.

## Why

- One decision point for every charged form, re-checked on the server.

## Consequences and risks

- Messages come from code, not settings, except `message_restrict`.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do re-check the gate in every submission path.
- Do not trust the rendered form as the gate.

## Related

- ADR 0023, ADR 0030, ADR 0032.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
