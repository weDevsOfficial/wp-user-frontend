---
id: wpuf-ref-post-forms-and-submission
title: "Post forms, submission, guests, edit and delete"
status: Accepted
version: 5.0.0
as_of: "free 6be7d1af"
scope: free
ui: both
areas: [post-submission, guest-posting]
related: [wpuf-adr-0018, wpuf-adr-0019, wpuf-adr-0020, wpuf-adr-0021, wpuf-adr-0022, wpuf-adr-0023, wpuf-adr-0024]
code_paths:
  - wp-user-frontend/includes/Frontend/Forms/ includes/Admin/Forms/Form.php includes/functions/posts.php includes/Frontend/Dashboard/ includes/Legacy/Frontend/Frontend_Form_Ajax.php
last_verified: 2026-12-09
---

# Post forms, submission, guests, edit and delete

## 1. Purpose and ownership
**[Free]** Takes a post from a frontend form and saves it with the form's rules: permission, guest handling, verification, limits, payments, status, taxonomies, meta, notifications and redirects.

## 2. Entry points and bootstrap
- New UI: `forms/{id}/submissions` and `forms/{id}/drafts` routes call `Submission_Service::submit()` / `::draft()`, which run `free:includes/Frontend/Forms/Post_Form_Handler.php::submit_post()` inside `Submission_Context`.
- Classic UI: admin-ajax `wpuf_submit_post` runs `free:includes/Legacy/Frontend/Frontend_Form_Ajax.php::submit_post()`.

## 3. Key classes
`Post_Form_Handler` (`::submit_post()`, `::wpuf_get_post_user()`, `::send_mail_for_guest()`, `::wpuf_user_subscription_pack()`, `::prepare_mail_body()`), `Admin\Forms\Form` (`free:includes/Admin/Forms/Form.php::is_submission_open()`), `Submission_Validator`, `Upload_Service`, `Dashboard_Service` (`free:includes/Frontend/Dashboard/Dashboard_Service.php::delete_post()`).

## 4. Execution flow
```mermaid
sequenceDiagram
    participant V as Visitor or member
    participant R as REST forms/{id}/submissions
    participant H as Post_Form_Handler
    participant G as Form is_submission_open
    participant WP as wp_insert_post
    V->>R: submit
    R->>H: run inside Submission_Context
    H->>H: nonce, real wpuf_forms id, protected shortcodes, attachment deletes
    H->>H: login rules (edit needs login, guest only on guest forms)
    H->>G: gate for new submissions (pack, pay per post, fallback)
    H->>H: entry limit, captcha
    H->>WP: insert or update with post_status or edit_post_status
    H->>H: meta, form id, clear draft flag, pack and expiry data, featured, taxonomies
    H-->>V: redirect, message, or payment page
```
In text: the handler checks the request, the login rules and, for new submissions, the gate, the entry limit and the captcha; then saves the post and its data and answers with a redirect, a message or the payment page (ADR 0018 to ADR 0024, ADR 0031, ADR 0032).

## 5. Hooks
Fired (new and classic): `wpuf_can_post` (free hooks it at priority 20, ADR 0046), `wpuf_addpost_notice`, `wpuf_add_post_validate`, `wpuf_update_post_validate`, `wpuf_add_post_args`, `wpuf_update_post_args`, `wpuf_post_created_<post_type>`, `wpuf_add_post_after_insert`, `wpuf_edit_post_after_update`, `wpuf_add_post_redirect`, `wpuf_edit_post_redirect`, `wpuf_after_post_submit_expiration_settings`, `wpuf_delete_post_redirect`, `wpuf_draft_post_after_insert`. `wpuf_add_post_after_insert` fires after every successful save: new posts, edits and guest posts waiting for verification; listeners that must act once use the quota flag or check for an edit.

## 6. Data storage
Posts and their meta; see [data-stores-and-database.md](data-stores-and-database.md).

## 7. REST and AJAX endpoints
`forms/{id}/submissions`, `forms/{id}/submissions/{post_id}`, `forms/{id}/drafts`, `forms/{id}/embed`, uploads.

## 8. Permissions
Nonce `wpuf_form_add`; form rules (`post_permission`, `roles`); `wpuf_user_can_edit_post()` for edits (ADR 0019); post author or `delete_post` for deletes (ADR 0020).

## 9. Classic UI
Same rules in the 4.x copy; since the pre-release fixes the classic Delete link re-checks `enable_post_del` too (ADR 0020).

## 10. Dependencies
Subscriptions and payments ([subscriptions-payments-and-transactions.md](subscriptions-payments-and-transactions.md)); Events Calendar handling for event post types.

## 11. Extension points
The hooks above; field contract; form templates.

## Known gaps
- Fixed before release (2026-12-07): entry limit count capped at 5 (ADR 0021, wpuf-pro#2020); Save Draft used a pack post (ADR 0022, wpuf-pro#2021); classic Delete link ignored the delete setting (ADR 0020, wpuf-pro#2028).
- Decided before release: pending, scheduled and private posts count toward the entry limit (ADR 0021); a form with payments off never uses pack posts (ADR 0030).
- Guest submissions are rate limited per address on the new UI (5 a minute, 30 an hour, HTTP 429); the classic UI is not (ADR 0012).

_Verified against free `6be7d1af` on 2026-12-07; checks are listed in [verification-5.0.0.md](verification-5.0.0.md)._
