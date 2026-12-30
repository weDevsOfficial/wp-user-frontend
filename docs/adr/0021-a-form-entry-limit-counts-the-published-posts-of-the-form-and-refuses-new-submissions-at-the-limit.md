---
id: wpuf-adr-0021
title: "A form entry limit counts the form's published, pending, scheduled and private posts and refuses new submissions at the limit"
status: "Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes; amended 2026-12-09 for the week's changes; amended 2026-12-30 for the form schedule)"
version: 5.0.0
as_of: "free 6be7d1af"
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
last_verified: 2026-12-09
---

# A form entry limit counts the form's published, pending, scheduled and private posts and refuses new submissions at the limit

Status: Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes; amended 2026-12-09 for the week's changes; amended 2026-12-30 for the form schedule)

## Summary

When a post form has `limit_entries` on, a new submission is refused with `limit_message` once the number of posts the form created that are published, pending, scheduled or private reaches `limit_number`; edits are never counted or refused.

## Context

- Some sites accept a fixed number of entries per form (for example a contest).

## Rule

- **[Free] new UI.** For a new submission, including the first Submit of a saved draft, `submit_post()` compares `limit_number` with `wpuf_form_posts_count( $form_id )` and sends `limit_message` when the count has reached the limit (`free:includes/Frontend/Forms/Post_Form_Handler.php::submit_post()`, `free:includes/functions/posts.php::wpuf_form_posts_count()`).
- **[Free] new UI.** The React form shows the limit message instead of the form when the limit is reached (`free:includes/Frontend/Forms/Form_Schema.php`, `limit_entries` branch), and `schedule_form` closes the form outside its dates in the same place.
- **[Free]** A limit of 0 or empty means no limit.
- **[Free]** `wpuf_form_posts_count()` counts in the database (a `WP_Query` with `fields` = ids, read through `found_posts`) every `publish`, `pending`, `future` and `private` post of the form's post type (wpuf-pro#2020: a moderated form no longer collects more entries than its limit) with `_wpuf_form_id` = the form, with no cap; `wpuf_posts_submitted_by()` returns the same posts in full (`numberposts` = -1) (`free:includes/functions/posts.php::wpuf_posts_submitted_by()`).
- **[Free] classic UI.** The 4.x copy applies the same check (`free:includes/Legacy/Frontend/Frontend_Form_Ajax.php::submit_post()`).
- **[Free] Amended 2026-12-30, both UIs.** The form's schedule is checked on the server too: `wpuf_form_schedule_state()` (`free:includes/functions/forms.php`) refuses a new post before the start or after the end, in the site's time. An empty start or end sets no limit (wpuf-pro#2101).

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `limit_entries` | Post form > Settings > Submission Restriction | (off) | Turns the limit on. |
| `limit_number` | same | (none) | Maximum posts the form may create. |
| `limit_message` | same | (none) | Message shown when the limit is reached. |

## Worked example

- `limit_number` = 3. Two published posts and one pending post exist from the form. A fourth visitor submits and gets the limit message; nothing is saved.
- `limit_number` = 10. Ten published posts exist. An eleventh submission gets the limit message.

## Edge cases

- Pending, scheduled and private posts count (wpuf-pro#2020, 5.0.0); drafts and trashed posts do not, so trashing a post frees an entry.
- The limit is per form, not per user; per-user limits come from subscription packs (ADR 0030).

## Why

- A simple global cap without packs.

## Consequences and risks

- Trashing or unpublishing a post frees a slot.

## Recommendations

- None for 5.0.0.

## Known gaps

- Fixed before release (2026-12-07): the counter read at most 5 published posts, so limits above 5 never triggered, on both UIs (wpuf-pro#2020).

## Rules for agents

- Do check the limit server-side on every new submission path.
- Do not rely on the hidden form as the only check.

## Related

- ADR 0022, ADR 0030.

_Verified against free `6be7d1af` (WP User Frontend 5.0.0 release candidate with the pre-release fixes) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
