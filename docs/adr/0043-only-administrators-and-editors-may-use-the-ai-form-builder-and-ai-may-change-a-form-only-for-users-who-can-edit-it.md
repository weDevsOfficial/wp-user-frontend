---
id: wpuf-adr-0043
title: "Only administrators and editors may use the AI form builder and AI may change a form only for users who can edit it"
status: "Accepted (retroactive: documents existing code)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [ai, forms, permissions]
related: [wpuf-adr-0012]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/AI/RestController.php
  - wp-user-frontend/includes/AI/Config.php
last_verified: 2026-12-07
---

# Only administrators and editors may use the AI form builder and AI may change a form only for users who can edit it

Status: Accepted (retroactive: documents existing code)

## Summary

The AI form builder routes need a logged-in user with `edit_posts` or `wpuf_create_forms` whose role is in `wpuf_ai_allowed_roles` (default administrator and editor) or who has `manage_options`; changing an existing form also needs `edit_post` on that form, and provider settings need `manage_options`.

## Context

- The AI builder calls paid external providers with a site key.

## Rule

- **[Free]** `can_use_ai()` refuses visitors (401) and users who fail `check_permission()` (403) (`free:includes/AI/RestController.php::can_use_ai()`, `::check_permission()`).
- **[Free]** Provider settings and model refresh use `Caps::MANAGE_SITE` (`::register_routes()`).
- **[Free]** Prompts must be non-empty and at most 1000 bytes (`strlen`), so prompts in non-Latin scripts reach the limit sooner (`::validate_prompt()`).
- **[Free]** Providers in `AI\Config::get_providers()` are OpenAI, Anthropic and Google (`free:includes/AI/Config.php::get_providers()`), each with its own API key setting.
- **[Free] both UIs.** The REST routes are the same; the classic UI has its own 4.x AI screen handler.

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `wpuf_ai[*]` provider, model and keys | Settings > AI Settings | (none) | Which provider and key the builder uses. |
| filter `wpuf_ai_allowed_roles` | code | `administrator`, `editor` | Roles allowed to use the builder. |

## Worked example

- An author opens the AI builder: the routes answer 403. An editor generates a new form: allowed. The editor asks AI to change a form they cannot edit: refused.

## Edge cases

- A 1001-byte prompt is refused with "Prompt is too long. Maximum 1000 characters allowed."

## Why

- Paid API calls and form changes are for trusted roles.

## Consequences and risks

- Sites widening the roles take on the API cost.

## Recommendations

- None for 5.0.0.

## Known gaps

- A security fix is tracked before release (wpuf-pro#2006).

## Rules for agents

- Do keep `can_use_ai` on every AI route.
- Do not expose provider keys to non-admins.

## Related

- ADR 0012.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
