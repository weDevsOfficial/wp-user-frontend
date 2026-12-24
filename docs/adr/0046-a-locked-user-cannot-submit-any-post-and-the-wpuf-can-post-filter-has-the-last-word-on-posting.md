---
id: wpuf-adr-0046
title: "A locked user cannot submit any post and the wpuf_can_post filter has the last word on posting"
status: "Accepted (retroactive: documents existing code)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [post-submission, permissions, subscriptions]
related: [wpuf-adr-0031]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Admin/Subscriptions/Pack_Display.php
  - wp-user-frontend/includes/WPUF_User.php
  - wp-user-frontend/includes/Frontend/Forms/Post_Form_Handler.php
last_verified: 2026-12-07
---

# A locked user cannot submit any post and the wpuf_can_post filter has the last word on posting

Status: Accepted (retroactive: documents existing code)

## Summary

Before a new submission, the result of `Form::is_submission_open()` passes through `wpuf_can_post`; free itself hooks it at priority 20 with `Pack_Display::force_pack_permission()`, which refuses a logged-in user whose `wpuf_postlock` user meta is `yes` and otherwise recomputes the pack and payment decision.

## Context

- Admins can lock a member out of posting from the user profile.
- The gate in ADR 0031 is not the last word: a filter recomputes it.

## Rule

- **[Free]** `submit_post()` applies `wpuf_can_post` and `wpuf_addpost_notice` to the gate result for new submissions (`free:includes/Frontend/Forms/Post_Form_Handler.php::submit_post()`).
- **[Free]** `force_pack_permission()` returns yes for `wpuf_admin_role()`; no for a pack with no posts left unless force pack with fallback; no for a locked user (`free:includes/WPUF_User.php::post_locked()`, meta `wpuf_postlock` = `yes`, reason in `wpuf_lock_cause`); yes on an uncharged form; then the force-pack and pay-per-post rules; for guests the guest rules; otherwise it keeps the value it was given (`free:includes/Admin/Subscriptions/Pack_Display.php::force_pack_permission()`).
- **[Free] both UIs.** The filter is hooked by `Admin\Subscription`, which both UIs build.

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| User meta `wpuf_postlock`, `wpuf_lock_cause` | Users > profile (WPUF section) | (none) | `yes` blocks every new submission of that user. |

## Worked example

- An admin locks a member. The member opens a post form and submits: the submission is refused, whatever pack the member has.

## Edge cases

- Edits are governed by the separate edit lock (ADR 0019), not by `wpuf_postlock`.
- Code hooked to `wpuf_can_post` after priority 20 can override free again.

## Why

- One extensible decision point for posting.

## Consequences and risks

- Debugging a refused post means checking the filter chain, not only the form settings.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do add posting rules on `wpuf_can_post` with a priority after 20 when they must win.
- Do not assume `is_submission_open()` alone decides.

## Related

- ADR 0031, ADR 0019.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
