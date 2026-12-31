---
id: wpuf-adr-0059
title: "A post submission stores only what the form's own fields offer"
status: "Accepted (amended 2026-12-18 for security pass 3; amended 2026-12-22 for wpuf-pro#2080; amended 2026-12-30 for what an edit keeps, options and Repeat Fields; amended 2026-12-30 for hidden and locked fields; amended 2026-12-31 for directory blocks)"
version: 5.0.0
as_of: "free 08e2c66f"
scope: free
ui: both
areas: [forms, submissions, uploads, security]
related: [wpuf-adr-0021, wpuf-adr-0022, wpuf-adr-0023, wpuf-adr-0058]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Frontend/Forms/Post_Form_Handler.php
  - wp-user-frontend/includes/Frontend/Forms/Submission_Validator.php
  - wp-user-frontend/includes/Frontend/Forms/Submission_Service.php
  - wp-user-frontend/includes/Frontend/Forms/Upload_Service.php
  - wp-user-frontend/includes/Legacy/Frontend/Frontend_Form_Ajax.php
  - wp-user-frontend/includes/Legacy/Frontend/Upload_Ajax.php
  - wp-user-frontend/includes/functions/shortcodes.php
  - wp-user-frontend/includes/functions/posts.php
  - wp-user-frontend/includes/functions/users.php
  - wp-user-frontend/includes/Traits/FieldableTrait.php
  - wp-user-frontend/includes/functions/forms.php
last_verified: 2026-12-31
---

# A post submission stores only what the form's own fields offer

