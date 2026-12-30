---
id: wpuf-adr-0035
title: "Featured items are sticky posts counted against the pack"
status: "Accepted (retroactive: documents existing code; amended 2026-12-18 for security pass 3; amended 2026-12-30 for packs that are gone)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [subscriptions, featured]
related: [wpuf-adr-0030, wpuf-adr-0033]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/User_Subscription.php
last_verified: 2026-12-24
---

# Featured items are sticky posts counted against the pack

Status: Accepted (retroactive: documents existing code; amended 2026-12-18 for security pass 3; amended 2026-12-30 for packs that are gone)

## Summary

A pack with featured items lets a member tick "feature" on a post: the post becomes a WordPress sticky post and the pack's featured count goes down by one; unticking unsticks it and gives the count back.

## Context

- Packs sell visibility as well as posts.

## Rule

- **[Free]** `User_Subscription::handle_featured_item()` (`free:includes/User_Subscription.php::handle_featured_item()`): with a featured count > 0, a ticked `is_featured_item` on a non-sticky post calls `stick_post()` and decreases the count; an unticked box on a sticky post calls `unstick_post()` and increases the count.
- **[Free]** It runs after each submission through `wpuf_user_subscription_pack()` and in `Payment_Flow::monitor_new_post()`.
- **[Free]** When a non-recurring pack is cancelled with `remove_feature_item` on, the user's sticky posts are unstuck (ADR 0033).
- **[Free] Amended 2026-12-18, both UIs.** A post the pack made sticky is marked with the post meta `_wpuf_pack_featured`; only a marked post is unstuck and gives its feature back when the box is unticked. A sticky post that was not featured through the pack (an admin's sticky post) is left alone.
- **[Free] Amended 2026-12-30, both UIs.** Unticking "featured" works when the pack is cancelled or gone, and the last featured slot comes back as well (`User_Subscription::handle_featured_item()`) (wpuf-pro#2101).

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| Pack `_total_feature_item` | Subscriptions > pack | (none) | How many posts a member may feature. |
| Pack `_remove_feature_item` | same | (off) | Unstick on expiry. |

## Worked example

- A pack has 2 featured items. A member features two posts (0 left), then unfeatures one (1 left).

## Edge cases

- With a count of 0, unticking a sticky post does not give a count back.
- A post featured through a pack before 5.0.0 has no mark: unticking the box leaves it sticky and gives no feature back.

## Why

- Use WordPress's own sticky feature so themes show featured posts.

## Consequences and risks

- Featured state lives in the `sticky_posts` option, shared with the rest of WordPress.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do change featured state only through `handle_featured_item()`.
- Do not stick posts for members outside the pack count.

## Related

- ADR 0030, ADR 0033.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
