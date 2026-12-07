---
id: wpuf-ref-readme
title: "Reference documents: revisions and citation rules"
status: Accepted
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [index]
related: []
code_paths: []
last_verified: 2026-12-07
---

# WP User Frontend 5.0.0 architecture reference (free plugin)

This folder describes each subsystem of the free plugin as it exists in the source at a pinned revision. Every factual statement is backed by a citation to the code. Start with [overview.md](overview.md), then open the subsystem you need. The documents describe how the code works; where a behaviour looks surprising they link the ADR that explains it.

## Audience

| Reader | What they need | Where to start |
|---|---|---|
| Engineers new to WPUF | A mental model of boot, the two UIs, the container, stores, REST and the frontend renderer | [overview.md](overview.md), then [bootstrap-and-container.md](bootstrap-and-container.md) |
| Engineers doing change-impact analysis | The hooks a subsystem fires, the data it writes, its permission checks and its extension seams | sections 5, 6, 8 and 11 of each subsystem document, plus [../decisions-index.md](../decisions-index.md) |
| Support and product | "How does X work?" for posting, login, packs and payments | [../decisions-index.md](../decisions-index.md#business-rules-by-domain) |
| AI agents | A fixed layout, front matter and `../index.json` | [../README.md](../README.md) |

## Pinned revisions

| Codebase | Revision | Prefix used in citations |
|---|---|---|
| WP User Frontend (this repository) | `6f5b6dec` (5.0.0 release candidate, branch `feature/react-admin-revamp`) | `free:` |
| WordPress | 6.6 or later | `wp:` (core functions are named in words) |

## How to read citations

Citations name a file and a symbol in one code span: `free:path/from/plugin/root/File.php::symbol()`. The symbol is a method, function, constant or property declared in that file. **Citations never carry line numbers**; the [verification ledger](verification-5.0.0.md) records line numbers at the pinned revision.

| Example | Meaning |
|---|---|
| `free:includes/Frontend/Renderer.php::mounts()` | The `mounts()` method in that file |
| `free:includes/functions/posts.php::wpuf_user_can_edit_post()` | The global function in that file |
| `free:includes/Frontend/Renderer.php::PARTS` | The `PARTS` class constant |
| `free:includes/Platform/REST/Controllers/LoginController.php::lost_password()`, `::reset_password()` | A bare `::name()` after a full citation refers to the same file |
| `free:webpack.admin.config.js` (entry list) | Code with no enclosing function: the file plus the place, named in words |

### Ownership labels

| Label | Meaning |
|---|---|
| **[Free]** | Implemented in this repository |
| **[Free] new UI** / **[Free] classic UI** | Only on sites that run that UI (ADR 0010) |
| **[Third-party: name]** | Implemented by another plugin or library |
| "an add-on" / "the Pro add-on" | Code outside this repository that uses a free seam; its behaviour is out of scope here |

## Document structure

Subsystem documents use the same numbered sections: 1 Purpose and ownership, 2 Entry points and bootstrap, 3 Key classes, 4 Execution flow, 5 Hooks (fired and consumed), 6 Data storage, 7 REST and AJAX endpoints, 8 Permissions, 9 Classic UI, 10 Dependencies, 11 Extension points, then Known gaps and the verification footer. [settings.md](settings.md) and [verification-5.0.0.md](verification-5.0.0.md) have their own layout.

## Table of contents

| Document | What it covers |
|---|---|
| [overview.md](overview.md) | Diagrams of context, boot, layers, admin, frontend, both UIs, seams, data, release; coverage table; known limits |
| [bootstrap-and-container.md](bootstrap-and-container.md) | `wpuf.php`, PHP gate, container, providers, legacy keys |
| [admin-app-and-screens.md](admin-app-and-screens.md) | `AppPage`, screens, routes, redirects, classic admin pages |
| [rest-api-and-permissions.md](rest-api-and-permissions.md) | `wpuf/v1`, base controller, `Caps`, rate limits, frozen controllers |
| [data-stores-and-database.md](data-stores-and-database.md) | Stores, post types, meta, options, tables |
| [frontend-render-and-styling.md](frontend-render-and-styling.md) | `Renderer`, React apps, kit, Tailwind, Appearance |
| [form-builder-and-fields.md](form-builder-and-fields.md) | React builder, save path, field classes, hook bridge |
| [post-forms-and-submission.md](post-forms-and-submission.md) | Submission, guests, verification, edit, delete, limits, drafts |
| [registration-login-and-profile.md](registration-login-and-profile.md) | Login, redirects, activation, password, two-factor, registration, account |
| [subscriptions-payments-and-transactions.md](subscriptions-payments-and-transactions.md) | Packs, limits, expiry, featured, trials, checkout, gateways, transactions |
| [user-directory.md](user-directory.md) | Directory storage, services, REST, React apps |
| [settings.md](settings.md) | Every plugin and form-level setting on both UIs |
| [classic-ui-copy.md](classic-ui-copy.md) | The frozen 4.x copy and how it loads |
| [integrations.md](integrations.md) | Dokan, WC Vendors, WCMp, ACF, n8n, Events Calendar, WP Job Manager, Elementor |
| [hooks-slots-and-extension-seams.md](hooks-slots-and-extension-seams.md) | PHP hooks, JS hooks, slots, contracts, filters |
| [security-model.md](security-model.md) | Permissions, nonces, rate limits, escaping, privacy |
| [build-release-and-testing.md](build-release-and-testing.md) | pnpm build, release workflow, PHPUnit, jest, Playwright, contracts |
| [upgrades-and-version-guards.md](upgrades-and-version-guards.md) | Upgrade scripts, version guard, PHP gate |
| [verification-5.0.0.md](verification-5.0.0.md) | Claims ledger with line numbers, browser checks and totals |

_Verified against free `6f5b6dec` on 2026-12-07._
