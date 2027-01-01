---
id: wpuf-adr-0029
title: "The account page shows the dashboard and post type sections first and hides the subscription section when payments are off"
status: "Accepted (retroactive: documents existing code)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [account, frontend]
related: [wpuf-adr-0020]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/functions/users.php
  - wp-user-frontend/includes/Frontend/Account/Account_Service.php
  - wp-user-frontend/includes/Legacy/Frontend/Frontend_Account.php
last_verified: 2026-12-07
---

# The account page shows the dashboard and post type sections first and hides the subscription section when payments are off

Status: Accepted (retroactive: documents existing code)

## Summary

`[wpuf_account]` shows Dashboard, one section per post type in `wpuf_my_account[cp_on_acc_page]`, then Edit Profile, Change Password, Subscription and Billing Address, filtered by `wpuf_account_sections`; Subscription is hidden when `show_subscriptions` is `off` or payments are off, and Billing Address when `show_billing_address` is `off` or payments are off.

## Context

- Members manage their content and profile in one place.

## Rule

- **[Free]** `wpuf_get_account_sections()` builds the list: `dashboard`, the post types from `cp_on_acc_page` (default `post`), `edit-profile`, `change-password`, `subscription`, `billing-address`, then `apply_filters( 'wpuf_account_sections' )` (`free:includes/functions/users.php::wpuf_get_account_sections()`). An add-on adds sections through this filter.
- **[Free] new UI.** `Account_Service` drops `subscription` when `wpuf_my_account[show_subscriptions]` is `off` or payments are off (`free:includes/Frontend/Account/Account_Service.php`).
- **[Free] classic UI.** The 4.x `Frontend_Account` renders the same sections with PHP templates (`free:includes/Legacy/Frontend/Frontend_Account.php::shortcode()`).
- **[Free] new UI.** The account rail keeps the section order, except that two or more post types other than `post` are grouped under one collapsible "Custom Post Types" item placed last; the group opens when one of its sections is active (`free:src/frontend/account/App.jsx`). One extra post type stays a plain rail item. Section slugs and URLs do not change.
- **[Free] new UI.** The Dashboard section is an overview (`free:src/frontend/account/sections/Overview.jsx`): post counts per listed post type (a custom post type with no posts is left out), the profile card (bio, social links from `Account_Service::profile()`, address), a subscription summary when the Subscription section is shown, and the five most recent posts per listed post type with their images. Each part has an empty state.
- **[Free] new UI.** `Account_Service` also drops `billing-address` when `wpuf_my_account[show_billing_address]` is `off` or payments are off.

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `wpuf_my_account[cp_on_acc_page]` | Settings > My Account | `["post"]` | Post types listed as account sections. |
| `wpuf_my_account[show_subscriptions]` | same | `on` | `off` hides the Subscription section. |
| `wpuf_payment[enable_payment]` | Settings > Payments | `on` | `off` also hides the Subscription section. |
| `wpuf_my_account[show_billing_address]` | Settings > My Account | `on` | `off` hides the Billing Address section. |

## Worked example

- A site lists `post` and `product` on the account page. A member sees Dashboard, Posts, Products, Edit Profile, Change Password, Subscription and Billing Address.

## Edge cases

- A post type that no longer exists is skipped.
- New UI: a site listing `post` and one custom post type shows both as plain rail items; with `post`, `product` and `download` the rail shows Posts, then the other sections, then "Custom Post Types" holding Products and Downloads.

## Why

- One account page that follows the site's content model.

## Consequences and risks

- Section slugs are a public contract for links and add-ons.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do add account sections through `wpuf_account_sections`.
- Do not rename a section slug.
- Do not rely on the rail position of a custom post type section; link to it by slug.

## Related

- ADR 0020, ADR 0030.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