Status: Accepted (amended 2026-12-18 for security pass 3; amended 2026-12-22 for wpuf-pro#2080; amended 2026-12-30 for what an edit keeps, options and Repeat Fields; amended 2026-12-30 for hidden and locked fields; amended 2026-12-31 for directory blocks)

## Summary

A frontend post submission takes post data only through the fields the form has, with the values those fields offer; anything else in the request is ignored, an edit never changes what the form does not show, and uploads go only to a published form within the field's limits.

## Context

- Before 5.0.0 the submit handler read `category`, `tags`, `post_date`, `comment_status` and `wpuf_form_status` straight from the request, so a crafted request could file a post in a hidden category, create tags, back-date it, reopen comments or replay the new-post mails on an edit. Found in the security pass of 2026-12-10 (wpuf-pro#2059).

## Rule

- **[Free]** Category and tags are stored only when the form has a `category` / `tags` field (`Post_Form_Handler::has_post_field()`, also for Save Draft in `Submission_Service`).
- **[Free]** A taxonomy field that offers a list (select, multiselect, checkbox, radio) accepts only term ids it offers: its include / exclude settings and `wpuf_taxonomy_checklist_args` (`Submission_Validator::offers_terms()`); `-1` means none chosen. A text taxonomy field keeps its free entry.
- **[Free]** The publish date comes only from the form's field with `is_publish_time = yes`, as a string (`publish_time_value()`); an array value is ignored, not a fatal error.
- **[Free]** An edit keeps the post's `post_date` and `comment_status`. `wpuf_form_status=new` makes a request a new submission only with no post id, or for the current user's own unsubmitted draft.
- **[Free]** A guest's new post is validated before the guest account is made (ADR 0023).
- **[Free]** Uploads: the form must be a published `wpuf_forms` / `wpuf_profile` post (or one the user may edit); signed-in users at most 60 a minute (`Upload_Service::can_upload()`, `UploadsController`, `Upload_Handler`). The field's size and file type limits apply on the server in both UIs (`check_field_limits()`, filter `wpuf_upload_field_limits`); Insert Photo takes images only.
- **[Free] classic UI.** `Frontend_Form_Ajax` and `Upload_Ajax` carry the same checks, marked "Changed in develop's copy".
- **[Free] Amended 2026-12-18, both UIs.** Reserved meta keys: a post form field never writes a post meta key that `wpuf_is_reserved_post_meta_key()` reserves (`_wp_*`, `_edit_*`, `_wpuf_*`, `_thumbnail_id`, `_encloseme`, `_pingme`; filter of the same name), checked in `FieldableTrait::update_post_meta()` (`free:includes/functions/posts.php::wpuf_is_reserved_post_meta_key()`). `wpuf_is_reserved_user_meta_key()` reserves the role and level keys, login sessions, application passwords and the WPUF account state for profile and registration forms of an add-on (filter of the same name, `free:includes/functions/users.php::wpuf_is_reserved_user_meta_key()`).
- **[Free] Amended 2026-12-27, both UIs.** Terms: a post is filed only under terms the field offers or the post already has (`Submission_Validator::may_store_terms()`), on submit, draft and in `set_custom_taxonomy()`; a name sent as text counts only for a Text type field. Category and Tags are read only from a field the user is shown and may change (`wpuf_shown_form_fields()`: the field's and its column's visibility; `wpuf_submitted_category_ids()`); a hidden or read-only Category field leaves the post's categories as they are. Uploads: a role based form takes files from its roles, from users who may edit others' posts and from the author of a post the form made (`Upload_Service::can_upload()`, `SubmissionStore::user_has_entry()`; the classic `Upload_Ajax` calls the same method).
- **[Free] Amended 2026-12-18, both UIs.** Title, content and excerpt are written only when the form has that field (`wpuf_form_field_names()`, fields inside columns and repeat fields included): on an edit another column keeps its stored text, on a new post it stays empty. Save Draft follows the same rule and keeps the post type of an existing post (ADR 0022). A save that WordPress refuses answers an error instead of going on without a post.
- **[Free] Amended 2026-12-18.** `Submission_Validator` checks the shape of the request first (`wpuf_files` is a list of ids per field; a website address is at most 100 characters), takes one value for radio and dropdown fields, and lets a field with conditional logic be left empty while a value it posts is still checked against the field's options. Stored values keep their shape in both UIs: an address keeps its six parts, a map keeps `address`, `lat` and `lng` as text, a date is one text value (`FieldableTrait::prepare_meta_fields()`).
- **[Free] Amended 2026-12-18, both UIs.** A `.jfif` upload is accepted only when its content is a real JPEG (`Upload_Handler::resolve_jfif_filetype()`).
- **[Free] Amended 2026-12-22, both UIs.** Shortcodes are removed from submitted text, block markup included (`free:includes/functions/shortcodes.php::wpuf_strip_shortcodes_fully()`): square brackets in block attribute texts are stored as HTML entities, a `[` still open where a block comment starts is escaped, and WPUF's own shortcodes are removed also when the request did not register them (admin-ajax). Submit and Save Draft share the helper (wpuf-pro#2080).
- **[Free] Amended 2026-12-31, both UIs.** Directory blocks (`wpuf-ud/*`) in submitted text are turned into plain comments, as directory shortcodes are removed: they list members (`free:includes/functions/shortcodes.php::wpuf_disable_directory_blocks()`, wpuf-pro#2111). Whoever may edit the posts of others (`edit_others_posts`) keeps them. Other blocks stay.
- **[Free] Amended 2026-12-30, both UIs.** An edit changes only what the member could see and change. A term the form no longer offers stays on the post (`Submission_Validator::with_kept_terms()`), a list emptied on purpose clears the terms, and in the classic design a title, content or excerpt the form has no field for keeps its text (wpuf-pro#2102).
- **[Free] Amended 2026-12-30, both UIs.** A picked term is stored by its id, for every type of the taxonomy field, so "Cafe" and "Café" stay two terms. Text and Ajax fields match the post's own terms first, then the exact name, then a similar one (wpuf-pro#2101).
- **[Free] Amended 2026-12-30, both UIs.** A choice counts as an option without its outer spaces, as 4.x stored them. A field that the condition of its column or step may hide can be left out, but what it posts has to be one of its options; the fields of a column hidden from the user are not saved (wpuf-pro#2101).
- **[Free] Amended 2026-12-30, both UIs.** A required field inside a Repeat Field is checked in every entry (`Submission_Validator::check_rows()`, in the browser `rowError()`). Only "required" is checked, so an entry with an option removed later can still be saved. Not required: a field with a condition, read-only, hidden from the role, uploads, address, map and signature (wpuf-pro#2103).
- **[Free] Amended 2026-12-30, both UIs.** Hidden Field: with `fixed_value` on, the form builder's value is saved whatever the request sends (`FieldableTrait::prepare_meta_fields()`). New fields have it on. A field saved before the setting existed does not have the key and keeps taking its value from the page, because sites fill it with their own scripts; the React form reads the input when it submits (`hiddenInputs()` in `src/frontend/kit/form/formData.js`) (decision of 2026-12-30, wp-user-frontend#1993).
- **[Free] Amended 2026-12-30, both UIs.** An add-on can lock fields of the post being edited: every path that draws or saves an edit asks `wpuf_edit_form_fields()` (filter of the same name). A field with `read_only` keeps its stored value; one with `locked` keeps it in the wp-admin meta box too (`free:includes/functions/forms.php::wpuf_edit_form_fields()`).

## Settings that change it

- The form's fields and their taxonomy include / exclude settings, the publish-time option, the upload field's max size and extensions.

## Worked example

- A form with only title and content gets `category=5&tags=a,b&post_date=2001-01-01` added in dev tools: the post is saved with the default category, no tags and today's date.

## Edge cases

- A form saved before 5.0.0 with a category field keeps working; old posts keep their stored terms and dates.
- An admin editing through wp-admin is not affected (this is the frontend submit only).
- Normal text with square brackets, such as `[sic]`, is stored as typed; a post made in the block editor keeps its layout when edited through the form.
- Do not add `fixed_value` to stored hidden fields in an upgrade: the missing key is what keeps older forms working.

## Why

- The form is the contract the site owner built; a request must not reach post data the owner did not put on the form.
