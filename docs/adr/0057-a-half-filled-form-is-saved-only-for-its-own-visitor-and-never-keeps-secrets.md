---
id: wpuf-adr-0057
title: "A half-filled form is saved only for its own visitor and never keeps secrets"
status: "Accepted (amended 2026-12-10, security pass; amended 2026-12-30 for the request limits and Repeat Fields)"
version: 5.0.0
as_of: "free (save progress, 2026-12-09)"
scope: free
ui: new
areas: [forms, registration, privacy, security]
related: [wpuf-adr-0011, wpuf-adr-0012, wpuf-adr-0022, wpuf-adr-0055]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Frontend/Forms/Progress_Service.php
  - wp-user-frontend/includes/Platform/Stores/PartialEntryStore.php
  - wp-user-frontend/includes/Platform/REST/Controllers/ProgressController.php
  - wp-user-frontend/includes/Platform/REST/Controllers/FormsController.php
  - wp-user-frontend/src/frontend/kit/form/progress.js
  - wp-user-frontend/src/admin/apps/form-builder/components/PartialEntries.jsx
last_verified: 2026-12-10
---

# A half-filled form is saved only for its own visitor and never keeps secrets

Status: Accepted (amended 2026-12-10, security pass; amended 2026-12-30 for the request limits and Repeat Fields)

## Summary

