---
id: wpuf-adr-0056
title: "A form saved as a template is a private copy and new forms start from a copy of it"
status: "Accepted"
version: 5.0.0
as_of: "free 9653f9a8"
scope: free
ui: new
areas: [forms, templates, admin]
related: [wpuf-adr-0003, wpuf-adr-0011, wpuf-adr-0012]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Platform/Stores/FormStore.php
  - wp-user-frontend/includes/Platform/REST/Controllers/FormsController.php
  - wp-user-frontend/includes/Admin/Forms/Admin_Form.php
  - wp-user-frontend/src/admin/apps/forms-list/components/TemplatePicker.jsx
last_verified: 2026-12-09
---

# A form saved as a template is a private copy and new forms start from a copy of it

Status: Accepted

## Summary

On the new UI an admin can save any post or registration form as a template (row menu "Save as template"). The template is a copy of the form, stored as a `wpuf_form_template` post; the template picker shows it under "My Templates" for forms of the same type, and starting a form from it makes another copy. Nothing links the form, the template and the new forms after the copy.

## Context

- Sites build similar forms again and again; the built-in templates cover common cases only.
- A template must not change when its source form is edited, and a form made from it must not change when the template is deleted.

## Rule

- **[Free] new UI.** Saving copies the form into a `wpuf_form_template` post (status `publish`, title the form's or the given one): its fields, `wpuf_form_settings`, `notifications`, and `integrations` / `wpuf_form_version` when present; the source form type is stored in `_wpuf_template_form_type` (`free:includes/Platform/Stores/FormStore.php::save_as_template()`, `::copy_form()`; constants `FormStore::TEMPLATE_TYPE`, `::TEMPLATE_FORM_TYPE_KEY`).
- **[Free] new UI.** The post type is not public, has no admin UI and needs `wpuf_admin_role()` for every edit capability (`free:includes/Admin/Forms/Admin_Form.php::register_post_type()`).
- **[Free] new UI.** REST, on the base controller (ADR 0012): `POST wpuf/v1/admin/forms/{id}/template` (the update check of that form), `GET wpuf/v1/admin/forms/templates?type=` and `DELETE wpuf/v1/admin/forms/templates/{id}` (`Caps::MANAGE_FORMS`) (`free:includes/Platform/REST/Controllers/FormsController.php`).
- **[Free] new UI.** "Use template" sends `saved_<id>`; `create_from_template()` accepts it only when the template's stored form type matches the list it was started from, then `create_from_saved_template()` copies the template into a new form of that type, status `publish` (`FormsController::create_from_template()`, `FormStore::create_from_saved_template()`).
- **[Free] new UI.** Deleting a template deletes only the template post and its fields (`FormStore::delete_template()`); forms made from it stay.
- **[Free] classic UI.** No templates of this kind; the classic picker lists the built-in templates only.
- **[Free]** Uninstall removes `wpuf_form_template` posts with the other plugin post types (`free:uninstall.php`).

## Settings that change it

None.

## Worked example

An admin saves "Job application" as a template, then edits the form's fields. The template keeps the fields it had when saved. A new form started from "My Templates > Job application" gets those saved fields and settings, as a new published form; deleting the template later leaves that form as it is.

## Edge cases

- A registration form's template is listed only for registration forms, a post form's only for post forms; a `saved_<id>` from another type is refused.
- A template id that is not a `wpuf_form_template` post is refused by delete and create.
- Templates are site-wide: every user who may manage forms sees all of them.

## Why

- A full copy keeps each form independent, the same way Duplicate works, and reuses its copy code.
- A separate post type keeps templates out of form lists, counts and the frontend.

## Consequences and risks

- A template saved before a field type is removed still carries that field; the builder shows it like any stored field.
- Templates are not exported with Tools export.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do copy through `FormStore::copy_form()`; do not add a second copy routine.
- Do keep templates out of form queries: they are `wpuf_form_template`, never `wpuf_forms` or `wpuf_profile`.
- Do not link a form to its template; nothing may change a form when its template changes.

## Related

- ADR 0003, ADR 0011, ADR 0012.

_Verified against free `9653f9a8` (WP User Frontend 5.0.0 release candidate) on 2026-12-09: PHPUnit `FormStoreTest::test_a_form_saved_as_template_creates_forms_of_its_type_and_deletes_with_its_fields`, `FormsRestTest::test_save_as_template_list_create_and_delete`, browser check of Save as template, My Templates and delete._
