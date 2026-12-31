---
id: wpuf-readme
title: "Architecture decision records: WP User Frontend 5.0.0 (free plugin)"
status: Accepted
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [index]
related: []
code_paths:
  - wp-user-frontend/docs/adr/
last_verified: 2026-12-24
---

# Architecture decision records: WP User Frontend 5.0.0 (free plugin)

## What this folder is

The architecture and business rules of the free WP User Frontend plugin 5.0.0, on both UIs (the new UI and the classic UI), as decision records plus a reference set. The folder is tracked in git and never shipped: `.distignore` drops `/docs`, `.gitattributes` has `/docs export-ignore`, and `bin/zip.mjs` refuses `docs/`. The Pro add-on keeps its own records in its own repository; this folder names it only where free offers a public seam.

## Version note

These docs describe the 5.0.0 release candidate of the free plugin at commit `6f5b6dec`, before the version stamp: the code at that commit still says `WPUF_VERSION` 4.3.15 in `wpuf.php`. Product bugs found while writing and reviewing these docs are tracked under wpuf-pro#1994; each affected ADR lists its issue under Known gaps. The pre-release fixes of 2026-12-07 (commit `6be7d1af`, PHPUnit cover in `1c2b62c5`) are folded in: the ADRs they changed say `as_of: "free 6be7d1af"`, their status reads "amended 2026-12-07 for the pre-release fixes", fixed gaps are listed as "Fixed before release" with the issue number, and the ledger's Pass 3 lists every changed claim. Later changes (2026-12-09 to 2026-12-22: the week's changes, the security passes, the payment follow-ups and the reports wpuf-pro#2075, #2079 and #2080) are marked in each ADR's status and as "Amended <date>" bullets in its Rule section; the ledger's Pass 4 and Pass 5 list them.

## How to read it

