---
id: wpuf-decisions-index
title: "Architecture decisions index (WP User Frontend 5.0.0, free plugin)"
status: Accepted
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [index]
last_verified: 2026-12-07
---

# Architecture decisions index (WP User Frontend 5.0.0, free plugin)

This page lists every decision record in `docs/adr/` of the free plugin, with the trade-off each one makes and what goes wrong if it is ignored. The ADR is the authority; each one cites the code it describes.

Citations name a file and a symbol as `free:path::symbol()`, never a line number, because line numbers drift. The `_Verified against ..._` footer of each ADR records the revision it was checked at. The citation rules are in [reference/README.md](reference/README.md#how-to-read-citations).

ADRs 0001 to 0017 are architecture decisions of the 5.0.0 revamp. ADRs 0018 to 0055 are retroactive business-rule ADRs: each states one rule of posting, guest posting, login, registration, account, subscriptions, payments or other free features, with the settings that change it and a worked example; their status reads "Accepted (retroactive: documents existing code)". Next free number: 0056. ADRs 0046 to 0055 were added after the independent reviews of 2026-12-07.

The Pro add-on keeps its own decision records in its own repository. This folder names the add-on only where free offers a public seam for it.

## Index

| No | Title | Status | Scope | UI | Key trade-off | Risk if ignored | Link |
|---|---|---|---|---|---|---|---|
| 0001 | Every admin screen is one React app and old admin URLs redirect to its routes | Accepted (amended 2026-12-07 for the classic UI) | free | both | One page and no reloads, at the cost of loading every in-app bundle on first visit | A new screen added as its own admin page skips notices, guards and the classic switch | [0001](0001-every-admin-screen-is-one-react-app-and-old-admin-urls-redirect-to-its-routes.md) |
| 0002 | Free publishes one shared admin layer on window.wpuf and add-ons build against it | Accepted | free | new | One UI kit instance for all screens, at the cost of a hand-kept externals map | A bundled second plugin-ui copy splits theme and toaster contexts | [0002](0002-free-publishes-one-shared-admin-layer-on-window-wpuf-and-add-ons-build-against-it.md) |
| 0003 | Stored data keeps its 4.x shape and an untouched save writes nothing new | Accepted | free | both | Safe update and rollback, at the cost of readers that handle sparse data | A normalising save rewrites stored data and breaks rollback to 4.x | [0003](0003-stored-data-keeps-its-4-x-shape-and-an-untouched-save-writes-nothing-new.md) |
| 0004 | Old builder PHP hooks keep firing inside React and Vue-only hooks are deprecated | Accepted | free | both | Add-ons keep working, at the cost of a kses bridge and deprecation shims | A removed hook breaks add-ons with no notice | [0004](0004-old-builder-php-hooks-keep-firing-inside-react-and-vue-only-hooks-are-deprecated.md) |
| 0005 | WPUF scripts use wpuf/v1 REST on the new UI and admin-ajax only on the classic UI | Accepted (amended 2026-12-07 for the classic UI) | free | both | One transport per site, at the cost of breaking outside code that posted to old actions | A new admin-ajax action reopens the 4.x nopriv and nonce gaps | [0005](0005-wpuf-scripts-use-wpuf-v1-rest-on-the-new-ui-and-admin-ajax-only-on-the-classic-ui.md) |
| 0006 | Free runs a Pro add-on only when its platform version matches and offers a one-click update | Accepted (amended 2026-12-03) | free | both | No mixed-version fatals, at the cost of paid features pausing until both plugins match | Removing the guard lets a 4.x add-on hook into code free no longer has | [0006](0006-free-runs-a-pro-add-on-only-when-its-platform-version-matches-and-offers-a-one-click-update.md) |
| 0007 | The new UI has one save path per data type | Superseded in part by ADR 0010 (governs the new UI only) | free | new | One sanitising path, at the cost of React work for custom field types | A second save path drifts in sanitising and defaults | [0007](0007-the-new-ui-has-one-save-path-per-data-type.md) |
| 0008 | Admin CSS is Tailwind 4 scoped to the WPUF screens | Accepted (amended 2026-12-07) | free | new | No CSS leaks into wp-admin, at the cost of a per-screen rebuild step | Unscoped utilities or the plugin-ui preflight restyle other admin pages | [0008](0008-admin-css-is-tailwind-4-scoped-to-the-wpuf-screens.md) |
| 0009 | Shortcodes render React on the new UI except theme overrides blocks and Elementor | Accepted (amended 2026-12-07 for the classic UI) | free | both | React everywhere it is safe, at the cost of two renderers per part in the code base | A setting to turn React off per part would multiply the paths to test | [0009](0009-shortcodes-render-react-on-the-new-ui-except-theme-overrides-blocks-and-elementor.md) |
| 0010 | One site-wide switch picks the new UI or the frozen classic UI | Accepted (supersedes ADR 0007 for the admin) | free | both | A safe way back, at the cost of shipping and securing a second frozen code base | A security fix applied only to the new UI leaves classic sites exposed | [0010](0010-one-site-wide-switch-picks-the-new-ui-or-the-frozen-classic-ui.md) |
| 0011 | Services come from one container and data goes only through stores | Accepted | free | new | Replaceable services and bounded queries, at the cost of more classes per feature | Direct queries in screens bring back N+1 lists and shape drift | [0011](0011-services-come-from-one-container-and-data-goes-only-through-stores.md) |
| 0012 | Every REST route uses one base controller Caps and rate limits on public auth routes | Accepted | free | both | One audited permission model, at the cost of migrating every call to REST | A route with `__return_true` leaks data or writes as a visitor | [0012](0012-every-rest-route-uses-one-base-controller-caps-and-rate-limits-on-public-auth-routes.md) |
| 0013 | The React frontend uses scoped Tailwind 4 on kit ui primitives | Accepted | free | new | Short classes and one control scale, at the cost of a scoped build step | Unscoped utilities collide with theme classes on the site | [0013](0013-the-react-frontend-uses-scoped-tailwind-4-on-kit-ui-primitives.md) |
| 0014 | Every 4.x hook keeps firing and is only retired through deprecation | Accepted | free | both | Stable extension points, at the cost of bridge and shim code | A silently dropped hook breaks add-ons and site code | [0014](0014-every-4-x-hook-keeps-firing-and-is-only-retired-through-deprecation.md) |
| 0015 | The user directory runs on free services and add-ons extend it through wpuf_ud filters | Accepted | free | both | One engine with filter seams, at the cost of a wide filter surface to keep stable | A read path that skips visibility checks exposes hidden profile fields | [0015](0015-the-user-directory-runs-on-free-services-and-add-ons-extend-it-through-wpuf-ud-filters.md) |
| 0016 | The plugin stops before loading on PHP below 8.0 or WordPress below 6.6 | Accepted | free | both | Modern PHP in the code base, at the cost of dropping PHP 7 sites | PHP 8 syntax above the gate fatals on old hosts | [0016](0016-the-plugin-stops-before-loading-on-php-below-8-0-or-wordpress-below-6-6.md) |
| 0017 | Releases build with pnpm in CI and free ships to wordpress.org by tag | Accepted | free | both | Reproducible zips, at the cost of a longer CI build | A committed or stale bundle ships the wrong code | [0017](0017-releases-build-with-pnpm-in-ci-and-free-ships-to-wordpress-org-by-tag.md) |
| 0018 | A new post gets the form post status and an edit gets the form edit status | Accepted (retroactive: documents existing code) | free | both | Per-form moderation, at the cost of a setting that old forms may lack | A missing edit status leaves edited posts with an unexpected status | [0018](0018-a-new-post-gets-the-form-post-status-and-an-edit-gets-the-form-edit-status.md) |
| 0019 | Only the author or an editor may edit a post from the frontend and edit locks apply to authors | Accepted (retroactive: documents existing code) | free | both | Owner control over edits, at the cost of several lock sources to explain | An edit path without the check lets users edit others' posts | [0019](0019-only-the-author-or-an-editor-may-edit-a-post-from-the-frontend-and-edit-locks-apply-to-authors.md) |
| 0020 | Deleting a post from the frontend dashboard moves it to the trash and obeys the delete setting | Accepted (retroactive: documents existing code) | free | both | Recoverable deletes, at the cost of trashed posts lingering | A permanent delete loses member content with no way back | [0020](0020-deleting-a-post-from-the-frontend-dashboard-moves-it-to-the-trash-and-obeys-the-delete-setting.md) |
| 0021 | A form entry limit counts the published posts of the form and refuses new submissions at the limit | Accepted (retroactive: documents existing code) | free | both | A simple cap, at the cost of counting only published posts | A client-only check lets scripted posts pass the limit | [0021](0021-a-form-entry-limit-counts-the-published-posts-of-the-form-and-refuses-new-submissions-at-the-limit.md) |
| 0022 | A saved draft counts as a new submission until its first submit | Accepted (retroactive: documents existing code) | free | both | Exactly-once gating, at the cost of a meta flag on drafts | Deciding from the request lets an edit-shaped request skip payment | [0022](0022-a-saved-draft-counts-as-a-new-submission-until-its-first-submit.md) |
| 0023 | Guests may post only on guest forms and get an account when the form asks for their details | Accepted (retroactive: documents existing code) | free | both | Low-friction guest posting, at the cost of account creation outside the registration setting | A missing check lets visitors post to member-only forms | [0023](0023-guests-may-post-only-on-guest-forms-and-get-an-account-when-the-form-asks-for-their-details.md) |
| 0024 | Guest e-mail verification keeps the post as a draft until the link is opened | Accepted (retroactive: documents existing code) | free | both | Less spam, at the cost of unverified drafts piling up | A link without a token lets anyone publish any draft | [0024](0024-guest-e-mail-verification-keeps-the-post-as-a-draft-until-the-link-is-opened.md) |
| 0025 | The WPUF login page replaces wp-login links only when the override is on and redirects follow a fixed order | Accepted (retroactive: documents existing code) | free | both | Themed login on demand, at the cost of a setting named after registration | Forcing the override without a WPUF login page locks users out of password reset | [0025](0025-the-wpuf-login-page-replaces-wp-login-links-only-when-the-override-is-on-and-redirects-follow-a-fixed-order.md) |
| 0026 | An account that has not been activated by e-mail cannot log in | Accepted (retroactive: documents existing code) | free | both | Verified e-mails, at the cost of a blocked first login | Skipping the check lets unverified accounts sign in | [0026](0026-an-account-that-has-not-been-activated-by-e-mail-cannot-log-in.md) |
| 0027 | Lost and reset password run on the WPUF login page and are rate limited on the new UI | Accepted (retroactive: documents existing code) | free | both | Abuse protection, at the cost of rare lockouts for real users | Unlimited reset requests flood mailboxes | [0027](0027-lost-and-reset-password-run-on-the-wpuf-login-page-and-are-rate-limited-on-the-new-ui.md) |
| 0028 | Two-factor sign-in is off by default and applies only to users who enrolled | Accepted (retroactive: documents existing code) | free | both | No lockouts, at the cost of no forced enrolment | Forcing a challenge on non-enrolled users locks them out | [0028](0028-two-factor-sign-in-is-off-by-default-and-applies-only-to-users-who-enrolled.md) |
| 0029 | The account page shows the dashboard and post type sections first and hides the subscription section when payments are off | Accepted (retroactive: documents existing code) | free | both | One configurable page, at the cost of slugs that cannot change | Renamed slugs break bookmarked account links | [0029](0029-the-account-page-shows-the-dashboard-and-post-type-sections-first-and-hides-the-subscription-section-when-payments-are-off.md) |
| 0030 | Subscription post limits are counted per post type and a post uses up one count only once | Accepted (retroactive: documents existing code) | free | both | Fair per-type counting, at the cost of a per-post quota flag | Counting edits would charge members twice | [0030](0030-subscription-post-limits-are-counted-per-post-type-and-a-post-uses-up-one-count-only-once.md) |
| 0031 | A charged form decides between pack pay-per-post and fallback cost before it accepts a post | Accepted (retroactive: documents existing code) | free | both | One gate for all charge modes, at the cost of a long decision table | Skipping the server check lets members post on paid forms for free | [0031](0031-a-charged-form-decides-between-pack-pay-per-post-and-fallback-cost-before-it-accepts-a-post.md) |
| 0032 | A pay-per-post post stays pending until its payment completes and then gets the form status | Accepted (retroactive: documents existing code) | free | both | Payment before publication, at the cost of pending posts from abandoned checkouts | Publishing before payment gives content away | [0032](0032-a-pay-per-post-post-stays-pending-until-its-payment-completes-and-then-gets-the-form-status.md) |
| 0033 | A non-recurring pack is cancelled by a daily job on its expiry day | Accepted (retroactive: documents existing code) | free | both | Simple daily expiry, at the cost of up to a day of lag | Relying on cron alone on a cron-less site leaves packs active | [0033](0033-a-non-recurring-pack-is-cancelled-by-a-daily-job-on-its-expiry-day.md) |
| 0034 | Free stores post expiration dates from the pack and leaves applying them to an add-on | Accepted (retroactive: documents existing code) | free | both | One data contract, at the cost of inert data on free-only sites | Assuming free expires posts gives wrong support answers | [0034](0034-free-stores-post-expiration-dates-from-the-pack-and-leaves-applying-them-to-an-add-on.md) |
| 0035 | Featured items are sticky posts counted against the pack | Accepted (retroactive: documents existing code) | free | both | Theme support for free, at the cost of sharing the global sticky list | Sticking posts directly lets members feature without a count | [0035](0035-featured-items-are-sticky-posts-counted-against-the-pack.md) |
| 0036 | Cancelling a subscription ends a bank pack at once and asks the gateway for other packs | Accepted (retroactive: documents existing code) | free | both | Gateway-owned cancellation, at the cost of trusting add-on gateways to listen | A gateway without a listener keeps charging a cancelled member | [0036](0036-cancelling-a-subscription-ends-a-bank-pack-at-once-and-asks-the-gateway-for-other-packs.md) |
| 0037 | A pack trial is offered only once per user | Accepted (retroactive: documents existing code) | free | both | No trial abuse, at the cost of no second trial on any pack | Skipping the check gives endless free periods | [0037](0037-a-pack-trial-is-offered-only-once-per-user.md) |
| 0038 | Free offers PayPal and bank transfer and a bank order completes only when an admin accepts it | Accepted (retroactive: documents existing code) | free | both | Offline payments supported, at the cost of a manual accept step | Auto-accepting bank orders gives packs away unpaid | [0038](0038-free-offers-paypal-and-bank-transfer-and-a-bank-order-completes-only-when-an-admin-accepts-it.md) |
| 0039 | Gateways store transaction cost before tax with tax in its own column | Accepted (retroactive: documents existing code) | free | both | Consistent reports, at the cost of every gateway doing the subtraction | A gateway that stores tax in cost double-counts tax | [0039](0039-gateways-store-transaction-cost-before-tax-with-tax-in-its-own-column.md) |
| 0040 | Free checkout has no tax or coupon logic of its own and shows them only when an add-on provides them | Accepted (retroactive: documents existing code) | free | both | Free stays simple, at the cost of no tax on free-only sites | Calling add-on methods without the guard fatals on free-only sites | [0040](0040-free-checkout-has-no-tax-or-coupon-logic-of-its-own-and-shows-them-only-when-an-add-on-provides-them.md) |
| 0041 | The free registration shortcode honours the site registration setting and never grants a site-control role | Accepted (retroactive: documents existing code) | free | both | Safe defaults, at the cost of refusing some custom roles | A role check bypass gives visitors admin rights | [0041](0041-the-free-registration-shortcode-honours-the-site-registration-setting-and-never-grants-a-site-control-role.md) |
| 0042 | Post notification mails replace fixed placeholders and custom field placeholders | Accepted (retroactive: documents existing code) | free | both | Simple templating, at the cost of no escaping control per placeholder | Renaming placeholders breaks saved mail templates | [0042](0042-post-notification-mails-replace-fixed-placeholders-and-custom-field-placeholders.md) |
| 0043 | Only administrators and editors may use the AI form builder and AI may change a form only for users who can edit it | Accepted (retroactive: documents existing code) | free | both | Controlled API spend, at the cost of authors not using the builder | An open AI route spends the site's API budget | [0043](0043-only-administrators-and-editors-may-use-the-ai-form-builder-and-ai-may-change-a-form-only-for-users-who-can-edit-it.md) |
| 0044 | The onboarding wizard opens only on the first install and a first install starts on the new UI | Accepted (retroactive: documents existing code) | free | both | No surprise redirects, at the cost of no automatic wizard after a reset | Redirecting on update pulls live sites into a wizard | [0044](0044-the-onboarding-wizard-opens-only-on-the-first-install-and-a-first-install-starts-on-the-new-ui.md) |
| 0045 | Pro shortcodes left on a page show a members-only notice when the Pro add-on is off | Accepted (retroactive: documents existing code) | free | both | No leaks, at the cost of members losing access while the add-on is off | Raw shortcodes would print protected text to everyone | [0045](0045-pro-shortcodes-left-on-a-page-show-a-members-only-notice-when-the-pro-add-on-is-off.md) |
| 0046 | A locked user cannot submit any post and the wpuf_can_post filter has the last word on posting | Accepted (retroactive: documents existing code) | free | both | Extensible posting decision, at the cost of two places to read | Reading only the gate gives wrong answers about who may post | [0046](0046-a-locked-user-cannot-submit-any-post-and-the-wpuf-can-post-filter-has-the-last-word-on-posting.md) |
| 0047 | Authors cannot edit pending posts by default and can edit published posts unless the site turns it off | Accepted (retroactive: documents existing code) | free | both | Stable moderation, at the cost of authors waiting | Bypassing the check lets authors change posts under review | [0047](0047-authors-cannot-edit-pending-posts-by-default-and-can-edit-published-posts-unless-the-site-turns-it-off.md) |
| 0048 | A free pack is activated once per user and a paid pack picked at registration sends the user to payment | Accepted (retroactive: documents existing code) | free | both | No free-pack abuse, at the cost of no second free pack | Skipping the check gives unlimited free packs | [0048](0048-a-free-pack-is-activated-once-per-user-and-a-paid-pack-picked-at-registration-sends-the-user-to-payment.md) |
| 0049 | Free keeps pack expiry reminder flags and clears them on a new purchase while an add-on sends the reminders | Accepted (retroactive: documents existing code) | free | both | One data owner, at the cost of inert data on free-only sites | Not clearing the flags stops reminders after the first period | [0049](0049-free-keeps-pack-expiry-reminder-flags-and-clears-them-on-a-new-purchase-while-an-add-on-sends-the-reminders.md) |
| 0050 | Restricted posts stay hidden from visitors while an outdated add-on is stopped | Accepted (retroactive: documents existing code) | free | both | No leaks during updates, at the cost of members losing access briefly | Restricted text becomes public after a partial update | [0050](0050-restricted-posts-stay-hidden-from-visitors-while-an-outdated-add-on-is-stopped.md) |
| 0051 | Users without the admin area access capability are sent to the home page from wp-admin | Accepted (retroactive: documents existing code) | free | both | Simple lockout, at the cost of a redirect without a message | Blocking AJAX breaks frontend features | [0051](0051-users-without-the-admin-area-access-capability-are-sent-to-the-home-page-from-wp-admin.md) |
| 0052 | Form import accepts only a JSON export of post or registration forms and imports them as publish draft or pending | Accepted (retroactive: documents existing code) | free | both | Safe imports, at the cost of a narrow format | An open importer creates arbitrary content | [0052](0052-form-import-accepts-only-a-json-export-of-post-or-registration-forms-and-imports-them-as-publish-draft-or-pending.md) |
| 0053 | Usage tracking is sent only after the site admin opts in | Accepted (retroactive: documents existing code) | free | both | Consent first, at the cost of fewer reports | Sending data without opt-in breaks privacy rules | [0053](0053-usage-tracking-is-sent-only-after-the-site-admin-opts-in.md) |
| 0054 | Recurring packs offer only gateways that support subscriptions on the new UI while the classic UI still offers Bank | Accepted (retroactive: documents existing code) | free | both | Only renewable gateways, at the cost of a UI difference | Bank recurring packs never renew | [0054](0054-recurring-packs-offer-only-gateways-that-support-subscriptions-on-the-new-ui-while-the-classic-ui-still-offers-bank.md) |
| 0055 | Captcha fields are checked on the server for the forms that show them | Accepted (retroactive: documents existing code) | free | both | Fewer bots, at the cost of friction | A captcha checked only in the browser stops nobody | [0055](0055-captcha-fields-are-checked-on-the-server-for-the-forms-that-show-them.md) |

## Business rules by domain

Each row states one rule in a sentence and links the ADR that holds the settings, the worked example and the code citations.

### Post submission

| Rule | ADR |
|---|---|
| A post submitted through a post form is saved with the form setting `post_status` (default `publish`), and an edit through the form gets `edit_post_status`, where `_nochange` keeps the current status. | [0018](0018-a-new-post-gets-the-form-post-status-and-an-edit-gets-the-form-edit-status.md) |
| A frontend edit is allowed only for a logged-in user who is the post author or can `edit_post` it; for users without `edit_others_posts` it also needs the dashboard setting `enable_post_edit` on and no user lock, post lock or expired time lock. | [0019](0019-only-the-author-or-an-editor-may-edit-a-post-from-the-frontend-and-edit-locks-apply-to-authors.md) |
| For users without `edit_others_posts`, `wpuf_dashboard[disable_pending_edit]` (default `on`) refuses edits of pending posts and `wpuf_dashboard[disable_publish_edit]` (default `off`) refuses edits of published posts when switched on; an expired pack and an unfinished payment also refuse edits. | [0047](0047-authors-cannot-edit-pending-posts-by-default-and-can-edit-published-posts-unless-the-site-turns-it-off.md) |
| A member can delete a post from the frontend dashboard only when `wpuf_dashboard[enable_post_del]` is `yes`, and only their own post unless they may delete it anyway; the post goes to the trash, not away for good. | [0020](0020-deleting-a-post-from-the-frontend-dashboard-moves-it-to-the-trash-and-obeys-the-delete-setting.md) |
| When a post form has `limit_entries` on, a new submission is refused with `limit_message` once the number of published posts the form created reaches `limit_number`; edits are never counted or refused. | [0021](0021-a-form-entry-limit-counts-the-published-posts-of-the-form-and-refuses-new-submissions-at-the-limit.md) |
| A post saved with Save Draft carries `_wpuf_draft_pending`; its first Submit is treated as a new submission, so it gets the form post status, the captcha, the entry limit, the subscription gate and the new-post hooks, and the flag is cleared after it goes through. | [0022](0022-a-saved-draft-counts-as-a-new-submission-until-its-first-submit.md) |
| Before a new submission, the result of `Form::is_submission_open()` passes through `wpuf_can_post`; free itself hooks it at priority 20 with `Pack_Display::force_pack_permission()`, which refuses a logged-in user whose `wpuf_postlock` user meta is `yes` and otherwise recomputes the pack and payment decision. | [0046](0046-a-locked-user-cannot-submit-any-post-and-the-wpuf-can-post-filter-has-the-last-word-on-posting.md) |

### Guest posting

| Rule | ADR |
|---|---|
| A logged-out visitor can submit only to a form with `post_permission` = `guest_post`; when the form has `guest_details` on, WPUF creates a user from the guest name and e-mail and makes them the author, otherwise the post belongs to the default post owner. | [0023](0023-guests-may-post-only-on-guest-forms-and-get-an-account-when-the-form-asks-for-their-details.md) |
| On a guest form with `guest_email_verify` on, a logged-out visitor's post is saved as `draft` (or the draft status for charged forms), marked as waiting for verification, and a mail with a one-time link is sent; opening the link publishes the post with the form status. | [0024](0024-guest-e-mail-verification-keeps-the-post-as-a-draft-until-the-link-is-opened.md) |

### Login, password, captcha and two-factor

| Rule | ADR |
|---|---|
| WordPress login, lost password, logout and register links point to WPUF pages only when `wpuf_profile[register_link_override]` is `on`; after a WPUF login the user goes to the `redirect_to` request value, else the "Redirect After Login" page or the previous page, else the home page. | [0025](0025-the-wpuf-login-page-replaces-wp-login-links-only-when-the-override-is-on-and-redirects-follow-a-fixed-order.md) |
| A user whose WPUF account is not verified is refused at login with a message and a link to resend the activation mail; opening the activation link verifies the account, and an account that also waits for admin approval stays unable to log in until approved. | [0026](0026-an-account-that-has-not-been-activated-by-e-mail-cannot-log-in.md) |
| The `[wpuf-login]` page also serves the lost password and reset password steps; on the new UI the React screens call `wpuf/v1` login routes that are rate limited per account and per address, and on the classic UI the 4.x PHP form handles them. | [0027](0027-lost-and-reset-password-run-on-the-wpuf-login-page-and-are-rate-limited-on-the-new-ui.md) |
| WPUF two-factor sign-in runs only when `wpuf_2fa[enable_2fa]` is `on` and at least one method is active, and then only for users who enrolled in an active method; everyone else signs in with the password alone. | [0028](0028-two-factor-sign-in-is-off-by-default-and-applies-only-to-users-who-enrolled.md) |
| reCAPTCHA (v2 or invisible) and Cloudflare Turnstile fields are verified on the server with the site keys from `wpuf_general` when a form that shows them is submitted, including the first Submit of a saved draft; the WPUF login form can show them through `wpuf_profile[login_form_recaptcha]` and `[login_form_turnstile]`. | [0055](0055-captcha-fields-are-checked-on-the-server-for-the-forms-that-show-them.md) |

### Registration

| Rule | ADR |
|---|---|
| `[wpuf-registration]` creates an account only when WordPress "Anyone can register" is on; the role comes from the shortcode `role` attribute, falls back to the default role when that role is empty or holds a site-control capability, and auto login happens only for a same-origin submission with `autologin_after_registration` on. | [0041](0041-the-free-registration-shortcode-honours-the-site-registration-setting-and-never-grants-a-site-control-role.md) |

### Account page and admin access

| Rule | ADR |
|---|---|
| `[wpuf_account]` shows Dashboard, one section per post type in `wpuf_my_account[cp_on_acc_page]`, then Edit Profile, Change Password, Subscription and Billing Address, filtered by `wpuf_account_sections`; Subscription is hidden when `show_subscriptions` is `off` or payments are off, and Billing Address when `show_billing_address` is `off` or payments are off. | [0029](0029-the-account-page-shows-the-dashboard-and-post-type-sections-first-and-hides-the-subscription-section-when-payments-are-off.md) |
| On `admin_init` free redirects any user who lacks the capability in `wpuf_general[admin_access]` (default `read`, so nobody is blocked by default) to the home page, except for `admin-ajax.php`, `admin-post.php`, `async-upload.php`, `media-upload.php` and WP-CLI. | [0051](0051-users-without-the-admin-area-access-capability-are-sent-to-the-home-page-from-wp-admin.md) |

### Subscriptions and post limits

| Rule | ADR |
|---|---|
| A pack stores a post count per post type; `-1` is unlimited and a positive count goes down by one for the first save of a post by a pack holder, on any form, and never again for the same post. | [0030](0030-subscription-post-limits-are-counted-per-post-type-and-a-post-uses-up-one-count-only-once.md) |
| When a post form charges (`payment_options` on and a cost above 0), `Form::is_submission_open()` lets a post through only with a valid pack that has posts left, or with pay per post, or with a force pack form whose pack ran out but whose fallback pay-per-post cost is on; otherwise it shows the reason. | [0031](0031-a-charged-form-decides-between-pack-pay-per-post-and-fallback-cost-before-it-accepts-a-post.md) |
| A pack with no billing amount is free: buying it assigns it at once with status `Free`, records it as used for that user and adds a subscriber row; a second activation of the same free pack is refused. | [0048](0048-a-free-pack-is-activated-once-per-user-and-a-paid-pack-picked-at-registration-sends-the-user-to-payment.md) |
| A one-time pack expires on its expiry date: the daily `non_recur_subs_daily` job compares the current time with the stored expiry (midnight of that date) and sets the user pack to `cancel` on the expiry day itself, one day before `expired()` reports it, and unsticks the user's featured posts when the pack says so. | [0033](0033-a-non-recurring-pack-is-cancelled-by-a-daily-job-on-its-expiry-day.md) |
| Free stores per-user flags that a pre-expiry or post-expiry reminder was sent (`wpuf_pre_sub_exp`, `wpuf_post_sub_exp`) and clears them when a one-time pack payment is received, so the next period gets new reminders; free itself sends no reminder mails. | [0049](0049-free-keeps-pack-expiry-reminder-flags-and-clears-them-on-a-new-purchase-while-an-add-on-sends-the-reminders.md) |
| When the member's valid pack has post expiration on, free writes the post's expiration date, expired status and optional message as post meta at submit time, fires `wpuf_after_post_submit_expiration_settings`, and schedules the daily `wpuf_remove_expired_post_hook`; free itself has no listener that changes expired posts. | [0034](0034-free-stores-post-expiration-dates-from-the-pack-and-leaves-applying-them-to-an-add-on.md) |
| A pack with featured items lets a member tick "feature" on a post: the post becomes a WordPress sticky post and the pack's featured count goes down by one; unticking unsticks it and gives the count back. | [0035](0035-featured-items-are-sticky-posts-counted-against-the-pack.md) |
| A member (or an admin for them) cancels a subscription with a nonce-checked request: a bank pack is set to `Cancel` at once; any other gateway gets `wpuf_cancel_subscription_<gateway>` to cancel at the provider; in both cases the subscriber row is marked cancelled. | [0036](0036-cancelling-a-subscription-ends-a-bank-pack-at-once-and-asks-the-gateway-for-other-packs.md) |
| When a user has already used a trial, the pack data shown and charged for them drops `trial_status`, `trial_duration` and `trial_duration_type`, so a second purchase starts paid. | [0037](0037-a-pack-trial-is-offered-only-once-per-user.md) |

### Payments and transactions

| Rule | ADR |
|---|---|
| A post submitted on a pay-per-post form, or on a force-pack form under the fallback cost, is saved as `pending` with an order id and payment status `pending`, the visitor is sent to the payment page, and when the payment is received the post gets the form `post_status`. | [0032](0032-a-pay-per-post-post-stays-pending-until-its-payment-completes-and-then-gets-the-form-status.md) |
| Free registers PayPal and bank transfer through `wpuf_payment_gateways`; a bank payment creates a `wpuf_order` post that stays pending until an admin accepts it, which inserts the transaction and fires the payment-received flow, or rejects it, which deletes the order. | [0038](0038-free-offers-paypal-and-bank-transfer-and-a-bank-order-completes-only-when-an-admin-accepts-it.md) |
| On the new UI the checkout of a recurring pack keeps only gateways whose `supports_subscription()` is true, so Bank is not offered (a site with only Bank shows "No Payment gateway found"); gateways added only through `wpuf_payment_gateways` keep their place. | [0054](0054-recurring-packs-offer-only-gateways-that-support-subscriptions-on-the-new-ui-while-the-classic-ui-still-offers-bank.md) |
| Gateways write `cost` to `wpuf_transaction` as the price after any discount and before tax, and `tax` in its own column; one PayPal path (the first payment of an activated subscription) still stores the full amount as cost with tax 0. | [0039](0039-gateways-store-transaction-cost-before-tax-with-tax-in-its-own-column.md) |
| The free checkout prints a tax row only when an add-on object with `wpuf_tax_enabled()` says tax is on, and has no coupon box of its own; on a free-only site checkout charges the plain price. | [0040](0040-free-checkout-has-no-tax-or-coupon-logic-of-its-own-and-shows-them-only-when-an-add-on-provides-them.md) |

### Notifications

| Rule | ADR |
|---|---|
| New-post and edit-post notification mails of a form are sent only when enabled, and their subject and body replace `{post_title}`, `{post_content}`, `{post_excerpt}`, `{tags}`, `{category}`, `{author}`, `{author_email}`, `{author_bio}`, `{sitename}`, `{siteurl}`, `{permalink}`, `{editlink}`, `{product_cat}` (with WooCommerce), `{dashboard_link}`, `{taxonomy_<slug>}`, `{author_meta_<key>}` (allowed keys only), `{custom_<meta_key>}`, and any placeholder added through `wpuf_notification_placeholders`. | [0042](0042-post-notification-mails-replace-fixed-placeholders-and-custom-field-placeholders.md) |

### AI form builder, onboarding, tools, telemetry

| Rule | ADR |
|---|---|
| The AI form builder routes need a logged-in user with `edit_posts` or `wpuf_create_forms` whose role is in `wpuf_ai_allowed_roles` (default administrator and editor) or who has `manage_options`; changing an existing form also needs `edit_post` on that form, and provider settings need `manage_options`. | [0043](0043-only-administrators-and-editors-may-use-the-ai-form-builder-and-ai-may-change-a-form-only-for-users-who-can-edit-it.md) |
| The first activation on a site that never had WPUF sets `wpuf_installed`, stores `wpuf_general[admin_ui]` = `new` when empty, and sets the one-time onboarding redirect; later activations, updates and reactivations never redirect. | [0044](0044-the-onboarding-wizard-opens-only-on-the-first-install-and-a-first-install-starts-on-the-new-ui.md) |
| Tools export writes the chosen forms as JSON; import accepts one `.json` file within the size limit, refuses names that look executable, decodes it and creates forms only as `wpuf_forms` or `wpuf_profile`, with status `publish`, `draft` or `pending` (anything else becomes `publish`). | [0052](0052-form-import-accepts-only-a-json-export-of-post-or-registration-forms-and-imports-them-as-publish-draft-or-pending.md) |
| Free builds the Appsero insights client on every load (`tracker` service); it sends usage data only when the option `wp-user-frontend_allow_tracking` is `yes`, which the admin sets through the opt-in notice; the deactivation feedback form is a separate prompt. | [0053](0053-usage-tracking-is-sent-only-after-the-site-admin-opts-in.md) |

### Add-on seams, version guard, PHP gate, UI switch

| Rule | ADR |
|---|---|
| When the Pro add-on is not active, free registers stand-ins for the add-on's restriction shortcodes and its profile form shortcode, so protected text never prints raw: visitors see "This content is available to members only." and admins see the content. | [0045](0045-pro-shortcodes-left-on-a-page-show-a-members-only-notice-when-the-pro-add-on-is-off.md) |
| While the version guard keeps an outdated add-on stopped, free filters `the_content` and replaces a post the add-on restricted with "This content is available to members only.", except for site managers and, for posts limited to logged-in users, for logged-in visitors. | [0050](0050-restricted-posts-stay-hidden-from-visitors-while-an-outdated-add-on-is-stopped.md) |
| Free 5.0.0 does not start a Pro add-on whose platform version is missing or lower than the one free needs; it shows a notice with an "Update now" button and keeps running as the free plugin. | [0006](0006-free-runs-a-pro-add-on-only-when-its-platform-version-matches-and-offers-a-one-click-update.md) |
| Free 5.0.0 needs PHP 8.0 and WordPress 6.6; it checks both in its main file before the autoloader, shows a notice and deactivates itself when the site is older, with no fatal error. | [0016](0016-the-plugin-stops-before-loading-on-php-below-8-0-or-wordpress-below-6-6.md) |
| A site runs either the new UI, the default for every site fresh or updated from 4.x, or the classic UI, a frozen copy of the 4.x code for the admin and the frontend; one value, `wpuf_general[admin_ui]`, picks it for the whole site. | [0010](0010-one-site-wide-switch-picks-the-new-ui-or-the-frozen-classic-ui.md) |

## How the decisions relate

```mermaid
flowchart LR
    A0016["0016 PHP and WP gate"] --> A0006["0006 version guard"]
    A0006 --> A0011["0011 container and stores"]
    A0011 --> A0012["0012 REST and Caps"]
    A0010["0010 site-wide UI switch"] --> A0001["0001 one admin app"]
    A0010 --> A0009["0009 React shortcodes"]
    A0003["0003 frozen data"] --> A0010
    A0012 --> A0005["0005 REST not admin-ajax"]
    A0009 --> A0013["0013 frontend Tailwind"]
    A0001 --> A0002["0002 shared admin layer"]
    A0002 --> A0008["0008 admin Tailwind"]
    A0014["0014 hooks contract"] --> A0004["0004 builder hooks bridge"]
    A0031["0031 charge decision"] --> A0030["0030 post limits"]
    A0031 --> A0032["0032 pay per post"]
    A0032 --> A0038["0038 gateways"]
    A0038 --> A0039["0039 cost before tax"]
```

In text: the PHP gate runs before the version guard, which runs before the container builds services; stores and REST sit on the container. The UI switch picks the admin app and the frontend renderer, and relies on frozen data. On the business side, the charge decision feeds post limits and pay per post, which completes through the gateways, which store cost before tax.
