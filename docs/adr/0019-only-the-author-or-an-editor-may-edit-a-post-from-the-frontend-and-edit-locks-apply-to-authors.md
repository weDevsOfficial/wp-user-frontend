---
id: wpuf-adr-0019
title: "Only the author or an editor may edit a post from the frontend and edit locks apply to authors"
status: "Accepted (retroactive: documents existing code; amended 2026-12-18 for security pass 3; amended 2026-12-31 for drafts on forms that charge nothing)"
version: 5.0.0
as_of: "free 9b41e1c1"
scope: free
ui: both
areas: [post-submission, permissions, edit]
related: [wpuf-adr-0018, wpuf-adr-0020]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/functions/posts.php
  - wp-user-frontend/includes/Frontend/Forms/Post_Form_Handler.php
  - wp-user-frontend/includes/Platform/Stores/SubmissionStore.php
last_verified: 2026-12-31
---

# Only the author or an editor may edit a post from the frontend and edit locks apply to authors

Status: Accepted (retroactive: documents existing code; amended 2026-12-18 for security pass 3; amended 2026-12-31 for drafts on forms that charge nothing)

## Summary

A frontend edit is allowed only for a logged-in user who is the post author or can `edit_post` it; for users without `edit_others_posts` it also needs the dashboard setting `enable_post_edit` on and no user lock, post lock or expired time lock.

## Context

- Authors edit their posts through `[wpuf_edit]`; admins can lock a user, a post, or every new post after some hours.

## Rule

- **[Free]** `wpuf_user_can_edit_post( $post_id )` (`free:includes/functions/posts.php::wpuf_user_can_edit_post()`) refuses: no post; not logged in; not the author and no `edit_post` capability.
- **[Free]** For users without `edit_others_posts` it also refuses when `wpuf_dashboard[enable_post_edit]` is not `yes`, when the user's edit access is locked (`wpuf_get_user()->edit_post_locked()`), when the post is locked (`Stores::submissions()->lock()` = `yes`, message filter `wpuf_edit_post_lock_user_notice`), or when its time lock has passed.
- **[Free]** A new post gets a time lock when the form has `lock_edit_post` hours > 0: lock time = now + hours (`free:includes/Frontend/Forms/Post_Form_Handler.php::submit_post()`).
- **[Free] new UI.** The submit handler calls this check for every edit and also refuses an edit through a different form than the one that made the post, unless the user has `wpuf_admin_role()`.
- **[Free] classic UI.** The 4.x copy calls the same function (`free:includes/Legacy/Frontend/Frontend_Form_Ajax.php::submit_post()`).
- **[Free]** Also for users without `edit_others_posts` (ADR 0047): a `pending` post is refused while `wpuf_dashboard[disable_pending_edit]` is `on` (default `on`); a `publish` post is refused unless `wpuf_dashboard[disable_publish_edit]` is `off` (default `off`); an expired pack refuses every edit; a draft or pending post whose payment status is set and not `completed` is refused (`free:includes/functions/posts.php::wpuf_user_can_edit_post()`).
- **[Free] Amended 2026-12-18, both UIs.** `wpuf_user_can_edit_post()` refuses, for every user, a post of a type no form makes: `attachment`, `revision`, `nav_menu_item`, `customize_changeset`, `oembed_cache`, `user_request`, `custom_css` and every `wp_*` and `wpuf_*` type. For users without `edit_others_posts` it also refuses a trashed post.
- **[Free] Amended 2026-12-18, both UIs.** For users below `wpuf_admin_role()`, a posted post id that no post form made is not an edit: it passes the submission gate and the entry limit as a new post does (ADR 0021, ADR 0031), must have the form's post type, and is refused on a form that charges or has the pricing payment on (`free:includes/Frontend/Forms/Post_Form_Handler.php::submit_post()`, `free:includes/Legacy/Frontend/Frontend_Form_Ajax.php::submit_post()`) (wpuf-pro#2075).
- **[Free] Amended 2026-12-31, both UIs.** Three of these rules do not stop the author of a draft that was never submitted, on a form that charges nothing now: the pending rule, the expired pack and the unpaid status (`free:includes/functions/posts.php::wpuf_is_free_draft()`). The draft is finished like a new post (ADR 0022). Once submitted, it is a post like any other and all rules apply.

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `wpuf_dashboard[enable_post_edit]` | Settings > Dashboard | `yes` | `no` stops frontend edits for users without `edit_others_posts`. |
| `lock_edit_post` | Post form > Settings | (none) | Hours after which the author can no longer edit a new post. |
| `wpuf_dashboard[disable_pending_edit]` | Settings > Dashboard | `on` | Authors cannot edit pending posts. |
| `wpuf_dashboard[disable_publish_edit]` | Settings > Dashboard | `off` | `on` stops authors editing published posts. |

## Worked example

- A form has `lock_edit_post` = 24. An author submits at 10:00 on Monday and can edit until 10:00 on Tuesday; after that the edit is refused. An editor can still edit.

## Edge cases

- The time lock is set only on new posts, not on edits.
- Admins and editors bypass the setting and every lock.
- A user with `wpuf_admin_role()` may still move a post that no form made into a form.

## Why

- Give site owners control over late changes to published content.

## Consequences and risks

- Turning `enable_post_edit` off also hides Edit links in the dashboard.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do call `wpuf_user_can_edit_post()` on every frontend edit path.
- Do not trust a client-supplied post id without this check.

## Related

- ADR 0018, ADR 0020.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
