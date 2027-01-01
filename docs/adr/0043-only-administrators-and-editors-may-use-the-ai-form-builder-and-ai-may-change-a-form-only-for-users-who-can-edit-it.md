---
id: wpuf-adr-0043
title: "Only administrators and editors may use the AI form builder and AI may change a form only for users who can edit it"
status: "Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes; amended 2026-12-09 for the week's changes; amended 2026-12-18 for security pass 3)"
version: 5.0.0
as_of: "free 6be7d1af"
scope: free
ui: both
areas: [ai, forms, permissions]
related: [wpuf-adr-0012]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/AI/RestController.php
  - wp-user-frontend/includes/AI/Config.php
last_verified: 2026-12-24
---

# Only administrators and editors may use the AI form builder and AI may change a form only for users who can edit it

Status: Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes; amended 2026-12-09 for the week's changes; amended 2026-12-18 for security pass 3)

## Summary

The AI form builder routes need a logged-in user with `edit_posts` or `wpuf_create_forms` whose role is in `wpuf_ai_allowed_roles` (default administrator and editor) or who has `manage_options`; changing an existing form also needs `edit_post` on that form and writes only the settings an editor may set, and provider settings need `manage_options`; the routes that call the provider allow 20 calls a minute per user.

## Context

- The AI builder calls paid external providers with a site key.

## Rule

- **[Free]** `can_use_ai()` refuses visitors (401) and users who fail `check_permission()` (403) (`free:includes/AI/RestController.php::can_use_ai()`, `::check_permission()`).
- **[Free]** Provider settings and model refresh use `Caps::MANAGE_SITE` (`::register_routes()`).
- **[Free]** Prompts must be non-empty and at most 1000 characters (`mb_strlen`), in any script (`::validate_prompt()`).
- **[Free]** The four routes that call the provider with the site key (generate a form, test the connection, generate field options, modify a form) are limited per user to 20 calls a minute through the `Rate_Limiter` contract, key `ai_provider_call` (filter `wpuf_rate_limit`); over the limit they answer 429 `wpuf_ai_rate_limited` (`free:includes/AI/RestController.php::generate_form()`, `::test_connection()`, `::generate_field_options()`, `::modify_form_from_ai()`).
- **[Free]** An AI change to an existing form works on post, profile and registration forms (`wpuf_forms`, `wpuf_profile`) and writes only the setting keys and values that `create()` lets an editor set, checked against what this user may do (`Form_Writer::editor_settings()`); guest posting is never changed, and webhooks, notifications, payments and roles are never written (`free:includes/AI/Services/Form_Writer.php::modify()`, `::update_form_settings()`). On a registration or profile form an AI change sets only the title and description; its settings are left alone.
- **[Free]** The Google key is sent in the `x-goog-api-key` header, never in the request URL (`free:includes/AI/Config.php::fetch_google_models()`, `free:includes/AI/FormGenerator.php::generate_with_google()`).
- **[Free]** Providers in `AI\Config::get_providers()` are OpenAI, Anthropic and Google (`free:includes/AI/Config.php::get_providers()`), each with its own API key setting.
- **[Free] both UIs.** The REST routes are the same; the classic UI has its own 4.x AI screen handler.
- **[Free] Amended 2026-12-18.** The AI form writer drops a field whose name is a reserved meta key (ADR 0059), drops Action Hook and Shortcode fields for users below `wpuf_admin_role()`, and never sets the `attachment` post type on a form (`free:includes/AI/Services/Form_Writer.php::sanitize_form_fields()`, `::editor_settings()`).

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `wpuf_ai[*]` provider, model and keys | Settings > AI Settings | (none) | Which provider and key the builder uses. |
| filter `wpuf_ai_allowed_roles` | code | `administrator`, `editor` | Roles allowed to use the builder. |
| filter `wpuf_rate_limit` (key `ai_provider_call`) | code | `20` a minute | Provider calls per user; `0` turns the limit off. |

## Worked example

- An author opens the AI builder: the routes answer 403. An editor generates a new form: allowed. The editor asks AI to change a form they cannot edit: refused.

## Edge cases

- A 1001-character prompt is refused with "Prompt is too long. Maximum 1000 characters allowed."
- A 21st provider call within a minute answers "Too many AI requests. Please wait a minute and try again." (429).

## Why

- Paid API calls and form changes are for trusted roles.

## Consequences and risks

- Sites widening the roles take on the API cost; the per-user limit caps it.

## Recommendations

- None for 5.0.0.

## Known gaps

- Fixed before release (2026-12-07): settings allowlist for AI changes, profile and registration forms, provider rate limit, Google key in a header, prompt length in characters (wpuf-pro#2006).

## Rules for agents

- Do keep `can_use_ai` on every AI route.
- Do not expose provider keys to non-admins, or put them in a URL.
- Do not let an AI answer write a setting an editor could not set by hand.

## Related

- ADR 0012.

_Verified against free `6be7d1af` (WP User Frontend 5.0.0 release candidate with the pre-release fixes) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
