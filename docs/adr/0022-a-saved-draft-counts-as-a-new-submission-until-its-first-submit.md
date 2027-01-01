---
id: wpuf-adr-0022
title: "A saved draft counts as a new submission until its first submit"
status: "Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes; amended 2026-12-18 for security pass 3; amended 2026-12-30 for default categories; amended 2026-12-30 for drafts with a date; amended 2026-12-31 for drafts with payments off or pricing fields (Pro))"
version: 5.0.0
as_of: "free 6be7d1af"
scope: free
ui: both
areas: [post-submission, drafts]
related: [wpuf-adr-0018, wpuf-adr-0021, wpuf-adr-0031]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Frontend/Forms/Post_Form_Handler.php
  - wp-user-frontend/includes/functions/posts.php
  - wp-user-frontend/includes/Frontend/Forms/Submission_Service.php
last_verified: 2026-12-31
---

# A saved draft counts as a new submission until its first submit

Status: Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes; amended 2026-12-18 for security pass 3; amended 2026-12-30 for default categories; amended 2026-12-30 for drafts with a date; amended 2026-12-31 for drafts with payments off or pricing fields (Pro))

## Summary

A post saved with Save Draft carries `_wpuf_draft_pending`; its first Submit is treated as a new submission, so it gets the form post status, the captcha, the entry limit, the subscription gate and the new-post hooks, and the flag is cleared after it goes through.

## Context

- Members save drafts and submit later, sometimes from the edit link.
- Earlier code decided "new or edit" from the request shape, which let a crafted request skip the subscription gate.

## Rule

- **[Free] new UI.** `$is_new_submission` is true when no post id is posted, or the post has `_wpuf_draft_pending` and is a draft or pending (`free:includes/Frontend/Forms/Post_Form_Handler.php::submit_post()`; helper `free:includes/functions/posts.php::wpuf_is_draft_pending()`).
- **[Free] new UI.** A new submission runs the gate `Form::is_submission_open()`, the entry limit and the captcha, and then gets `post_status`, `post_date` and the add-post hooks as a new post.
- **[Free] new UI.** After a successful save the flag is deleted, so later edits are edits and are not gated again.
- **[Free] classic UI.** The 4.x copy carries the same flag handling (`free:includes/Legacy/Frontend/Frontend_Form_Ajax.php::submit_post()`).
- **[Free] both UIs.** Save Draft uses no pack post: the pack counter (`Admin\Subscription::reset_user_subscription_data()`) listens only on `wpuf_add_post_after_insert`, which the first Submit fires, not on `wpuf_draft_post_after_insert` (`free:includes/Admin/Subscription.php::__construct()`). A draft saved by an earlier version already carries the quota flag `new_draft`, so its first Submit does not count it again (ADR 0030).
- **[Free]** Save Draft fires `wpuf_draft_post_after_insert`: on a charged form ("Enable Payments" on and a price above 0, `Form::is_charging_enabled()`) with pay per post (or force pack with fallback and no posts left) the draft gets an order id and payment status `pending` (`free:includes/Admin/Subscriptions/Payment_Flow.php::monitor_new_draft_post()`), and the author cannot edit or submit it until it is paid (ADR 0019). Amended 2026-12-31, both UIs: with "Enable Payments" off a draft never waits for a payment. One that got the unpaid status while the form charged loses it with its next save or its submit (`free:includes/Admin/Subscriptions/Payment_Flow.php::forget_old_payment()`), and an expired pack makes a draft `pending` only on a form that charges (`free:includes/functions/posts.php::wpuf_get_draft_post_status()`). Until that save nothing shows or takes a payment for it: the account, the dashboard, the pay request and Stripe read the status through `free:includes/functions/posts.php::wpuf_get_post_payment_status()`, not from the store. The chosen way to pay stays stored when payments are turned off, and Save Draft looked only at that choice, so the draft asked for a payment nobody had set and could not be submitted, also in 4.x. A form with Pro's pricing payment has "Enable Payments" off (the builder allows one of both): its draft is not asked to pay, its first submit is (Pro ADR 0033).
- **[Free] Amended 2026-12-18, both UIs.** Save Draft on an existing post keeps its post type, writes the title, content and excerpt only for the fields the form has and only as text, and stores only terms the Category field offers (ADR 0059) (`free:includes/Frontend/Forms/Submission_Service.php::save_draft()`, `free:includes/Legacy/Frontend/Frontend_Form.php::draft_post()`).
- **[Free] Amended 2026-12-27, both UIs.** Save Draft on a published or scheduled post follows the form's edit rules: with `edit_post_status` pending, draft or private the post gets that status; otherwise it stays live and the request has to pass `Submission_Validator::validate()` like an edit. A post of any other status keeps it. This replaces "keeps the post status" of 2026-12-11 for live posts. A draft passes the form's role rule and stores categories and tags only through a field the user is shown (`wpuf_shown_form_fields()`, `wpuf_submitted_category_ids()`); when the request may not set categories the post keeps its own.
- **[Free] Amended 2026-12-28, both UIs.** A new draft needs a `wpuf_forms` form id, a published form (an admin may still test another one) and the form's Save Draft setting (`draft_post`) on. A draft the form already made stays editable when the setting is turned off later. An unpublished form takes no new submissions either, and the first Submit of a saved draft is one; a post it already took stays editable (wpuf-pro#2091).
- **[Free] Amended 2026-12-30, both UIs.** The form's default category is applied once, after every field, to a new post and to the first Submit of a saved draft. It never replaces a term the request stored or one the draft was given (`free:includes/Traits/FieldableTrait.php::set_default_taxonomy()` and its classic copy) (wpuf-pro#2102).
- **[Free] Amended 2026-12-30, both UIs.** The status decides with the flag, not the date: a member who may edit the draft in WordPress can give it a date, and it then passed as an edit, without the form's rules, the captcha and the payment. Both submit handlers and Pro's pricing payment ask `wpuf_is_draft_pending()`; there is no second copy of the check. A post whose payment is completed is never new again: 4.3.12 to 4.3.16 also set the flag when Save Draft was used on a live post, and that paid post was asked to pay a second time.

## Settings that change it

The form's Save Draft setting (`draft_post`): off or never saved means no new drafts. The rest of the rule holds on every site.

## Worked example

- A member on a pack with 1 post left saves a draft, then submits it a day later from the edit link. The submit uses up the post and fires `wpuf_add_post_after_insert`. A later edit does not use another post.

## Edge cases

- A leftover flag on a published, scheduled or private post (an editor published the draft in wp-admin) does not make it new again.
- Pack counts: Save Draft uses nothing, the first Submit uses one post, and the quota flag stops a second count on later edits.

## Why

- Gate a draft exactly once and decide from server state, never from request fields.

## Consequences and risks

- Drafts made before the flag existed are treated as edits.

## Recommendations

- None for 5.0.0.

## Known gaps

- Fixed before release (2026-12-07): Save Draft used up a pack post and could then block the first Submit with "Post Limit Exceeded" (wpuf-pro#2021).
- Not confirmed in a live run: the first Submit of a pay-per-post draft whose payment is still `pending` (wpuf-pro#2021).

## Rules for agents

- Do decide new or edit from server state.
- Do not decide new or edit from request fields such as `wpuf_form_status`.

## Related

- ADR 0018, ADR 0021, ADR 0031.

_Verified against free `6be7d1af` (WP User Frontend 5.0.0 release candidate with the pre-release fixes) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
