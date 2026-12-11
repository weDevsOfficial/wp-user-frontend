---
id: wpuf-adr-0058
title: "An image field picker lists only the user's own images and a reused image stays on its first post"
status: "Accepted"
version: 5.0.0
as_of: "free 0085f9bf"
scope: free
ui: new
areas: [forms, uploads, security, privacy]
related: [wpuf-adr-0011, wpuf-adr-0012, wpuf-adr-0057]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Frontend/Forms/Upload_Service.php
  - wp-user-frontend/includes/Platform/REST/Controllers/UploadsController.php
  - wp-user-frontend/includes/Traits/FieldableTrait.php
  - wp-user-frontend/includes/Frontend/Forms/Post_Form_Handler.php
  - wp-user-frontend/src/frontend/kit/fields/ImagePicker.jsx
  - wp-user-frontend/src/frontend/kit/fields/Upload.jsx
last_verified: 2026-12-10
---

# An image field picker lists only the user's own images and a reused image stays on its first post

Status: Accepted

## Summary

On the new UI an Image Upload field with "Allow choosing from the Media Library" offers a "Choose from your images" picker to logged-in users (wpuf-pro#1990). It lists only the user's own images: unattached ones and ones attached to the user's own posts. A chosen image that already sits on another of the user's posts is stored on the new post too but keeps its first post, and it is never deleted while another post still uses it. Classic sites keep the 4.x behaviour.

## Context

- Members asked to reuse a photo they uploaded before, for example the same logo on several listings, without uploading it again.
- WordPress's own media modal lists every user's uploads to anyone with `upload_files`, which would show one member another member's images.

## Rule

- **[Free] new UI.** The picker shows for an `image_upload` field with `media_library` `yes` and a logged-in user; no capability beyond being logged in (`Upload_Service::can_pick_media()`).
- **[Free] new UI.** `GET wpuf/v1/uploads/library?form_id=&field=&page=&search=` (permission: logged in) returns 24 images a page, newest first: attachments with an image mime type, `post_author` = the current user, and `post_parent` 0 or one of the user's own posts. The user id comes from the session, never from the request, and no role widens the list. A field without the option, or a field that is not on the form, answers 403 (`Upload_Service::library()`, `UploadsController`).
- **[Free] new UI.** On submit and on Save Draft, an image attached to another post is accepted only when the image and that post both belong to the current user and the post is not in the trash (`FieldableTrait::is_own_image_on_own_post()`); anything else is refused as before.
- **[Free] new UI.** A reused image is stored in the field and recorded as a pick (`_wpuf_picked_attachments`) but keeps its first post (`FieldableTrait::associate_unless_reused()`); removing it from a post, or deleting that post, never deletes a file another post picked (`FieldableTrait::picked_elsewhere()`, `Post_Form_Handler`).
- **[Free] new UI.** The picker caps the choice at the images the field still takes, disables images above the field's size limit and images already in the field, searches by title and loads the next page on scroll (`ImagePicker.jsx`).
- **[Free] classic UI.** No picker of this kind; `is_own_image_on_own_post()` returns false on classic sites.

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `media_library` | Form builder > Image Upload field > "Allow choosing from the Media Library" | off | Shows the picker to logged-in users. |

## Worked example

A subscriber posted "Shop A" with a logo. On the next post form they open "Choose from your images", see the logo and two loose uploads, and pick the logo. The new post stores the logo; the logo's attachment still belongs to "Shop A". Another subscriber opening the picker sees only their own images.

## Edge cases

- An editor or administrator sees only their own images in this picker too.
- A logged-out visitor never gets the picker; the REST route answers 401.
- An image on one of the user's posts that is in the trash is not listed and is refused on submit.

## Why

- Scoping by author on the server keeps one member's uploads private from another, whatever the role.
- Keeping the first parent means reusing an image never moves it away from the post that owns it.

## Consequences and risks

- Subscribers and contributors get the picker even without `upload_files`; it lists only what they uploaded.
- A user with thousands of images pages through them 24 at a time; search narrows by title.

## Recommendations

- None for 5.0.0.

## Known gaps

- Only images; files from a File Upload field cannot be reused.

## Rules for agents

- Do take the user from the session in any library query; never accept a user id from the request.
- Do keep `associate_unless_reused()` and the `picked_elsewhere()` guard on every path that attaches or deletes field images.
- Do not open WordPress's media modal on the frontend for this field.

## Related

- ADR 0011, ADR 0012, ADR 0057.

_Verified on 2026-12-10: PHPUnit `ImageMediaPickerTest`, e2e `formProgressTest.spec.ts` IPK0001, browser checks on wps-site (own images only for a subscriber with 65 images, lazy load 24 / 48 / 65, field limit, reuse keeps the first post, removed pick not deleted)._
