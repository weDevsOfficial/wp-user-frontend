---
id: wpuf-adr-0059
title: "A post submission stores only what the form's own fields offer"
status: "Accepted"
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
last_verified: 2026-12-10
---

# A post submission stores only what the form's own fields offer

Status: Accepted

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

## Settings that change it

- The form's fields and their taxonomy include / exclude settings, the publish-time option, the upload field's max size and extensions.

## Worked example

- A form with only title and content gets `category=5&tags=a,b&post_date=2001-01-01` added in dev tools: the post is saved with the default category, no tags and today's date.

## Edge cases

- A form saved before 5.0.0 with a category field keeps working; old posts keep their stored terms and dates.
- An admin editing through wp-admin is not affected (this is the frontend submit only).

## Why

- The form is the contract the site owner built; a request must not reach post data the owner did not put on the form.
