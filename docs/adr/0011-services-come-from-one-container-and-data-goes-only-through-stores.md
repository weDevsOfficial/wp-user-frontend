---
id: wpuf-adr-0011
title: "Services come from one container and data goes only through stores"
status: "Accepted"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: new
areas: [architecture, container, storage, performance]
related: [wpuf-adr-0003, wpuf-adr-0006, wpuf-adr-0012, wpuf-adr-0015]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Platform/Container.php
  - wp-user-frontend/includes/Platform/Bootstrap.php
  - wp-user-frontend/includes/Platform/Providers/
  - wp-user-frontend/includes/Platform/Stores/
last_verified: 2026-12-07
---

# Services come from one container and data goes only through stores

Status: Accepted

## Summary

5.0.0 builds every free service in one container (`Platform\Container`) from service providers, adds hooks only in `register_hooks()`, and reads and writes WPUF data only through the stores (`Stores::*()`), never with direct SQL or meta calls in new code. 4.x built services with `new` in constructors and queried the database from screens and handlers.

## Context

- 4.x built services ad hoc and had N+1 queries on lists.
- The new admin and frontend needed one place to build services, so an add-on can replace or extend them, one place per data type for reads and writes, and a guard against query growth.

## Rule

- **[Free]** Container: `share()`, `get()`, `tagged()` (`free:includes/Platform/Container.php::share()`). Providers extend `ServiceProvider` and use `share_tagged()`, which tags a service with every interface its class implements (`free:includes/Platform/ServiceProvider.php::share_tagged()`).
- **[Free]** Providers from `Bootstrap::providers()` (`free:includes/Platform/Bootstrap.php::providers()`): Plugin, Core, Admin, Frontend, Store, Rest, Ai. `Bootstrap::boot()` registers them, calls `register_hooks()` on every service tagged `Hookable` (`free:includes/Platform/Contracts/Hookable.php`), then fires `wpuf_platform_loaded`.
- **[Free]** An add-on registers its own providers on `wpuf_platform_loaded` and resolves free's contracts (`App_Renderer`, `Form_Schema_Provider`, `Rate_Limiter`).
- **[Free]** Legacy keys stay: `wpuf()->key` returns the same container instance (`free:wpuf.php::legacy()`).
- **[Free]** Stores, one per data type (`free:includes/Platform/Stores/Stores.php`): `forms()`, `fields()`, `subscriptions()`, `transactions()`, `subscribers()`, `user_packs()`, `submissions()`, `users()`, `user_directories()`, `settings()`; also `PostStore` and `MemberContentStore`. Models live in `includes/Platform/Models/`.
- **[Free]** Query-count tests `QueryCount*Test` in `tests/php/tests/` fail when a list's query count grows with its rows.
- **[Free] classic UI.** The 4.x code under `Legacy` queries as 4.x did; it is frozen and not moved to the stores.

## Settings that change it

None. The rule holds on every site.

## Worked example

- The transactions list asks `Stores::transactions()` for one page. The store runs one query for the rows and one for the total, whatever the page size, and `QueryCountCommerceTest` fails if that changes.

## Edge cases

- Services built before `wpuf_platform_loaded` cannot see add-on providers.
- Two services are created directly in `free:wpuf.php::instantiate()`, not through the container: `two_factor` and `subscription_packs_block`.

## Why

- One construction point makes services replaceable; one store per data type keeps shapes frozen (ADR 0003) and queries bounded.

## Consequences and risks

- Lists run in a fixed number of queries.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do build services only in a provider and pass dependencies in the constructor.
- Do add hooks in `register_hooks()` of a `Hookable` service.
- Do read and write WPUF data through `Stores::*()`; add a store method when one is missing.
- Do not run SQL or `get_post_meta` / `update_option` for WPUF data from a controller, screen or React-facing service.
- Do not edit the Legacy copies to use stores.

## Related

- ADR 0003, ADR 0006, ADR 0012, ADR 0015, [reference/bootstrap-and-container.md](reference/bootstrap-and-container.md), [reference/data-stores-and-database.md](reference/data-stores-and-database.md).

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