- `NNNN-<rule-as-a-sentence>.md`: one decision or business rule per file; the title states it. 0001 to 0017 are architecture decisions, 0018 to 0060 business rules.
- Every ADR starts with YAML front matter (`id`, `title`, `status`, `version`, `as_of`, `scope`, `ui`, `areas`, `related`, `supersedes`, `superseded_by`, `code_paths`, `last_verified`) and has these sections in this order: Summary, Context, Rule, Settings that change it, Worked example, Edge cases, Why, Consequences and risks, Recommendations, Known gaps, Rules for agents, Related, and a "Verified against" footer.
- Citations are `free:path::symbol()` with no line numbers ([reference/README.md](reference/README.md#how-to-read-citations)); the [verification ledger](reference/verification-5.0.0.md) keeps line numbers and browser checks.
- [decisions-index.md](decisions-index.md): every ADR with its trade-off and risk, and the business rules by domain.
- [reference/](reference/README.md): the overview with diagrams and the coverage table, one document per subsystem, every setting, the ledger.
- [eval/business-questions.md](eval/business-questions.md): questions an agent must answer from these docs alone.
- `index.json`: every document with its metadata, for tools.

## Start here by task

| Task | Read |
|---|---|
| Understand the whole system | [reference/overview.md](reference/overview.md) |
| Answer "how does X work?" for posting, login, packs or payments | [decisions-index.md](decisions-index.md#business-rules-by-domain) |
| Add or change a plugin setting | [reference/settings.md](reference/settings.md), ADR 0003, ADR 0007 |
| Add or change a form, pack or directory setting | [reference/settings.md](reference/settings.md) section 7, ADR 0003 |
| Add a REST route or change permissions | ADR 0012, ADR 0005, [reference/rest-api-and-permissions.md](reference/rest-api-and-permissions.md) |
| Add a service or read or write data | ADR 0011, ADR 0003 |
| Add or move an admin screen | ADR 0001, ADR 0002, ADR 0008 |
| Change a frontend form, account, login, plans or checkout | ADR 0009, ADR 0013, ADR 0018 to ADR 0029 |
| Change submission rules | [reference/post-forms-and-submission.md](reference/post-forms-and-submission.md), ADR 0018 to ADR 0024, ADR 0046, ADR 0047 |
| Change packs, payments or gateways | [reference/subscriptions-payments-and-transactions.md](reference/subscriptions-payments-and-transactions.md), ADR 0030 to ADR 0040, ADR 0048, ADR 0049, ADR 0054 |
| Add, move or retire a hook | ADR 0014, ADR 0004, `docs/hooks/` |
| Fix something on the classic UI | ADR 0010 (security fixes cover both UIs in one PR) |
| Add-on version pairing | ADR 0006 |
| PHP or WordPress minimums | ADR 0016 |
| Build, zip, release | ADR 0017 |

## Index

### Architecture decisions

| No | Title | Status | UI |
|---|---|---|---|
| 0001 | [Every admin screen is one React app and old admin URLs redirect to its routes](0001-every-admin-screen-is-one-react-app-and-old-admin-urls-redirect-to-its-routes.md) | Accepted (amended 2026-12-07 for the classic UI, 2026-12-09 for WordPress 7.2 and the plugin menu; amended 2026-12-29 for the media window sheets; amended 2026-12-30 for the loading line and lazy screen bundles) | both |
| 0002 | [Free publishes one shared admin layer on window.wpuf and add-ons build against it](0002-free-publishes-one-shared-admin-layer-on-window-wpuf-and-add-ons-build-against-it.md) | Accepted | new |
| 0003 | [Stored data keeps its 4.x shape and an untouched save writes nothing new](0003-stored-data-keeps-its-4-x-shape-and-an-untouched-save-writes-nothing-new.md) | Accepted (amended 2026-12-10, security pass) | both |
| 0004 | [Old builder PHP hooks keep firing inside React and Vue-only hooks are deprecated](0004-old-builder-php-hooks-keep-firing-inside-react-and-vue-only-hooks-are-deprecated.md) | Accepted | both |
| 0005 | [WPUF scripts use wpuf/v1 REST on the new UI and admin-ajax only on the classic UI](0005-wpuf-scripts-use-wpuf-v1-rest-on-the-new-ui-and-admin-ajax-only-on-the-classic-ui.md) | Accepted (amended 2026-12-07 for the classic UI and the pre-release fixes) | both |
| 0006 | [Free runs a Pro add-on only when its platform version matches and offers a one-click update](0006-free-runs-a-pro-add-on-only-when-its-platform-version-matches-and-offers-a-one-click-update.md) | Accepted (amended 2026-12-03) | both |
| 0007 | [The new UI has one save path per data type](0007-the-new-ui-has-one-save-path-per-data-type.md) | Superseded in part by ADR 0010 (governs the new UI only) | new |
| 0008 | [Admin CSS is Tailwind 4 scoped to the WPUF screens](0008-admin-css-is-tailwind-4-scoped-to-the-wpuf-screens.md) | Accepted (amended 2026-12-07) | new |
| 0009 | [Shortcodes render React on the new UI except theme overrides blocks and Elementor](0009-shortcodes-render-react-on-the-new-ui-except-theme-overrides-blocks-and-elementor.md) | Accepted (amended 2026-12-07 for the classic UI; amended 2026-12-30 for fonts in blocks) | both |
| 0010 | [One site-wide switch picks the new UI or the frozen classic UI](0010-one-site-wide-switch-picks-the-new-ui-or-the-frozen-classic-ui.md) | Accepted (supersedes ADR 0007 for the admin; amended 2026-12-29 for the classic copies of Pro modules) | both |
| 0011 | [Services come from one container and data goes only through stores](0011-services-come-from-one-container-and-data-goes-only-through-stores.md) | Accepted | new |
| 0012 | [Every REST route uses one base controller Caps and rate limits on public auth routes](0012-every-rest-route-uses-one-base-controller-caps-and-rate-limits-on-public-auth-routes.md) | Accepted (amended 2026-12-09 for the week's changes; amended 2026-12-30 for where a limit is counted) | both |
| 0013 | [The React frontend uses scoped Tailwind 4 on kit ui primitives](0013-the-react-frontend-uses-scoped-tailwind-4-on-kit-ui-primitives.md) | Accepted | new |
| 0014 | [Every 4.x hook keeps firing and is only retired through deprecation](0014-every-4-x-hook-keeps-firing-and-is-only-retired-through-deprecation.md) | Accepted | both |
| 0015 | [The user directory runs on free services and add-ons extend it through wpuf_ud filters](0015-the-user-directory-runs-on-free-services-and-add-ons-extend-it-through-wpuf-ud-filters.md) | Accepted (amended 2026-12-07 for the pre-release fixes; amended 2026-12-09 for the week's changes; amended 2026-12-14 for the classic directory e-mail search; amended 2026-12-29 for page display, colors, corners, default cover and classic themes; amended 2026-12-30 for the toolbar, the tag list, viewer limits in the list, the card layouts and the icon sets; amended 2026-12-31 for roles that are gone) | both |
| 0016 | [The plugin stops before loading on PHP below 8.0 or WordPress below 6.6](0016-the-plugin-stops-before-loading-on-php-below-8-0-or-wordpress-below-6-6.md) | Accepted (amended 2026-12-09: tested up to WordPress 7.2) | both |
| 0017 | [Releases build with pnpm in CI and free ships to wordpress.org by tag](0017-releases-build-with-pnpm-in-ci-and-free-ships-to-wordpress-org-by-tag.md) | Accepted (amended 2026-12-09 for the fork dry run and the e2e workflow) | both |

### Business rules

| No | Title | Status | UI |
|---|---|---|---|
| 0018 | [A new post gets the form post status and an edit gets the form edit status](0018-a-new-post-gets-the-form-post-status-and-an-edit-gets-the-form-edit-status.md) | Accepted (retroactive: documents existing code; amended 2026-12-18 for security pass 3) | both |
| 0019 | [Only the author or an editor may edit a post from the frontend and edit locks apply to authors](0019-only-the-author-or-an-editor-may-edit-a-post-from-the-frontend-and-edit-locks-apply-to-authors.md) | Accepted (retroactive: documents existing code; amended 2026-12-18 for security pass 3; amended 2026-12-31 for drafts on forms that charge nothing) | both |
| 0020 | [Deleting a post from the frontend dashboard moves it to the trash and obeys the delete setting](0020-deleting-a-post-from-the-frontend-dashboard-moves-it-to-the-trash-and-obeys-the-delete-setting.md) | Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes) | both |
| 0021 | [A form entry limit counts the form's published, pending, scheduled and private posts and refuses new submissions at the limit](0021-a-form-entry-limit-counts-the-published-posts-of-the-form-and-refuses-new-submissions-at-the-limit.md) | Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes; amended 2026-12-09 for the week's changes; amended 2026-12-30 for the form schedule) | both |
| 0022 | [A saved draft counts as a new submission until its first submit](0022-a-saved-draft-counts-as-a-new-submission-until-its-first-submit.md) | Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes; amended 2026-12-18 for security pass 3; amended 2026-12-30 for default categories; amended 2026-12-30 for drafts with a date; amended 2026-12-31 for drafts with payments off or pricing fields (Pro)) | both |
| 0023 | [Guests may post only on guest forms and get an account when the form asks for their details](0023-guests-may-post-only-on-guest-forms-and-get-an-account-when-the-form-asks-for-their-details.md) | Accepted (amended 2026-12-10, security pass; amended 2026-12-18 for security pass 3) | both |
| 0024 | [Guest e-mail verification keeps the post as a draft until the link is opened](0024-guest-e-mail-verification-keeps-the-post-as-a-draft-until-the-link-is-opened.md) | Accepted (retroactive: documents existing code; amended 2026-12-09 for the week's changes; amended 2026-12-18 for security pass 3) | both |
| 0025 | [The WPUF login page replaces wp-login links only when the override is on and redirects follow a fixed order](0025-the-wpuf-login-page-replaces-wp-login-links-only-when-the-override-is-on-and-redirects-follow-a-fixed-order.md) | Accepted (retroactive: documents existing code) | both |
| 0026 | [An account that has not been activated by e-mail cannot log in](0026-an-account-that-has-not-been-activated-by-e-mail-cannot-log-in.md) | Accepted (retroactive: documents existing code; amended 2026-12-09 for the activated mail text) | both |
| 0027 | [Lost and reset password run on the WPUF login page and are rate limited on the new UI](0027-lost-and-reset-password-run-on-the-wpuf-login-page-and-are-rate-limited-on-the-new-ui.md) | Accepted (retroactive: documents existing code) | both |
| 0028 | [Two-factor sign-in is off by default and applies only to users who enrolled](0028-two-factor-sign-in-is-off-by-default-and-applies-only-to-users-who-enrolled.md) | Accepted (retroactive: documents existing code) | both |
| 0029 | [The account page shows the dashboard and post type sections first and hides the subscription section when payments are off](0029-the-account-page-shows-the-dashboard-and-post-type-sections-first-and-hides-the-subscription-section-when-payments-are-off.md) | Accepted (retroactive: documents existing code) | both |
| 0030 | [Subscription post limits are counted per post type and a post uses up one count only once](0030-subscription-post-limits-are-counted-per-post-type-and-a-post-uses-up-one-count-only-once.md) | Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes; amended 2026-12-09 for the week's changes) | both |
| 0031 | [A charged form decides between pack pay-per-post and fallback cost before it accepts a post](0031-a-charged-form-decides-between-pack-pay-per-post-and-fallback-cost-before-it-accepts-a-post.md) | Accepted (retroactive: documents existing code) | both |
| 0032 | [A pay-per-post post stays pending until its payment completes and then gets the form status](0032-a-pay-per-post-post-stays-pending-until-its-payment-completes-and-then-gets-the-form-status.md) | Accepted (retroactive: documents existing code; amended 2026-12-18 for security pass 3; amended 2026-12-30: a paid post stays paid) | both |
| 0033 | [A non-recurring pack is cancelled by a daily job after its expiry day](0033-a-non-recurring-pack-is-cancelled-by-a-daily-job-after-its-expiry-day.md) | Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes) | both |
| 0034 | [Free stores post expiration dates from the pack and leaves applying them to an add-on](0034-free-stores-post-expiration-dates-from-the-pack-and-leaves-applying-them-to-an-add-on.md) | Accepted (retroactive: documents existing code; amended 2026-12-18 for security pass 3; amended 2026-12-30 for packs that do not end) | both |
| 0035 | [Featured items are sticky posts counted against the pack](0035-featured-items-are-sticky-posts-counted-against-the-pack.md) | Accepted (retroactive: documents existing code; amended 2026-12-18 for security pass 3; amended 2026-12-30 for packs that are gone) | both |
| 0036 | [Cancelling a subscription ends a bank pack at once and asks the gateway for other packs](0036-cancelling-a-subscription-ends-a-bank-pack-at-once-and-asks-the-gateway-for-other-packs.md) | Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes; amended 2026-12-30 for a second cancel; amended 2026-12-30 for failed renewals) | both |
| 0037 | [A pack trial is offered only once per user](0037-a-pack-trial-is-offered-only-once-per-user.md) | Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes; amended 2026-12-09 for the week's changes) | both |
| 0038 | [Free offers PayPal and bank transfer and a bank order completes only when an admin accepts it](0038-free-offers-paypal-and-bank-transfer-and-a-bank-order-completes-only-when-an-admin-accepts-it.md) | Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes; amended 2026-12-09 for the week's changes; amended 2026-12-14 for the PayPal Orders v2 fields; amended 2026-12-18 for security pass 3) | both |
| 0039 | [Gateways store transaction cost before tax with tax in its own column](0039-gateways-store-transaction-cost-before-tax-with-tax-in-its-own-column.md) | Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes) | both |
| 0040 | [Free checkout has no tax or coupon logic of its own and shows them only when an add-on provides them](0040-free-checkout-has-no-tax-or-coupon-logic-of-its-own-and-shows-them-only-when-an-add-on-provides-them.md) | Accepted (retroactive: documents existing code) | both |
| 0041 | [The free registration shortcode honours the site registration setting and never grants a site-control role](0041-the-free-registration-shortcode-honours-the-site-registration-setting-and-never-grants-a-site-control-role.md) | Accepted (amended 2026-12-10, security pass; amended 2026-12-18 for security pass 3) | both |
| 0042 | [Post notification mails replace fixed placeholders and custom field placeholders](0042-post-notification-mails-replace-fixed-placeholders-and-custom-field-placeholders.md) | Accepted (retroactive: documents existing code; amended 2026-12-09 for the dynamic values dropdown; amended 2026-12-29 for placeholders filled in once) | both |
| 0043 | [Only administrators and editors may use the AI form builder and AI may change a form only for users who can edit it](0043-only-administrators-and-editors-may-use-the-ai-form-builder-and-ai-may-change-a-form-only-for-users-who-can-edit-it.md) | Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes; amended 2026-12-09 for the week's changes; amended 2026-12-18 for security pass 3) | both |
| 0044 | [The onboarding wizard opens only on the first install and a first install starts on the new UI](0044-the-onboarding-wizard-opens-only-on-the-first-install-and-a-first-install-starts-on-the-new-ui.md) | Accepted (retroactive: documents existing code) | both |
| 0045 | [Pro shortcodes left on a page show a members-only notice when the Pro add-on is off](0045-pro-shortcodes-left-on-a-page-show-a-members-only-notice-when-the-pro-add-on-is-off.md) | Accepted (retroactive: documents existing code; amended 2026-12-30 for a directory whose module is off) | both |
| 0046 | [A locked user cannot submit any post and the wpuf_can_post filter has the last word on posting](0046-a-locked-user-cannot-submit-any-post-and-the-wpuf-can-post-filter-has-the-last-word-on-posting.md) | Accepted (retroactive: documents existing code) | both |
| 0047 | [Authors cannot edit pending posts by default and can edit published posts unless the site turns it off](0047-authors-cannot-edit-pending-posts-by-default-and-can-edit-published-posts-unless-the-site-turns-it-off.md) | Accepted (retroactive: documents existing code) | both |
| 0048 | [A free pack is activated once per user and a paid pack picked at registration sends the user to payment](0048-a-free-pack-is-activated-once-per-user-and-a-paid-pack-picked-at-registration-sends-the-user-to-payment.md) | Accepted (amended 2026-12-10, security pass; amended 2026-12-18 for security pass 3) | both |
| 0049 | [Free keeps pack expiry reminder flags and clears them on a new purchase while an add-on sends the reminders](0049-free-keeps-pack-expiry-reminder-flags-and-clears-them-on-a-new-purchase-while-an-add-on-sends-the-reminders.md) | Accepted (retroactive: documents existing code; amended 2026-12-31 for every new pack) | both |
| 0050 | [Restricted posts stay hidden from visitors while an outdated add-on is stopped](0050-restricted-posts-stay-hidden-from-visitors-while-an-outdated-add-on-is-stopped.md) | Accepted (retroactive: documents existing code; amended 2026-12-31 for View Control, pack categories and roles) | both |
| 0051 | [Users without the admin area access capability are sent to the home page from wp-admin](0051-users-without-the-admin-area-access-capability-are-sent-to-the-home-page-from-wp-admin.md) | Accepted (retroactive: documents existing code) | both |
| 0052 | [Form import accepts only a JSON export of post or registration forms and imports them as publish draft or pending](0052-form-import-accepts-only-a-json-export-of-post-or-registration-forms-and-imports-them-as-publish-draft-or-pending.md) | Accepted (retroactive: documents existing code; amended 2026-12-18 for security pass 3) | both |
| 0053 | [Usage tracking is sent only after the site admin opts in](0053-usage-tracking-is-sent-only-after-the-site-admin-opts-in.md) | Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes) | both |
| 0054 | [Recurring packs offer only gateways that support subscriptions on the new UI while the classic UI still offers Bank](0054-recurring-packs-offer-only-gateways-that-support-subscriptions-on-the-new-ui-while-the-classic-ui-still-offers-bank.md) | Accepted (retroactive: documents existing code) | both |
| 0055 | [Captcha fields are checked on the server for the forms that show them](0055-captcha-fields-are-checked-on-the-server-for-the-forms-that-show-them.md) | Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes; amended 2026-12-09 for the week's changes) | both |
| 0056 | [A form saved as a template is a private copy and new forms start from a copy of it](0056-a-form-saved-as-a-template-is-a-private-copy-and-new-forms-start-from-a-copy-of-it.md) | Accepted | new |
| 0057 | [A half-filled form is saved only for its own visitor and never keeps secrets](0057-a-half-filled-form-is-saved-only-for-its-own-visitor-and-never-keeps-secrets.md) | Accepted (amended 2026-12-10, security pass; amended 2026-12-30 for the request limits and Repeat Fields) | new |
| 0058 | [An image field picker lists only the user's own images and a reused image stays on its first post](0058-an-image-field-picker-lists-only-the-users-own-images-and-a-reused-image-stays-on-its-first-post.md) | Accepted | new |
| 0059 | [A post submission stores only what the form's own fields offer](0059-a-post-submission-stores-only-what-the-forms-own-fields-offer.md) | Accepted (amended 2026-12-18 for security pass 3; amended 2026-12-22 for wpuf-pro#2080; amended 2026-12-30 for what an edit keeps, options and Repeat Fields; amended 2026-12-30 for hidden and locked fields; amended 2026-12-31 for directory blocks) | both |
| 0060 | [A gateway refund marks the payment refunded and leaves the member's pack; a replaced subscription never comes back](0060-a-gateway-refund-marks-the-payment-refunded-and-leaves-the-members-pack.md) | Accepted | both |

## Glossary

| Term | Meaning |
|---|---|
| New UI | The 5.0.0 admin and frontend: React apps over `wpuf/v1` REST and the platform. Default for every site. |
| Classic UI | The frozen copy of the 4.x code (`includes/Legacy`, `assets/legacy`), chosen site-wide by an admin (ADR 0010). |
| Site UI value | `wpuf_general[admin_ui]`, filter `wpuf_ui`; nothing stored means new. |
| Platform | `includes/Platform/`: container, providers, REST, stores, caps. |
| Container | `Platform\Container`; `wpuf()->platform()->get( Class::class )`. |
| Provider | A `ServiceProvider` that registers services; add-ons add theirs on `wpuf_platform_loaded`. |
| Stores | `Platform\Stores\*` behind `Stores::*()`: the only new-UI code that reads and writes WPUF data. |
| Caps | `Platform\Caps`: `MANAGE_FORMS`, `MANAGE_SUBSCRIPTIONS`, `MANAGE_SETTINGS`, `MANAGE_SITE`. |
| Renderer | `Frontend\Renderer`: React mount or PHP render per shortcode call. |
| Kit | `@wpuf/frontend-kit` (`window.wpuf.frontend`); `kit/ui` holds the primitives. |
| Shared admin layer | `window.wpuf` from the `admin-runtime` and `admin-ui` bundles. |
| Pack | A subscription pack: a `wpuf_subscription` post. |
| Pay per post | A charge per post set on the form. |
| Force pack | A form that needs a pack with posts left. |
| Fallback cost | Pay per post on a force-pack form when the pack ran out. |
| Add-on | Code outside this repository that uses a free seam, for example the Pro add-on. |
| Untouched save | A save with no user edits; it writes nothing new (ADR 0003). |
