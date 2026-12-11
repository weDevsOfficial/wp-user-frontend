---
id: wpuf-adr-0047
title: "Authors cannot edit pending posts by default and can edit published posts unless the site turns it off"
status: "Accepted (retroactive: documents existing code)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [post-submission, edit, settings]
related: [wpuf-adr-0019]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/functions/posts.php
last_verified: 2026-12-07
---

# Authors cannot edit pending posts by default and can edit published posts unless the site turns it off

Status: Accepted (retroactive: documents existing code)

## Summary

For users without `edit_others_posts`, `wpuf_dashboard[disable_pending_edit]` (default `on`) refuses edits of pending posts and `wpuf_dashboard[disable_publish_edit]` (default `off`) refuses edits of published posts when switched on; an expired pack and an unfinished payment also refuse edits.

## Context

- Moderated sites do not want authors to change a post while it waits for review.

## Rule

- **[Free]** `wpuf_user_can_edit_post()` returns `wpuf_pending_edit_disabled` for a pending post while `disable_pending_edit` is `on`, `wpuf_publish_edit_disabled` for a published post unless `disable_publish_edit` is `off`, `wpuf_subscription_expired` when the user's pack expired, and `wpuf_payment_incomplete` for a draft or pending post whose payment status is set and not `completed` (`free:includes/functions/posts.php::wpuf_user_can_edit_post()`).
- **[Free] both UIs.** The function is shared; the classic copy calls it too.

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `wpuf_dashboard[disable_pending_edit]` | Settings > Dashboard | `on` | Refuse author edits of pending posts. |
| `wpuf_dashboard[disable_publish_edit]` | Settings > Dashboard | `off` | `on` refuses author edits of published posts. |

## Worked example

- A member submits to a moderated form; the post is pending. The member clicks Edit: refused until an editor publishes it.

## Edge cases

- Editors and admins (`edit_others_posts`) skip these checks.

## Why

- Keep moderation stable.

## Consequences and risks

- Members may ask why Edit is refused; the error code names the reason.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do check these settings in every edit entry point.
- Do not let authors edit pending posts by bypassing the function.

## Related

- ADR 0019.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
