---
id: wpuf-adr-0044
title: "The onboarding wizard opens only on the first install and a first install starts on the new UI"
status: "Accepted (retroactive: documents existing code)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [onboarding, install]
related: [wpuf-adr-0010]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Installer.php
  - wp-user-frontend/includes/Platform/Onboarding/
last_verified: 2026-12-07
---

# The onboarding wizard opens only on the first install and a first install starts on the new UI

Status: Accepted (retroactive: documents existing code)

## Summary

The first activation on a site that never had WPUF sets `wpuf_installed`, stores `wpuf_general[admin_ui]` = `new` when empty, and sets the one-time onboarding redirect; later activations, updates and reactivations never redirect.

## Context

- New sites need pages and settings; existing sites must not be pulled into a wizard.

## Rule

- **[Free]** `Installer::install()` sets `wpuf_installed`, the `wpuf_onboarding_redirect` transient (30 seconds) and `admin_ui` = `new` only when `wpuf_installed` is missing (`free:includes/Installer.php::install()`).
- **[Free]** `Onboarding\State::has_redirect()` reads the transient and `free:includes/Platform/Onboarding/State.php::consume_redirect()` deletes it and the 4.x wizard transient, so the two never fight (`free:includes/Platform/Onboarding/State.php::consume_redirect()`).
- **[Free]** Progress lives in `wpuf_onboarding_progress`, `wpuf_onboarding_features` and `wpuf_onboarding_completed`; steps are filterable by `wpuf_onboarding_steps` (`free:includes/Platform/Onboarding/Wizard.php::get_steps()`).

## Settings that change it

None. The rule holds on every site.

## Worked example

- A new site activates WPUF: it lands on the wizard once. The admin deactivates and reactivates: no wizard.

## Edge cases

- A site that ran 4.x has `wpuf_installed` and is never redirected, even on its first 5.0.0 load.

## Why

- Help new sites without disturbing existing ones.

## Consequences and risks

- The wizard can be reopened from the admin, not by reactivation.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do key first-install work on `wpuf_installed`.
- Do not redirect on update.

## Related

- ADR 0010.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
