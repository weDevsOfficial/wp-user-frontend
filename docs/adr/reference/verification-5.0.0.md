---
id: wpuf-ref-verification
title: "Verification ledger for 5.0.0 (free plugin)"
status: Accepted
version: 5.0.0
scope: free
ui: both
areas: [verification]
last_verified: 2026-12-24
---

# Verification ledger for 5.0.0 (free plugin)

Every claim in this folder was checked against free `6f5b6dec` on 2026-12-07, by three methods: an automated pass over every citation and every backticked identifier, a manual re-read of the code behind every business rule, and browser checks on a local test site for runtime behaviour. Line numbers live only here.

## Totals

| Check | Items | Confirmed | Corrected | Removed | Unverifiable |
|---|---|---|---|---|---|
| Citations (`free:path::symbol()`, unique) |  501 | 501 | 2 | 0 | 0 |
| Citation uses (all occurrences) | 1507 | 1507 | - | - | 0 |
| Backticked identifiers (hooks, options, meta keys, routes) | 276 | 271 | 0 | 0 | 5 (front-matter field names in README) |
| Manual code claims (business rules and architecture) | 82 | 77 | 5 | 0 | 0 |
| Pass 2 findings (independent reviews) | 36 | - | 36 | 0 | 0 |
| Browser and WP-CLI runtime checks | 13 | 12 | 1 | 0 | 0 |
| Pass 3 claims (pre-release fixes, free `6be7d1af`) | 25 | 25 | - | 0 | 0 |

## Corrections made during verification

| # | Where | Was | Now | Evidence |
|---|---|---|---|---|
| C1 | ADR 0021, reference/overview.md, post-forms doc | entry limit counts every post the form created | counts only published posts and at most 5 (`get_posts()` default size); limits above 5 never trigger | includes/functions/posts.php:1175 (`wpuf_posts_submitted_by()`), runtime B11 |
| C2 | ADR 0020 | trashed posts still count toward the entry limit | a trashed post no longer counts | includes/functions/posts.php:1182 |
| C3 | ADR 0018 edge case | speculative note on how WordPress treats an empty status | `wp_insert_post()` turns an empty status into `draft` | WordPress core `wp_insert_post()` |
| C4 | reference/integrations.md | n8n settings group `wpuf_n8n` | group `n8n` | includes/Integrations/WPUF_N8N_Integration.php (`add_n8n_settings_fields()`) |
| C5 | reference/overview.md context diagram | a third-party integration listed that free does not have | removed | includes/Integrations/ folder listing |
| C6 | ADR 0012 | `account_attempt_allowed()` cited at line 268 | symbol citation; declared at line 269 | includes/Platform/REST/RestController.php:269 |
| C7 | ADR 0006, 0010, 0032, 0044 and five reference docs | bare `::symbol()` citations that resolved to the wrong file | full `free:path::symbol()` citations | citation pass: 21 unresolved before, 0 after |
| C8 | reference/settings.md | add-on preview fields and add-on role template fields listed as free rows; notes with add-on file references | removed or reworded to "read only by an add-on" | includes/Free/Settings_Preview.php |
| C9 | earlier ADR 0014 (before this rebuild) | `wpuf.frontend.ui.*` JS hooks | removed (not in code) | grep of src/ |

## Pass 2 (independent reviews)

Four independent reports (a blind docs-only review per plugin, a code-only third-party review, and live checks on both UIs) were applied on 2026-12-07. 36 findings; each was re-opened in the code before the doc fix. Product bugs they found are tracked under wpuf-pro#1994.

