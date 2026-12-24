---
id: wpuf-adr-0053
title: "Usage tracking is sent only after the site admin opts in"
status: "Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes)"
version: 5.0.0
as_of: "free 6be7d1af"
scope: free
ui: both
areas: [privacy, telemetry]
related: []
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/Lib/WeDevs_Insights.php
  - wp-user-frontend/Lib/Appsero/Insights.php
last_verified: 2026-12-07
---

# Usage tracking is sent only after the site admin opts in

Status: Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes)

## Summary

Free builds the Appsero insights client on every load (`tracker` service); it sends usage data only when the option `wp-user-frontend_allow_tracking` is `yes`, which a site admin (`manage_options`) sets through the opt-in notice; the deactivation feedback form is a separate prompt and sends only the chosen reason unless the site opted in.

## Context

- Plugin telemetry needs consent.

## Rule

- **[Free]** `WeDevs_Insights` creates `Appsero\Client` and calls `insights()->init()` (`free:Lib/WeDevs_Insights.php::__construct()`).
- **[Third-party: Appsero]** `Insights::tracking_allowed()` reads `<slug>_allow_tracking` (default `no`); opt-in and opt-out update it (`free:Lib/Appsero/Insights.php::init()`).
- **[Third-party: Appsero, changed in the bundled copy]** The opt-in and opt-out links carry their own nonce action `<slug>_insights_optin` and act only for a user with `manage_options` (`free:Lib/Appsero/Insights.php::handle_optin_optout()`). The deactivation feedback sends the tracking data only when the site opted in; otherwise it sends the reason and the site hash (`::uninstall_reason_submission()`).

## Settings that change it

None. The rule holds on every site.

## Worked example

- A fresh site shows the opt-in notice; until the admin allows it, no usage report is sent.

## Edge cases

- Clearing the option on deactivation is handled by the library.

## Why

- Privacy by default.

## Consequences and risks

- Telemetry counts only opted-in sites.

## Recommendations

- None for 5.0.0.

## Known gaps

- Fixed before release (2026-12-07): opt-in and opt-out need an admin and their own nonce; deactivation feedback without opt-in sends no site data (wpuf-pro#2003).

## Rules for agents

- Do keep tracking behind the opt-in.
- Do not send data before consent.

## Related



_Verified against free `6be7d1af` (WP User Frontend 5.0.0 release candidate with the pre-release fixes) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
