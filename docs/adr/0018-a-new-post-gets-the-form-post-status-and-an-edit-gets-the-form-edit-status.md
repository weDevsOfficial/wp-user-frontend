---
id: wpuf-adr-0018
title: "A new post gets the form post status and an edit gets the form edit status"
status: "Accepted (retroactive: documents existing code; amended 2026-12-18 for security pass 3)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [post-submission, moderation]
related: [wpuf-adr-0019, wpuf-adr-0022, wpuf-adr-0032]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Frontend/Forms/Post_Form_Handler.php
  - wp-user-frontend/includes/Legacy/Frontend/Frontend_Form_Ajax.php
last_verified: 2026-12-24
---

# A new post gets the form post status and an edit gets the form edit status

Status: Accepted (retroactive: documents existing code; amended 2026-12-18 for security pass 3)

## Summary

A post submitted through a post form is saved with the form setting `post_status` (default `publish`), and an edit through the form gets `edit_post_status`, where `_nochange` keeps the current status. A post that still waits for its pay-per-post payment stays `pending` on edit.

## Context

- Site owners moderate frontend posts by setting a form to `pending` or `draft`.
- The same form is used for new posts (`[wpuf_form]`) and edits (`[wpuf_edit]`).

## Rule

- **[Free] new UI.** `Post_Form_Handler::submit_post()` builds the post with `post_status` from the form settings, or `publish` when the key is missing (`free:includes/Frontend/Forms/Post_Form_Handler.php::submit_post()`).
- **[Free] new UI.** On an edit, `edit_post_status` = `_nochange` keeps the stored status; any other value is used as the new status; an empty or missing value passes an empty status to WordPress.
- **[Free] new UI.** When the post's payment status is `pending` an edit saves `pending`. In practice only editors and admins reach this line: an author is refused earlier, because `wpuf_user_can_edit_post()` refuses a draft or pending post whose payment is not completed (ADR 0019).
- **[Free]** Guest posts with e-mail verification are held back first (ADR 0024); pay-per-post posts are held as `pending` (ADR 0032).
- **[Free] classic UI.** The 4.x copy applies the same rule (`free:includes/Legacy/Frontend/Frontend_Form_Ajax.php::submit_post()`).
- **[Free] Amended 2026-12-18, both UIs.** On an edit a `private` post stays `private` when the user may not publish that post type (the type's `publish_posts` capability), whatever `edit_post_status` says (`free:includes/Frontend/Forms/Post_Form_Handler.php::submit_post()`, `free:includes/Legacy/Frontend/Frontend_Form_Ajax.php::submit_post()`).

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `post_status` | Post form > Settings > Post Settings | `publish` when unset | Status of a new post. |
| `edit_post_status` | Post form > Settings > Post Settings | (none) | Status after a frontend edit; `_nochange` keeps the current one. |

## Worked example

- A form has `post_status` = `pending` and `edit_post_status` = `_nochange`. A member submits: the post is `pending`. An editor publishes it. The member edits it later: it stays `publish`.

## Edge cases

- A form saved before `edit_post_status` existed has no value: an edit passes an empty status and `wp_insert_post()` turns an empty status into `draft`. Set the key explicitly.
- An admin edit through the form follows the same setting.

## Why

- Moderation is a per-form decision.

## Consequences and risks

- Changing `edit_post_status` to `pending` sends every edited post back to moderation.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do read the status from the form settings on every write path.
- Do not hard-code `publish` for frontend posts.

## Related

- ADR 0019, ADR 0022, ADR 0032, [reference/post-forms-and-submission.md](reference/post-forms-and-submission.md).

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