| # | Source | Finding | Doc fix | Evidence |
|---|---|---|---|---|
| P1 | free review a | 0019 missed four edit refusals | added to 0019, new ADR 0047, eval 01-post-Q3 and Q9 | includes/functions/posts.php:1555-1599 (`wpuf_user_can_edit_post()`) |
| P2 | free review a | 0018: unpaid edit saves pending, but authors are refused earlier | 0018 rule reworded, eval 01-post-Q2 | includes/functions/posts.php:1592 |
| P3 | free review a | 0022: Save Draft uses a pack post and can block the first Submit | 0022 rule, edge and gap (wpuf-pro#2021), eval 01-post-Q7 | includes/User_Subscription.php (`reset_subscription_data()`), includes/Admin/Subscriptions/Payment_Flow.php:141 |
| P4 | free review a | 0030: second counter on every save for any pack holder | 0030 summary and rule, eval 06-sub-Q1 | includes/Admin/Subscription.php:45, includes/User_Subscription.php (`reset_subscription_data()`) |
| P5 | free review a | 0025/0027: override default and logout link | 0025 summary, rule and settings; 0027 settings; registration doc; eval 03-login-Q2 | includes/functions/settings-options.php:537, includes/Platform/Onboarding/Step_Handlers.php:179, includes/Free/Simple_Login.php:304 |
| P6 | free review a | 0033: cancel happens on the expiry day | 0033 retitled, summary, example, gap (wpuf-pro#2019), eval 06-sub-Q5 | includes/Admin/Subscriptions/Payment_Flow.php:390 |
| P7 | free review a | 0039: PayPal subscription activation stores tax in cost | 0039 retitled, summary, rule, gap (wpuf-pro#2014), eval 07-pay-Q4 | Lib/Gateway/Paypal.php:2660-2666 |
| P8 | free review a | 0042: four placeholders and a filter missing | 0042 summary and rule, eval 08-notify-Q1 | includes/functions/posts.php:1623-1678 |
| P9 | free review a | 0043: limit is 1000 bytes | 0043 rule and edge, eval 09-ai-Q2 | includes/AI/RestController.php (`validate_prompt()`) |
| P10 | free review b1 | 0005: four two-factor AJAX actions on every site | 0005 summary and rule, overview, REST doc | includes/TwoFactor/Enrollment_Controller.php:37-40 |
| P11 | free review b2 | 0032: pay redirect is `Payment_Flow::post_redirect()`; the send_mail_for_guest branch never runs | 0032 rule replaced | includes/Admin/Subscription.php:38, includes/Admin/Subscriptions/Payment_Flow.php:176 |
| P12 | free review b3 | 0031: free hooks `wpuf_can_post`; posting lock; step 1 needs `message_restrict` | 0031 rule, new ADR 0046, eval 01-post-Q8 | includes/Admin/Subscription.php:41, includes/Admin/Subscriptions/Pack_Display.php:458, includes/WPUF_User.php:53 |
| P13 | free review b4 | 0006: only the platform version decides | 0006 summary and rule | includes/Platform/VersionGuard.php (`is_outdated_pro()`, `REQUIRED_PRO_VERSION` used at line 342 only) |
| P14 | free review b5 | 0029: Billing Address hidden too | 0029 summary, rule and settings | includes/Frontend/Account/Account_Service.php:77 |
| P15 | free review b6 | overview boot diagram: Ajax built on init for AJAX requests, after boot | overview diagram and steps | wpuf.php:470 (`init_ajax()`) |
| P16 | free review b7 | 0011: two services created directly | 0011 edge, overview step 4 | wpuf.php:350-351 |
| P17 | free review b8, coordinator 4 | version not stamped | README version note | wpuf.php (WPUF_VERSION 4.3.15) |
| P18 | free review c | index.json titles differ from front matter | fix_index pass over every file | index.json |
| P19 | free review c | Mermaid `;` in a sequence message | reworded without `;` | reference/subscriptions-payments-and-transactions.md |
| P20 | free review d | four small add-on leaks (0034, a ledger row, 0006 internals, 0015) | reworded to generic add-on wording | leak grep after the fix |
| P21 | free review e | coverage gaps | new ADRs 0046 to 0055 and overview coverage rows; customizer, dashboard metabox, shortcode button, form preview, encryption helper, logs, revisions and edit-link override listed | overview.md coverage table |
| P22 | third-party PayPal | 0036: second cancel path; classic owner check missing | 0036 rule and gaps (wpuf-pro#1997 security, #2014) | includes/Frontend/Payment.php:21, :841 |
| P23 | third-party PayPal | 0038: insert_payment race and re-fired hook | 0038 edge and gaps (wpuf-pro#2010, #2011) | includes/Frontend/Payment.php (`insert_payment()`) |
| P24 | third-party PayPal | 0037: trial marked at checkout start | 0037 edge and gap (wpuf-pro#2014) | third-party review PayPal section |
| P25 | third-party PayPal | 0005: classic copies miss 5.0.0 security fixes | 0005 rule and gaps (wpuf-pro#2005, #1997) | third-party review priority list 6 |
| P26 | third-party captcha | no ADR for captcha | new ADR 0055 with gaps (wpuf-pro#1998, #2008) | includes/Free/Simple_Login.php:182 |
| P27 | third-party AI | 0043: Google provider, profile forms, unsanitized settings | 0043 rule and gap (wpuf-pro#2006) | includes/AI/Config.php:45, includes/AI/RestController.php:392 |
| P28 | third-party Appsero | no ADR for telemetry | new ADR 0053 with gap (wpuf-pro#2003) | Lib/WeDevs_Insights.php, Lib/Appsero/Insights.php:351 |
| P29 | third-party social login | 0026 bypassed by a login path that sets the cookie directly | 0026 edge and gap (wpuf-pro#1996) | third-party review social login |
| P30 | live checks | 0039 line 26: invoices do not all add cost and tax | 0039 consequences and gap (wpuf-pro#2032), eval 07-pay-Q7 | live flow 6 |
| P31 | live checks | 0038 line 37: classic accept does not send the admin mail | 0038 rule and gap (wpuf-pro#2033) | live flow 1 |
| P32 | live checks | decisions-index line 35 vs 0021 | 0021 trade-off text | decisions-index.md |
| P33 | live checks | Bank hidden for recurring packs on the new UI only | new ADR 0054, eval 07-pay-Q6 | includes/Frontend/Checkout/Checkout_Service.php:228, :433; live flow 3 |
| P34 | live checks | entry counter name | 0021 gap names `wpuf_form_posts_count()` (wpuf-pro#2020) | includes/functions/posts.php:1197 |
| P35 | live checks | directory search reveals hidden values | 0015 rule and gap (wpuf-pro#2029), eval 11-ud-Q1 | live flow 10 |
| P36 | free review e | classic Delete link | 0020 gap (wpuf-pro#2028) | includes/Legacy/Frontend/Frontend_Dashboard.php:189 |

## Pass 3 (pre-release fixes, 2026-12-07)

The fixes for wpuf-pro#1994 landed in free `6be7d1af` (PHPUnit cover in `1c2b62c5`). Every claim the fixes changed was re-opened in the committed code and rewritten; line numbers are at `6be7d1af`. Fixed gaps now read "Fixed before release" with the issue number; open owner decisions stay listed as gaps.

| # | Issue | Changed claim | Docs | Evidence (free `6be7d1af`) |
|---|---|---|---|---|
| Q1 | wpuf-pro#2008 | A captcha answer counts only when solved on a host of this site; filter `wpuf_captcha_allowed_hostnames` | 0055 summary, rule, settings, example, edge, gaps; registration-login doc; security-model; eval 13-sec-Q1 | includes/functions/forms.php:1590-1604 (`wpuf_captcha_hostname_matches()`, filter at :1601); Lib/recaptchalib_noCaptcha.php:151-157; Lib/invisible_recaptcha.php:61-66; includes/Traits/FieldableTrait.php:442-448; includes/Legacy/Frontend/FieldableTrait.php:373-379; includes/Free/Simple_Login.php:807-813; includes/Legacy/Frontend/Simple_Login.php:601-606 |
| Q2 | wpuf-pro#2008 | Post forms find a reCAPTCHA stored as a meta field; a field hidden by its visibility rule is not checked; no keys, no check (superseded by `4d142abc`: captcha fields ignore visibility rules, see Pass 4) | 0055 rule and edge | includes/Traits/FieldableTrait.php:350-374 (`on_edit_no_check_recaptcha()`); includes/Legacy/Frontend/FieldableTrait.php:292-309 |
| Q3 | wpuf-pro#1998 | wp-login.php reCAPTCHA required on every login there while on; `wpuf_login` no longer skips it; verified once per request | 0055 rule, settings, example; settings.md `login_form_recaptcha` note; eval 13-sec-Q2 | includes/Free/Simple_Login.php:192-194 (`validate_custom_fields()`), :211-250 (`check_wp_login_recaptcha()`, page check :216); includes/Legacy/Frontend/Simple_Login.php:183 |
| Q4 | wpuf-pro#1998, #2008 | WPUF login form sets `Simple_Login::$form_sign_in` around `wp_signon()`; classic login requires the token and stops after a failed Turnstile | 0055 rule | includes/Free/Simple_Login.php:48, :972, :989; includes/Legacy/Frontend/Simple_Login.php:695-696, :721-725, :748, :765 |
| Q5 | wpuf-pro#2006 | AI changes go through the editor settings allowlist, never guest posting; post, profile and registration forms | 0043 summary, rule, rules for agents; eval 13-sec-Q3 | includes/AI/Services/Form_Writer.php:252-254 (`modify()`), :591-599 (`update_form_settings()`), :1256 (`editor_settings()`) |
| Q6 | wpuf-pro#2006 | Provider routes limited to 20 calls a minute per user, key `ai_provider_call`, 429 | 0043 rule, settings, edge; security-model | includes/AI/RestController.php:474-478, :513-517, :646-650, :702-706, :723-735 (`limit_provider_calls()`); includes/Platform/REST/Rate_Limit.php:40-46 |
| Q7 | wpuf-pro#2006 | Prompt length in characters (`mb_strlen`); Google key in the `x-goog-api-key` header | 0043 rule, edge; eval 09-ai-Q2 | includes/AI/RestController.php:457; includes/AI/Config.php:492-500; includes/AI/FormGenerator.php:625-630, :1179, :1524 |
| Q8 | wpuf-pro#2029 | Search By offers only fields the visitor may see; `members()` accepts only those | 0015 rule and gaps; user-directory doc; eval 11-ud-Q1 | includes/Platform/UserDirectory/MemberService.php:268-276 (`search_fields()`), :320 |
| Q9 | (separate finding) | Classic free directory module keyword search also matches `user_email` | 0015 rule and gap; classic-ui-copy; security-model | modules/user-directory/Shortcode.php:362 (not changed) |
| Q10 | wpuf-pro#2003 | Opt-in and opt-out need `manage_options` and the nonce action `<slug>_insights_optin`; feedback without opt-in sends no tracking data | 0053 summary, rule, gap; eval 12-misc-Q2 | Lib/Appsero/Insights.php:434-436, :475-480 (`handle_optin_optout()`), :831-832 (`uninstall_reason_submission()`) |
| Q11 | wpuf-pro#2005 | Classic checkout: only post or pack, only an active gateway, billing address only for the signed-in payer | 0005 rule and gap; classic-ui-copy | includes/Legacy/Frontend/Payment.php:534-541, :630-636 (`send_to_gateway()`) |
| Q12 | wpuf-pro#1997 | Payment cancel: nonce action `wpuf_cancel_pay` on both UIs, owner or `manage_options` | 0005, 0036 rule and gaps; subscriptions doc; eval 06-sub-Q11 | includes/Frontend/Payment.php:864-876; includes/Legacy/Frontend/Payment.php:1154-1166; includes/User_Subscription.php:365 |
| Q13 | wpuf-pro#2028 | Classic Delete link and both posts templates re-check `enable_post_del`; only the signed-in author or `delete_others_pages` | 0020 rule, settings, edge, gap; post-forms doc; settings.md; eval 01-post-Q5 | includes/Legacy/Frontend/Frontend_Dashboard.php:187-197; includes/Legacy/root/templates/dashboard/posts.php:26-37; templates/dashboard/posts.php:26-36 |
| Q14 | wpuf-pro#2020 | Entry limit counts every published post of the form (database count, no cap) (superseded by `4d142abc`: published, pending, scheduled and private posts count, see Pass 4) | 0021 summary, rule, example, recommendation, gaps; overview; post-forms doc; eval 01-post-Q6 | includes/functions/posts.php:1183-1184 (`wpuf_posts_submitted_by()`), :1199-1215 (`wpuf_form_posts_count()`) |
| Q15 | wpuf-pro#2021 | Save Draft uses no pack post; the counter listens only on `wpuf_add_post_after_insert` | 0022, 0030 summary, rule, edge, gaps; eval 01-post-Q7, Q10, 06-sub-Q1 | includes/Admin/Subscription.php:45, :63-65; includes/User_Subscription.php:392-413 (`reset_subscription_data()`, quota flag :402) |
| Q16 | wpuf-pro#2019 | One-time pack valid through its expiry day; cancelled once the UTC date is past, like `expired()` | 0033 title, summary, rule, example, gap; eval 06-sub-Q5 | includes/Admin/Subscriptions/Payment_Flow.php:388-396 (`cancel_non_recurring_subscription()`); includes/User_Subscription.php:94-97 (`expired()`) |
| Q17 | wpuf-pro#2010 | `insert_payment()` checks and inserts under a named lock per id; `wpuf_payment_received` only on the first insert; id 0 never looked up | 0038 rule, edge, gaps; subscriptions doc diagram; eval 07-pay-Q8 | includes/Frontend/Payment.php:625-684 (lock :639, first insert only :682-684) |
| Q18 | wpuf-pro#2011 | PayPal subscriptions carry the site key (option `wpuf_paypal_site_key`); other sites' events ignored | 0038 rule and gaps; subscriptions and data-stores docs; eval 07-pay-Q9 | Lib/Gateway/Paypal.php:755-773 (`is_event_for_this_site()`), :779-790 (`site_key()`), :1805 (`custom_id` key); checks at :836, :1154, :2560, :2629, :2697 |
| Q19 | wpuf-pro#2014 | PayPal hooks added once; each webhook event once (transient `wpuf_paypal_event_*`, 30 days; superseded by `f99b7525`: an atomic option claim, see Pass 4); body verified once; capture currency checked | 0036, 0038 rule and gaps; eval 06-sub-Q8, 07-pay-Q8 | Lib/Gateway/Paypal_Gateway.php:88-93 (`setup_hooks()`); Lib/Gateway/Paypal.php:199-213, :263 (`process_webhook()`), :653 (`is_verified_input()`), :311-330 (`process_payment_capture()`), :1975-1983 (stored amount and currency) |
| Q20 | wpuf-pro#2014 | Trial marked used when PayPal reports the subscription `ACTIVE` | 0037 rule, edge, gap; eval 06-sub-Q9 | Lib/Gateway/Paypal.php:845-850 (`handle_subscription_created()`), :965-975 (`create_trial_payment_record()`), :1771-1775 |
| Q21 | wpuf-pro#2014 | No second post-trial record from activation; the sale event records it with cost before tax | 0039 summary, rule, gap; eval 07-pay-Q4 | Lib/Gateway/Paypal.php:2775-2778 (`handle_subscription_activated()`), :1322-1327 (`process_subscription_payment()`) |
| Q22 | wpuf-pro#2032 | Dashboard Payments block and payment mail show the amount paid | 0039 rule, consequences, gaps; eval 07-pay-Q7 | includes/Frontend/Dashboard/Dashboard_Overview.php:526, :541-546 (`payments()`); includes/Frontend/Payment.php:800 (`get_user_notification_content()`) |
| Q23 | wpuf-pro#2032 (follow-up) | PayPal one-time rows store `subtotal` after the discount, so the block can be low by the discount | 0039 gap; subscriptions doc | Lib/Gateway/Paypal.php:385-388, :440-445 |
| Q24 | wpuf-pro#2033 | Classic bank accept fires `wpuf_payment_received` through the shared `insert_payment()` but sends no mails: the frontend payment service is not built in wp-admin on a classic site (4.x behaviour, kept) | 0038 rule and gap; classic-ui-copy; eval 07-pay-Q10 | includes/Legacy/Admin/List_Table_Transactions.php:431-432; includes/Legacy/Frontend/Payment.php:22-23; wpuf.php:353-373 |
| Q25 | wpuf-pro#1996 | Fixed in the add-on; free rule unchanged | 0026 gap and rules for agents | free code unchanged |

## Browser and runtime checks

Local test site, own browser contexts, the UI picked per request with a temporary filter (classic is the stored site value), throwaway `zzadr-` users and content deleted afterwards, no setting changed.

| # | URL or command | Role | UI | Observed | Claim | Result |
|---|---|---|---|---|---|---|
| B1 | `/wp-admin/admin.php?page=wpuf-settings` | admin | classic | stays on the URL; 17 `options.php` forms, no app root | ADR 0001, 0010: classic renders the 4.x page | confirmed |
| B2 | `/wp-admin/admin.php?page=wpuf-settings` | admin | new | redirected to `admin.php?page=wp-user-frontend#/settings?tab=general`; app root present | ADR 0001: old URL redirects to the route | confirmed |
| B3 | POST `/wp-admin/admin-ajax.php` `action=wpuf_submit_post` | admin | classic | 403, body `-1` (action registered, nonce refused) | ADR 0005: classic registers 4.x actions | confirmed |
| B4 | POST `/wp-admin/admin-ajax.php` `action=wpuf_submit_post` | admin | new | 400, body `0` (action not registered) | ADR 0005: new UI has no 4.x actions | confirmed |
| B5 | GET `/wp-json/wpuf/v1` | admin | new | route list includes `login`, `login/2fa`, `login/2fa/method`, `login/lost-password`, `login/reset-password`, `auth/*`, `account/*`, `forms/{id}/submissions`, `forms/{id}/drafts`, `uploads`, `admin/transactions/(accept|reject|delete)`, `user-directories/{id}/members`, `ai-form-builder/*` | ADR 0012, reference/rest-api-and-permissions.md | confirmed |
| B6 | `/wp-login.php` as an unverified user (`_wpuf_user_active` = 0) | zzadr subscriber | classic and new | "Your account is not active. Please check your email for activation link. Click here to resend the activation link"; no login cookie | ADR 0026 | confirmed |
| B7 | `/qa-login/?redirect_to=/qa-account/` then login | zzadr subscriber | classic and new | landed on `/qa-account/` on both UIs (setting has no redirect page) | ADR 0025: `redirect_to` wins | confirmed |
| B8 | `/qa-login/` | visitor | new | React login app mounted (1 app node); classic: PHP form (0 app nodes) | ADR 0009 | confirmed |
| B9 | `/qa-account/` | zzadr subscriber | classic and new | sections in order: Dashboard, Posts, Edit Profile, Change Password, Subscription, Billing Address, then add-on and filter sections | ADR 0029 | confirmed |
| B10 | `/wp-json/wpuf/v1/ai-form-builder/providers` with a REST nonce | zzadr author | new | 403 `wpuf_rest_forbidden` | ADR 0043 | confirmed |
| B11 | WP-CLI `wpuf_form_posts_count()` on forms 1304 and 1343 | CLI | n/a | 13 and 10 published posts, function returns 5 for both | ADR 0021 (corrected: count capped at 5) | corrected |
| B12 | WP-CLI `get_option( wpuf_2fa )` | CLI | n/a | empty array: `enable_2fa` unset, so off | ADR 0028 | confirmed |
| B13 | WP-CLI `get_option( wpuf_general )[admin_ui]` | CLI | n/a | `classic` (left unchanged) | ADR 0010 | confirmed |

## Manual code claims

| # | Doc | Claim | Evidence (file:line at the pinned revision) | Result |
|---|---|---|---|---|
| M1 | 0018 | New post status from `post_status`, default `publish` | includes/Frontend/Forms/Post_Form_Handler.php:215 | confirmed |
| M2 | 0018 | `_nochange` keeps the status on edit | includes/Frontend/Forms/Post_Form_Handler.php:321 | confirmed |
| M3 | 0018 | Unpaid pay-per-post post stays pending on edit | includes/Frontend/Forms/Post_Form_Handler.php:327 | confirmed |
| M4 | 0018 | Classic copy same edit rule | includes/Legacy/Frontend/Frontend_Form_Ajax.php:370 | confirmed |
| M5 | 0019 | Edit needs author or `edit_post` | includes/functions/posts.php:1498 | confirmed |
| M6 | 0019 | Settings and locks only for users without `edit_others_posts` | includes/functions/posts.php:1506 | confirmed |
| M7 | 0019 | Time lock = now + hours on new posts | includes/Frontend/Forms/Post_Form_Handler.php:423 | confirmed |
| M8 | 0019 | Edit through another form refused for non-admins | includes/Frontend/Forms/Post_Form_Handler.php:301 | confirmed |
| M9 | 0020 | New UI delete checks setting, owner, trashes | includes/Frontend/Dashboard/Dashboard_Service.php:258 | confirmed |
| M10 | 0020 | Classic delete does not re-check `enable_post_del` | includes/Legacy/Frontend/Frontend_Dashboard.php:189 | confirmed |
| M11 | 0021 | Entry limit compared with `wpuf_form_posts_count()` | includes/Frontend/Forms/Post_Form_Handler.php:195 | confirmed |
| M12 | 0021 | Count reads only `publish` posts with `get_posts()` default size | includes/functions/posts.php:1182 | corrected |
| M13 | 0022 | Draft flag decides new submission | includes/Frontend/Forms/Post_Form_Handler.php:169 | confirmed |
| M14 | 0022 | Flag cleared after save | includes/Frontend/Forms/Post_Form_Handler.php:437 | confirmed |
| M15 | 0023 | Edit needs login | includes/Frontend/Forms/Post_Form_Handler.php:141 | confirmed |
| M16 | 0023 | Guest with existing e-mail must log in | includes/Frontend/Forms/Post_Form_Handler.php:851 | confirmed |
| M17 | 0023 | Default post owner default 1 | includes/Frontend/Forms/Post_Form_Handler.php:209 | confirmed |
| M18 | 0024 | Guest verify makes the post a draft | includes/Frontend/Forms/Post_Form_Handler.php:238 | confirmed |
| M19 | 0024 | Verify token created and mail sent | includes/Frontend/Forms/Post_Form_Handler.php:569 | confirmed |
| M20 | 0025 | Override flag `register_link_override` | includes/Free/Simple_Login.php:96 | confirmed |
| M21 | 0025 | Redirect order redirect_to, setting, home | includes/Free/Simple_Login.php:989 | confirmed |
| M22 | 0025 | wp-login redirect needs `wp_default_login_redirect` | includes/Free/Simple_Login.php:1015 | confirmed |
| M23 | 0026 | Unverified login refused | includes/Free/Simple_Login.php:1335 | confirmed |
| M24 | 0026 | Activation auto login only for empty or approved status | includes/Free/Simple_Login.php:1443 | confirmed |
| M25 | 0027 | Lost password route rate limited | includes/Platform/REST/Controllers/LoginController.php:225 | confirmed |
| M26 | 0028 | 2FA off by default | includes/TwoFactor/Login_Controller.php:869 | confirmed |
| M27 | 0028 | Challenge only for enrolled users | includes/TwoFactor/Login_Controller.php:292 | confirmed |
| M28 | 0028 | 2FA built on both UIs | wpuf.php:350 | confirmed |
| M29 | 0029 | Account section order and filter | includes/functions/users.php:478 | confirmed |
| M30 | 0029 | Subscription hidden when `show_subscriptions` off or payments off | includes/Frontend/Account/Account_Service.php:73 | confirmed |
| M31 | 0030 | `-1` unlimited | includes/User_Subscription.php:132 | confirmed |
| M32 | 0030 | Count decreased once, quota flag | includes/Admin/Subscriptions/Payment_Flow.php:113 | confirmed |
| M33 | 0031 | Admins bypass gates | includes/Admin/Forms/Form.php:184 | confirmed |
| M34 | 0031 | Pay per post with cost 0 is not charged | includes/Admin/Forms/Form.php:83 | confirmed |
| M35 | 0031 | Guests refused on force-pack forms | includes/Admin/Forms/Form.php:226 | confirmed |
| M36 | 0032 | Pending for pay per post | includes/Admin/Subscriptions/Payment_Flow.php:65 | confirmed |
| M37 | 0032 | Payment received publishes with form status | includes/Admin/Subscriptions/Payment_Flow.php:292 | confirmed |
| M38 | 0033 | Daily cancel of expired one-time packs | includes/Admin/Subscriptions/Payment_Flow.php:390 | confirmed |
| M39 | 0033 | Unlimited when period empty or -1 | includes/User_Subscription.php:208 | confirmed |
| M40 | 0034 | Expiration seam action | includes/Frontend/Forms/Post_Form_Handler.php:964 | confirmed |
| M41 | 0034 | Daily hook scheduled, no free callback | includes/Installer.php:122 | confirmed |
| M42 | 0035 | Featured: stick and decrease | includes/User_Subscription.php:526 | confirmed |
| M43 | 0036 | Bank cancel sets Cancel | includes/Admin/Subscriptions/Payment_Flow.php:347 | confirmed |
| M44 | 0036 | Other gateways cancel through action | includes/Admin/Subscriptions/Payment_Flow.php:349 | confirmed |
| M45 | 0037 | Trial removed after use | includes/Admin/Subscriptions/Payment_Flow.php:455 | confirmed |
| M46 | 0038 | Gateway manager registers PayPal and Bank | Lib/Gateway/Gateway_Manager.php:43 | confirmed |
| M47 | 0038 | Bank accept inserts transaction and fires hook | includes/Platform/Transactions/TransactionService.php:620 | confirmed |
| M48 | 0039 | PayPal cost = amount minus tax | Lib/Gateway/Paypal.php:406 | confirmed |
| M49 | 0039 | Bank cost before tax | includes/Platform/Transactions/TransactionService.php:606 | confirmed |
| M50 | 0040 | Tax shown only when the add-on object says so | includes/Frontend/Checkout/Checkout_Service.php:535 | confirmed |
| M51 | 0041 | Registration needs users_can_register | includes/Frontend/Registration.php:219 | confirmed |
| M52 | 0041 | Refused roles fall back to default role | includes/Frontend/Registration.php:325 | confirmed |
| M53 | 0041 | Same-origin auto login | includes/Frontend/Registration.php:395 | confirmed |
| M54 | 0041 | Forbidden capability list | includes/functions/users.php:1245 | confirmed |
| M55 | 0042 | Placeholder list | includes/Frontend/Forms/Post_Form_Handler.php:987 | confirmed |
| M56 | 0042 | Custom field placeholders | includes/Frontend/Forms/Post_Form_Handler.php:1020 | confirmed |
| M57 | 0043 | AI roles default administrator and editor | includes/AI/RestController.php:434 | confirmed |
| M58 | 0043 | Prompt at most 1000 characters | includes/AI/RestController.php:456 | confirmed |
| M59 | 0044 | Onboarding redirect only on first install | includes/Installer.php:30 | confirmed |
| M60 | 0044 | First install stores new UI | includes/Installer.php:36 | confirmed |
| M61 | 0045 | Restriction fallback when Pro off | includes/Frontend/Shortcode.php:65 | confirmed |
| M62 | 0006 | Guard stops outdated add-on at priority 1 | wpuf.php:255 | confirmed |
| M63 | 0006 | Update button checks nonce and capability | includes/Platform/VersionGuard.php:156 | confirmed |
| M64 | 0010 | UI value and filter | includes/Admin/Ui_Switch.php:76 | confirmed |
| M65 | 0012 | account_attempt_allowed is declared | includes/Platform/REST/RestController.php:269 | corrected |
| M66 | 0016 | PHP and WP minimums | wpuf.php:26 | confirmed |
| M67 | 0046 | Posting lock refuses submissions | includes/Admin/Subscriptions/Pack_Display.php:482 | confirmed |
| M68 | 0046 | Free hooks wpuf_can_post at 20 | includes/Admin/Subscription.php:41 | confirmed |
| M69 | 0047 | Pending edit setting default on | includes/functions/posts.php:1553 | confirmed |
| M70 | 0047 | Publish edit setting default off | includes/functions/posts.php:1554 | confirmed |
| M71 | 0048 | Free pack once per user | includes/Frontend/Checkout/Checkout_Service.php:358 | confirmed |
| M72 | 0048 | Paid pack at registration redirects to payment | includes/Admin/Subscriptions/Pack_Post_Type.php:257 | confirmed |
| M73 | 0049 | Reminder flags in the store | includes/Platform/Stores/UserPackStore.php:28 | confirmed |
| M74 | 0050 | Restricted content kept hidden | includes/Platform/VersionGuard.php:59 | confirmed |
| M75 | 0051 | Admin access default read | includes/Admin.php:235 | confirmed |
| M76 | 0052 | Import statuses | includes/Platform/Tools/ToolsService.php:38 | confirmed |
| M77 | 0053 | Tracking needs opt-in | Lib/Appsero/Insights.php:353 | confirmed |
| M78 | 0054 | Recurring packs keep subscription gateways | includes/Frontend/Checkout/Checkout_Service.php:443 | confirmed |
| M79 | 0055 | Login captcha check on wp_authenticate_user | includes/Free/Simple_Login.php:51 | confirmed |
| M80 | 0005 | Two-factor AJAX actions | includes/TwoFactor/Enrollment_Controller.php:37 | corrected |
| M81 | 0032 | Pay redirect from post_redirect | includes/Admin/Subscription.php:38 | corrected |
| M82 | 0042 | Notification placeholder filter | includes/functions/posts.php:1678 | corrected |

## Citation ledger

One row per unique citation: the documents that use it (first three), the declaration line found, and the result.

| # | Citation | Used in | Evidence | Result |
|---|---|---|---|---|
| 1 | `free:Lib/Appsero/Insights.php::init` | 0053-usage-tracking-is-sent-only-after-the-site-admin-opts-in.md:34 | Lib/Appsero/Insights.php:122 | confirmed |
| 2 | `free:Lib/Gateway/Bank.php::prepare_to_send` | 0038-free-offers-paypal-and-bank-transfer-and-a-bank-order-completes-only-when-an-admin-accepts-it.md:35, reference/settings.md:306 | Lib/Gateway/Bank.php:57 | confirmed |
| 3 | `free:Lib/Gateway/Gateway_Manager.php::register_gateway` | 0038-free-offers-paypal-and-bank-transfer-and-a-bank-order-completes-only-when-an-admin-accepts-it.md:34, reference/subscriptions-payments-and-transactions.md:26 | Lib/Gateway/Gateway_Manager.php:75 | confirmed |
| 4 | `free:Lib/Gateway/Paypal.php` | 0039-gateways-store-transaction-cost-before-tax-with-tax-in-its-own-column.md:34, reference/settings.md:118 | Lib/Gateway/Paypal.php | confirmed (file) |
| 5 | `free:Lib/Gateway/Paypal.php::__construct` | reference/settings.md:227, reference/settings.md:228 | Lib/Gateway/Paypal.php:25 | confirmed |
| 6 | `free:Lib/Gateway/Paypal.php::cancel_subscription` | 0036-cancelling-a-subscription-ends-a-bank-pack-at-once-and-asks-the-gateway-for-other-packs.md:34 | Lib/Gateway/Paypal.php:888 | confirmed |
| 7 | `free:Lib/Gateway/Paypal.php::get_access_token` | reference/settings.md:224, reference/settings.md:225 | Lib/Gateway/Paypal.php:690 | confirmed |
| 8 | `free:Lib/Gateway/Paypal.php::get_error_page_url` | reference/settings.md:229 | Lib/Gateway/Paypal.php:1402 | confirmed |
| 9 | `free:Lib/Gateway/Paypal.php::get_or_create_plan` | reference/settings.md:214 | Lib/Gateway/Paypal.php:1949 | confirmed |
| 10 | `free:Lib/Gateway/Paypal.php::payment_options` | reference/settings.md:224, reference/settings.md:225, reference/settings.md:226 (+6) | Lib/Gateway/Paypal.php:1277 | confirmed |
| 11 | `free:Lib/Gateway/Paypal.php::plan_matches_pack` | reference/settings.md:214 | Lib/Gateway/Paypal.php:1908 | confirmed |
| 12 | `free:Lib/Gateway/Paypal.php::prepare_to_send` | reference/settings.md:306 | Lib/Gateway/Paypal.php:1483 | confirmed |
| 13 | `free:Lib/Gateway/Paypal_Gateway.php::init` | reference/settings.md:227, reference/settings.md:228 | Lib/Gateway/Paypal_Gateway.php:66 | confirmed |
| 14 | `free:Lib/Gateway/gateway-functions.php::wpuf_get_active_gateway_configs` | reference/settings.md:222 | Lib/Gateway/gateway-functions.php:146 | confirmed |
| 15 | `free:Lib/WeDevs_Insights.php::__construct` | 0053-usage-tracking-is-sent-only-after-the-site-admin-opts-in.md:33, eval/business-questions.md:897 | Lib/WeDevs_Insights.php:27 | confirmed |
| 16 | `free:includes/AI/Config.php::get_providers` | 0043-only-administrators-and-editors-may-use-the-ai-form-builder-and-ai-may-change-a-form-only-for-users-who-can-edit-it.md:36 | includes/AI/Config.php:29 | confirmed |
| 17 | `free:includes/AI/RestController.php` | 0012-every-rest-route-uses-one-base-controller-caps-and-rate-limits-on-public-auth-routes.md:38, reference/rest-api-and-permissions.md:28 | includes/AI/RestController.php | confirmed (file) |
| 18 | `free:includes/AI/RestController.php::can_use_ai` | 0043-only-administrators-and-editors-may-use-the-ai-form-builder-and-ai-may-change-a-form-only-for-users-who-can-edit-it.md:33 | includes/AI/RestController.php:359 | confirmed |
| 19 | `free:includes/AI/RestController.php::check_permission` | 0043-only-administrators-and-editors-may-use-the-ai-form-builder-and-ai-may-change-a-form-only-for-users-who-can-edit-it.md:33, eval/business-questions.md:673 | includes/AI/RestController.php:414 | confirmed |
| 20 | `free:includes/AI/RestController.php::register_routes` | 0043-only-administrators-and-editors-may-use-the-ai-form-builder-and-ai-may-change-a-form-only-for-users-who-can-edit-it.md:34 | includes/AI/RestController.php:135 | confirmed |
| 21 | `free:includes/AI/RestController.php::validate_prompt` | 0043-only-administrators-and-editors-may-use-the-ai-form-builder-and-ai-may-change-a-form-only-for-users-who-can-edit-it.md:35, eval/business-questions.md:689 | includes/AI/RestController.php:451 | confirmed |
| 22 | `free:includes/AI_Manager.php::get_ai_settings` | reference/settings.md:239 | includes/AI_Manager.php:91 | confirmed |
| 23 | `free:includes/Admin.php::block_admin_access` | 0051-users-without-the-admin-area-access-capability-are-sent-to-the-home-page-from-wp-admin.md:32, eval/business-questions.md:881, reference/settings.md:133 | includes/Admin.php:227 | confirmed |
| 24 | `free:includes/Admin/App/AppPage.php::SLUG` | 0001-every-admin-screen-is-one-react-app-and-old-admin-urls-redirect-to-its-routes.md:35 | includes/Admin/App/AppPage.php:32 | confirmed |
| 25 | `free:includes/Admin/App/AppPage.php::load` | reference/admin-app-and-screens.md:22 | includes/Admin/App/AppPage.php:145 | confirmed |
| 26 | `free:includes/Admin/App/AppPage.php::route_style_tag` | 0001-every-admin-screen-is-one-react-app-and-old-admin-urls-redirect-to-its-routes.md:37 | includes/Admin/App/AppPage.php:281 | confirmed |
| 27 | `free:includes/Admin/App/AppPage.php::routes` | 0001-every-admin-screen-is-one-react-app-and-old-admin-urls-redirect-to-its-routes.md:36, reference/admin-app-and-screens.md:36 | includes/Admin/App/AppPage.php:85 | confirmed |
| 28 | `free:includes/Admin/Forms/Admin_Form_Builder.php::localize_data` | reference/settings.md:138, reference/settings.md:140, reference/settings.md:141 (+2) | includes/Admin/Forms/Admin_Form_Builder.php:264 | confirmed |
| 29 | `free:includes/Admin/Forms/Form.php::get_subs_fallback_cost` | reference/settings.md:303 | includes/Admin/Forms/Form.php:149 | confirmed |
| 30 | `free:includes/Admin/Forms/Form.php::is_charging_enabled` | 0031-a-charged-form-decides-between-pack-pay-per-post-and-fallback-cost-before-it-accepts-a-post.md:32, eval/business-questions.md:481 | includes/Admin/Forms/Form.php:76 | confirmed |
| 31 | `free:includes/Admin/Forms/Form.php::is_submission_open` | 0023-guests-may-post-only-on-guest-forms-and-get-an-account-when-the-form-asks-for-their-details.md:36, 0030-subscription-post-limits-are-counted-per-post-type-and-a-post-uses-up-one-count-only-once.md:36, 0031-a-charged-form-decides-between-pack-pay-per-post-and-fallback-cost-before-it-accepts-a-post.md:33 (+4) | includes/Admin/Forms/Form.php:170 | confirmed |
| 32 | `free:includes/Admin/Forms/Post/Templates/Post_Form_Template_Guest_Post_Recurring.php::__construct` | reference/settings.md:269, reference/settings.md:270, reference/settings.md:302 | includes/Admin/Forms/Post/Templates/Post_Form_Template_Guest_Post_Recurring.php:14 | confirmed |
| 33 | `free:includes/Admin/Forms/Post/Templates/Post_Form_Template_Paid_Guest_Post.php::__construct` | reference/settings.md:302, reference/settings.md:304 | includes/Admin/Forms/Post/Templates/Post_Form_Template_Paid_Guest_Post.php:14 | confirmed |
| 34 | `free:includes/Admin/Forms/Post/Templates/Post_Form_Template_Post.php::__construct` | reference/settings.md:280, reference/settings.md:308, reference/settings.md:309 (+1) | includes/Admin/Forms/Post/Templates/Post_Form_Template_Post.php:12 | confirmed |
| 35 | `free:includes/Admin/Forms/Post/Templates/Post_Form_Template_Video.php::__construct` | reference/settings.md:278, reference/settings.md:280, reference/settings.md:295 (+4) | includes/Admin/Forms/Post/Templates/Post_Form_Template_Video.php:12 | confirmed |
| 36 | `free:includes/Admin/Forms/Template_Picker.php::data` | reference/settings.md:272 | includes/Admin/Forms/Template_Picker.php:30 | confirmed |
| 37 | `free:includes/Admin/Guest_Verify_Resend.php::resend` | reference/settings.md:144, reference/settings.md:232 | includes/Admin/Guest_Verify_Resend.php:143 | confirmed |
| 38 | `free:includes/Admin/Menu.php::admin_menu` | reference/settings.md:211 | includes/Admin/Menu.php:18 | confirmed |
| 39 | `free:includes/Admin/Posting.php::render_form` | reference/settings.md:135 | includes/Admin/Posting.php:392 | confirmed |
| 40 | `free:includes/Admin/Screens/AiFormBuilder.php::localize_data` | reference/settings.md:239 | includes/Admin/Screens/AiFormBuilder.php:127 | confirmed |
| 41 | `free:includes/Admin/Screens/Registry.php::classic` | 0001-every-admin-screen-is-one-react-app-and-old-admin-urls-redirect-to-its-routes.md:40, reference/admin-app-and-screens.md:23 | includes/Admin/Screens/Registry.php:105 | confirmed |
| 42 | `free:includes/Admin/Screens/Registry.php::load` | 0001-every-admin-screen-is-one-react-app-and-old-admin-urls-redirect-to-its-routes.md:38, reference/admin-app-and-screens.md:23 | includes/Admin/Screens/Registry.php:103 | confirmed |
| 43 | `free:includes/Admin/Screens/Registry.php::load_and_redirect` | 0001-every-admin-screen-is-one-react-app-and-old-admin-urls-redirect-to-its-routes.md:38 | includes/Admin/Screens/Registry.php:195 | confirmed |
| 44 | `free:includes/Admin/Screens/Screen.php::app_routes` | 0001-every-admin-screen-is-one-react-app-and-old-admin-urls-redirect-to-its-routes.md:36, reference/admin-app-and-screens.md:27 | includes/Admin/Screens/Screen.php:112 | confirmed |
| 45 | `free:includes/Admin/Screens/Transactions.php::app_globals` | reference/settings.md:211 | includes/Admin/Screens/Transactions.php:92 | confirmed |
| 46 | `free:includes/Admin/Subscription.php::get_subscription_meta` | reference/settings.md:352, reference/settings.md:353, reference/settings.md:354 (+13) | includes/Admin/Subscription.php:103 | confirmed |
| 47 | `free:includes/Admin/Subscriptions/Pack_Display.php::force_pack_notice` | reference/settings.md:212 | includes/Admin/Subscriptions/Pack_Display.php:424 | confirmed |
| 48 | `free:includes/Admin/Subscriptions/Pack_Display.php::force_pack_permission` | 0031-a-charged-form-decides-between-pack-pay-per-post-and-fallback-cost-before-it-accepts-a-post.md:36, 0046-a-locked-user-cannot-submit-any-post-and-the-wpuf-can-post-filter-has-the-last-word-on-posting.md:36, eval/business-questions.md:785 | includes/Admin/Subscriptions/Pack_Display.php:458 | confirmed |
| 49 | `free:includes/Admin/Subscriptions/Pack_Fields.php::get_fields` | reference/settings.md:345, reference/settings.md:356, reference/settings.md:357 (+2) | includes/Admin/Subscriptions/Pack_Fields.php:148 | confirmed |
| 50 | `free:includes/Admin/Subscriptions/Pack_Post_Type.php::after_registration` | 0048-a-free-pack-is-activated-once-per-user-and-a-paid-pack-picked-at-registration-sends-the-user-to-payment.md:36 | includes/Admin/Subscriptions/Pack_Post_Type.php:230 | confirmed |
| 51 | `free:includes/Admin/Subscriptions/Pack_Post_Type.php::register_post_type` | 0007-the-new-ui-has-one-save-path-per-data-type.md:36 | includes/Admin/Subscriptions/Pack_Post_Type.php:45 | confirmed |
| 52 | `free:includes/Admin/Subscriptions/Payment_Flow.php` | reference/subscriptions-payments-and-transactions.md:23 | includes/Admin/Subscriptions/Payment_Flow.php | confirmed (file) |
| 53 | `free:includes/Admin/Subscriptions/Payment_Flow.php::cancel_non_recurring_subscription` | 0033-a-non-recurring-pack-is-cancelled-by-a-daily-job-after-its-expiry-day.md:35, eval/business-questions.md:497 | includes/Admin/Subscriptions/Payment_Flow.php:379 | confirmed |
| 54 | `free:includes/Admin/Subscriptions/Payment_Flow.php::handle_post_publish` | 0032-a-pay-per-post-post-stays-pending-until-its-payment-completes-and-then-gets-the-form-status.md:35, eval/business-questions.md:577 | includes/Admin/Subscriptions/Payment_Flow.php:266 | confirmed |
| 55 | `free:includes/Admin/Subscriptions/Payment_Flow.php::monitor_new_draft_post` | 0022-a-saved-draft-counts-as-a-new-submission-until-its-first-submit.md:38 | includes/Admin/Subscriptions/Payment_Flow.php:141 | confirmed |
| 56 | `free:includes/Admin/Subscriptions/Payment_Flow.php::monitor_new_post` | 0030-subscription-post-limits-are-counted-per-post-type-and-a-post-uses-up-one-count-only-once.md:35, 0032-a-pay-per-post-post-stays-pending-until-its-payment-completes-and-then-gets-the-form-status.md:34, eval/business-questions.md:433 | includes/Admin/Subscriptions/Payment_Flow.php:79 | confirmed |
| 57 | `free:includes/Admin/Subscriptions/Payment_Flow.php::payment_received` | 0032-a-pay-per-post-post-stays-pending-until-its-payment-completes-and-then-gets-the-form-status.md:35, 0049-free-keeps-pack-expiry-reminder-flags-and-clears-them-on-a-new-purchase-while-an-add-on-sends-the-reminders.md:34 | includes/Admin/Subscriptions/Payment_Flow.php:227 | confirmed |
| 58 | `free:includes/Admin/Subscriptions/Payment_Flow.php::post_redirect` | 0032-a-pay-per-post-post-stays-pending-until-its-payment-completes-and-then-gets-the-form-status.md:37 | includes/Admin/Subscriptions/Payment_Flow.php:176 | confirmed |
| 59 | `free:includes/Admin/Subscriptions/Payment_Flow.php::reset_trial` | 0037-a-pack-trial-is-offered-only-once-per-user.md:33, eval/business-questions.md:561 | includes/Admin/Subscriptions/Payment_Flow.php:453 | confirmed |
| 60 | `free:includes/Admin/Subscriptions/Payment_Flow.php::set_pending` | 0032-a-pay-per-post-post-stays-pending-until-its-payment-completes-and-then-gets-the-form-status.md:33, eval/business-questions.md:465 | includes/Admin/Subscriptions/Payment_Flow.php:50 | confirmed |
| 61 | `free:includes/Admin/Subscriptions/Payment_Flow.php::set_post_status` | 0032-a-pay-per-post-post-stays-pending-until-its-payment-completes-and-then-gets-the-form-status.md:35 | includes/Admin/Subscriptions/Payment_Flow.php:286 | confirmed |
| 62 | `free:includes/Admin/Subscriptions/Payment_Flow.php::user_subscription_cancel` | 0036-cancelling-a-subscription-ends-a-bank-pack-at-once-and-asks-the-gateway-for-other-packs.md:33, eval/business-questions.md:545 | includes/Admin/Subscriptions/Payment_Flow.php:316 | confirmed |
| 63 | `free:includes/Admin/Subscriptions/User_Profile.php::profile_subscription_update` | reference/settings.md:328, reference/settings.md:329 | includes/Admin/Subscriptions/User_Profile.php:357 | confirmed |
| 64 | `free:includes/Admin/Ui_Switch.php::classic_footer_text` | 0010-one-site-wide-switch-picks-the-new-ui-or-the-frozen-classic-ui.md:37 | includes/Admin/Ui_Switch.php:100 | confirmed |
| 65 | `free:includes/Admin/Ui_Switch.php::handle_site_switch` | 0010-one-site-wide-switch-picks-the-new-ui-or-the-frozen-classic-ui.md:37, eval/business-questions.md:769 | includes/Admin/Ui_Switch.php:404 | confirmed |
| 66 | `free:includes/Admin/Ui_Switch.php::is_classic_site` | 0010-one-site-wide-switch-picks-the-new-ui-or-the-frozen-classic-ui.md:36, reference/classic-ui-copy.md:22 | includes/Admin/Ui_Switch.php:226 | confirmed |
| 67 | `free:includes/Admin/Ui_Switch.php::screens` | reference/admin-app-and-screens.md:28 | includes/Admin/Ui_Switch.php:129 | confirmed |
| 68 | `free:includes/Admin/Ui_Switch.php::site_ui` | 0010-one-site-wide-switch-picks-the-new-ui-or-the-frozen-classic-ui.md:36, reference/settings.md:132 | includes/Admin/Ui_Switch.php:200 | confirmed |
| 69 | `free:includes/Admin/Upgrades.php::needs_update` | reference/upgrades-and-version-guards.md:22 | includes/Admin/Upgrades.php:60 | confirmed |
| 70 | `free:includes/Admin/Upgrades.php::perform_updates` | reference/upgrades-and-version-guards.md:22 | includes/Admin/Upgrades.php:78 | confirmed |
| 71 | `free:includes/Ajax.php::__construct` | 0005-wpuf-scripts-use-wpuf-v1-rest-on-the-new-ui-and-admin-ajax-only-on-the-classic-ui.md:37 | includes/Ajax.php:25 | confirmed |
| 72 | `free:includes/Ajax/Upload_Ajax.php` | 0005-wpuf-scripts-use-wpuf-v1-rest-on-the-new-ui-and-admin-ajax-only-on-the-classic-ui.md:38 | includes/Ajax/Upload_Ajax.php | confirmed (file) |
| 73 | `free:includes/Blocks/PostForm.php::get_editor_data` | reference/settings.md:271, reference/settings.md:277, reference/settings.md:281 (+2) | includes/Blocks/PostForm.php:111 | confirmed |
| 74 | `free:includes/Blocks/PostForm.php::render` | reference/settings.md:317 | includes/Blocks/PostForm.php:273 | confirmed |
| 75 | `free:includes/Blocks/SubscriptionPacks.php::render` | reference/settings.md:416, reference/settings.md:417, reference/settings.md:439 | includes/Blocks/SubscriptionPacks.php:129 | confirmed |
| 76 | `free:includes/Builder/FormSave.php::save` | reference/form-builder-and-fields.md:23, reference/settings.md:105 | includes/Builder/FormSave.php:43 | confirmed |
| 77 | `free:includes/Builder/HookBridge.php` | 0004-old-builder-php-hooks-keep-firing-inside-react-and-vue-only-hooks-are-deprecated.md:36, reference/form-builder-and-fields.md:26 | includes/Builder/HookBridge.php | confirmed (file) |
| 78 | `free:includes/Builder/HookBridge.php::collect_settings_row` | reference/settings.md:272 | includes/Builder/HookBridge.php:169 | confirmed |
| 79 | `free:includes/Builder/HookBridge.php::post_row_value` | reference/settings.md:311, reference/settings.md:312, reference/settings.md:313 (+1) | includes/Builder/HookBridge.php:230 | confirmed |
| 80 | `free:includes/Builder/HookDeprecations.php::BRIDGED` | 0004-old-builder-php-hooks-keep-firing-inside-react-and-vue-only-hooks-are-deprecated.md:37 | includes/Builder/HookDeprecations.php:79 | confirmed |
| 81 | `free:includes/Builder/HookDeprecations.php::HOOKS` | 0004-old-builder-php-hooks-keep-firing-inside-react-and-vue-only-hooks-are-deprecated.md:37, reference/form-builder-and-fields.md:26 | includes/Builder/HookDeprecations.php:56 | confirmed |
| 82 | `free:includes/Builder/HookDeprecations.php::OPTION` | 0004-old-builder-php-hooks-keep-firing-inside-react-and-vue-only-hooks-are-deprecated.md:37 | includes/Builder/HookDeprecations.php:44 | confirmed |
| 83 | `free:includes/Fields/Form_Field_Cloudflare_Turnstile.php::render` | reference/settings.md:140 | includes/Fields/Form_Field_Cloudflare_Turnstile.php:25 | confirmed |
| 84 | `free:includes/Free/Edit_Profile.php::shortcode` | reference/settings.md:142 | includes/Free/Edit_Profile.php:22 | confirmed |
| 85 | `free:includes/Free/Form_Settings_Preview.php::form_settings_preview_general` | reference/settings.md:283, reference/settings.md:284, reference/settings.md:285 | includes/Free/Form_Settings_Preview.php:43 | confirmed |
| 86 | `free:includes/Free/Form_Settings_Preview.php::form_settings_preview_notification` | reference/settings.md:311, reference/settings.md:312, reference/settings.md:313 (+1) | includes/Free/Form_Settings_Preview.php:97 | confirmed |
| 87 | `free:includes/Free/Form_Settings_Preview.php::form_settings_preview_post_expiration` | reference/settings.md:327, reference/settings.md:328, reference/settings.md:329 (+2) | includes/Free/Form_Settings_Preview.php:188 | confirmed |
| 88 | `free:includes/Free/Promo_Pages.php::admin_menu` | reference/settings.md:211 | includes/Free/Promo_Pages.php:93 | confirmed |
| 89 | `free:includes/Free/Settings_Preview.php` | 0040-free-checkout-has-no-tax-or-coupon-logic-of-its-own-and-shows-them-only-when-an-add-on-provides-them.md:36, reference/settings.md:123 | includes/Free/Settings_Preview.php | confirmed (file) |
| 90 | `free:includes/Free/Settings_Preview.php::pro_settings` | reference/settings.md:421 | includes/Free/Settings_Preview.php:109 | confirmed |
| 91 | `free:includes/Free/Simple_Login.php::activation_user_registration` | 0026-an-account-that-has-not-been-activated-by-e-mail-cannot-log-in.md:33, eval/business-questions.md:289, reference/registration-login-and-profile.md:22 (+1) | includes/Free/Simple_Login.php:1352 | confirmed |
| 92 | `free:includes/Free/Simple_Login.php::add_custom_fields` | reference/settings.md:137, reference/settings.md:185 | includes/Free/Simple_Login.php:110 | confirmed |
| 93 | `free:includes/Free/Simple_Login.php::default_login_redirect` | 0025-the-wpuf-login-page-replaces-wp-login-links-only-when-the-override-is-on-and-redirects-follow-a-fixed-order.md:35, eval/business-questions.md:257, reference/settings.md:182 (+1) | includes/Free/Simple_Login.php:1014 | confirmed |
| 94 | `free:includes/Free/Simple_Login.php::default_turnstile_verify` | reference/settings.md:139, reference/settings.md:141, reference/settings.md:186 | includes/Free/Simple_Login.php:723 | confirmed |
| 95 | `free:includes/Free/Simple_Login.php::default_wp_login_override` | reference/settings.md:181, reference/settings.md:182, reference/settings.md:183 | includes/Free/Simple_Login.php:1647 | confirmed |
| 96 | `free:includes/Free/Simple_Login.php::detect_login_message` | reference/settings.md:184 | includes/Free/Simple_Login.php:1779 | confirmed |
| 97 | `free:includes/Free/Simple_Login.php::email_reset_pass` | 0027-lost-and-reset-password-run-on-the-wpuf-login-page-and-are-rate-limited-on-the-new-ui.md:34 | includes/Free/Simple_Login.php:1514 | confirmed |
| 98 | `free:includes/Free/Simple_Login.php::filter_login_url` | 0025-the-wpuf-login-page-replaces-wp-login-links-only-when-the-override-is-on-and-redirects-follow-a-fixed-order.md:33 | includes/Free/Simple_Login.php:288 | confirmed |
| 99 | `free:includes/Free/Simple_Login.php::filter_logout_url` | 0025-the-wpuf-login-page-replaces-wp-login-links-only-when-the-override-is-on-and-redirects-follow-a-fixed-order.md:33 | includes/Free/Simple_Login.php:304 | confirmed |
| 100 | `free:includes/Free/Simple_Login.php::filter_lostpassword_url` | 0025-the-wpuf-login-page-replaces-wp-login-links-only-when-the-override-is-on-and-redirects-follow-a-fixed-order.md:33, eval/business-questions.md:241 | includes/Free/Simple_Login.php:320 | confirmed |
| 101 | `free:includes/Free/Simple_Login.php::get_login_redirect_link` | 0025-the-wpuf-login-page-replaces-wp-login-links-only-when-the-override-is-on-and-redirects-follow-a-fixed-order.md:34, eval/business-questions.md:225, reference/settings.md:182 | includes/Free/Simple_Login.php:981 | confirmed |
| 102 | `free:includes/Free/Simple_Login.php::get_login_url` | reference/settings.md:181 | includes/Free/Simple_Login.php:248 | confirmed |
| 103 | `free:includes/Free/Simple_Login.php::get_registration_url` | reference/settings.md:180 | includes/Free/Simple_Login.php:266 | confirmed |
| 104 | `free:includes/Free/Simple_Login.php::is_override_enabled` | 0025-the-wpuf-login-page-replaces-wp-login-links-only-when-the-override-is-on-and-redirects-follow-a-fixed-order.md:33, eval/business-questions.md:241, reference/settings.md:179 | includes/Free/Simple_Login.php:95 | confirmed |
| 105 | `free:includes/Free/Simple_Login.php::login_form` | reference/registration-login-and-profile.md:22, reference/settings.md:139, reference/settings.md:186 | includes/Free/Simple_Login.php:411 | confirmed |
| 106 | `free:includes/Free/Simple_Login.php::login_form_scripts` | reference/settings.md:185 | includes/Free/Simple_Login.php:154 | confirmed |
| 107 | `free:includes/Free/Simple_Login.php::login_page_renders_wpuf_form` | reference/settings.md:181 | includes/Free/Simple_Login.php:348 | confirmed |
| 108 | `free:includes/Free/Simple_Login.php::login_popup` | reference/settings.md:184, reference/settings.md:186 | includes/Free/Simple_Login.php:1806 | confirmed |
| 109 | `free:includes/Free/Simple_Login.php::process_login` | reference/registration-login-and-profile.md:22 | includes/Free/Simple_Login.php:788 | confirmed |
| 110 | `free:includes/Free/Simple_Login.php::retrieve_password` | 0027-lost-and-reset-password-run-on-the-wpuf-login-page-and-are-rate-limited-on-the-new-ui.md:34 | includes/Free/Simple_Login.php:1253 | confirmed |
| 111 | `free:includes/Free/Simple_Login.php::sign_in` | reference/settings.md:137, reference/settings.md:138, reference/settings.md:185 | includes/Free/Simple_Login.php:824 | confirmed |
| 112 | `free:includes/Free/Simple_Login.php::successfully_authenticate` | 0026-an-account-that-has-not-been-activated-by-e-mail-cannot-log-in.md:32, eval/business-questions.md:273 | includes/Free/Simple_Login.php:1328 | confirmed |
| 113 | `free:includes/Free/Simple_Login.php::validate_custom_fields` | 0055-captcha-fields-are-checked-on-the-server-for-the-forms-that-show-them.md:36, reference/settings.md:185 | includes/Free/Simple_Login.php:182 | confirmed |
| 114 | `free:includes/Free/Simple_Login.php::wp_login_post_skips_wpuf_captcha` | reference/settings.md:139, reference/settings.md:186 | includes/Free/Simple_Login.php:1698 | confirmed |
| 115 | `free:includes/Frontend.php::enqueue_kit_utilities` | 0013-the-react-frontend-uses-scoped-tailwind-4-on-kit-ui-primitives.md:37 | includes/Frontend.php:56 | confirmed |
| 116 | `free:includes/Frontend.php::print_custom_css` | reference/settings.md:142 | includes/Frontend.php:558 | confirmed |
| 117 | `free:includes/Frontend.php::show_admin_bar` | reference/settings.md:131 | includes/Frontend.php:578 | confirmed |
| 118 | `free:includes/Frontend/Account/Account_Service.php` | 0029-the-account-page-shows-the-dashboard-and-post-type-sections-first-and-hides-the-subscription-section-when-payments-are-off.md:35 | includes/Frontend/Account/Account_Service.php | confirmed (file) |
| 119 | `free:includes/Frontend/Account/Account_Service.php::profile` | reference/settings.md:290 | includes/Frontend/Account/Account_Service.php:303 | confirmed |
| 120 | `free:includes/Frontend/Account/Account_Service.php::sections` | eval/business-questions.md:417, reference/registration-login-and-profile.md:25 | includes/Frontend/Account/Account_Service.php:61 | confirmed |
| 121 | `free:includes/Frontend/Appearance.php::Appearance` | reference/settings.md:241, reference/settings.md:242, reference/settings.md:243 (+2) | includes/Frontend/Appearance.php:24 | confirmed |
| 122 | `free:includes/Frontend/Appearance.php::variables` | reference/settings.md:240 | includes/Frontend/Appearance.php:55 | confirmed |
| 123 | `free:includes/Frontend/Billing/Billing_Address.php::register_plugin_scripts` | reference/settings.md:136 | includes/Frontend/Billing/Billing_Address.php:38 | confirmed |
| 124 | `free:includes/Frontend/Bundles.php::styles` | 0013-the-react-frontend-uses-scoped-tailwind-4-on-kit-ui-primitives.md:37, reference/frontend-render-and-styling.md:26 | includes/Frontend/Bundles.php:161 | confirmed |
| 125 | `free:includes/Frontend/Checkout/Checkout_Service.php` | 0040-free-checkout-has-no-tax-or-coupon-logic-of-its-own-and-shows-them-only-when-an-add-on-provides-them.md:34 | includes/Frontend/Checkout/Checkout_Service.php | confirmed (file) |
| 126 | `free:includes/Frontend/Checkout/Checkout_Service.php::activate_free_pack` | 0048-a-free-pack-is-activated-once-per-user-and-a-paid-pack-picked-at-registration-sends-the-user-to-payment.md:34, eval/business-questions.md:865 | includes/Frontend/Checkout/Checkout_Service.php:347 | confirmed |
| 127 | `free:includes/Frontend/Checkout/Checkout_Service.php::recurring_gateways` | 0054-recurring-packs-offer-only-gateways-that-support-subscriptions-on-the-new-ui-while-the-classic-ui-still-offers-bank.md:33, eval/business-questions.md:817 | includes/Frontend/Checkout/Checkout_Service.php:433 | confirmed |
| 128 | `free:includes/Frontend/Checkout/Checkout_Service.php::request` | reference/settings.md:335 | includes/Frontend/Checkout/Checkout_Service.php:147 | confirmed |
| 129 | `free:includes/Frontend/Checkout/Checkout_Service.php::schema` | reference/settings.md:335 | includes/Frontend/Checkout/Checkout_Service.php:638 | confirmed |
| 130 | `free:includes/Frontend/Checkout/Checkout_Service.php::tax` | eval/business-questions.md:641 | includes/Frontend/Checkout/Checkout_Service.php:526 | confirmed |
| 131 | `free:includes/Frontend/Dashboard/Dashboard_Overview.php::Dashboard_Overview` | reference/settings.md:162, reference/settings.md:164, reference/settings.md:165 (+4) | includes/Frontend/Dashboard/Dashboard_Overview.php:25 | confirmed |
| 132 | `free:includes/Frontend/Dashboard/Dashboard_Overview.php::actions` | reference/settings.md:163 | includes/Frontend/Dashboard/Dashboard_Overview.php:216 | confirmed |
| 133 | `free:includes/Frontend/Dashboard/Dashboard_Overview.php::profile` | reference/settings.md:434 | includes/Frontend/Dashboard/Dashboard_Overview.php:165 | confirmed |
| 134 | `free:includes/Frontend/Dashboard/Dashboard_Service.php::delete_post` | 0020-deleting-a-post-from-the-frontend-dashboard-moves-it-to-the-trash-and-obeys-the-delete-setting.md:34, eval/business-questions.md:113, reference/post-forms-and-submission.md:26 | includes/Frontend/Dashboard/Dashboard_Service.php:243 | confirmed |
| 135 | `free:includes/Frontend/Dashboard/Dashboard_Service.php::page` | reference/settings.md:439 | includes/Frontend/Dashboard/Dashboard_Service.php:182 | confirmed |
| 136 | `free:includes/Frontend/Dashboard/Dashboard_Service.php::query_args` | reference/settings.md:414 | includes/Frontend/Dashboard/Dashboard_Service.php:330 | confirmed |
| 137 | `free:includes/Frontend/Forms/Form_Schema.php` | 0021-a-form-entry-limit-counts-the-published-posts-of-the-form-and-refuses-new-submissions-at-the-limit.md:35 | includes/Frontend/Forms/Form_Schema.php | confirmed (file) |
| 138 | `free:includes/Frontend/Forms/Form_Schema.php::Form_Schema` | reference/settings.md:269, reference/settings.md:270, reference/settings.md:278 (+30) | includes/Frontend/Forms/Form_Schema.php:28 | confirmed |
| 139 | `free:includes/Frontend/Forms/Form_Schema.php::build` | reference/settings.md:269, reference/settings.md:270, reference/settings.md:278 (+7) | includes/Frontend/Forms/Form_Schema.php:222 | confirmed |
| 140 | `free:includes/Frontend/Forms/Form_Schema.php::build_profile` | reference/settings.md:279, reference/settings.md:282, reference/settings.md:292 | includes/Frontend/Forms/Form_Schema.php:343 | confirmed |
| 141 | `free:includes/Frontend/Forms/Form_Schema.php::create_state` | reference/settings.md:299 | includes/Frontend/Forms/Form_Schema.php:630 | confirmed |
| 142 | `free:includes/Frontend/Forms/Form_Schema.php::guest_facts` | reference/settings.md:295, reference/settings.md:296 | includes/Frontend/Forms/Form_Schema.php:916 | confirmed |
| 143 | `free:includes/Frontend/Forms/Form_Schema.php::submit_locked` | reference/settings.md:319, reference/settings.md:320, reference/settings.md:321 (+2) | includes/Frontend/Forms/Form_Schema.php:741 | confirmed |
| 144 | `free:includes/Frontend/Forms/Form_Schema.php::value_of` | reference/settings.md:343 | includes/Frontend/Forms/Form_Schema.php:1341 | confirmed |
| 145 | `free:includes/Frontend/Forms/Post_Form_Handler.php::get_notification_settings` | 0042-post-notification-mails-replace-fixed-placeholders-and-custom-field-placeholders.md:33 | includes/Frontend/Forms/Post_Form_Handler.php:759 | confirmed |
| 146 | `free:includes/Frontend/Forms/Post_Form_Handler.php::is_events_calendar_post_type` | reference/settings.md:307 | includes/Frontend/Forms/Post_Form_Handler.php:743 | confirmed |
| 147 | `free:includes/Frontend/Forms/Post_Form_Handler.php::prepare_mail_body` | 0042-post-notification-mails-replace-fixed-placeholders-and-custom-field-placeholders.md:34, eval/business-questions.md:657 | includes/Frontend/Forms/Post_Form_Handler.php:971 | confirmed |
| 148 | `free:includes/Frontend/Forms/Post_Form_Handler.php::send_mail_for_guest` | 0024-guest-e-mail-verification-keeps-the-post-as-a-draft-until-the-link-is-opened.md:35, eval/business-questions.md:193, reference/settings.md:220 (+11) | includes/Frontend/Forms/Post_Form_Handler.php:496 | confirmed |
| 149 | `free:includes/Frontend/Forms/Post_Form_Handler.php::submit_post` | 0018-a-new-post-gets-the-form-post-status-and-an-edit-gets-the-form-edit-status.md:34, 0019-only-the-author-or-an-editor-may-edit-a-post-from-the-frontend-and-edit-locks-apply-to-authors.md:36, 0021-a-form-entry-limit-counts-the-published-posts-of-the-form-and-refuses-new-submissions-at-the-limit.md:34 (+26) | includes/Frontend/Forms/Post_Form_Handler.php:39 | confirmed |
| 150 | `free:includes/Frontend/Forms/Post_Form_Handler.php::wpuf_get_post_user` | 0023-guests-may-post-only-on-guest-forms-and-get-an-account-when-the-form-asks-for-their-details.md:34, eval/business-questions.md:177, reference/settings.md:144 (+6) | includes/Frontend/Forms/Post_Form_Handler.php:802 | confirmed |
| 151 | `free:includes/Frontend/Forms/Post_Form_Handler.php::wpuf_user_subscription_pack` | 0034-free-stores-post-expiration-dates-from-the-pack-and-leaves-applying-them-to-an-add-on.md:33, eval/business-questions.md:513, reference/settings.md:350 (+3) | includes/Frontend/Forms/Post_Form_Handler.php:914 | confirmed |
| 152 | `free:includes/Frontend/Forms/Submission_Service.php::draft` | reference/frontend-render-and-styling.md:26 | includes/Frontend/Forms/Submission_Service.php:99 | confirmed |
| 153 | `free:includes/Frontend/Forms/Submission_Service.php::save_draft` | reference/settings.md:298, reference/settings.md:343, reference/settings.md:418 | includes/Frontend/Forms/Submission_Service.php:124 | confirmed |
| 154 | `free:includes/Frontend/Forms/Submission_Service.php::submit` | reference/frontend-render-and-styling.md:26 | includes/Frontend/Forms/Submission_Service.php:76 | confirmed |
| 155 | `free:includes/Frontend/Forms/Upload_Handler.php::attach_html` | reference/settings.md:148 | includes/Frontend/Forms/Upload_Handler.php:169 | confirmed |
| 156 | `free:includes/Frontend/Frontend_Account.php::add_account_sections` | reference/settings.md:175 | includes/Frontend/Frontend_Account.php:50 | confirmed |
| 157 | `free:includes/Frontend/Frontend_Account.php::get_allowed_cpt` | reference/settings.md:171 | includes/Frontend/Frontend_Account.php:519 | confirmed |
| 158 | `free:includes/Frontend/Frontend_Account.php::mount_account` | reference/settings.md:154, reference/settings.md:414 | includes/Frontend/Frontend_Account.php:416 | confirmed |
| 159 | `free:includes/Frontend/Frontend_Account.php::shortcode` | reference/settings.md:160, reference/settings.md:172 | includes/Frontend/Frontend_Account.php:102 | confirmed |
| 160 | `free:includes/Frontend/Frontend_Account.php::submit_post_section` | reference/settings.md:175 | includes/Frontend/Frontend_Account.php:81 | confirmed |
| 161 | `free:includes/Frontend/Frontend_Account.php::subscription_section` | reference/settings.md:220, reference/settings.md:371 | includes/Frontend/Frontend_Account.php:201 | confirmed |
| 162 | `free:includes/Frontend/Frontend_Dashboard.php::delete_post` | 0020-deleting-a-post-from-the-frontend-dashboard-moves-it-to-the-trash-and-obeys-the-delete-setting.md:35, reference/settings.md:151 | includes/Frontend/Frontend_Dashboard.php:188 | confirmed |
| 163 | `free:includes/Frontend/Frontend_Dashboard.php::post_listing` | reference/settings.md:154, reference/settings.md:414 | includes/Frontend/Frontend_Dashboard.php:65 | confirmed |
| 164 | `free:includes/Frontend/Frontend_Dashboard.php::shortcode` | reference/settings.md:160 | includes/Frontend/Frontend_Dashboard.php:23 | confirmed |
| 165 | `free:includes/Frontend/Frontend_Dashboard.php::user_info` | reference/settings.md:155, reference/settings.md:434 | includes/Frontend/Frontend_Dashboard.php:158 | confirmed |
| 166 | `free:includes/Frontend/Frontend_Form.php` | 0024-guest-e-mail-verification-keeps-the-post-as-a-draft-until-the-link-is-opened.md:36 | includes/Frontend/Frontend_Form.php | confirmed (file) |
| 167 | `free:includes/Frontend/Frontend_Form.php::edit_post_shortcode` | reference/settings.md:149, reference/settings.md:150, reference/settings.md:152 (+3) | includes/Frontend/Frontend_Form.php:82 | confirmed |
| 168 | `free:includes/Frontend/Frontend_Form.php::get_frontend_post_edit_link` | reference/settings.md:143, reference/settings.md:289 | includes/Frontend/Frontend_Form.php:645 | confirmed |
| 169 | `free:includes/Frontend/Frontend_Form.php::map_capabilities_for_post_authors` | reference/settings.md:150 | includes/Frontend/Frontend_Form.php:555 | confirmed |
| 170 | `free:includes/Frontend/Frontend_Form.php::publish_guest_post` | reference/settings.md:220 | includes/Frontend/Frontend_Form.php:399 | confirmed |
| 171 | `free:includes/Frontend/Frontend_Form.php::send_mail_to_admin_after_guest_mail_verified` | reference/settings.md:308, reference/settings.md:309, reference/settings.md:310 | includes/Frontend/Frontend_Form.php:679 | confirmed |
| 172 | `free:includes/Frontend/Frontend_User_Directory.php::boot` | reference/settings.md:412, reference/settings.md:413, reference/settings.md:421 | includes/Frontend/Frontend_User_Directory.php:166 | confirmed |
| 173 | `free:includes/Frontend/Payment.php::classic_checkout` | reference/settings.md:335 | includes/Frontend/Payment.php:167 | confirmed |
| 174 | `free:includes/Frontend/Payment.php::get_payment_gateways` | 0038-free-offers-paypal-and-bank-transfer-and-a-bank-order-completes-only-when-an-admin-accepts-it.md:34, eval/business-questions.md:593 | includes/Frontend/Payment.php:24 | confirmed |
| 175 | `free:includes/Frontend/Payment.php::handle_cancel_payment` | 0036-cancelling-a-subscription-ends-a-bank-pack-at-once-and-asks-the-gateway-for-other-packs.md:36 | includes/Frontend/Payment.php:838 | confirmed |
| 176 | `free:includes/Frontend/Payment.php::payment_page` | reference/subscriptions-payments-and-transactions.md:22 | includes/Frontend/Payment.php:69 | confirmed |
| 177 | `free:includes/Frontend/Payment.php::render_tax_row` | 0040-free-checkout-has-no-tax-or-coupon-logic-of-its-own-and-shows-them-only-when-an-add-on-provides-them.md:35 | includes/Frontend/Payment.php:420 | confirmed |
| 178 | `free:includes/Frontend/Payment.php::send_to_gateway` | reference/settings.md:214 | includes/Frontend/Payment.php:482 | confirmed |
| 179 | `free:includes/Frontend/Registration.php::get_registration_url` | reference/settings.md:179, reference/settings.md:180 | includes/Frontend/Registration.php:75 | confirmed |
| 180 | `free:includes/Frontend/Registration.php::is_activated_subscription_on_registration` | reference/settings.md:211, reference/settings.md:213 | includes/Frontend/Registration.php:539 | confirmed |
| 181 | `free:includes/Frontend/Registration.php::is_override_enabled` | reference/settings.md:179 | includes/Frontend/Registration.php:37 | confirmed |
| 182 | `free:includes/Frontend/Registration.php::process_registration` | 0041-the-free-registration-shortcode-honours-the-site-registration-setting-and-never-grants-a-site-control-role.md:34, eval/business-questions.md:353, eval/business-questions.md:385 (+2) | includes/Frontend/Registration.php:186 | confirmed |
| 183 | `free:includes/Frontend/Registration.php::redirect_to_payment_page` | reference/settings.md:220 | includes/Frontend/Registration.php:559 | confirmed |
| 184 | `free:includes/Frontend/Registration.php::registration_form` | reference/registration-login-and-profile.md:23 | includes/Frontend/Registration.php:116 | confirmed |
| 185 | `free:includes/Frontend/Registration.php::registration_page_redirects` | reference/settings.md:180, reference/settings.md:212 | includes/Frontend/Registration.php:441 | confirmed |
| 186 | `free:includes/Frontend/Registration.php::wp_registration_page_redirect` | reference/settings.md:179, reference/settings.md:180 | includes/Frontend/Registration.php:421 | confirmed |
| 187 | `free:includes/Frontend/Renderer.php::PARTS` | 0009-shortcodes-render-react-on-the-new-ui-except-theme-overrides-blocks-and-elementor.md:37, reference/README.md:43, reference/frontend-render-and-styling.md:26 | includes/Frontend/Renderer.php:34 | confirmed |
| 188 | `free:includes/Frontend/Renderer.php::mounts` | 0009-shortcodes-render-react-on-the-new-ui-except-theme-overrides-blocks-and-elementor.md:36, reference/README.md:41, reference/frontend-render-and-styling.md:23 | includes/Frontend/Renderer.php:173 | confirmed |
| 189 | `free:includes/Frontend/Renderer.php::with_source` | reference/frontend-render-and-styling.md:23 | includes/Frontend/Renderer.php:115 | confirmed |
| 190 | `free:includes/Frontend/Shortcode.php` | reference/frontend-render-and-styling.md:22 | includes/Frontend/Shortcode.php | confirmed (file) |
| 191 | `free:includes/Frontend/Shortcode.php::pro_profile_fallback` | 0045-pro-shortcodes-left-on-a-page-show-a-members-only-notice-when-the-pro-add-on-is-off.md:32 | includes/Frontend/Shortcode.php:75 | confirmed |
| 192 | `free:includes/Frontend/Shortcode.php::pro_restriction_fallback` | 0045-pro-shortcodes-left-on-a-page-show-a-members-only-notice-when-the-pro-add-on-is-off.md:32, eval/business-questions.md:721 | includes/Frontend/Shortcode.php:58 | confirmed |
| 193 | `free:includes/Frontend/Subscriptions/Subscription_Schema.php::card` | reference/settings.md:347, reference/settings.md:348 | includes/Frontend/Subscriptions/Subscription_Schema.php:206 | confirmed |
| 194 | `free:includes/Installer.php` | 0034-free-stores-post-expiration-dates-from-the-pack-and-leaves-applying-them-to-an-add-on.md:35, reference/data-stores-and-database.md:47 | includes/Installer.php | confirmed (file) |
| 195 | `free:includes/Installer.php::install` | 0044-the-onboarding-wizard-opens-only-on-the-first-install-and-a-first-install-starts-on-the-new-ui.md:33, eval/business-questions.md:705, reference/bootstrap-and-container.md:45 | includes/Installer.php:17 | confirmed |
| 196 | `free:includes/Integrations/Elementor/User_Directory_Widget.php::render_profile_preview` | reference/settings.md:431, reference/settings.md:435, reference/settings.md:436 (+1) | includes/Integrations/Elementor/User_Directory_Widget.php:1289 | confirmed |
| 197 | `free:includes/Integrations/Elementor/Widget.php::render` | 0009-shortcodes-render-react-on-the-new-ui-except-theme-overrides-blocks-and-elementor.md:38 | includes/Integrations/Elementor/Widget.php:1467 | confirmed |
| 198 | `free:includes/Integrations/WPUF_N8N_Integration.php::add_n8n_form_settings` | reference/settings.md:333, reference/settings.md:334 | includes/Integrations/WPUF_N8N_Integration.php:328 | confirmed |
| 199 | `free:includes/Integrations/WPUF_N8N_Integration.php::add_n8n_settings_fields` | reference/settings.md:247, reference/settings.md:247, reference/settings.md:247 (+15) | includes/Integrations/WPUF_N8N_Integration.php:180 | confirmed |
| 200 | `free:includes/Integrations/WPUF_N8N_Integration.php::send_post_to_n8n` | reference/settings.md:247, reference/settings.md:248, reference/settings.md:249 (+7) | includes/Integrations/WPUF_N8N_Integration.php:39 | confirmed |
| 201 | `free:includes/Legacy/Admin/AI_Form_Handler.php::enqueue_scripts` | reference/settings.md:236, reference/settings.md:238, reference/settings.md:239 | includes/Legacy/Admin/AI_Form_Handler.php:190 | confirmed |
| 202 | `free:includes/Legacy/Admin/Form_Builder.php::admin_enqueue_scripts` | reference/settings.md:140, reference/settings.md:236, reference/settings.md:238 | includes/Legacy/Admin/Form_Builder.php:97 | confirmed |
| 203 | `free:includes/Legacy/Admin/Form_Builder.php::save_form` | reference/settings.md:311 | includes/Legacy/Admin/Form_Builder.php:381 | confirmed |
| 204 | `free:includes/Legacy/Admin/Form_Builder_Ajax.php::get_roles` | reference/settings.md:272 | includes/Legacy/Admin/Form_Builder_Ajax.php:226 | confirmed |
| 205 | `free:includes/Legacy/Admin/Form_Builder_Ajax.php::validate_fallback_ppp_cost_required` | reference/settings.md:300, reference/settings.md:301, reference/settings.md:302 (+1) | includes/Legacy/Admin/Form_Builder_Ajax.php:264 | confirmed |
| 206 | `free:includes/Legacy/Admin/List_Table_Subscribers.php::get_columns` | reference/settings.md:335 | includes/Legacy/Admin/List_Table_Subscribers.php:60 | confirmed |
| 207 | `free:includes/Legacy/Admin/List_Table_Subscribers.php::prepare_items` | reference/settings.md:414 | includes/Legacy/Admin/List_Table_Subscribers.php:184 | confirmed |
| 208 | `free:includes/Legacy/Admin/List_Table_Transactions.php::prepare_items` | reference/settings.md:414 | includes/Legacy/Admin/List_Table_Transactions.php:275 | confirmed |
| 209 | `free:includes/Legacy/Admin/Subscription_Schema.php::get_fields` | reference/settings.md:345, reference/settings.md:346, reference/settings.md:350 (+20) | includes/Legacy/Admin/Subscription_Schema.php:91 | confirmed |
| 210 | `free:includes/Legacy/Frontend/Address_Form_Ajax.php::register_plugin_scripts` | reference/settings.md:136, reference/settings.md:220 | includes/Legacy/Frontend/Address_Form_Ajax.php:21 | confirmed |
| 211 | `free:includes/Legacy/Frontend/Ajax.php` | 0005-wpuf-scripts-use-wpuf-v1-rest-on-the-new-ui-and-admin-ajax-only-on-the-classic-ui.md:40, reference/classic-ui-copy.md:37, reference/rest-api-and-permissions.md:62 | includes/Legacy/Frontend/Ajax.php | confirmed (file) |
| 212 | `free:includes/Legacy/Frontend/Ajax.php::__construct` | reference/settings.md:278 | includes/Legacy/Frontend/Ajax.php:27 | confirmed |
| 213 | `free:includes/Legacy/Frontend/FieldableTrait.php::prepare_meta_fields` | reference/settings.md:135 | includes/Legacy/Frontend/FieldableTrait.php:887 | confirmed |
| 214 | `free:includes/Legacy/Frontend/FieldableTrait.php::validate_cloudflare_turnstile` | reference/settings.md:141 | includes/Legacy/Frontend/FieldableTrait.php:327 | confirmed |
| 215 | `free:includes/Legacy/Frontend/Fields/Form_Field_Checkbox.php::get_columns_option_settings` | reference/settings.md:439 | includes/Legacy/Frontend/Fields/Form_Field_Checkbox.php:113 | confirmed |
| 216 | `free:includes/Legacy/Frontend/Fields/Form_Field_Checkbox.php::get_options_wrap_class` | reference/settings.md:439 | includes/Legacy/Frontend/Fields/Form_Field_Checkbox.php:142 | confirmed |
| 217 | `free:includes/Legacy/Frontend/Fields/Form_Field_Cloudflare_Turnstile.php::render` | reference/settings.md:140 | includes/Legacy/Frontend/Fields/Form_Field_Cloudflare_Turnstile.php:29 | confirmed |
| 218 | `free:includes/Legacy/Frontend/Fields/Form_Field_Column.php::render` | reference/settings.md:439 | includes/Legacy/Frontend/Fields/Form_Field_Column.php:28 | confirmed |
| 219 | `free:includes/Legacy/Frontend/Fields/Form_Field_Post_Title.php::__construct` | reference/settings.md:343 | includes/Legacy/Frontend/Fields/Form_Field_Post_Title.php:8 | confirmed |
| 220 | `free:includes/Legacy/Frontend/Fields/Form_Field_URL.php::get_options_settings` | reference/settings.md:307 | includes/Legacy/Frontend/Fields/Form_Field_URL.php:73 | confirmed |
| 221 | `free:includes/Legacy/Frontend/Fields/Form_Field_URL.php::render` | reference/settings.md:276 | includes/Legacy/Frontend/Fields/Form_Field_URL.php:28 | confirmed |
| 222 | `free:includes/Legacy/Frontend/Fields/Form_Field_URL.php::render_field_data` | reference/settings.md:307 | includes/Legacy/Frontend/Fields/Form_Field_URL.php:142 | confirmed |
| 223 | `free:includes/Legacy/Frontend/Fields/Form_Field_reCaptcha.php::render` | reference/settings.md:137, reference/settings.md:138 | includes/Legacy/Frontend/Fields/Form_Field_reCaptcha.php:27 | confirmed |
| 224 | `free:includes/Legacy/Frontend/Frontend.php::show_admin_bar` | reference/settings.md:131 | includes/Legacy/Frontend/Frontend.php:414 | confirmed |
| 225 | `free:includes/Legacy/Frontend/Frontend_Account.php::add_account_sections` | reference/settings.md:175 | includes/Legacy/Frontend/Frontend_Account.php:89 | confirmed |
| 226 | `free:includes/Legacy/Frontend/Frontend_Account.php::add_settings_options` | reference/settings.md:175, reference/settings.md:176, reference/settings.md:177 | includes/Legacy/Frontend/Frontend_Account.php:51 | confirmed |
| 227 | `free:includes/Legacy/Frontend/Frontend_Account.php::get_allowed_cpt` | reference/settings.md:171 | includes/Legacy/Frontend/Frontend_Account.php:493 | confirmed |
| 228 | `free:includes/Legacy/Frontend/Frontend_Account.php::shortcode` | 0029-the-account-page-shows-the-dashboard-and-post-type-sections-first-and-hides-the-subscription-section-when-payments-are-off.md:36, reference/settings.md:160, reference/settings.md:172 | includes/Legacy/Frontend/Frontend_Account.php:139 | confirmed |
| 229 | `free:includes/Legacy/Frontend/Frontend_Account.php::submit_post_section` | reference/settings.md:175 | includes/Legacy/Frontend/Frontend_Account.php:120 | confirmed |
| 230 | `free:includes/Legacy/Frontend/Frontend_Account.php::subscription_section` | reference/settings.md:371 | includes/Legacy/Frontend/Frontend_Account.php:226 | confirmed |
| 231 | `free:includes/Legacy/Frontend/Frontend_Dashboard.php::delete_post` | 0020-deleting-a-post-from-the-frontend-dashboard-moves-it-to-the-trash-and-obeys-the-delete-setting.md:36, eval/business-questions.md:113 | includes/Legacy/Frontend/Frontend_Dashboard.php:180 | confirmed |
| 232 | `free:includes/Legacy/Frontend/Frontend_Dashboard.php::post_listing` | reference/settings.md:154, reference/settings.md:414 | includes/Legacy/Frontend/Frontend_Dashboard.php:61 | confirmed |
| 233 | `free:includes/Legacy/Frontend/Frontend_Dashboard.php::shortcode` | reference/settings.md:160 | includes/Legacy/Frontend/Frontend_Dashboard.php:24 | confirmed |
| 234 | `free:includes/Legacy/Frontend/Frontend_Dashboard.php::user_info` | reference/settings.md:155, reference/settings.md:434 | includes/Legacy/Frontend/Frontend_Dashboard.php:154 | confirmed |
| 235 | `free:includes/Legacy/Frontend/Frontend_Form.php::draft_post` | reference/settings.md:271, reference/settings.md:276, reference/settings.md:277 (+6) | includes/Legacy/Frontend/Frontend_Form.php:233 | confirmed |
| 236 | `free:includes/Legacy/Frontend/Frontend_Form.php::edit_post_shortcode` | reference/settings.md:149, reference/settings.md:150, reference/settings.md:152 (+2) | includes/Legacy/Frontend/Frontend_Form.php:80 | confirmed |
| 237 | `free:includes/Legacy/Frontend/Frontend_Form.php::generate_auth_link` | reference/settings.md:299 | includes/Legacy/Frontend/Frontend_Form.php:728 | confirmed |
| 238 | `free:includes/Legacy/Frontend/Frontend_Form.php::get_frontend_post_edit_link` | reference/settings.md:143, reference/settings.md:289 | includes/Legacy/Frontend/Frontend_Form.php:712 | confirmed |
| 239 | `free:includes/Legacy/Frontend/Frontend_Form.php::map_capabilities_for_post_authors` | reference/settings.md:150 | includes/Legacy/Frontend/Frontend_Form.php:622 | confirmed |
| 240 | `free:includes/Legacy/Frontend/Frontend_Form.php::publish_guest_post` | reference/settings.md:273, reference/settings.md:277, reference/settings.md:293 (+1) | includes/Legacy/Frontend/Frontend_Form.php:473 | confirmed |
| 241 | `free:includes/Legacy/Frontend/Frontend_Form.php::send_mail_to_admin_after_guest_mail_verified` | reference/settings.md:308, reference/settings.md:309, reference/settings.md:310 | includes/Legacy/Frontend/Frontend_Form.php:746 | confirmed |
| 242 | `free:includes/Legacy/Frontend/Frontend_Form_Ajax.php::prepare_mail_body` | 0042-post-notification-mails-replace-fixed-placeholders-and-custom-field-placeholders.md:35, reference/post-forms-and-submission.md:26 | includes/Legacy/Frontend/Frontend_Form_Ajax.php:1008 | confirmed |
| 243 | `free:includes/Legacy/Frontend/Frontend_Form_Ajax.php::send_mail_for_guest` | 0024-guest-e-mail-verification-keeps-the-post-as-a-draft-until-the-link-is-opened.md:37, reference/post-forms-and-submission.md:26, reference/settings.md:275 (+4) | includes/Legacy/Frontend/Frontend_Form_Ajax.php:565 | confirmed |
| 244 | `free:includes/Legacy/Frontend/Frontend_Form_Ajax.php::submit_post` | 0018-a-new-post-gets-the-form-post-status-and-an-edit-gets-the-form-edit-status.md:38, 0019-only-the-author-or-an-editor-may-edit-a-post-from-the-frontend-and-edit-locks-apply-to-authors.md:38, 0021-a-form-entry-limit-counts-the-published-posts-of-the-form-and-refuses-new-submissions-at-the-limit.md:38 (+12) | includes/Legacy/Frontend/Frontend_Form_Ajax.php:38 | confirmed |
| 245 | `free:includes/Legacy/Frontend/Frontend_Form_Ajax.php::wpuf_get_post_user` | 0023-guests-may-post-only-on-guest-forms-and-get-an-account-when-the-form-asks-for-their-details.md:37, reference/post-forms-and-submission.md:26, reference/settings.md:144 (+4) | includes/Legacy/Frontend/Frontend_Form_Ajax.php:837 | confirmed |
| 246 | `free:includes/Legacy/Frontend/Frontend_Form_Ajax.php::wpuf_user_subscription_pack` | reference/post-forms-and-submission.md:26, reference/settings.md:350, reference/settings.md:351 (+2) | includes/Legacy/Frontend/Frontend_Form_Ajax.php:951 | confirmed |
| 247 | `free:includes/Legacy/Frontend/Frontend_Render_Form.php::guest_fields` | reference/settings.md:295, reference/settings.md:296 | includes/Legacy/Frontend/Frontend_Render_Form.php:95 | confirmed |
| 248 | `free:includes/Legacy/Frontend/Frontend_Render_Form.php::render_form` | reference/settings.md:269, reference/settings.md:270, reference/settings.md:294 (+6) | includes/Legacy/Frontend/Frontend_Render_Form.php:203 | confirmed |
| 249 | `free:includes/Legacy/Frontend/Frontend_Render_Form.php::submit_button` | reference/settings.md:275, reference/settings.md:278, reference/settings.md:279 (+3) | includes/Legacy/Frontend/Frontend_Render_Form.php:51 | confirmed |
| 250 | `free:includes/Legacy/Frontend/Payment.php::generate_and_send_invoice` | reference/settings.md:214 | includes/Legacy/Frontend/Payment.php:891 | confirmed |
| 251 | `free:includes/Legacy/Frontend/Payment.php::get_active_gateways` | reference/settings.md:222 | includes/Legacy/Frontend/Payment.php:61 | confirmed |
| 252 | `free:includes/Legacy/Frontend/Payment.php::handle_cancel_payment` | reference/settings.md:335 | includes/Legacy/Frontend/Payment.php:1143 | confirmed |
| 253 | `free:includes/Legacy/Frontend/Payment.php::payment_page` | reference/settings.md:220 | includes/Legacy/Frontend/Payment.php:87 | confirmed |
| 254 | `free:includes/Legacy/Frontend/Payment.php::send_to_gateway` | reference/settings.md:214, reference/settings.md:271 | includes/Legacy/Frontend/Payment.php:521 | confirmed |
| 255 | `free:includes/Legacy/Frontend/Registration.php::is_activated_subscription_on_registration` | reference/settings.md:211, reference/settings.md:213 | includes/Legacy/Frontend/Registration.php:584 | confirmed |
| 256 | `free:includes/Legacy/Frontend/Registration.php::process_registration` | 0041-the-free-registration-shortcode-honours-the-site-registration-setting-and-never-grants-a-site-control-role.md:38, reference/settings.md:178 | includes/Legacy/Frontend/Registration.php:231 | confirmed |
| 257 | `free:includes/Legacy/Frontend/Registration.php::registration_page_redirects` | reference/settings.md:212 | includes/Legacy/Frontend/Registration.php:486 | confirmed |
| 258 | `free:includes/Legacy/Frontend/Render_Form.php::guest_fields` | reference/settings.md:295, reference/settings.md:296 | includes/Legacy/Frontend/Render_Form.php:204 | confirmed |
| 259 | `free:includes/Legacy/Frontend/Render_Form.php::render_form` | reference/settings.md:269, reference/settings.md:270, reference/settings.md:315 (+2) | includes/Legacy/Frontend/Render_Form.php:234 | confirmed |
| 260 | `free:includes/Legacy/Frontend/Render_Form.php::render_items` | reference/settings.md:281 | includes/Legacy/Frontend/Render_Form.php:371 | confirmed |
| 261 | `free:includes/Legacy/Frontend/Render_Form.php::submit_button` | reference/settings.md:278, reference/settings.md:279, reference/settings.md:292 | includes/Legacy/Frontend/Render_Form.php:566 | confirmed |
| 262 | `free:includes/Legacy/Frontend/Render_Form.php::textarea` | reference/settings.md:315 | includes/Legacy/Frontend/Render_Form.php:864 | confirmed |
| 263 | `free:includes/Legacy/Frontend/Render_Form.php::validate_re_captcha` | reference/settings.md:138 | includes/Legacy/Frontend/Render_Form.php:87 | confirmed |
| 264 | `free:includes/Legacy/Frontend/Simple_Login.php::activation_user_registration` | 0026-an-account-that-has-not-been-activated-by-e-mail-cannot-log-in.md:34, reference/settings.md:178 | includes/Legacy/Frontend/Simple_Login.php:1109 | confirmed |
| 265 | `free:includes/Legacy/Frontend/Simple_Login.php::add_custom_fields` | reference/settings.md:137, reference/settings.md:185 | includes/Legacy/Frontend/Simple_Login.php:110 | confirmed |
| 266 | `free:includes/Legacy/Frontend/Simple_Login.php::default_login_redirect` | reference/settings.md:182, reference/settings.md:183 | includes/Legacy/Frontend/Simple_Login.php:875 | confirmed |
| 267 | `free:includes/Legacy/Frontend/Simple_Login.php::default_turnstile_verify` | reference/settings.md:139, reference/settings.md:141, reference/settings.md:186 | includes/Legacy/Frontend/Simple_Login.php:582 | confirmed |
| 268 | `free:includes/Legacy/Frontend/Simple_Login.php::default_wp_login_override` | reference/settings.md:183 | includes/Legacy/Frontend/Simple_Login.php:1376 | confirmed |
| 269 | `free:includes/Legacy/Frontend/Simple_Login.php::detect_login_message` | reference/settings.md:184 | includes/Legacy/Frontend/Simple_Login.php:1508 | confirmed |
| 270 | `free:includes/Legacy/Frontend/Simple_Login.php::get_action_url` | reference/settings.md:273 | includes/Legacy/Frontend/Simple_Login.php:213 | confirmed |
| 271 | `free:includes/Legacy/Frontend/Simple_Login.php::get_login_redirect_link` | 0025-the-wpuf-login-page-replaces-wp-login-links-only-when-the-override-is-on-and-redirects-follow-a-fixed-order.md:36, reference/settings.md:182 | includes/Legacy/Frontend/Simple_Login.php:842 | confirmed |
| 272 | `free:includes/Legacy/Frontend/Simple_Login.php::get_login_url` | reference/settings.md:181 | includes/Legacy/Frontend/Simple_Login.php:248 | confirmed |
| 273 | `free:includes/Legacy/Frontend/Simple_Login.php::get_registration_url` | reference/settings.md:179, reference/settings.md:180 | includes/Legacy/Frontend/Simple_Login.php:266 | confirmed |
| 274 | `free:includes/Legacy/Frontend/Simple_Login.php::is_override_enabled` | reference/settings.md:179 | includes/Legacy/Frontend/Simple_Login.php:95 | confirmed |
| 275 | `free:includes/Legacy/Frontend/Simple_Login.php::login_form` | reference/settings.md:139, reference/settings.md:186 | includes/Legacy/Frontend/Simple_Login.php:411 | confirmed |
| 276 | `free:includes/Legacy/Frontend/Simple_Login.php::login_form_scripts` | reference/settings.md:185 | includes/Legacy/Frontend/Simple_Login.php:154 | confirmed |
| 277 | `free:includes/Legacy/Frontend/Simple_Login.php::login_page_renders_wpuf_form` | reference/settings.md:181 | includes/Legacy/Frontend/Simple_Login.php:348 | confirmed |
| 278 | `free:includes/Legacy/Frontend/Simple_Login.php::login_popup` | reference/settings.md:184 | includes/Legacy/Frontend/Simple_Login.php:1535 | confirmed |
| 279 | `free:includes/Legacy/Frontend/Simple_Login.php::process_reset_password` | 0027-lost-and-reset-password-run-on-the-wpuf-login-page-and-are-rate-limited-on-the-new-ui.md:35 | includes/Legacy/Frontend/Simple_Login.php:915 | confirmed |
| 280 | `free:includes/Legacy/Frontend/Simple_Login.php::successfully_authenticate` | 0026-an-account-that-has-not-been-activated-by-e-mail-cannot-log-in.md:34 | includes/Legacy/Frontend/Simple_Login.php:1085 | confirmed |
| 281 | `free:includes/Legacy/Frontend/Simple_Login.php::wp_login_page_redirect` | reference/settings.md:180 | includes/Legacy/Frontend/Simple_Login.php:1230 | confirmed |
| 282 | `free:includes/Legacy/Frontend/Subscription_Shortcodes.php::pack_details` | reference/settings.md:368, reference/settings.md:370, reference/settings.md:371 | includes/Legacy/Frontend/Subscription_Shortcodes.php:188 | confirmed |
| 283 | `free:includes/Legacy/Frontend/Subscription_Shortcodes.php::subscription_packs` | reference/settings.md:304, reference/settings.md:335, reference/settings.md:416 (+1) | includes/Legacy/Frontend/Subscription_Shortcodes.php:34 | confirmed |
| 284 | `free:includes/Legacy/Frontend/Upload_Ajax.php::attach_html` | reference/settings.md:148 | includes/Legacy/Frontend/Upload_Ajax.php:419 | confirmed |
| 285 | `free:includes/Legacy/Frontend/Upload_Ajax.php::delete_file` | reference/settings.md:274 | includes/Legacy/Frontend/Upload_Ajax.php:493 | confirmed |
| 286 | `free:includes/Legacy/Frontend/Upload_Ajax.php::handle_upload` | reference/settings.md:277, reference/settings.md:343, reference/settings.md:344 | includes/Legacy/Frontend/Upload_Ajax.php:331 | confirmed |
| 287 | `free:includes/Legacy/Frontend/Upload_Ajax.php::upload_file` | reference/settings.md:146, reference/settings.md:147, reference/settings.md:293 | includes/Legacy/Frontend/Upload_Ajax.php:26 | confirmed |
| 288 | `free:includes/Legacy/Lib/Settings_API.php::sanitize_options` | reference/settings.md:88 | includes/Legacy/Lib/Settings_API.php:787 | confirmed |
| 289 | `free:includes/Legacy/Screens/Post_Forms.php::enqueue` | reference/settings.md:236, reference/settings.md:238 | includes/Legacy/Screens/Post_Forms.php:125 | confirmed |
| 290 | `free:includes/Legacy/Screens/Settings.php::api` | reference/settings.md:37, reference/settings.md:86 | includes/Legacy/Screens/Settings.php:20 | confirmed |
| 291 | `free:includes/Legacy/Screens/Settings.php::keep_unknown_keys` | 0003-stored-data-keeps-its-4-x-shape-and-an-untouched-save-writes-nothing-new.md:40, reference/classic-ui-copy.md:34, reference/settings.md:87 | includes/Legacy/Screens/Settings.php:148 | confirmed |
| 292 | `free:includes/Legacy/Screens/Settings.php::register_for_save` | reference/settings.md:87 | includes/Legacy/Screens/Settings.php:116 | confirmed |
| 293 | `free:includes/Legacy/functions/settings-options.php::wpuf_legacy_settings_fields` | reference/settings.md:37, reference/settings.md:131, reference/settings.md:132 (+91) | includes/Legacy/functions/settings-options.php:64 | confirmed |
| 294 | `free:includes/Legacy/functions/settings-options.php::wpuf_legacy_settings_sections` | reference/settings.md:37 | includes/Legacy/functions/settings-options.php:12 | confirmed |
| 295 | `free:includes/Legacy/root/admin/form-builder/views/post-form-settings.php::wpuf_render_settings_field` | reference/settings.md:272, reference/settings.md:281, reference/settings.md:311 (+3) | includes/Legacy/root/admin/form-builder/views/post-form-settings.php:327 | confirmed |
| 296 | `free:includes/Legacy/root/admin/html/form-settings-display.php` | reference/settings.md:316, reference/settings.md:317 | includes/Legacy/root/admin/html/form-settings-display.php | confirmed (file) |
| 297 | `free:includes/Legacy/root/admin/html/form-settings-payment.php` | reference/settings.md:302, reference/settings.md:303, reference/settings.md:304 (+1) | includes/Legacy/root/admin/html/form-settings-payment.php | confirmed (file) |
| 298 | `free:includes/Legacy/root/admin/html/form-settings-post-edit.php` | reference/settings.md:286, reference/settings.md:288, reference/settings.md:289 (+3) | includes/Legacy/root/admin/html/form-settings-post-edit.php | confirmed (file) |
| 299 | `free:includes/Legacy/root/admin/html/form-settings-post.php` | reference/settings.md:279, reference/settings.md:288 | includes/Legacy/root/admin/html/form-settings-post.php | confirmed (file) |
| 300 | `free:includes/Legacy/root/admin/html/form-submission-restriction.php` | reference/settings.md:295, reference/settings.md:296, reference/settings.md:319 (+7) | includes/Legacy/root/admin/html/form-submission-restriction.php | confirmed (file) |
| 301 | `free:includes/Legacy/root/templates/account.php` | reference/settings.md:172, reference/settings.md:173, reference/settings.md:174 | includes/Legacy/root/templates/account.php | confirmed (file) |
| 302 | `free:includes/Legacy/root/templates/dashboard.php` | reference/settings.md:156, reference/settings.md:157, reference/settings.md:159 (+1) | includes/Legacy/root/templates/dashboard.php | confirmed (file) |
| 303 | `free:includes/Legacy/root/templates/dashboard/dashboard.php` | reference/settings.md:173 | includes/Legacy/root/templates/dashboard/dashboard.php | confirmed (file) |
| 304 | `free:includes/Legacy/root/templates/dashboard/list.php` | reference/settings.md:143, reference/settings.md:151 | includes/Legacy/root/templates/dashboard/list.php | confirmed (file) |
| 305 | `free:includes/Legacy/root/templates/dashboard/posts.php` | reference/settings.md:151, reference/settings.md:154, reference/settings.md:157 (+2) | includes/Legacy/root/templates/dashboard/posts.php | confirmed (file) |
| 306 | `free:includes/Legacy/root/templates/dashboard/subscription.php::wpuf_dashboard_get_subscription_data` | reference/settings.md:368 | includes/Legacy/root/templates/dashboard/subscription.php:14 | confirmed |
| 307 | `free:includes/Legacy/root/templates/submit-post.php` | reference/settings.md:149, reference/settings.md:176, reference/settings.md:177 | includes/Legacy/root/templates/submit-post.php | confirmed (file) |
| 308 | `free:includes/Legacy/root/templates/subscriptions/pack-details.php` | reference/settings.md:246, reference/settings.md:352, reference/settings.md:353 (+25) | includes/Legacy/root/templates/subscriptions/pack-details.php | confirmed (file) |
| 309 | `free:includes/Platform/Bootstrap.php::boot` | reference/bootstrap-and-container.md:30 | includes/Platform/Bootstrap.php:96 | confirmed |
| 310 | `free:includes/Platform/Bootstrap.php::providers` | 0011-services-come-from-one-container-and-data-goes-only-through-stores.md:37, reference/bootstrap-and-container.md:30 | includes/Platform/Bootstrap.php:76 | confirmed |
| 311 | `free:includes/Platform/Caps.php::can` | 0012-every-rest-route-uses-one-base-controller-caps-and-rate-limits-on-public-auth-routes.md:36, reference/rest-api-and-permissions.md:26, reference/security-model.md:25 | includes/Platform/Caps.php:76 | confirmed |
| 312 | `free:includes/Platform/Classic/Hook_Fields.php` | 0004-old-builder-php-hooks-keep-firing-inside-react-and-vue-only-hooks-are-deprecated.md:39 | includes/Platform/Classic/Hook_Fields.php | confirmed (file) |
| 313 | `free:includes/Platform/Container.php::get` | reference/bootstrap-and-container.md:28 | includes/Platform/Container.php:94 | confirmed |
| 314 | `free:includes/Platform/Container.php::share` | 0011-services-come-from-one-container-and-data-goes-only-through-stores.md:36, reference/bootstrap-and-container.md:28 | includes/Platform/Container.php:60 | confirmed |
| 315 | `free:includes/Platform/Container.php::tagged` | reference/bootstrap-and-container.md:28 | includes/Platform/Container.php:193 | confirmed |
| 316 | `free:includes/Platform/Contracts/Hookable.php` | 0011-services-come-from-one-container-and-data-goes-only-through-stores.md:37, reference/bootstrap-and-container.md:31 | includes/Platform/Contracts/Hookable.php | confirmed (file) |
| 317 | `free:includes/Platform/Http/JsonOutputGuard.php` | 0005-wpuf-scripts-use-wpuf-v1-rest-on-the-new-ui-and-admin-ajax-only-on-the-classic-ui.md:39 | includes/Platform/Http/JsonOutputGuard.php | confirmed (file) |
| 318 | `free:includes/Platform/Http/Submission_Context.php::run` | 0009-shortcodes-render-react-on-the-new-ui-except-theme-overrides-blocks-and-elementor.md:39 | includes/Platform/Http/Submission_Context.php:55 | confirmed |
| 319 | `free:includes/Platform/Models/Form.php` | reference/data-stores-and-database.md:37 | includes/Platform/Models/Form.php | confirmed (file) |
| 320 | `free:includes/Platform/Onboarding/State.php::consume_redirect` | 0044-the-onboarding-wizard-opens-only-on-the-first-install-and-a-first-install-starts-on-the-new-ui.md:34, 0044-the-onboarding-wizard-opens-only-on-the-first-install-and-a-first-install-starts-on-the-new-ui.md:34 | includes/Platform/Onboarding/State.php:204 | confirmed |
| 321 | `free:includes/Platform/Onboarding/Wizard.php::get_steps` | 0044-the-onboarding-wizard-opens-only-on-the-first-install-and-a-first-install-starts-on-the-new-ui.md:35 | includes/Platform/Onboarding/Wizard.php:155 | confirmed |
| 322 | `free:includes/Platform/Providers/AdminServiceProvider.php::AdminServiceProvider` | reference/settings.md:280 | includes/Platform/Providers/AdminServiceProvider.php:22 | confirmed |
| 323 | `free:includes/Platform/REST/Controllers/AuthController.php::login` | 0012-every-rest-route-uses-one-base-controller-caps-and-rate-limits-on-public-auth-routes.md:37 | includes/Platform/REST/Controllers/AuthController.php:149 | confirmed |
| 324 | `free:includes/Platform/REST/Controllers/AuthController.php::lost_password` | 0012-every-rest-route-uses-one-base-controller-caps-and-rate-limits-on-public-auth-routes.md:37 | includes/Platform/REST/Controllers/AuthController.php:174 | confirmed |
| 325 | `free:includes/Platform/REST/Controllers/FormListController.php::payment_summary` | reference/settings.md:301, reference/settings.md:304 | includes/Platform/REST/Controllers/FormListController.php:565 | confirmed |
| 326 | `free:includes/Platform/REST/Controllers/FormListController.php::settings_references` | reference/settings.md:187 | includes/Platform/REST/Controllers/FormListController.php:588 | confirmed |
| 327 | `free:includes/Platform/REST/Controllers/FormsController.php` | reference/form-builder-and-fields.md:23, reference/settings.md:105 | includes/Platform/REST/Controllers/FormsController.php | confirmed (file) |
| 328 | `free:includes/Platform/REST/Controllers/FormsPublicController.php` | 0012-every-rest-route-uses-one-base-controller-caps-and-rate-limits-on-public-auth-routes.md:51 | includes/Platform/REST/Controllers/FormsPublicController.php | confirmed (file) |
| 329 | `free:includes/Platform/REST/Controllers/LoginController.php::choose_method` | 0012-every-rest-route-uses-one-base-controller-caps-and-rate-limits-on-public-auth-routes.md:37 | includes/Platform/REST/Controllers/LoginController.php:153 | confirmed |
| 330 | `free:includes/Platform/REST/Controllers/LoginController.php::lost_password` | 0012-every-rest-route-uses-one-base-controller-caps-and-rate-limits-on-public-auth-routes.md:37, 0027-lost-and-reset-password-run-on-the-wpuf-login-page-and-are-rate-limited-on-the-new-ui.md:33, eval/business-questions.md:305 (+1) | includes/Platform/REST/Controllers/LoginController.php:225 | confirmed |
| 331 | `free:includes/Platform/REST/Controllers/LoginController.php::name` | reference/README.md:44 | includes/Platform/REST/Controllers/LoginController.php:281 | confirmed |
| 332 | `free:includes/Platform/REST/Controllers/LoginController.php::reset_password` | 0012-every-rest-route-uses-one-base-controller-caps-and-rate-limits-on-public-auth-routes.md:37, 0027-lost-and-reset-password-run-on-the-wpuf-login-page-and-are-rate-limited-on-the-new-ui.md:33, 0027-lost-and-reset-password-run-on-the-wpuf-login-page-and-are-rate-limited-on-the-new-ui.md:34 (+1) | includes/Platform/REST/Controllers/LoginController.php:253 | confirmed |
| 333 | `free:includes/Platform/REST/Controllers/LoginController.php::sign_in` | 0012-every-rest-route-uses-one-base-controller-caps-and-rate-limits-on-public-auth-routes.md:37 | includes/Platform/REST/Controllers/LoginController.php:97 | confirmed |
| 334 | `free:includes/Platform/REST/Controllers/LoginController.php::verify_code` | 0012-every-rest-route-uses-one-base-controller-caps-and-rate-limits-on-public-auth-routes.md:37 | includes/Platform/REST/Controllers/LoginController.php:128 | confirmed |
| 335 | `free:includes/Platform/REST/Controllers/SettingsController.php::get_items` | reference/settings.md:62 | includes/Platform/REST/Controllers/SettingsController.php:118 | confirmed |
| 336 | `free:includes/Platform/REST/Controllers/SettingsController.php::save_items` | 0007-the-new-ui-has-one-save-path-per-data-type.md:34 | includes/Platform/REST/Controllers/SettingsController.php:215 | confirmed |
| 337 | `free:includes/Platform/REST/Controllers/SubscribersController.php::usage` | reference/settings.md:379 | includes/Platform/REST/Controllers/SubscribersController.php:246 | confirmed |
| 338 | `free:includes/Platform/REST/Controllers/SubscriptionController.php::invalid_plan_values` | reference/settings.md:372, reference/settings.md:373, reference/settings.md:374 (+25) | includes/Platform/REST/Controllers/SubscriptionController.php:595 | confirmed |
| 339 | `free:includes/Platform/REST/Controllers/UserDirectoriesController.php` | 0015-the-user-directory-runs-on-free-services-and-add-ons-extend-it-through-wpuf-ud-filters.md:40 | includes/Platform/REST/Controllers/UserDirectoriesController.php | confirmed (file) |
| 340 | `free:includes/Platform/REST/Controllers/UserDirectoryMembersController.php::get_members` | 0012-every-rest-route-uses-one-base-controller-caps-and-rate-limits-on-public-auth-routes.md:37, 0015-the-user-directory-runs-on-free-services-and-add-ons-extend-it-through-wpuf-ud-filters.md:40 | includes/Platform/REST/Controllers/UserDirectoryMembersController.php:168 | confirmed |
| 341 | `free:includes/Platform/REST/Controllers/UserDirectoryMembersController.php::register_routes` | 0015-the-user-directory-runs-on-free-services-and-add-ons-extend-it-through-wpuf-ud-filters.md:40 | includes/Platform/REST/Controllers/UserDirectoryMembersController.php:70 | confirmed |
| 342 | `free:includes/Platform/REST/Manager.php::controllers` | 0012-every-rest-route-uses-one-base-controller-caps-and-rate-limits-on-public-auth-routes.md:35, reference/rest-api-and-permissions.md:22 | includes/Platform/REST/Manager.php:62 | confirmed |
| 343 | `free:includes/Platform/REST/Manager.php::register_hooks` | 0012-every-rest-route-uses-one-base-controller-caps-and-rate-limits-on-public-auth-routes.md:35, reference/rest-api-and-permissions.md:22 | includes/Platform/REST/Manager.php:51 | confirmed |
| 344 | `free:includes/Platform/REST/Rate_Limit.php::allow` | 0012-every-rest-route-uses-one-base-controller-caps-and-rate-limits-on-public-auth-routes.md:37, reference/rest-api-and-permissions.md:27 | includes/Platform/REST/Rate_Limit.php:40 | confirmed |
| 345 | `free:includes/Platform/REST/RestController.php` | 0012-every-rest-route-uses-one-base-controller-caps-and-rate-limits-on-public-auth-routes.md:34 | includes/Platform/REST/RestController.php | confirmed (file) |
| 346 | `free:includes/Platform/REST/RestController.php::account_attempt_allowed` | 0012-every-rest-route-uses-one-base-controller-caps-and-rate-limits-on-public-auth-routes.md:34, reference/rest-api-and-permissions.md:25 | includes/Platform/REST/RestController.php:269 | confirmed |
| 347 | `free:includes/Platform/REST/RestController.php::collection_args` | 0012-every-rest-route-uses-one-base-controller-caps-and-rate-limits-on-public-auth-routes.md:34, reference/rest-api-and-permissions.md:25 | includes/Platform/REST/RestController.php:108 | confirmed |
| 348 | `free:includes/Platform/REST/RestController.php::paginate` | 0012-every-rest-route-uses-one-base-controller-caps-and-rate-limits-on-public-auth-routes.md:34, reference/rest-api-and-permissions.md:25 | includes/Platform/REST/RestController.php:167 | confirmed |
| 349 | `free:includes/Platform/REST/RestController.php::permission` | 0012-every-rest-route-uses-one-base-controller-caps-and-rate-limits-on-public-auth-routes.md:34, reference/rest-api-and-permissions.md:25 | includes/Platform/REST/RestController.php:51 | confirmed |
| 350 | `free:includes/Platform/REST/RestController.php::route` | 0012-every-rest-route-uses-one-base-controller-caps-and-rate-limits-on-public-auth-routes.md:34, reference/rest-api-and-permissions.md:25 | includes/Platform/REST/RestController.php:78 | confirmed |
| 351 | `free:includes/Platform/ServiceProvider.php::share_tagged` | 0011-services-come-from-one-container-and-data-goes-only-through-stores.md:36, reference/bootstrap-and-container.md:29 | includes/Platform/ServiceProvider.php:58 | confirmed |
| 352 | `free:includes/Platform/Setup/Prerequisites.php::forms_without_pack` | reference/settings.md:301, reference/settings.md:372, reference/settings.md:373 (+25) | includes/Platform/Setup/Prerequisites.php:433 | confirmed |
| 353 | `free:includes/Platform/Stores/FieldStore.php::save` | 0003-stored-data-keeps-its-4-x-shape-and-an-untouched-save-writes-nothing-new.md:36, reference/data-stores-and-database.md:28 | includes/Platform/Stores/FieldStore.php:78 | confirmed |
| 354 | `free:includes/Platform/Stores/FormStore.php::save` | 0003-stored-data-keeps-its-4-x-shape-and-an-untouched-save-writes-nothing-new.md:37, reference/data-stores-and-database.md:27, reference/settings.md:105 | includes/Platform/Stores/FormStore.php:217 | confirmed |
| 355 | `free:includes/Platform/Stores/Normalizers.php::PRO_NOTIFICATION_KEYS` | reference/settings.md:311, reference/settings.md:312, reference/settings.md:313 (+1) | includes/Platform/Stores/Normalizers.php:22 | confirmed |
| 356 | `free:includes/Platform/Stores/Normalizers.php::post_expiration` | reference/settings.md:327, reference/settings.md:328, reference/settings.md:329 (+2) | includes/Platform/Stores/Normalizers.php:228 | confirmed |
| 357 | `free:includes/Platform/Stores/Normalizers.php::post_form_selects` | reference/settings.md:301 | includes/Platform/Stores/Normalizers.php:155 | confirmed |
| 358 | `free:includes/Platform/Stores/SettingsStore.php::read` | reference/settings.md:62 | includes/Platform/Stores/SettingsStore.php:82 | confirmed |
| 359 | `free:includes/Platform/Stores/SettingsStore.php::save` | 0003-stored-data-keeps-its-4-x-shape-and-an-untouched-save-writes-nothing-new.md:38, reference/data-stores-and-database.md:34 | includes/Platform/Stores/SettingsStore.php:100 | confirmed |
| 360 | `free:includes/Platform/Stores/Stores.php` | 0011-services-come-from-one-container-and-data-goes-only-through-stores.md:40 | includes/Platform/Stores/Stores.php | confirmed (file) |
| 361 | `free:includes/Platform/Stores/Stores.php::forms` | reference/data-stores-and-database.md:22 | includes/Platform/Stores/Stores.php:28 | confirmed |
| 362 | `free:includes/Platform/Stores/SubmissionStore.php::form_id` | reference/data-stores-and-database.md:31 | includes/Platform/Stores/SubmissionStore.php:186 | confirmed |
| 363 | `free:includes/Platform/Stores/SubmissionStore.php::lock` | reference/data-stores-and-database.md:31 | includes/Platform/Stores/SubmissionStore.php:329 | confirmed |
| 364 | `free:includes/Platform/Stores/SubmissionStore.php::lock_time` | reference/data-stores-and-database.md:31 | includes/Platform/Stores/SubmissionStore.php:342 | confirmed |
| 365 | `free:includes/Platform/Stores/SubmissionStore.php::payment_status` | reference/data-stores-and-database.md:31 | includes/Platform/Stores/SubmissionStore.php:229 | confirmed |
| 366 | `free:includes/Platform/Stores/SubmissionStore.php::quota_flag` | reference/data-stores-and-database.md:31 | includes/Platform/Stores/SubmissionStore.php:269 | confirmed |
| 367 | `free:includes/Platform/Stores/SubscriptionStore.php::legacy_fields` | reference/settings.md:362, reference/settings.md:368 | includes/Platform/Stores/SubscriptionStore.php:297 | confirmed |
| 368 | `free:includes/Platform/Stores/SubscriptionStore.php::ordered` | reference/settings.md:346 | includes/Platform/Stores/SubscriptionStore.php:400 | confirmed |
| 369 | `free:includes/Platform/Stores/SubscriptionStore.php::rest_values` | reference/settings.md:347, reference/settings.md:348, reference/settings.md:350 (+49) | includes/Platform/Stores/SubscriptionStore.php:555 | confirmed |
| 370 | `free:includes/Platform/Stores/SubscriptionStore.php::write_from_rest` | reference/settings.md:357, reference/settings.md:401, reference/settings.md:402 (+2) | includes/Platform/Stores/SubscriptionStore.php:196 | confirmed |
| 371 | `free:includes/Platform/Stores/UserDirectoryStore.php::POST_TYPE` | 0015-the-user-directory-runs-on-free-services-and-add-ons-extend-it-through-wpuf-ud-filters.md:38, reference/user-directory.md:25 | includes/Platform/Stores/UserDirectoryStore.php:29 | confirmed |
| 372 | `free:includes/Platform/Stores/UserPackStore.php::notice_sent` | 0049-free-keeps-pack-expiry-reminder-flags-and-clears-them-on-a-new-purchase-while-an-add-on-sends-the-reminders.md:33 | includes/Platform/Stores/UserPackStore.php:230 | confirmed |
| 373 | `free:includes/Platform/Stores/UserPackStore.php::read` | reference/data-stores-and-database.md:30 | includes/Platform/Stores/UserPackStore.php:68 | confirmed |
| 374 | `free:includes/Platform/Stores/UserPackStore.php::used_trial` | reference/data-stores-and-database.md:30 | includes/Platform/Stores/UserPackStore.php:202 | confirmed |
| 375 | `free:includes/Platform/Stores/UserPackStore.php::write` | reference/data-stores-and-database.md:30 | includes/Platform/Stores/UserPackStore.php:129 | confirmed |
| 376 | `free:includes/Platform/Tools/ToolsService.php::import` | 0052-form-import-accepts-only-a-json-export-of-post-or-registration-forms-and-imports-them-as-publish-draft-or-pending.md:32 | includes/Platform/Tools/ToolsService.php:359 | confirmed |
| 377 | `free:includes/Platform/Transactions/TransactionService.php::accept` | 0038-free-offers-paypal-and-bank-transfer-and-a-bank-order-completes-only-when-an-admin-accepts-it.md:36, 0039-gateways-store-transaction-cost-before-tax-with-tax-in-its-own-column.md:35, eval/business-questions.md:609 (+3) | includes/Platform/Transactions/TransactionService.php:590 | confirmed |
| 378 | `free:includes/Platform/Transactions/TransactionService.php::reject` | 0038-free-offers-paypal-and-bank-transfer-and-a-bank-order-completes-only-when-an-admin-accepts-it.md:36, reference/subscriptions-payments-and-transactions.md:26 | includes/Platform/Transactions/TransactionService.php:570 | confirmed |
| 379 | `free:includes/Platform/UserDirectory/DirectoryService.php::defaults` | 0015-the-user-directory-runs-on-free-services-and-add-ons-extend-it-through-wpuf-ud-filters.md:38, reference/settings.md:408, reference/settings.md:412 (+12) | includes/Platform/UserDirectory/DirectoryService.php:419 | confirmed |
| 380 | `free:includes/Platform/UserDirectory/DirectoryService.php::excluded_ids` | reference/settings.md:419 | includes/Platform/UserDirectory/DirectoryService.php:894 | confirmed |
| 381 | `free:includes/Platform/UserDirectory/DirectoryService.php::list_page` | reference/settings.md:429 | includes/Platform/UserDirectory/DirectoryService.php:534 | confirmed |
| 382 | `free:includes/Platform/UserDirectory/DirectoryService.php::member_count` | reference/settings.md:429 | includes/Platform/UserDirectory/DirectoryService.php:511 | confirmed |
| 383 | `free:includes/Platform/UserDirectory/DirectoryService.php::sanitize` | reference/settings.md:413, reference/settings.md:419, reference/settings.md:420 (+9) | includes/Platform/UserDirectory/DirectoryService.php:718 | confirmed |
| 384 | `free:includes/Platform/UserDirectory/MemberService.php` | 0015-the-user-directory-runs-on-free-services-and-add-ons-extend-it-through-wpuf-ud-filters.md:39 | includes/Platform/UserDirectory/MemberService.php | confirmed (file) |
| 385 | `free:includes/Platform/UserDirectory/MemberService.php::avatars` | 0015-the-user-directory-runs-on-free-services-and-add-ons-extend-it-through-wpuf-ud-filters.md:39, reference/user-directory.md:25 | includes/Platform/UserDirectory/MemberService.php:1183 | confirmed |
| 386 | `free:includes/Platform/UserDirectory/MemberService.php::browse` | reference/settings.md:424, reference/settings.md:438 | includes/Platform/UserDirectory/MemberService.php:191 | confirmed |
| 387 | `free:includes/Platform/UserDirectory/MemberService.php::card` | reference/settings.md:432, reference/settings.md:433 | includes/Platform/UserDirectory/MemberService.php:510 | confirmed |
| 388 | `free:includes/Platform/UserDirectory/MemberService.php::columns` | reference/settings.md:433, reference/settings.md:440 | includes/Platform/UserDirectory/MemberService.php:562 | confirmed |
| 389 | `free:includes/Platform/UserDirectory/MemberService.php::member` | 0015-the-user-directory-runs-on-free-services-and-add-ons-extend-it-through-wpuf-ud-filters.md:39, reference/settings.md:420, reference/user-directory.md:25 | includes/Platform/UserDirectory/MemberService.php:435 | confirmed |
| 390 | `free:includes/Platform/UserDirectory/MemberService.php::members` | 0015-the-user-directory-runs-on-free-services-and-add-ons-extend-it-through-wpuf-ud-filters.md:39, reference/user-directory.md:25 | includes/Platform/UserDirectory/MemberService.php:289 | confirmed |
| 391 | `free:includes/Platform/UserDirectory/MemberService.php::settings` | 0015-the-user-directory-runs-on-free-services-and-add-ons-extend-it-through-wpuf-ud-filters.md:39 | includes/Platform/UserDirectory/MemberService.php:96 | confirmed |
| 392 | `free:includes/Platform/UserDirectory/MemberService.php::sort_meta` | 0015-the-user-directory-runs-on-free-services-and-add-ons-extend-it-through-wpuf-ud-filters.md:39, eval/business-questions.md:849, reference/user-directory.md:25 | includes/Platform/UserDirectory/MemberService.php:1060 | confirmed |
| 393 | `free:includes/Platform/UserDirectory/MemberService.php::tab` | reference/settings.md:422 | includes/Platform/UserDirectory/MemberService.php:925 | confirmed |
| 394 | `free:includes/Platform/VersionGuard.php::REQUIRED_PRO_PLATFORM` | 0006-free-runs-a-pro-add-on-only-when-its-platform-version-matches-and-offers-a-one-click-update.md:36 | includes/Platform/VersionGuard.php:27 | confirmed |
| 395 | `free:includes/Platform/VersionGuard.php::REQUIRED_PRO_VERSION` | 0006-free-runs-a-pro-add-on-only-when-its-platform-version-matches-and-offers-a-one-click-update.md:36 | includes/Platform/VersionGuard.php:32 | confirmed |
| 396 | `free:includes/Platform/VersionGuard.php::is_outdated_pro` | 0006-free-runs-a-pro-add-on-only-when-its-platform-version-matches-and-offers-a-one-click-update.md:36 | includes/Platform/VersionGuard.php:203 | confirmed |
| 397 | `free:includes/Platform/VersionGuard.php::keep_restricted_content` | 0050-restricted-posts-stay-hidden-from-visitors-while-an-outdated-add-on-is-stopped.md:32 | includes/Platform/VersionGuard.php:72 | confirmed |
| 398 | `free:includes/Platform/VersionGuard.php::pro_update_notice` | 0006-free-runs-a-pro-add-on-only-when-its-platform-version-matches-and-offers-a-one-click-update.md:37 | includes/Platform/VersionGuard.php:319 | confirmed |
| 399 | `free:includes/Platform/VersionGuard.php::schedule_pro_update` | 0006-free-runs-a-pro-add-on-only-when-its-platform-version-matches-and-offers-a-one-click-update.md:38 | includes/Platform/VersionGuard.php:131 | confirmed |
| 400 | `free:includes/Platform/VersionGuard.php::start_outdated_pro_updater` | 0006-free-runs-a-pro-add-on-only-when-its-platform-version-matches-and-offers-a-one-click-update.md:37 | includes/Platform/VersionGuard.php:247 | confirmed |
| 401 | `free:includes/Platform/VersionGuard.php::stop_outdated_pro` | 0006-free-runs-a-pro-add-on-only-when-its-platform-version-matches-and-offers-a-one-click-update.md:37, eval/business-questions.md:737, reference/bootstrap-and-container.md:23 (+1) | includes/Platform/VersionGuard.php:221 | confirmed |
| 402 | `free:includes/Platform/VersionGuard.php::update_pro_now` | 0006-free-runs-a-pro-add-on-only-when-its-platform-version-matches-and-offers-a-one-click-update.md:38 | includes/Platform/VersionGuard.php:155 | confirmed |
| 403 | `free:includes/Traits/FieldableTrait.php::on_edit_no_check_recaptcha` | reference/settings.md:137, reference/settings.md:138 | includes/Traits/FieldableTrait.php:333 | confirmed |
| 404 | `free:includes/Traits/FieldableTrait.php::prepare_meta_fields` | reference/settings.md:135 | includes/Traits/FieldableTrait.php:1010 | confirmed |
| 405 | `free:includes/Traits/FieldableTrait.php::validate_cloudflare_turnstile` | reference/settings.md:139, reference/settings.md:141 | includes/Traits/FieldableTrait.php:396 | confirmed |
| 406 | `free:includes/Traits/FieldableTrait.php::validate_re_captcha` | reference/settings.md:137, reference/settings.md:138 | includes/Traits/FieldableTrait.php:479 | confirmed |
| 407 | `free:includes/TwoFactor/Account_Section.php::is_2fa_enabled_globally` | reference/settings.md:255, reference/settings.md:256 | includes/TwoFactor/Account_Section.php:91 | confirmed |
| 408 | `free:includes/TwoFactor/Enrollment_Controller.php::__construct` | 0005-wpuf-scripts-use-wpuf-v1-rest-on-the-new-ui-and-admin-ajax-only-on-the-classic-ui.md:37 | includes/TwoFactor/Enrollment_Controller.php:33 | confirmed |
| 409 | `free:includes/TwoFactor/Login_Controller.php::is_2fa_enabled_globally` | 0028-two-factor-sign-in-is-off-by-default-and-applies-only-to-users-who-enrolled.md:32, reference/settings.md:255, reference/settings.md:256 | includes/TwoFactor/Login_Controller.php:868 | confirmed |
| 410 | `free:includes/TwoFactor/Login_Controller.php::login_form_required_message` | reference/settings.md:181 | includes/TwoFactor/Login_Controller.php:761 | confirmed |
| 411 | `free:includes/TwoFactor/Login_Controller.php::maybe_require_2fa_challenge` | 0028-two-factor-sign-in-is-off-by-default-and-applies-only-to-users-who-enrolled.md:32, eval/business-questions.md:321, eval/business-questions.md:337 (+1) | includes/TwoFactor/Login_Controller.php:264 | confirmed |
| 412 | `free:includes/TwoFactor/Method_Registry.php::active` | reference/settings.md:256 | includes/TwoFactor/Method_Registry.php:46 | confirmed |
| 413 | `free:includes/TwoFactor/TOTP_Method.php::start_enrollment` | reference/settings.md:257 | includes/TwoFactor/TOTP_Method.php:92 | confirmed |
| 414 | `free:includes/TwoFactor/Two_Factor_Manager.php` | reference/registration-login-and-profile.md:24 | includes/TwoFactor/Two_Factor_Manager.php | confirmed (file) |
| 415 | `free:includes/TwoFactor/Two_Factor_Manager.php::add_settings_fields` | 0028-two-factor-sign-in-is-off-by-default-and-applies-only-to-users-who-enrolled.md:34, reference/settings.md:255, reference/settings.md:256 (+1) | includes/TwoFactor/Two_Factor_Manager.php:113 | confirmed |
| 416 | `free:includes/User_Subscription.php::add_pack` | 0030-subscription-post-limits-are-counted-per-post-type-and-a-post-uses-up-one-count-only-once.md:33, 0033-a-non-recurring-pack-is-cancelled-by-a-daily-job-after-its-expiry-day.md:33, reference/subscriptions-payments-and-transactions.md:26 | includes/User_Subscription.php:180 | confirmed |
| 417 | `free:includes/User_Subscription.php::current_pack` | reference/settings.md:212 | includes/User_Subscription.php:56 | confirmed |
| 418 | `free:includes/User_Subscription.php::expired` | 0033-a-non-recurring-pack-is-cancelled-by-a-daily-job-after-its-expiry-day.md:34, eval/business-questions.md:497, reference/subscriptions-payments-and-transactions.md:26 | includes/User_Subscription.php:83 | confirmed |
| 419 | `free:includes/User_Subscription.php::handle_featured_item` | 0035-featured-items-are-sticky-posts-counted-against-the-pack.md:32, eval/business-questions.md:529, reference/subscriptions-payments-and-transactions.md:26 | includes/User_Subscription.php:516 | confirmed |
| 420 | `free:includes/User_Subscription.php::has_post_count` | 0030-subscription-post-limits-are-counted-per-post-type-and-a-post-uses-up-one-count-only-once.md:34, eval/business-questions.md:433, reference/subscriptions-payments-and-transactions.md:26 | includes/User_Subscription.php:128 | confirmed |
| 421 | `free:includes/User_Subscription.php::is_free_pack` | 0048-a-free-pack-is-activated-once-per-user-and-a-paid-pack-picked-at-registration-sends-the-user-to-payment.md:35 | includes/User_Subscription.php:478 | confirmed |
| 422 | `free:includes/User_Subscription.php::pack_info` | reference/settings.md:212 | includes/User_Subscription.php:284 | confirmed |
| 423 | `free:includes/User_Subscription.php::reset_subscription_data` | 0030-subscription-post-limits-are-counted-per-post-type-and-a-post-uses-up-one-count-only-once.md:38 | includes/User_Subscription.php:392 | confirmed |
| 424 | `free:includes/WPUF_Privacy.php::export_post_data` | reference/settings.md:276 | includes/WPUF_Privacy.php:402 | confirmed |
| 425 | `free:includes/WPUF_Privacy.php::get_post_data` | reference/settings.md:235, reference/settings.md:271, reference/settings.md:276 | includes/WPUF_Privacy.php:518 | confirmed |
| 426 | `free:includes/WPUF_User.php::post_locked` | 0046-a-locked-user-cannot-submit-any-post-and-the-wpuf-can-post-filter-has-the-last-word-on-posting.md:36 | includes/WPUF_User.php:53 | confirmed |
| 427 | `free:includes/functions/admin-app.php::wpuf_admin_app_enabled` | 0001-every-admin-screen-is-one-react-app-and-old-admin-urls-redirect-to-its-routes.md:39 | includes/functions/admin-app.php:19 | confirmed |
| 428 | `free:includes/functions/admin-app.php::wpuf_is_admin_app` | 0001-every-admin-screen-is-one-react-app-and-old-admin-urls-redirect-to-its-routes.md:39 | includes/functions/admin-app.php:47 | confirmed |
| 429 | `free:includes/functions/forms.php::wpuf_get_post_form_builder_setting_menu_contents` | reference/form-builder-and-fields.md:28, reference/settings.md:261, reference/settings.md:272 (+4) | includes/functions/forms.php:897 | confirmed |
| 430 | `free:includes/functions/forms.php::wpuf_show_form_limit_message` | reference/settings.md:326 | includes/functions/forms.php:552 | confirmed |
| 431 | `free:includes/functions/forms.php::wpuf_show_form_schedule_message` | reference/settings.md:319, reference/settings.md:320, reference/settings.md:321 (+2) | includes/functions/forms.php:515 | confirmed |
| 432 | `free:includes/functions/payments.php` | 0039-gateways-store-transaction-cost-before-tax-with-tax-in-its-own-column.md:36 | includes/functions/payments.php | confirmed (file) |
| 433 | `free:includes/functions/payments.php::get_wpuf_price_format` | reference/settings.md:215 | includes/functions/payments.php:1149 | confirmed |
| 434 | `free:includes/functions/payments.php::wpuf_get_currency` | reference/settings.md:214 | includes/functions/payments.php:1126 | confirmed |
| 435 | `free:includes/functions/payments.php::wpuf_get_price_decimal_separator` | reference/settings.md:217 | includes/functions/payments.php:1194 | confirmed |
| 436 | `free:includes/functions/payments.php::wpuf_get_price_decimals` | reference/settings.md:218 | includes/functions/payments.php:1207 | confirmed |
| 437 | `free:includes/functions/payments.php::wpuf_get_price_thousand_separator` | reference/settings.md:216 | includes/functions/payments.php:1181 | confirmed |
| 438 | `free:includes/functions/payments.php::wpuf_payment_success_page` | reference/settings.md:221, reference/settings.md:305 | includes/functions/payments.php:1273 | confirmed |
| 439 | `free:includes/functions/posts.php::wpuf_form_posts_count` | 0021-a-form-entry-limit-counts-the-published-posts-of-the-form-and-refuses-new-submissions-at-the-limit.md:34 | includes/functions/posts.php:1197 | confirmed |
| 440 | `free:includes/functions/posts.php::wpuf_get_draft_post_status` | 0024-guest-e-mail-verification-keeps-the-post-as-a-draft-until-the-link-is-opened.md:34 | includes/functions/posts.php:1092 | confirmed |
| 441 | `free:includes/functions/posts.php::wpuf_is_draft_pending` | 0022-a-saved-draft-counts-as-a-new-submission-until-its-first-submit.md:34 | includes/functions/posts.php:1215 | confirmed |
| 442 | `free:includes/functions/posts.php::wpuf_override_admin_edit_link` | reference/settings.md:134, reference/settings.md:143, reference/settings.md:150 | includes/functions/posts.php:133 | confirmed |
| 443 | `free:includes/functions/posts.php::wpuf_posts_submitted_by` | 0021-a-form-entry-limit-counts-the-published-posts-of-the-form-and-refuses-new-submissions-at-the-limit.md:37, eval/business-questions.md:129 | includes/functions/posts.php:1175 | confirmed |
| 444 | `free:includes/functions/posts.php::wpuf_replace_notification_placeholders` | 0042-post-notification-mails-replace-fixed-placeholders-and-custom-field-placeholders.md:36, eval/business-questions.md:657, reference/settings.md:170 | includes/functions/posts.php:1616 | confirmed |
| 445 | `free:includes/functions/posts.php::wpuf_show_custom_fields` | reference/settings.md:145, reference/settings.md:146, reference/settings.md:148 | includes/functions/posts.php:355 | confirmed |
| 446 | `free:includes/functions/posts.php::wpuf_user_can_edit_post` | 0019-only-the-author-or-an-editor-may-edit-a-post-from-the-frontend-and-edit-locks-apply-to-authors.md:34, 0019-only-the-author-or-an-editor-may-edit-a-post-from-the-frontend-and-edit-locks-apply-to-authors.md:39, 0047-authors-cannot-edit-pending-posts-by-default-and-can-edit-published-posts-unless-the-site-turns-it-off.md:32 (+7) | includes/functions/posts.php:1465 | confirmed |
| 447 | `free:includes/functions/settings-options.php::wpuf_settings_fields` | 0055-captcha-fields-are-checked-on-the-server-for-the-forms-that-show-them.md:34, reference/settings.md:36, reference/settings.md:131 (+108) | includes/functions/settings-options.php:74 | confirmed |
| 448 | `free:includes/functions/settings-options.php::wpuf_settings_sections` | reference/settings.md:36 | includes/functions/settings-options.php:10 | confirmed |
| 449 | `free:includes/functions/settings-screen.php::wpuf_ai_persist_keys` | reference/settings.md:237 | includes/functions/settings-screen.php:336 | confirmed |
| 450 | `free:includes/functions/settings-screen.php::wpuf_profile_roles_save` | reference/settings.md:187 | includes/functions/settings-screen.php:433 | confirmed |
| 451 | `free:includes/functions/settings.php::wpuf_get_option` | reference/settings.md:38 | includes/functions/settings.php:50 | confirmed |
| 452 | `free:includes/functions/users.php::wpuf_get_account_sections` | 0029-the-account-page-shows-the-dashboard-and-post-type-sections-first-and-hides-the-subscription-section-when-payments-are-off.md:34, eval/business-questions.md:401, reference/settings.md:171 | includes/functions/users.php:450 | confirmed |
| 453 | `free:includes/functions/users.php::wpuf_is_role_allowed_for_registration` | 0041-the-free-registration-shortcode-honours-the-site-registration-setting-and-never-grants-a-site-control-role.md:36, eval/business-questions.md:369, reference/security-model.md:25 | includes/functions/users.php:1210 | confirmed |
| 454 | `free:includes/functions/users.php::wpuf_list_users` | reference/settings.md:144 | includes/functions/users.php:21 | confirmed |
| 455 | `free:includes/functions/users.php::wpuf_send_mail_to_guest` | reference/settings.md:232, reference/settings.md:233, reference/settings.md:234 | includes/functions/users.php:514 | confirmed |
| 456 | `free:includes/templates/blocks/post-form.php` | 0009-shortcodes-render-react-on-the-new-ui-except-theme-overrides-blocks-and-elementor.md:38, reference/settings.md:283, reference/settings.md:284 (+1) | includes/templates/blocks/post-form.php | confirmed (file) |
| 457 | `free:includes/upgrades/upgrade-2.8.5.php::wpuf_upgrade_2_8_5_option_changes` | reference/settings.md:173 | includes/upgrades/upgrade-2.8.5.php:3 | confirmed |
| 458 | `free:modules/user-directory/Api/Directory.php::sanitize_settings` | reference/settings.md:415, reference/settings.md:423, reference/settings.md:425 (+1) | modules/user-directory/Api/Directory.php:686 | confirmed |
| 459 | `free:modules/user-directory/Helpers.php::wpuf_ud_get_profile_data` | reference/settings.md:428, reference/settings.md:431, reference/settings.md:435 (+1) | modules/user-directory/Helpers.php:426 | confirmed |
| 460 | `free:modules/user-directory/Shortcode.php::render_directory` | reference/settings.md:415, reference/settings.md:424, reference/settings.md:438 | modules/user-directory/Shortcode.php:309 | confirmed |
| 461 | `free:modules/user-directory/Shortcode.php::render_profile` | reference/settings.md:431, reference/settings.md:435, reference/settings.md:437 | modules/user-directory/Shortcode.php:460 | confirmed |
| 462 | `free:modules/user-directory/User_Directory.php::get_default_settings` | reference/settings.md:425, reference/settings.md:428 | modules/user-directory/User_Directory.php:290 | confirmed |
| 463 | `free:modules/user-directory/views/profile/layout-2.php` | reference/settings.md:170 | modules/user-directory/views/profile/layout-2.php | confirmed (file) |
| 464 | `free:package.json` | 0002-free-publishes-one-shared-admin-layer-on-window-wpuf-and-add-ons-build-against-it.md:39, 0008-admin-css-is-tailwind-4-scoped-to-the-wpuf-screens.md:34, 0017-releases-build-with-pnpm-in-ci-and-free-ships-to-wordpress-org-by-tag.md:35 (+1) | package.json | confirmed (file) |
| 465 | `free:src/admin/app/client.js` | reference/admin-app-and-screens.md:24 | src/admin/app/client.js | confirmed (file) |
| 466 | `free:src/admin/apps/form-builder/common/LegacySlot.jsx` | 0004-old-builder-php-hooks-keep-firing-inside-react-and-vue-only-hooks-are-deprecated.md:36 | src/admin/apps/form-builder/common/LegacySlot.jsx | confirmed (file) |
| 467 | `free:src/admin/apps/form-builder/components/Settings/FieldHelp.jsx::PAGE_FIELDS` | reference/settings.md:305 | src/admin/apps/form-builder/components/Settings/FieldHelp.jsx:20 | confirmed |
| 468 | `free:src/admin/apps/form-builder/components/Settings/SettingsSection.jsx::SettingsSection` | reference/settings.md:285 | src/admin/apps/form-builder/components/Settings/SettingsSection.jsx:96 | confirmed |
| 469 | `free:src/admin/apps/form-builder/components/Settings/resolveSettingValue.test.js` | reference/settings.md:327, reference/settings.md:330 | src/admin/apps/form-builder/components/Settings/resolveSettingValue.test.js | confirmed (file) |
| 470 | `free:src/admin/apps/form-builder/components/Settings/useFieldDependencies.js` | reference/settings.md:333 | src/admin/apps/form-builder/components/Settings/useFieldDependencies.js | confirmed (file) |
| 471 | `free:src/admin/apps/form-builder/components/Settings/useFieldDependencies.js::useFieldVisibility` | reference/settings.md:306 | src/admin/apps/form-builder/components/Settings/useFieldDependencies.js:202 | confirmed |
| 472 | `free:src/admin/apps/settings/components/settings/FieldRenderer.jsx::isProfileRoles` | reference/settings.md:187 | src/admin/apps/settings/components/settings/FieldRenderer.jsx:186 | confirmed |
| 473 | `free:src/admin/apps/settings/components/settings/kit/fields/AISettings.jsx::AISettings` | reference/settings.md:237 | src/admin/apps/settings/components/settings/kit/fields/AISettings.jsx:27 | confirmed |
| 474 | `free:src/admin/apps/settings/components/settings/kit/fields/AISettings.jsx::handled` | reference/settings.md:237 | src/admin/apps/settings/components/settings/kit/fields/AISettings.jsx:40 | confirmed |
| 475 | `free:src/admin/apps/settings/index.jsx` | 0010-one-site-wide-switch-picks-the-new-ui-or-the-frozen-classic-ui.md:37 | src/admin/apps/settings/index.jsx | confirmed (file) |
| 476 | `free:src/admin/apps/subscriptions/components/subscriptions/SubscriptionForm.jsx` | reference/settings.md:345 | src/admin/apps/subscriptions/components/subscriptions/SubscriptionForm.jsx | confirmed (file) |
| 477 | `free:src/admin/shared/filters.js` | 0002-free-publishes-one-shared-admin-layer-on-window-wpuf-and-add-ons-build-against-it.md:38, 0014-every-4-x-hook-keeps-firing-and-is-only-retired-through-deprecation.md:37, reference/admin-app-and-screens.md:37 | src/admin/shared/filters.js | confirmed (file) |
| 478 | `free:src/admin/shared/runtime/publish.js::publish` | 0002-free-publishes-one-shared-admin-layer-on-window-wpuf-and-add-ons-build-against-it.md:37 | src/admin/shared/runtime/publish.js:10 | confirmed |
| 479 | `free:templates/account.php` | reference/settings.md:172, reference/settings.md:173, reference/settings.md:174 | templates/account.php | confirmed (file) |
| 480 | `free:templates/dashboard.php` | reference/settings.md:156, reference/settings.md:157, reference/settings.md:159 | templates/dashboard.php | confirmed (file) |
| 481 | `free:templates/dashboard/dashboard.php` | reference/settings.md:173 | templates/dashboard/dashboard.php | confirmed (file) |
| 482 | `free:templates/dashboard/list.php` | reference/settings.md:143, reference/settings.md:151 | templates/dashboard/list.php | confirmed (file) |
| 483 | `free:templates/dashboard/posts.php` | reference/settings.md:143, reference/settings.md:151, reference/settings.md:154 (+3) | templates/dashboard/posts.php | confirmed (file) |
| 484 | `free:templates/login-form.php` | reference/settings.md:140 | templates/login-form.php | confirmed (file) |
| 485 | `free:templates/submit-post.php` | reference/settings.md:149, reference/settings.md:176, reference/settings.md:177 | templates/submit-post.php | confirmed (file) |
| 486 | `free:templates/subscriptions/pack-details.php` | reference/settings.md:246 | templates/subscriptions/pack-details.php | confirmed (file) |
| 487 | `free:tools/admin-css/build.mjs` | 0008-admin-css-is-tailwind-4-scoped-to-the-wpuf-screens.md:35 | tools/admin-css/build.mjs | confirmed (file) |
| 488 | `free:tools/admin-css/build.mjs::flatten` | 0008-admin-css-is-tailwind-4-scoped-to-the-wpuf-screens.md:35 | tools/admin-css/build.mjs:176 | confirmed |
| 489 | `free:tools/admin-css/frontend.mjs` | 0013-the-react-frontend-uses-scoped-tailwind-4-on-kit-ui-primitives.md:36 | tools/admin-css/frontend.mjs | confirmed (file) |
| 490 | `free:tools/admin-css/frontend.mjs::SCOPE` | 0013-the-react-frontend-uses-scoped-tailwind-4-on-kit-ui-primitives.md:36, reference/frontend-render-and-styling.md:50 | tools/admin-css/frontend.mjs:24 | confirmed |
| 491 | `free:tools/admin-css/package.json` | 0008-admin-css-is-tailwind-4-scoped-to-the-wpuf-screens.md:34 | tools/admin-css/package.json | confirmed (file) |
| 492 | `free:webpack.admin.config.js` | 0002-free-publishes-one-shared-admin-layer-on-window-wpuf-and-add-ons-build-against-it.md:35, reference/README.md:45 | webpack.admin.config.js | confirmed (file) |
| 493 | `free:webpack.wpuf-externals.js` | 0002-free-publishes-one-shared-admin-layer-on-window-wpuf-and-add-ons-build-against-it.md:36 | webpack.wpuf-externals.js | confirmed (file) |
| 494 | `free:wpuf.php` | 0006-free-runs-a-pro-add-on-only-when-its-platform-version-matches-and-offers-a-one-click-update.md:35, 0016-the-plugin-stops-before-loading-on-php-below-8-0-or-wordpress-below-6-6.md:32, 0028-two-factor-sign-in-is-off-by-default-and-applies-only-to-users-who-enrolled.md:35 | wpuf.php | confirmed (file) |
| 495 | `free:wpuf.php::boot_submission_hooks` | 0009-shortcodes-render-react-on-the-new-ui-except-theme-overrides-blocks-and-elementor.md:39, reference/bootstrap-and-container.md:25 | wpuf.php:445 | confirmed |
| 496 | `free:wpuf.php::frontend` | 0009-shortcodes-render-react-on-the-new-ui-except-theme-overrides-blocks-and-elementor.md:40, reference/bootstrap-and-container.md:24, reference/bootstrap-and-container.md:54 (+2) | wpuf.php:486 | confirmed |
| 497 | `free:wpuf.php::init_ajax` | 0005-wpuf-scripts-use-wpuf-v1-rest-on-the-new-ui-and-admin-ajax-only-on-the-classic-ui.md:40, reference/bootstrap-and-container.md:24, reference/bootstrap-and-container.md:54 (+1) | wpuf.php:469 | confirmed |
| 498 | `free:wpuf.php::init_hooks` | 0006-free-runs-a-pro-add-on-only-when-its-platform-version-matches-and-offers-a-one-click-update.md:37, reference/bootstrap-and-container.md:23 | wpuf.php:253 | confirmed |
| 499 | `free:wpuf.php::instantiate` | 0011-services-come-from-one-container-and-data-goes-only-through-stores.md:55, reference/bootstrap-and-container.md:24 | wpuf.php:288 | confirmed |
| 500 | `free:wpuf.php::legacy` | 0011-services-come-from-one-container-and-data-goes-only-through-stores.md:39, reference/bootstrap-and-container.md:61 | wpuf.php:426 | confirmed |
| 501 | `free:wpuf.php::wpuf_check_environment` | 0016-the-plugin-stops-before-loading-on-php-below-8-0-or-wordpress-below-6-6.md:32, eval/business-questions.md:753, reference/bootstrap-and-container.md:22 (+1) | wpuf.php:41 | confirmed |

Pass 3 addendum (2026-12-07, free `011b0201` and `2bf18c04`): taxonomy tile names (`display_name()` at `free:includes/Fields/Form_Field_Post_Taxonomy.php:54` and the classic copy at line 59) and the read-only input look (`free:src/admin/shared/ui/TextInput.jsx:9`) were checked in the code and in the browser on both UIs (product form tiles, post form Category and Tags, an `_EventVenueID` meta key).

## Not verified

- Guest submission and upload limits (new UI, 2026-12-07): PHPUnit covers the helper and both routes (sixth guest submission in a minute and an upload over the limit answer 429, other addresses and signed-in users are not counted). Live on a local site: after five guest requests the React post form showed "Too many submissions. Please wait a few minutes and try again." in its dialog, and after the counters were cleared the same guest submission went through. The classic UI's admin-ajax submit and upload are unchanged and have no limit.
- PayPal payment flows were verified in code, not by a live payment. Coupon use counting ran live on the classic UI (2026-12-07): a 20% coupon with a limit of 1 applied at checkout ($10 to $8), the bank order was accepted on the Transactions page, the coupon's use count went from 0 to 1, one transaction row was written with the coupon id and the pack was granted; the same coupon was then refused ("usage limit is reached"). The bank flow (buy a pack by bank, admin accepts, pack active) ran live in the full e2e of 2026-12-07 (SB0029 to SB0032).
- Classic UI password reset without a WPUF rate limit was read in code only.
- Two-factor sign-in ran in a browser on both UIs (2026-12-07): enrolment from Account > Security (a wrong code refused, the right code enables the app method; the e-mail method enrols with the mailed code), wp-login.php refuses the enrolled account, the WPUF login form asks for the code, the code used at enrolment is refused as a replay, a fresh code signs in, and with two methods the form offers a choice and the e-mail code signs in (classic form and the React login).
- Fresh install: verified on the clean e2e sites of 2026-12-07 (every group starts from `wp-env clean`; the setup wizard test LS0006 and the onboarding group, 34 passed).
- Integrations are verified at class level; their individual hooks are not listed.
- Pass 3: the PHPUnit cover of `1c2b62c5` ran (free 780 and with the add-on 784, all pass) and the full e2e passed on free `1b1e681d` (671 passed, 0 failed, 12 environment skips). Checked live on a local site: wp-login.php reCAPTCHA (no token, a posted `wpuf_login` and a bad token refused; setting off logs in), the Delete link obeys "allow delete" (classic), User Directory Search By offers a guest only the fields a guest may see (service level). Not live: PayPal webhooks and captures, a captcha answer from Google with real keys (the host check is covered by PHPUnit with mocked answers).
- Review round of 2026-12-07 (independent review of the day's changes, every finding checked in the code before fixing): wp_login_form() logins get the reCAPTCHA widget (filter `wpuf_wp_login_recaptcha_required` for other forms), guest submit counts only requests with the form nonce, User Directory search and sort choices fail closed without the add-on's access check, the PayPal trial flag is set for every activated trial, PayPal webhook events are claimed atomically (option row, released on failure), the AI writer leaves registration form settings alone, built-in taxonomy tiles use core's translated singular name. PHPUnit free 784 / with the add-on 788 green, PHPCS 0 errors and no new warnings.
- Pass 4 (2026-12-09, code changes since 2026-12-07 re-checked in the code and the docs updated): captcha fields ignore visibility rules (`4d142abc`, `free:includes/Admin/Forms/Field_Manager.php::check_field_visibility()`, ADR 0055); the entry limit counts published, pending, scheduled and private posts (`4d142abc`, `free:includes/functions/posts.php::wpuf_form_posts_count()`, ADR 0021); a form with payments off uses no pack posts (`4d142abc`, `free:includes/User_Subscription.php::reset_subscription_data()`, ADR 0030, ADR 0031); PayPal one-time orders carry the site key and an expired stored amount is recomputed (`4d142abc`, `4a9aaf4e`, `free:Lib/Gateway/Paypal.php::one_time_custom_id()`, ADR 0038); webhook events are claimed with INSERT IGNORE and the trial flag is set on every activated trial (`f99b7525`, `free:Lib/Gateway/Paypal.php::claim_event()`, `::handle_subscription_activated()`, ADR 0037, ADR 0038); AI changes leave a registration or profile form's settings alone (`f99b7525`, `free:includes/AI/Services/Form_Writer.php::update_form_settings()`, ADR 0043); directory search and sort fail closed without the add-on's access check (`f99b7525`, `free:includes/Platform/UserDirectory/MemberService.php::search_fields()`, ADR 0015); guest submissions and uploads are rate limited on the new UI (`be15f095`, `free:includes/Platform/REST/Rate_Limit.php::allow_guest()`, ADR 0012); tables follow the plugin version and skipped upgrades run (`3e0e4964`, `3f05b197`, `free:includes/Admin/Upgrades.php::maybe_sync_schema()`, ADR 0003, upgrades and bootstrap docs); the payment webhook log and the outgoing call log share the `wpuf_webhook_log` table (`b69c5adc`, `dc0250e1`, `free:includes/functions/payments.php::wpuf_log_webhook()`, ADR 0039, data-stores and subscriptions docs); a guest post awaiting verification mails the admin only after the link is opened on the new UI (`8d2fc4f8`, `free:includes/Frontend/Forms/Post_Form_Handler.php::submit_post()`, ADR 0024); only the 128 avatar size is free (`a52b9f42`, `free:includes/Platform/UserDirectory/DirectoryService.php::free_avatar_size()`, ADR 0015, settings and user-directory docs); unavailable forms and directories show a status notice and admins can preview a directory (`15e02da2`, `free:includes/Frontend/Renderer.php::unavailable_message()`, `free:includes/Frontend/Frontend_User_Directory.php::preview()`, user-directory doc); the account posts table always shows the image (`77c0f37b`, `free:includes/Frontend/Account/Account_Service.php`, settings doc); saved form templates add the `wpuf_form_template` post type (`b1de3b93`, `free:includes/Platform/Stores/FormStore.php::TEMPLATE_TYPE`, ADR 0003, data-stores doc).

- Pass 5 (2026-12-24, code changes of 2026-12-14 to 2026-12-22 read in the code at free `b0f4bc29` and the docs updated; no live run): PayPal one-time orders use `experience_context`, the `payer-action` link and `api-m` webhook verification (`e1b6630c`, `free:Lib/Gateway/Paypal.php`, ADR 0038); the classic directory searches and sorts by e-mail only for viewers who may see contact details (`37ea21f8`, `modules/user-directory/Shortcode.php`, ADR 0015); security pass 3 (`84df2bbb`): reserved meta keys (`free:includes/functions/users.php::wpuf_is_reserved_user_meta_key()`, `free:includes/functions/posts.php::wpuf_is_reserved_post_meta_key()`, ADR 0059, ADR 0043), only the form's own columns and the request shape (`free:includes/Frontend/Forms/Post_Form_Handler.php::submit_post()`, `free:includes/Frontend/Forms/Submission_Service.php::save_draft()`, ADR 0022, ADR 0059), a private post stays private and a trashed post is not edited (`free:includes/functions/posts.php::wpuf_user_can_edit_post()`, ADR 0018, ADR 0019), network users who are not members count as visitors on the new UI (`free:includes/Frontend/Frontend_Form.php::may_post()`, ADR 0023), a verified guest post that waits for payment goes to the payment page (`free:includes/Frontend/Frontend_Form.php::publish_guest_post()`, ADR 0024), the pay page takes only a pending post payment and no free plan (`free:includes/Frontend/Payment.php::send_to_gateway()`, ADR 0032, ADR 0048), the post expiration date is set once (`free:includes/Frontend/Forms/Post_Form_Handler.php::wpuf_user_subscription_pack()`, ADR 0034), only a pack-featured post gives its feature back (`free:includes/User_Subscription.php::handle_featured_item()`, ADR 0035), bank orders are rate limited and record the accepted coupon (`free:Lib/Gateway/Bank.php::prepare_to_send()`, ADR 0038), form import filters Custom HTML fields (`free:includes/Platform/Tools/ToolsService.php::import_forms()`, ADR 0052); a registration shortcode role must be on the page itself and protected shortcodes are escaped in comments (`27147043`, `free:includes/functions/users.php::wpuf_registration_shortcode_role()`, ADR 0041, wpuf-pro#2079); a post no form made is a new submission and never a paid form's edit (`27147043`, ADR 0019, wpuf-pro#2075); shortcodes are removed from block markup of a submission (`146b3a55`, `free:includes/functions/shortcodes.php::wpuf_strip_shortcodes_fully()`, ADR 0059, wpuf-pro#2080). The PHPUnit tests of those commits are named in their commit messages; they were not run again for this pass.

- Pass 6 (2026-12-24, QA run on running sites: free `43e93ccc`, then the fixes `86e9bab8` and `85b761c4`, add-on `788e8179`; WordPress 7.2 with PHP 8.0.30 on the local sites and PHP 8.3 on the e2e sites, plus a fresh site on WordPress 6.6). Suites: PHPUnit on free `949658b8`, 868 tests alone (166 skipped, they need the add-on) and 872 with the add-on (10 skipped), 0 failures; Jest 301; the full e2e in its 10 groups on fresh sites, 643 passed, 11 skipped, 0 failed. Eight of the groups ran on `43e93ccc`, before the two fixes; the monetization group, which holds the payment page, and the AI and smoke group ran again after them. Crawls: the 58 pages of the test site that hold a WPUF shortcode or block (8 combinations of visitor, subscriber or admin, new or classic UI, the add-on on or off: 464 loads) and 79 admin screens in the four combinations answered 200 with no fatal error; one PHP warning shows on one classic page (an undefined `default` key in `includes/Legacy/Frontend/Fields/Form_Field_Post_Excerpt.php`, the frozen 4.x code). Real requests, judged by the rows stored afterwards, on both UIs (the submission and registration checks also with the add-on off): a registration shortcode gives a role only from the page itself and a comment renders no protected shortcode (wpuf-pro#2079, ADR 0041); a post no form made, or an attachment, is not taken as a paid form's edit (wpuf-pro#2075, ADR 0019); no shortcode stays in submitted block markup (wpuf-pro#2080, ADR 0059); reserved post and user meta names are not saved; the dashboard list scope; an account e-mail change needs the current password; no member e-mail for visitors on three directories (wpuf-pro#2064, wpuf-pro#2065, ADR 0015); a pending account stays out; pay per post through the bank gateway with the admin's accept. On the new UI only: the upload request shape, and a sign-in request needs a page of the site behind it. One defect was found and fixed: the payment page showed another user's post title and pay form, the classic copy for any link (`86e9bab8`, `free:includes/Legacy/Frontend/Payment.php::payment_page()`) and the new UI for links without `type=post` (`85b761c4`, `free:includes/Frontend/Checkout/Checkout_Service.php::resolve()`); ADR 0032, tests `LegacyPaymentPageOwnerTest` and `CheckoutServiceTest`. Release zips built from the branch: a fresh install (111 REST routes alone, 130 with the add-on; the smoke and AI specs pass on it, also on WordPress 6.6); an update from 4.3.16 / 4.2.21 in both orders (free first: the add-on is held back with its notice; add-on first: free 4.3.16 keeps working, the add-on stays off with its notice, and "Update WP User Frontend now" answers that WordPress.org offered no update when there is none; ADR 0006). In both orders the stored 4.x forms, fields, settings, pack, member pack and transaction are unchanged (a snapshot of every WPUF row before and after), and a 4.x member signs in, sees the pack and posts through the 4.x form. The guest sign-up limit was measured on the new UI: requests 6 and 7 from one address in a minute answer 429 and no user is made. The version stamp now covers `uninstall.php`, the hand-written scripts in `assets/js` and the CSS sources (`20113f57`, `07c8c403`): the zip built for this run still carried the placeholder in six files, in comments only. Not run: a live PayPal or Stripe payment, a multisite network, weForms, PHP 8.1, 8.2 and 8.4.

_Verified against free `6f5b6dec` on 2026-12-07; Pass 3 against free `6be7d1af`, tests and live checks on free `1b1e681d`; Pass 4 against free `9653f9a8` on 2026-12-09; Pass 5 against free `b0f4bc29` on 2026-12-24.; Pass 6 against free `85b761c4` on 2026-12-24._
