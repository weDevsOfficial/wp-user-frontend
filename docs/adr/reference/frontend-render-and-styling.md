---
id: wpuf-ref-frontend-render-and-styling
title: "Frontend Renderer, React apps and Tailwind"
status: Accepted
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [frontend, css]
related: [wpuf-adr-0009, wpuf-adr-0013]
code_paths:
  - wp-user-frontend/includes/Frontend/Renderer.php includes/Frontend/Bundles.php includes/Frontend.php src/frontend/ tools/admin-css/frontend.mjs
last_verified: 2026-12-07
---

# Frontend Renderer, React apps and Tailwind

## 1. Purpose and ownership
**[Free]** Renders every WPUF shortcode: React on the new UI where safe, PHP elsewhere (ADR 0009), styled with scoped Tailwind 4 on kit primitives (ADR 0013).

## 2. Entry points and bootstrap
- Shortcodes registered in `free:includes/Frontend/Shortcode.php`: `wpuf_dashboard`, `wpuf-registration`, `wpuf_form`, `wpuf_edit`, `wpuf_editprofile`, `wpuf_account`, `wpuf-login`, `wpuf_sub_info`, `wpuf_sub_pack`, `wpuf-edit-users`, `wpuf-meta`.
- `free:includes/Frontend/Renderer.php::mounts()` and `::with_source()`.

## 3. Key classes
`Frontend\Renderer` (parts in `::PARTS`), `Frontend\Bundles` (`free:includes/Frontend/Bundles.php::styles()`), `Frontend\Forms\Form_Schema`, `Submission_Service` (`free:includes/Frontend/Forms/Submission_Service.php::submit()`, `::draft()`), `Upload_Service`, `Account_Service`, `Dashboard_Service`, `Checkout_Service`, `Login\Login_Schema`.

## 4. Execution flow
1. A shortcode calls its handler, which asks `Renderer::mounts()`.
2. Yes: the handler prints a mount node with boot data and enqueues the app bundle, the kit and `tw.css`.
3. No: the PHP template renders (block, Elementor, theme override, unbuilt app).
4. Submissions go to REST; `Submission_Context::run()` runs the classic handler so hooks fire.

## 5. Hooks
Fired: `wpuf_frontend_submission_hooks`, every 4.x submission hook (ADR 0014). JS: the apps call `wp.hooks` in their own files under `src/frontend/`.

## 6. Data storage
Through services and stores; Appearance colours in `wpuf_appearance`.

## 7. REST and AJAX endpoints
`forms/*`, `uploads`, `account/*`, `login/*`, `user-directories/*` ([rest-api-and-permissions.md](rest-api-and-permissions.md)).

## 8. Permissions
Per route and per form rules (ADR 0019, ADR 0023, ADR 0031).

## 9. Classic UI
`Legacy\Bootstrap::frontend()` replaces the frontend service; templates and jQuery from `includes/Legacy/Frontend/` and `assets/legacy/`.

## 10. Dependencies
`@wordpress/scripts`, React, `@wpuf/frontend-kit`, Tailwind 4 via `free:tools/admin-css/frontend.mjs::SCOPE`.

## 11. Extension points
`window.wpuf.frontend` kit; an add-on builds its own scoped sheet; theme template overrides switch a part to PHP.

## Known gaps
The form templates, login screens and most of the directory keep their CSS (ADR 0013).

_Verified against free `6f5b6dec` on 2026-12-07; checks are listed in [verification-5.0.0.md](verification-5.0.0.md)._
