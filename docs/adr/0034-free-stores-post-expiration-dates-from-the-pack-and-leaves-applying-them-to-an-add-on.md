---
id: wpuf-adr-0034
title: "Free stores post expiration dates from the pack and leaves applying them to an add-on"
status: "Accepted (retroactive: documents existing code; amended 2026-12-18 for security pass 3; amended 2026-12-30 for packs that do not end)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [subscriptions, post-expiration]
related: [wpuf-adr-0030, wpuf-adr-0033]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Frontend/Forms/Post_Form_Handler.php
  - wp-user-frontend/includes/Installer.php
last_verified: 2026-12-30
---

# Free stores post expiration dates from the pack and leaves applying them to an add-on

Status: Accepted (retroactive: documents existing code; amended 2026-12-18 for security pass 3; amended 2026-12-30 for packs that do not end)

## Summary

When the member's valid pack has post expiration on, free writes the post's expiration date, expired status and optional message as post meta at submit time, fires `wpuf_after_post_submit_expiration_settings`, and schedules the daily `wpuf_remove_expired_post_hook`; free itself has no listener that changes expired posts.

## Context

- Packs can make posts expire after a period.

## Rule

- **[Free]** `wpuf_user_subscription_pack()` writes the expiration date (`+_post_expiration_time` from now), the expired status and, with the mail option on, the message, when the user pack has `_enable_post_expiration` and is not expired (`free:includes/Frontend/Forms/Post_Form_Handler.php::wpuf_user_subscription_pack()`).
- **[Free]** It then fires `wpuf_after_post_submit_expiration_settings` with the form settings, post id and user pack, so an add-on can write form-driven expiration data.
- **[Free]** The installer schedules `wpuf_remove_expired_post_hook` daily (`free:includes/Installer.php`); free registers no callback on it. An add-on may process expired posts on this hook.
- **[Free] Amended 2026-12-18, both UIs.** The expiration date is written once, when the post is made: an edit of a post that already has the date does not move it (`free:includes/Frontend/Forms/Post_Form_Handler.php::wpuf_user_subscription_pack()`, `free:includes/Legacy/Frontend/Frontend_Form_Ajax.php::wpuf_user_subscription_pack()`).
- **[Free] Amended 2026-12-30, new UI.** A pack that does not end (unlimited or recurring) sets the expiration too, but only on a post's first submission, a finished draft included: a post that is online never starts to expire because of an edit. A pack with an end date counts while it is valid (`free:includes/Frontend/Forms/Post_Form_Handler.php::pack_sets_expiration()`). `wpuf_after_post_submit_expiration_settings` passes a fourth argument, `$is_new`. The classic UI stays as in 4.x (decision of 2026-12-30, wp-user-frontend#1993).

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| Pack `_enable_post_expiration`, `_post_expiration_time`, `_expired_post_status` | Subscriptions > pack > Advanced | (off) | Expiration data stored on each new post. |

## Worked example

- Free alone: a member on a pack with 30-day expiration submits a post; the post carries its expiration meta, but nothing changes it after 30 days unless an add-on listens.

## Edge cases

- The expiration date is written as `Y-m-d` in GMT.
- A post published before 5.0.0 under an unlimited or recurring pack has no expiration date and gets none when it is edited.

## Why

- Keep the data contract in free and the processing where the feature is sold.

## Consequences and risks

- Free-only sites store dates that nothing acts on.

## Recommendations

- None for 5.0.0.

## Known gaps

- Free has no processor for expired posts.

## Rules for agents

- Do keep the hook and the meta names stable.
- Do not assume free changes post status on expiry.

## Related

- ADR 0030, ADR 0033.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
