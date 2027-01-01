---
id: wpuf-adr-0030
title: "Subscription post limits are counted per post type and a post uses up one count only once"
status: "Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes; amended 2026-12-09 for the week's changes)"
version: 5.0.0
as_of: "free 6be7d1af"
scope: free
ui: both
areas: [subscriptions, limits]
related: [wpuf-adr-0031, wpuf-adr-0034]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/User_Subscription.php
  - wp-user-frontend/includes/Admin/Subscriptions/Payment_Flow.php
last_verified: 2026-12-09
---

# Subscription post limits are counted per post type and a post uses up one count only once

Status: Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes; amended 2026-12-09 for the week's changes)

## Summary

A pack stores a post count per post type; `-1` is unlimited and a positive count goes down by one for the first submit of a post by a pack holder, on any form, and never again for the same post; Save Draft uses no count.

## Context

- Packs sell a number of posts per post type.

## Rule

- **[Free]** `User_Subscription::add_pack()` copies the pack's `post_type_name` and `additional_cpt_options` counts into the user pack (`free:includes/User_Subscription.php::add_pack()`).
- **[Free]** `has_post_count( $post_type )` is true for a count > 0 or `-1` (`::has_post_count()`).
- **[Free]** `Payment_Flow::monitor_new_post()` decreases the count by one when the form is charged, force pack is on, the pack is valid and has a count, unless the post's quota flag is already `new_draft` or `published`; it then sets the flag to `published` (`free:includes/Admin/Subscriptions/Payment_Flow.php::monitor_new_post()`).
- **[Free]** Admins (`wpuf_admin_role()`) bypass pack and payment gates (`free:includes/Admin/Forms/Form.php::is_submission_open()`).
- **[Free] both UIs.** `Payment_Flow` is shared by both UIs.
- **[Free]** A second counter runs on every submit: `User_Subscription::reset_subscription_data()` (through `Admin\Subscription::reset_user_subscription_data()`) on `wpuf_add_post_after_insert` decreases the post type count for a pack holder on a form that charges (`Form::is_charging_enabled()`); a form with payments off never uses up pack posts (wpuf-pro#2021, 5.0.0), unless the quota flag is `published` or `new_draft`, and then sets the flag to `new_draft` (`free:includes/User_Subscription.php::reset_subscription_data()`). `wpuf_add_post_after_insert` also fires after edits; the flag stops a second count. Save Draft (`wpuf_draft_post_after_insert`) does not run it on either UI (`free:includes/Admin/Subscription.php::__construct()`), so a draft uses its count on its first Submit (ADR 0022).

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| Pack post counts (`post_type_name`) | Subscriptions > pack > Posting | (per pack) | Posts allowed per post type; `-1` unlimited, `0` none. |
| `choose_payment_option` | Post form > Settings > Payment | (none) | `force_pack_purchase` makes the form use pack counts. |

## Worked example

- A pack gives 5 posts. A member submits on a force-pack form: 4 left. They edit that post: still 4. They submit a new one: 3 left.

## Edge cases

- A count of `0` blocks posting: "Post Limit Exceeded for your purchased subscription pack."
- Counts are per post type: posts and products are counted apart.

## Why

- Charge for content by type, and never twice for one post.

## Consequences and risks

- The quota flag is part of the stored data contract.

## Recommendations

- None for 5.0.0.

## Known gaps

- Fixed before release (2026-12-07): Save Draft used up the count before the first Submit (wpuf-pro#2021).
- Fixed before release (2026-12-07): a form with payments off no longer uses pack posts (wpuf-pro#2021).

## Rules for agents

- Do use `has_post_count()` and the quota flag for any new posting path.
- Do not decrease the count on edits.

## Related

- ADR 0031, ADR 0034, [reference/subscriptions-payments-and-transactions.md](reference/subscriptions-payments-and-transactions.md).

_Verified against free `6be7d1af` (WP User Frontend 5.0.0 release candidate with the pre-release fixes) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
