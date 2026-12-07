---
id: wpuf-adr-0021
title: "A form entry limit counts the published posts of the form and refuses new submissions at the limit"
status: "Accepted (retroactive: documents existing code)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [post-submission, limits]
related: [wpuf-adr-0022, wpuf-adr-0030]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Frontend/Forms/Post_Form_Handler.php
  - wp-user-frontend/includes/functions/posts.php
  - wp-user-frontend/includes/Frontend/Forms/Form_Schema.php
last_verified: 2026-12-07
---

# A form entry limit counts the published posts of the form and refuses new submissions at the limit

Status: Accepted (retroactive: documents existing code)

## Summary

When a post form has `limit_entries` on, a new submission is refused with `limit_message` once the number of published posts the form created reaches `limit_number`; edits are never counted or refused. The count reads at most 5 posts, so in 5.0.0 a limit above 5 never triggers.

## Context

- Some sites accept a fixed number of entries per form (for example a contest).

## Rule

- **[Free] new UI.** For a new submission, including the first Submit of a saved draft, `submit_post()` compares `limit_number` with `wpuf_form_posts_count( $form_id )` and sends `limit_message` when the count has reached the limit (`free:includes/Frontend/Forms/Post_Form_Handler.php::submit_post()`, `free:includes/functions/posts.php::wpuf_form_posts_count()`).
- **[Free] new UI.** The React form shows the limit message instead of the form when the limit is reached (`free:includes/Frontend/Forms/Form_Schema.php`, `limit_entries` branch), and `schedule_form` closes the form outside its dates in the same place.
- **[Free]** A limit of 0 or empty means no limit.
- **[Free]** `wpuf_posts_submitted_by()` counts only `publish` posts of the form's post type with `_wpuf_form_id` = the form, through `get_posts()` without a `numberposts` argument, so it returns at most 5 posts (`free:includes/functions/posts.php::wpuf_posts_submitted_by()`).
- **[Free] classic UI.** The 4.x copy applies the same check (`free:includes/Legacy/Frontend/Frontend_Form_Ajax.php::submit_post()`).

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `limit_entries` | Post form > Settings > Submission Restriction | (off) | Turns the limit on. |
| `limit_number` | same | (none) | Maximum posts the form may create. |
| `limit_message` | same | (none) | Message shown when the limit is reached. |

## Worked example

- `limit_number` = 3. Three published posts exist from the form. A fourth visitor submits and gets the limit message; nothing is saved.
- `limit_number` = 10. Ten published posts exist. The count reads 5, so an eleventh submission is accepted.

## Edge cases

- Pending, draft and trashed posts are not counted, so a moderated form (`post_status` = `pending`) can collect more entries than the limit until they are published.
- The limit is per form, not per user; per-user limits come from subscription packs (ADR 0030).

## Why

- A simple global cap without packs.

## Consequences and risks

- Trashing or unpublishing a post frees a slot.

## Recommendations

- Count with `numberposts` = -1 (or a `WP_Query` with `fields` = ids and `found_posts`) and decide whether pending posts should count.

## Known gaps

- The counter `wpuf_form_posts_count()` reads at most 5 published posts, so limits above 5 never trigger, on both UIs (wpuf-pro#2020).

## Rules for agents

- Do check the limit server-side on every new submission path.
- Do not rely on the hidden form as the only check.

## Related

- ADR 0022, ADR 0030.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
