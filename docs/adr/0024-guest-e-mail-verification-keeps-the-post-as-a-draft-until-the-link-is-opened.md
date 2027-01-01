---
id: wpuf-adr-0024
title: "Guest e-mail verification keeps the post as a draft until the link is opened"
status: "Accepted (retroactive: documents existing code; amended 2026-12-09 for the week's changes; amended 2026-12-18 for security pass 3)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [guest-posting, verification, email]
related: [wpuf-adr-0023, wpuf-adr-0032]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Frontend/Forms/Post_Form_Handler.php
  - wp-user-frontend/includes/Frontend/Frontend_Form.php
  - wp-user-frontend/includes/functions/posts.php
last_verified: 2026-12-24
---

# Guest e-mail verification keeps the post as a draft until the link is opened

Status: Accepted (retroactive: documents existing code; amended 2026-12-09 for the week's changes; amended 2026-12-18 for security pass 3)

## Summary

On a guest form with `guest_email_verify` on, a logged-out visitor's post is saved as `draft` (or the draft status for charged forms), marked as waiting for verification, and a mail with a one-time link is sent; opening the link publishes the post with the form status.

## Context

- Guest posts invite spam; verification proves the e-mail is real.

## Rule

- **[Free] new UI.** With a guest form, `guest_email_verify` on and no login, the new post status is `draft`, or `wpuf_get_draft_post_status()` when the form charges (`free:includes/Frontend/Forms/Post_Form_Handler.php::submit_post()`, `free:includes/functions/posts.php::wpuf_get_draft_post_status()`).
- **[Free] new UI.** `send_mail_for_guest()` stores the verify marker, creates a token with `Frontend_Form::create_guest_verify_token()` and sends `wpuf_send_mail_to_guest()`; the response shows "Thank you for posting on our site. We have sent you an confirmation email. Please check your inbox!" (`free:includes/Frontend/Forms/Post_Form_Handler.php::send_mail_for_guest()`).
- **[Free]** The link is checked against the marker and the token by `Frontend_Form` before the post status changes (`free:includes/Frontend/Frontend_Form.php`).
- **[Free] new UI.** The admin's new-post mail goes out only when the guest opens the verification link (`free:includes/Frontend/Frontend_Form.php::send_mail_to_admin_after_guest_mail_verified()`), not at submit (`free:includes/Frontend/Forms/Post_Form_Handler.php::submit_post()`).
- **[Free] classic UI.** Same flow in the 4.x copy (`free:includes/Legacy/Frontend/Frontend_Form_Ajax.php::send_mail_for_guest()`).
- **[Free] Amended 2026-12-18, both UIs.** When the verified post still waits for a payment the form's own charging does not cover (filter `wpuf_guest_post_awaits_payment`, answered by an add-on's pricing fields), the link sends the guest to the payment page and the post is not published; the link stays usable until the post is paid (`free:includes/Frontend/Frontend_Form.php::publish_guest_post()`, `free:includes/Legacy/Frontend/Frontend_Form.php::publish_guest_post()`).

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `guest_email_verify` | Post form > Settings > Submission Restriction | (off) | Hold guest posts until the e-mail link is opened. |

## Worked example

- A guest submits on a verifying form. The post is a draft and the guest sees the confirmation message. The guest opens the link in the mail: the post gets the form `post_status` (for example `publish`).

## Edge cases

- A logged-in user is never asked to verify.
- On a charged form the link leads on to payment.

## Why

- Stop throwaway e-mails from publishing content.

## Consequences and risks

- Unverified drafts stay until an admin removes them.

## Recommendations

- None for 5.0.0.

## Known gaps

- No automatic clean-up of unverified drafts.
- Classic UI: the admin gets the new-post mail at submit and again after verification (4.x behaviour, not changed).

## Rules for agents

- Do tie verification to the stored marker and token.
- Do not publish a guest post from a link without the token check.

## Related

- ADR 0023, ADR 0032.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