On the new UI a post or registration form with "Save progress" on keeps what the visitor typed when they leave before sending it, and fills it in again when they come back (wpuf-pro#2057). Only that visitor gets it back: a logged-in user by their id, a guest by a random cookie whose HMAC is stored. Passwords, captchas, signatures, terms, payment fields and anything that is not one of the form's fields are never stored. Sending the form, saving it as a draft, "Start over", the keep time or deleting the form removes it. Admins see the unfinished entries per form.

## Context

- Long and multistep forms, registrations above all, are often left half done; most registration visitors are guests.
- Unfinished entries hold personal data the visitor never sent, so who may read them and what is kept must be strict.

## Rule

- **[Free] new UI.** Two form settings: `save_progress` (toggle, off by default) and `save_progress_days` (1-90, default 7), on post forms and, through `wpuf_registration_form_builder_setting_advanced`, on Pro registration forms (`Progress_Service::setting_fields()`). Classic sites never save (`Progress_Service::enabled()` checks `Ui_Switch::is_classic_site()`).
- **[Free] new UI.** Saved only for a new post or a registration on an open form, never while editing a post or a profile (`Form_Schema::save_progress()`).
- **[Free] new UI.** Storage is the non-public `wpuf_partial` post type through `Stores::partials()` only: post_parent = form, post_author = user (0 for a guest), values, step and expiry in meta; it is deleted with its user (`PartialEntryStore`).
- **[Free] new UI.** A guest is known by the `wpuf_progress` cookie (32 random characters, httponly, SameSite=Lax); the database holds only `hash_hmac( sha256, token|form_id, wp_salt )`, so a token never matches another form and is never stored itself (`Progress_Service::guest_token()`).
- **[Free] new UI.** Kept: the form's own fields by name, except `password`, the captchas, `signature_field`, `toc`, `price` / `price_field` / `pricing_*` / `cart_total`, `qr_code`, hidden fields and blocks; strings through `wp_kses_post` (20,000 characters each), 64 KB in all; upload fields as attachment ids, handed back only for the visitor's own files (`Progress_Service::sanitize()`, `::restorable()`).
- **[Free] new UI.** REST `GET` / `PUT` / `DELETE wpuf/v1/forms/{id}/progress`: open to guests, gated by the setting, the form's progress nonce and a rate limit of 40 a minute per visitor; it only ever reads or writes the caller's own entry (`ProgressController`). The values never go into the page markup, which a page cache may keep; the app fetches them (`Cache-Control: no-store, private`).
- **[Free] new UI.** Only a real change is saved: typing saves three seconds after it stops, a step change at once; opening a restored form saves nothing (`useSaveProgress`, `startStep`). Restored files are both shown and put back into the field's value, so they are saved again and sent with the form (`withProgress()`).
- **[Free] new UI.** Cleared on `wpuf_add_post_after_insert`, `wpuf_draft_post_after_insert`, `wpuf_after_register` (priority 20, the guest entry too when the new user is already logged in), "Start over", the daily `wpuf_progress_cleanup` cron and deleting the form. Uninstall with "delete forms" on deletes every partial entry too (`uninstall.php::delete_forms()`).
- **[Free] new UI.** The builder's Partial entries tab uses the Submissions table: All / Users / Guests tabs with counts, a search over the user's name, login and e-mail and the typed values (never field names or the token), and a row Actions menu (View values, Delete) (`PartialEntries.jsx`, `PartialEntryStore::for_form()`).
- **[Free] new UI.** `GET admin/forms/{id}/partial-entries` (`visitor` all|user|guest, `search`) and `DELETE admin/forms/{id}/partial-entries/{entry}` need `Caps::MANAGE_FORMS` and the form's edit / delete capability; values are returned as text with their labels; an entry of another form is refused (`FormsController`).
- **[Free] Amended 2026-12-10.** Saving and restoring follow who may fill the form in: on a post form a guest only when the form allows guest posting (`post_permission = guest_post`, else 401), a member only in the form's roles when it is role based (else 403) (`Progress_Service::can_access()`). New guest entries are capped per address: `Rate_Limit::GUEST_LIMITS['progress']` 5 a minute, 20 an hour (429).
- **[Free] Amended 2026-12-30, new UI.** Saving and clearing share 40 requests a minute (key `progress`), reading has its own 40 (key `progress_read`), so a form still opens with what was saved (`ProgressController::over_limit()`). A save refused with 429 goes again after 20 seconds with what is in the form then, three times at most for one change (the next change starts at zero again), and never after the form was sent or closed (`useSaveProgress`) (wpuf-pro#2104).
- **[Free] Amended 2026-12-30, new UI.** The entries of a Repeat Field are kept whole: text, choices, ticked lists and a phone with its country. `withProgress()` reads `inner_fields` as columns only for `column_field`; `Progress_Service::clean_value()` keeps three levels (wpuf-pro#2103).

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `save_progress` | Form builder > Settings (post forms: General; registration forms: Advanced > Save Progress) | off | Save and restore half-filled forms. |
| `save_progress_days` | Same, shown while it is on | 7 | Days an unfinished form is kept (1-90). |

## Worked example

A guest fills in First Name and Password on a registration form and closes the tab. Back the next day in the same browser, the form shows "We filled in what you typed last time" with First Name filled and Password empty. Another visitor on the same page sees an empty form. Registering removes the saved entry.

## Edge cases

- A field removed from the form after the save is dropped on restore.
- An uploaded file restored into a field comes back as a pick: removing it only takes it out of the field.
- A guest who clears cookies loses the link to their entry; it expires with the keep time.

## Why

- Server-side storage works across reloads and devices for users and survives a closed browser for guests, unlike browser storage, and lets admins follow up.
- The HMAC-only token and the field allowlist keep a stolen database or a crafted request from exposing anything the visitor did not type into this form.

## Consequences and risks

- Unfinished personal data sits on the site until it is sent, cleared or expires; the keep time bounds it.
- A shared computer's next visitor in the same browser sees the previous guest's progress until it is sent or "Start over" is used.

## Recommendations

- None for 5.0.0.

## Known gaps

- Partial entries are not part of WordPress's personal data export and erase tools.

## Rules for agents

- Do read and write entries only through `Stores::partials()` and `Progress_Service`.
- Do add a template to `Progress_Service::SKIP` (and `progress.js` SKIP) when a new field type holds a secret, consent or payment data.
- Do not put saved values into the page or the schema markup.
- Do not read a Repeat Field's `inner_fields` as columns: it is a list, and the entries are in the field's own value.

## Related

- ADR 0011, ADR 0012, ADR 0022, ADR 0055.

_Verified on 2026-12-09: PHPUnit `SaveProgressTest`, e2e `formProgressTest.spec.ts` (SPR0001-SPR0003), browser checks of a guest registration and a logged-in post form on wpuf._
