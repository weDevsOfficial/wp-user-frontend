---
id: wpuf-adr-0022
title: "A saved draft counts as a new submission until its first submit"
status: "Accepted (retroactive: documents existing code)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [post-submission, drafts]
related: [wpuf-adr-0018, wpuf-adr-0021, wpuf-adr-0031]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Frontend/Forms/Post_Form_Handler.php
  - wp-user-frontend/includes/functions/posts.php
last_verified: 2026-12-07
---

# A saved draft counts as a new submission until its first submit

Status: Accepted (retroactive: documents existing code)

## Summary

A post saved with Save Draft carries `_wpuf_draft_pending`; its first Submit is treated as a new submission, so it gets the form post status, the captcha, the entry limit, the subscription gate and the new-post hooks, and the flag is cleared after it goes through.

## Context

- Members save drafts and submit later, sometimes from the edit link.
- Earlier code decided "new or edit" from the request shape, which let a crafted request skip the subscription gate.

## Rule

- **[Free] new UI.** `$is_new_submission` is true when no post id is posted, or the post has `_wpuf_draft_pending` and no GMT date yet (`free:includes/Frontend/Forms/Post_Form_Handler.php::submit_post()`; helper `free:includes/functions/posts.php::wpuf_is_draft_pending()`).
- **[Free] new UI.** A new submission runs the gate `Form::is_submission_open()`, the entry limit and the captcha, and then gets `post_status`, `post_date` and the add-post hooks as a new post.
- **[Free] new UI.** After a successful save the flag is deleted, so later edits are edits and are not gated again.
- **[Free] classic UI.** The 4.x copy carries the same flag handling (`free:includes/Legacy/Frontend/Frontend_Form_Ajax.php::submit_post()`).
- **[Free]** Save Draft fires `wpuf_draft_post_after_insert`: on a charged form with pay per post (or force pack with fallback and no posts left) the draft gets an order id and payment status `pending` (`free:includes/Admin/Subscriptions/Payment_Flow.php::monitor_new_draft_post()`), and the author cannot edit or submit it until it is paid (ADR 0019).

## Settings that change it

None. The rule holds on every site.

## Worked example

- A member on a pack with 1 post left saves a draft, then submits it a day later from the edit link. The submit uses up the post and fires `wpuf_add_post_after_insert`. A later edit does not use another post.

## Edge cases

- A published, scheduled or private post has a GMT date, so a leftover flag does not make it new again.
- Pack counts: the quota flag `new_draft` stops a second count, but the order of the count and the gate on the first Submit is tracked as a bug (wpuf-pro#2021).

## Why

- Gate a draft exactly once and decide from server state, never from request fields.

## Consequences and risks

- Drafts made before the flag existed are treated as edits.

## Recommendations

- None for 5.0.0.

## Known gaps

- Save Draft can use up a pack post and then block the first Submit (wpuf-pro#2021).

## Rules for agents

- Do decide new or edit from server state.
- Do not decide new or edit from request fields such as `wpuf_form_status`.

## Related

- ADR 0018, ADR 0021, ADR 0031.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
