---
id: wpuf-adr-0023
title: "Guests may post only on guest forms and get an account when the form asks for their details"
status: "Accepted (amended 2026-12-10, security pass; amended 2026-12-18 for security pass 3)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [guest-posting, post-submission, users]
related: [wpuf-adr-0024, wpuf-adr-0031]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Frontend/Forms/Post_Form_Handler.php
  - wp-user-frontend/includes/Admin/Forms/Form.php
last_verified: 2026-12-24
---

# Guests may post only on guest forms and get an account when the form asks for their details

Status: Accepted (amended 2026-12-10, security pass; amended 2026-12-18 for security pass 3)

## Summary

A logged-out visitor can submit only to a form with `post_permission` = `guest_post`; when the form has `guest_details` on, WPUF creates a user from the guest name and e-mail and makes them the author, otherwise the post belongs to the default post owner.

## Context

- Guest forms collect content from visitors without an account.

## Rule

- **[Free] new UI.** Without a login, a new submission is refused unless the form is a guest form; an edit always needs a login (`free:includes/Frontend/Forms/Post_Form_Handler.php::submit_post()`).
- **[Free] new UI.** `wpuf_get_post_user()` (`free:includes/Frontend/Forms/Post_Form_Handler.php::wpuf_get_post_user()`): with `guest_details` on, the e-mail must be valid; an existing account with that e-mail is told to log in; otherwise a user is created with a generated password, the WordPress new-user mails are sent and `display_name` is the guest name. With `guest_details` off the author is `wpuf_frontend_posting[default_post_owner]` (default user 1).
- **[Free] new UI.** `role_base` forms refuse logged-in users without one of the form's `roles`.
- **[Free]** The gate `Form::is_submission_open()` lets a guest post on a guest form with no charge, or with pay per post; a force-pack guest form refuses guests (`free:includes/Admin/Forms/Form.php::is_submission_open()`).
- **[Free] classic UI.** Same rules in the 4.x copy (`free:includes/Legacy/Frontend/Frontend_Form_Ajax.php::wpuf_get_post_user()`).
- **[Free] Amended 2026-12-10.** A guest's new post is validated (required fields, formats) before `wpuf_get_post_user()` creates the guest account, in both UIs; a refused submission makes no user and sends no welcome mail.
- **[Free] Amended 2026-12-18, new UI.** On a multisite network a logged-in user who is not a member of the site counts as a visitor: only a guest form takes their post (`free:includes/Frontend/Frontend_Form.php::may_post()`, `free:includes/Platform/REST/Controllers/FormsPublicController.php::can_read()`).

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `post_permission` | Post form > Settings > Submission Restriction | (none) | `guest_post` allows guests; `role_base` limits to `roles`. |
| `guest_details` | same | (off) | Ask name and e-mail and create a user. |
| `wpuf_frontend_posting[default_post_owner]` | Settings > Frontend Posting | `1` | Author of guest posts without details. |

## Worked example

- A guest submits with e-mail `new@example.com` on a form with `guest_details` on. WPUF creates user `new`, sends the WordPress new-user mails and saves the post with that user as author.

## Edge cases

- A guest who gives an e-mail that already has an account must log in.
- User creation fires `register_post` and, with Theme My Login, `tml_new_user_registered`.

## Why

- Guests get credit for their posts without a separate sign-up.

## Consequences and risks

- Guest forms can create accounts even when "Anyone can register" is off.

## Recommendations

- None for 5.0.0.

## Known gaps

- Classic UI: the multisite membership check of 2026-12-18 is not in the 4.x copy.

## Rules for agents

- Do keep the logged-out checks server-side.
- Do not let a guest edit a post.

## Related

- ADR 0024, ADR 0031.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
