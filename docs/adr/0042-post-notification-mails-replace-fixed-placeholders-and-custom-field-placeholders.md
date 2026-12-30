---
id: wpuf-adr-0042
title: "Post notification mails replace fixed placeholders and custom field placeholders"
status: "Accepted (retroactive: documents existing code; amended 2026-12-09 for the dynamic values dropdown; amended 2026-12-29 for placeholders filled in once)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [notifications, email]
related: [wpuf-adr-0018]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Frontend/Forms/Post_Form_Handler.php
  - wp-user-frontend/includes/functions/
last_verified: 2026-12-09
---

# Post notification mails replace fixed placeholders and custom field placeholders

Status: Accepted (retroactive: documents existing code; amended 2026-12-09 for the dynamic values dropdown; amended 2026-12-29 for placeholders filled in once)

## Summary

New-post and edit-post notification mails of a form are sent only when enabled, and their subject and body replace `{post_title}`, `{post_content}`, `{post_excerpt}`, `{tags}`, `{category}`, `{author}`, `{author_email}`, `{author_bio}`, `{sitename}`, `{siteurl}`, `{permalink}`, `{editlink}`, `{product_cat}` (with WooCommerce), `{dashboard_link}`, `{taxonomy_<slug>}`, `{author_meta_<key>}` (allowed keys only), `{custom_<meta_key>}`, and any placeholder added through `wpuf_notification_placeholders`.

## Context

- Admins want a mail when members post, with the content in it.

## Rule

- **[Free] new UI.** `get_notification_settings( $type )` reads the form notification as the new nested array (`enabled`, `to`, `subject`, `body`), the 4.x flat flag, or, for edits, the oldest separate fields (`free:includes/Frontend/Forms/Post_Form_Handler.php::get_notification_settings()`).
- **[Free] new UI.** `prepare_mail_body()` collects the values of the placeholders in the admin's text (fixed ones, `wpuf_notification_placeholder_values()`, each `{custom_<key>}` once), turns line breaks into `<br />` and fills them all in with one `strtr()`. `{custom_<key>}` is the post meta value (several values joined, attachment ids turned into URLs) (`::prepare_mail_body()`).
- **[Free] classic UI.** The 4.x copy has the same placeholder set (`free:includes/Legacy/Frontend/Frontend_Form_Ajax.php::prepare_mail_body()`).
- **[Free] new UI, admin.** The placeholders are offered, not typed from memory: under a notification body one "Insert dynamic value" dropdown lists the form's placeholders (pattern placeholders such as `{custom_<key>}` with their example as a hint) and inserts the pick at the cursor of the To, Subject or message field the admin was in, else at the end of the message (`free:src/admin/shared/ui/MergeTagMenu.jsx::MergeTagMenu()`, read from the setting's `long_help` by `::parseMergeTags()`). The settings mail bodies and the pack expiration message use the same dropdown. It only edits the text; what a placeholder becomes is unchanged.
- **[Free and Pro, both UIs]** Added 2026-12-29 (wpuf-pro#2092): a mail is filled in once, from the admin's text. A placeholder a visitor typed into a title, content, excerpt, name or custom field stays text. Pro's registration mails (`pro:includes/Frontend/Profile_Form.php::prepare_meta_key()`, classic copy too) and the "post approved" mail work the same way, as do the user tags in menu titles (`pro:includes/Menu_Restriction.php::user_titles()`). A menu may show a title a member or guest wrote, so first name, last name and nickname are cut at 250 characters there. In the copy of a classic menu that WordPress stores for a block theme they are blank.
- **[Free]** `wpuf_notification_placeholder_values()` adds `{dashboard_link}` (the account page), `{taxonomy_<slug>}` (term names), `{author_meta_<key>}` (only keys `wpuf_author_meta_placeholder_allowed()` allows) and the filter `wpuf_notification_placeholders` (`free:includes/functions/posts.php::wpuf_notification_placeholder_values()`). The filter gets the text as the admin wrote it.

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `notification[new]`, `notification[edit]` | Post form > Notification | (form template) | Enable and write the new-post and edit-post mails. |

## Worked example

- Body `New post {post_title} by {author}: {permalink}` becomes `New post Hello by Jane: <a href="https://example.com/hello/">https://example.com/hello/</a>`.

## Edge cases

- `{author_bio}` shows "not available" when the bio is empty.
- An unknown placeholder stays as typed.

## Why

- Readable admin mails without code.

## Consequences and risks

- Placeholder names are a public contract.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do add new placeholders in `wpuf_notification_placeholder_values()`.
- Do not fill a text in steps or read filled-in text for placeholders: collect the values from the admin's text, then one `strtr()`.
- Do not rename an existing placeholder.

## Related

- ADR 0018.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
