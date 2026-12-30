---
id: wpuf-eval
title: "Business-rule questions (WP User Frontend 5.0.0, free plugin)"
status: Accepted
version: 5.0.0
scope: free
ui: both
areas: [eval]
last_verified: 2026-12-07
---

# Business-rule questions (WP User Frontend 5.0.0, free plugin)

## Purpose

The business-rule ADRs are meant to answer how the plugin behaves. This file is the regression test for that claim: an agent that reads only `docs/adr/` (no source) must answer every question below correctly.

Each entry has: **Question** (as a teammate or merchant would ask), **Settings assumed**, **Expected answer** (from the code path), **Code citations** (`free:path::symbol()`, no line numbers), **Answering ADR**, **Last eval verdict**.

## How to re-run

1. Start a fresh agent with read access to `docs/adr/` only; do not give it the source tree.
2. Ask each question as written, with the "Settings assumed" line as context.
3. Compare with the expected answer: **pass** when the rule, setting keys, defaults and figures match; **partial** when the rule is right but a branch, default or figure is missing; **fail** otherwise.
4. For a partial or fail, fix the answering ADR, not this file, and ask again.
5. After a code change, re-check each question's citations against the new source first, then update the answer, the ADR and the verdict together.
6. Record the date and result in "Last eval verdict".

## Run of 2026-12-07

Method: for each question the answering ADRs were read without the source and checked for every key fact of the expected answer (the facts listed per question); then each code citation was checked to exist in the source at the pinned revision, and the runtime behaviour was spot-checked in a browser where the ledger says so ([reference/verification-5.0.0.md](../reference/verification-5.0.0.md)). This run was made by the author of the ADRs, so it proves the ADRs contain the answers, not that an independent agent finds them; an independent run is the next step.

## Independent run (2026-12-07)

Independent reviewers answered the first question set blind, from these docs only: every answer matched the expected answer (free 46 of 46, Pro 26 of 26). Checked against the code, however, 10 free and 9 Pro expected answers were incomplete or wrong. Pass 2 fixed the ADRs first, then those expected answers, and added new questions (posting lock, edit permissions, Bank for recurring packs, tax fallback, invoice amounts, directory search privacy and others). The run below is the author re-run after pass 2.

Result: 54 pass, 0 partial, 0 fail, of 54 questions.

## Pass 3 run (pre-release fixes, 2026-12-07)

The fixes of free `6be7d1af` changed the answers of 12 questions (01-post-Q5, Q6, Q7, 06-sub-Q1, Q5, Q8, Q9, 07-pay-Q4, Q7, 09-ai-Q2, 11-ud-Q1, 12-misc-Q2): checked against the new code, 7 of the 54 expected answers were wrong (01-post-Q5, Q6, Q7, 06-sub-Q5, 07-pay-Q4, Q7, 09-ai-Q2) and 5 incomplete (06-sub-Q1, Q8, Q9, 11-ud-Q1, 12-misc-Q2). The ADRs were fixed first, then those answers, and 8 questions were added for the new rules (01-post-Q10, 06-sub-Q11, 07-pay-Q8, Q9, Q10, 13-sec-Q1, Q2, Q3). Method as above: the author re-read each answering ADR without the source and checked every key fact of the 20 changed or new answers, checked that every citation of those 20 resolves at `6be7d1af`, and re-read the other 42 answers' ADRs for text the fixes touched. This is an author run, not an independent one.

Result: 62 pass, 0 partial, 0 fail, of 62 questions.

---

### 01-post-Q1

**Question:** A member submits a post form. What status does the post get?

**Settings assumed:** `post_status` unset or set; no payment; logged-in member.

**Expected answer:** The form setting `post_status`; `publish` when the key is missing. Guest verification and pay per post override it (draft / pending).

**Code citations:** `free:includes/Frontend/Forms/Post_Form_Handler.php::submit_post()`

**Answering ADR:** [ADR-0018](../0018-a-new-post-gets-the-form-post-status-and-an-edit-gets-the-form-edit-status.md)

**Last eval verdict:** pass (2026-12-07).

---

### 01-post-Q2

**Question:** A member edits their published post through the form. Does the status change?

**Settings assumed:** `edit_post_status` = `_nochange` or a status.

**Expected answer:** `_nochange` keeps the current status; any other value becomes the status. A post still waiting for its pay-per-post payment is saved as `pending`, but in practice only editors and admins can edit it: authors are refused while the payment is not completed.

**Code citations:** `free:includes/Frontend/Forms/Post_Form_Handler.php::submit_post()`

**Answering ADR:** [ADR-0018](../0018-a-new-post-gets-the-form-post-status-and-an-edit-gets-the-form-edit-status.md)

**Last eval verdict:** pass (2026-12-07).

---

### 01-post-Q3

**Question:** Who can edit a post from the frontend?

**Settings assumed:** `wpuf_dashboard[enable_post_edit]` default `yes`.

**Expected answer:** A logged-in author, or a user with `edit_post`. Users without `edit_others_posts` also need `enable_post_edit` = `yes`, no user lock, no post lock, an unexpired time lock, a pending post only when `disable_pending_edit` is off (default on), a published post only while `disable_publish_edit` is off (default off), an unexpired pack, and no unfinished payment on a draft or pending post.

**Code citations:** `free:includes/functions/posts.php::wpuf_user_can_edit_post()`

**Answering ADR:** [ADR-0019](../0019-only-the-author-or-an-editor-may-edit-a-post-from-the-frontend-and-edit-locks-apply-to-authors.md), [ADR-0047](../0047-authors-cannot-edit-pending-posts-by-default-and-can-edit-published-posts-unless-the-site-turns-it-off.md)

**Last eval verdict:** pass (2026-12-07).

---

### 01-post-Q4

**Question:** A form has "lock edit after 24 hours". When can the author no longer edit?

**Settings assumed:** `lock_edit_post` = 24.

**Expected answer:** 24 hours after the post was first submitted; the lock is set only on new posts; editors and admins are not locked.

**Code citations:** `free:includes/Frontend/Forms/Post_Form_Handler.php::submit_post()` · `free:includes/functions/posts.php::wpuf_user_can_edit_post()`

**Answering ADR:** [ADR-0019](../0019-only-the-author-or-an-editor-may-edit-a-post-from-the-frontend-and-edit-locks-apply-to-authors.md)

**Last eval verdict:** pass (2026-12-07).

---

### 01-post-Q5

**Question:** What happens when a member deletes a post from the dashboard?

**Settings assumed:** `enable_post_del` = `yes`.

**Expected answer:** It goes to the trash (`wp_trash_post()`), only for the author or a user who may delete it; with the setting `no` deletes are refused on both UIs, including a direct Delete link (the classic link re-checks the setting since the pre-release fixes, wpuf-pro#2028).

**Code citations:** `free:includes/Frontend/Dashboard/Dashboard_Service.php::delete_post()` · `free:includes/Legacy/Frontend/Frontend_Dashboard.php::delete_post()` · `free:templates/dashboard/posts.php`

**Answering ADR:** [ADR-0020](../0020-deleting-a-post-from-the-frontend-dashboard-moves-it-to-the-trash-and-obeys-the-delete-setting.md)

**Last eval verdict:** pass (2026-12-07, pass 3).

---

### 01-post-Q6

**Question:** A contest form allows 10 entries. Does the 11th submission get refused?

**Settings assumed:** `limit_entries` on, `limit_number` = 10, 10 published posts.

**Expected answer:** Yes: `wpuf_form_posts_count()` counts every published post of the form in the database (no cap since the pre-release fixes, wpuf-pro#2020), so at 10 published posts the 11th new submission gets `limit_message`. Published, pending, scheduled and private posts count; drafts and trashed posts do not.

**Code citations:** `free:includes/functions/posts.php::wpuf_form_posts_count()` · `free:includes/Frontend/Forms/Post_Form_Handler.php::submit_post()`

**Answering ADR:** [ADR-0021](../0021-a-form-entry-limit-counts-the-published-posts-of-the-form-and-refuses-new-submissions-at-the-limit.md)

**Last eval verdict:** pass (2026-12-07, pass 3).

---

### 01-post-Q7

**Question:** A member saves a draft and submits it later. Is it treated as an edit?

**Settings assumed:** pack with posts; form charged with force pack.

**Expected answer:** Not exactly an edit: the first Submit of a post with `_wpuf_draft_pending` that is a draft or pending is a new submission (gate, captcha, form status, add-post hooks). Save Draft itself fires `wpuf_draft_post_after_insert`: on pay-per-post (or force pack with fallback and no posts left) the draft gets payment status `pending` and its author cannot edit or submit it until paid. Save Draft uses no pack post; the first Submit uses one, and later edits none (fixed before release, wpuf-pro#2021).

**Code citations:** `free:includes/Frontend/Forms/Post_Form_Handler.php::submit_post()` · `free:includes/Admin/Subscription.php::__construct()`

**Answering ADR:** [ADR-0022](../0022-a-saved-draft-counts-as-a-new-submission-until-its-first-submit.md)

**Last eval verdict:** pass (2026-12-07, pass 3).

---

### 02-guest-Q1

**Question:** Can a visitor post without an account?

**Settings assumed:** `post_permission` = `guest_post`.

**Expected answer:** Only on a guest form. Edits always need a login.

**Code citations:** `free:includes/Frontend/Forms/Post_Form_Handler.php::submit_post()`

**Answering ADR:** [ADR-0023](../0023-guests-may-post-only-on-guest-forms-and-get-an-account-when-the-form-asks-for-their-details.md)

**Last eval verdict:** pass (2026-12-07).

---

### 02-guest-Q2

**Question:** Who is the author of a guest post?

**Settings assumed:** `guest_details` on or off; `default_post_owner` default 1.

**Expected answer:** With `guest_details` on, a new user made from the guest e-mail (an existing e-mail must log in); otherwise the default post owner, user 1 by default.

**Code citations:** `free:includes/Frontend/Forms/Post_Form_Handler.php::wpuf_get_post_user()`

**Answering ADR:** [ADR-0023](../0023-guests-may-post-only-on-guest-forms-and-get-an-account-when-the-form-asks-for-their-details.md)

**Last eval verdict:** pass (2026-12-07).

---

### 02-guest-Q3

**Question:** A guest form verifies e-mails. What happens to the post before the link is opened?

**Settings assumed:** `guest_email_verify` on.

**Expected answer:** It is saved as a draft (or the draft status for charged forms), marked as waiting, and a mail with a one-time link is sent; opening the link gives it the form status.

**Code citations:** `free:includes/Frontend/Forms/Post_Form_Handler.php::send_mail_for_guest()`

**Answering ADR:** [ADR-0024](../0024-guest-e-mail-verification-keeps-the-post-as-a-draft-until-the-link-is-opened.md)

**Last eval verdict:** pass (2026-12-07).

---

### 02-guest-Q4

**Question:** Can a guest post on a form that needs a subscription pack?

**Settings assumed:** `choose_payment_option` = `force_pack_purchase`.

**Expected answer:** No: the gate refuses guests on force-pack forms with a link to buy a pack; pay-per-post guest forms are allowed.

**Code citations:** `free:includes/Admin/Forms/Form.php::is_submission_open()`

**Answering ADR:** [ADR-0031](../0031-a-charged-form-decides-between-pack-pay-per-post-and-fallback-cost-before-it-accepts-a-post.md), [ADR-0023](../0023-guests-may-post-only-on-guest-forms-and-get-an-account-when-the-form-asks-for-their-details.md)

**Last eval verdict:** pass (2026-12-07).

---

### 03-login-Q1

**Question:** Where does a user land after logging in on the WPUF login page?

**Settings assumed:** `redirect_after_login_page` set or `previous_page`.

**Expected answer:** The `redirect_to` request value first; else the "Redirect After Login" page, or the referer for `previous_page`; else the home page.

**Code citations:** `free:includes/Free/Simple_Login.php::get_login_redirect_link()`

**Answering ADR:** [ADR-0025](../0025-the-wpuf-login-page-replaces-wp-login-links-only-when-the-override-is-on-and-redirects-follow-a-fixed-order.md)

**Last eval verdict:** pass (2026-12-07).

---

### 03-login-Q2

**Question:** Do WordPress login links point to the WPUF login page?

**Settings assumed:** `register_link_override` default `off`.

**Expected answer:** Only when `wpuf_profile[register_link_override]` is `on`; then login, logout and lost-password links go to `login_page` (lost password only if that page renders `[wpuf-login]`). The code falls back to `off` when nothing is stored, but the Settings screen default is `on` and onboarding stores `on` when a registration page is chosen.

**Code citations:** `free:includes/Free/Simple_Login.php::is_override_enabled()` · `free:includes/Free/Simple_Login.php::filter_lostpassword_url()`

**Answering ADR:** [ADR-0025](../0025-the-wpuf-login-page-replaces-wp-login-links-only-when-the-override-is-on-and-redirects-follow-a-fixed-order.md)

**Last eval verdict:** pass (2026-12-07).

---

### 03-login-Q3

**Question:** Does "Redirect After Login" apply to wp-login.php logins?

**Settings assumed:** `wp_default_login_redirect`.

**Expected answer:** Only when `wp_default_login_redirect` is `on` and the setting is a page.

**Code citations:** `free:includes/Free/Simple_Login.php::default_login_redirect()`

**Answering ADR:** [ADR-0025](../0025-the-wpuf-login-page-replaces-wp-login-links-only-when-the-override-is-on-and-redirects-follow-a-fixed-order.md)

**Last eval verdict:** pass (2026-12-07).

---

### 03-login-Q4

**Question:** A user registered with e-mail activation and tries to log in at once. What happens?

**Settings assumed:** activation required.

**Expected answer:** Login fails with "Your account is not active" and a resend link; the activation link verifies the account.

**Code citations:** `free:includes/Free/Simple_Login.php::successfully_authenticate()`

**Answering ADR:** [ADR-0026](../0026-an-account-that-has-not-been-activated-by-e-mail-cannot-log-in.md)

**Last eval verdict:** pass (2026-12-07).

---

### 03-login-Q5

**Question:** After activation, is the user logged in?

**Settings assumed:** `autologin_after_registration` default `on`.

**Expected answer:** Only when auto login is on and the user status is empty or approved; pending or denied users are told they wait for approval.

**Code citations:** `free:includes/Free/Simple_Login.php::activation_user_registration()`

**Answering ADR:** [ADR-0026](../0026-an-account-that-has-not-been-activated-by-e-mail-cannot-log-in.md)

**Last eval verdict:** pass (2026-12-07).

---

### 03-login-Q6

**Question:** Is password reset rate limited?

**Settings assumed:** new or classic UI.

**Expected answer:** On the new UI the `login/lost-password` and `login/reset-password` routes are rate limited; the classic UI has no WPUF rate limit.

**Code citations:** `free:includes/Platform/REST/Controllers/LoginController.php::lost_password()`

**Answering ADR:** [ADR-0027](../0027-lost-and-reset-password-run-on-the-wpuf-login-page-and-are-rate-limited-on-the-new-ui.md)

**Last eval verdict:** pass (2026-12-07).

---

### 03-login-Q7

**Question:** Who is asked for a two-factor code?

**Settings assumed:** `enable_2fa` default `off`.

**Expected answer:** Only when 2FA is on with active methods, and only users enrolled in an active method; others sign in with the password.

**Code citations:** `free:includes/TwoFactor/Login_Controller.php::maybe_require_2fa_challenge()`

**Answering ADR:** [ADR-0028](../0028-two-factor-sign-in-is-off-by-default-and-applies-only-to-users-who-enrolled.md)

**Last eval verdict:** pass (2026-12-07).

---

### 03-login-Q8

**Question:** Can an admin force 2FA for a role?

**Settings assumed:** 5.0.0.

**Expected answer:** No; enrolment is per user and opt-in.

**Code citations:** `free:includes/TwoFactor/Login_Controller.php::maybe_require_2fa_challenge()`

**Answering ADR:** [ADR-0028](../0028-two-factor-sign-in-is-off-by-default-and-applies-only-to-users-who-enrolled.md)

**Last eval verdict:** pass (2026-12-07).

---

### 04-reg-Q1

**Question:** Does [wpuf-registration] work when "Anyone can register" is off?

**Settings assumed:** `users_can_register` off.

**Expected answer:** No account is created.

**Code citations:** `free:includes/Frontend/Registration.php::process_registration()`

**Answering ADR:** [ADR-0041](../0041-the-free-registration-shortcode-honours-the-site-registration-setting-and-never-grants-a-site-control-role.md)

**Last eval verdict:** pass (2026-12-07).

---

### 04-reg-Q2

**Question:** A page has [wpuf-registration role="administrator"]. What role does a new user get?

**Settings assumed:** default role subscriber.

**Expected answer:** The default role: administrator and roles with site-control capabilities are refused.

**Code citations:** `free:includes/functions/users.php::wpuf_is_role_allowed_for_registration()`

**Answering ADR:** [ADR-0041](../0041-the-free-registration-shortcode-honours-the-site-registration-setting-and-never-grants-a-site-control-role.md)

**Last eval verdict:** pass (2026-12-07).

---

### 04-reg-Q3

**Question:** Is a newly registered user logged in?

**Settings assumed:** `autologin_after_registration` `on`.

**Expected answer:** Yes, but only for a same-origin submission; a cross-site POST creates the account without a cookie.

**Code citations:** `free:includes/Frontend/Registration.php::process_registration()`

**Answering ADR:** [ADR-0041](../0041-the-free-registration-shortcode-honours-the-site-registration-setting-and-never-grants-a-site-control-role.md)

**Last eval verdict:** pass (2026-12-07).

---

### 05-acct-Q1

**Question:** What sections does the account page show?

**Settings assumed:** `cp_on_acc_page` default `post`.

**Expected answer:** Dashboard, one section per listed post type, Edit Profile, Change Password, Subscription, Billing Address, then the `wpuf_account_sections` filter.

**Code citations:** `free:includes/functions/users.php::wpuf_get_account_sections()`

**Answering ADR:** [ADR-0029](../0029-the-account-page-shows-the-dashboard-and-post-type-sections-first-and-hides-the-subscription-section-when-payments-are-off.md)

**Last eval verdict:** pass (2026-12-07).

---

### 05-acct-Q2

**Question:** When is the Subscription section hidden?

**Settings assumed:** `show_subscriptions`, `enable_payment`.

**Expected answer:** When `show_subscriptions` is `off` or payments are off.

**Code citations:** `free:includes/Frontend/Account/Account_Service.php::sections()`

**Answering ADR:** [ADR-0029](../0029-the-account-page-shows-the-dashboard-and-post-type-sections-first-and-hides-the-subscription-section-when-payments-are-off.md)

**Last eval verdict:** pass (2026-12-07).

---

### 06-sub-Q1

**Question:** How do pack post limits count?

**Settings assumed:** pack 5 posts for `post`.

**Expected answer:** Per post type; `-1` unlimited. The first submit of a post by a pack holder lowers the count once on any form (`reset_subscription_data()` on `wpuf_add_post_after_insert`; Save Draft does not count), and force-pack forms also count in `monitor_new_post()`; the quota flag (`new_draft` or `published`) stops a second count, so edits never count.

**Code citations:** `free:includes/Admin/Subscriptions/Payment_Flow.php::monitor_new_post()` · `free:includes/User_Subscription.php::has_post_count()`

**Answering ADR:** [ADR-0030](../0030-subscription-post-limits-are-counted-per-post-type-and-a-post-uses-up-one-count-only-once.md)

**Last eval verdict:** pass (2026-12-07, pass 3).

---

### 06-sub-Q2

**Question:** Do admins need a pack to post on a force-pack form?

**Settings assumed:** admin user.

**Expected answer:** No; `wpuf_admin_role()` bypasses pack and payment gates.

**Code citations:** `free:includes/Admin/Forms/Form.php::is_submission_open()`

**Answering ADR:** [ADR-0030](../0030-subscription-post-limits-are-counted-per-post-type-and-a-post-uses-up-one-count-only-once.md), [ADR-0031](../0031-a-charged-form-decides-between-pack-pay-per-post-and-fallback-cost-before-it-accepts-a-post.md)

**Last eval verdict:** pass (2026-12-07).

---

### 06-sub-Q3

**Question:** A member's pack ran out on a force-pack form with fallback cost. Can they post?

**Settings assumed:** `fallback_ppp_enable` on.

**Expected answer:** Yes: the post is accepted as `pending` and they pay the fallback cost.

**Code citations:** `free:includes/Admin/Forms/Form.php::is_submission_open()` · `free:includes/Admin/Subscriptions/Payment_Flow.php::set_pending()`

**Answering ADR:** [ADR-0031](../0031-a-charged-form-decides-between-pack-pay-per-post-and-fallback-cost-before-it-accepts-a-post.md), [ADR-0032](../0032-a-pay-per-post-post-stays-pending-until-its-payment-completes-and-then-gets-the-form-status.md)

**Last eval verdict:** pass (2026-12-07).

---

### 06-sub-Q4

**Question:** Pay per post with a cost of 0: is the visitor sent to payment?

**Settings assumed:** `pay_per_post_cost` = 0.

**Expected answer:** No; the form behaves like a free form.

**Code citations:** `free:includes/Admin/Forms/Form.php::is_charging_enabled()`

**Answering ADR:** [ADR-0031](../0031-a-charged-form-decides-between-pack-pay-per-post-and-fallback-cost-before-it-accepts-a-post.md)

**Last eval verdict:** pass (2026-12-07).

---

### 06-sub-Q5

**Question:** When does a one-time pack expire?

**Settings assumed:** 30-day pack.

**Expected answer:** It is valid through its expiry date and ends the day after: the daily `non_recur_subs_daily` job sets the user pack to `cancel` once the expiry date is before today (UTC calendar days), the same rule as `expired()` (fixed before release, wpuf-pro#2019); `unlimited`, empty or `-1` never ends; featured posts are unstuck when the pack says so.

**Code citations:** `free:includes/User_Subscription.php::expired()` · `free:includes/Admin/Subscriptions/Payment_Flow.php::cancel_non_recurring_subscription()`

**Answering ADR:** [ADR-0033](../0033-a-non-recurring-pack-is-cancelled-by-a-daily-job-after-its-expiry-day.md)

**Last eval verdict:** pass (2026-12-07, pass 3).

---

### 06-sub-Q6

**Question:** Does free change a post's status when its pack post expiration passes?

**Settings assumed:** free only.

**Expected answer:** No; free stores the expiration meta and schedules `wpuf_remove_expired_post_hook` but has no listener; an add-on applies it.

**Code citations:** `free:includes/Frontend/Forms/Post_Form_Handler.php::wpuf_user_subscription_pack()`

**Answering ADR:** [ADR-0034](../0034-free-stores-post-expiration-dates-from-the-pack-and-leaves-applying-them-to-an-add-on.md)

**Last eval verdict:** pass (2026-12-07).

---

### 06-sub-Q7

**Question:** How do featured items work?

**Settings assumed:** pack with 2 featured items.

**Expected answer:** Ticking feature makes the post sticky and decreases the count; unticking unsticks and gives it back.

**Code citations:** `free:includes/User_Subscription.php::handle_featured_item()`

**Answering ADR:** [ADR-0035](../0035-featured-items-are-sticky-posts-counted-against-the-pack.md)

**Last eval verdict:** pass (2026-12-07).

---

### 06-sub-Q8

**Question:** What happens when a member cancels a PayPal subscription?

**Settings assumed:** recurring PayPal pack.

**Expected answer:** The nonce and owner are checked; for non-bank gateways `wpuf_cancel_subscription_<gateway>` asks the gateway to cancel (PayPal listens); the subscriber row is marked cancelled; bank packs are cancelled at once. The PayPal cancel runs once (its hooks were registered twice before the pre-release fixes, wpuf-pro#2014).

**Code citations:** `free:includes/Admin/Subscriptions/Payment_Flow.php::user_subscription_cancel()` · `free:Lib/Gateway/Paypal_Gateway.php::setup_hooks()`

**Answering ADR:** [ADR-0036](../0036-cancelling-a-subscription-ends-a-bank-pack-at-once-and-asks-the-gateway-for-other-packs.md)

**Last eval verdict:** pass (2026-12-07, pass 3).

---

### 06-sub-Q9

**Question:** Can a member take a trial twice?

**Settings assumed:** trial pack.

**Expected answer:** No; after a used trial the trial keys are removed for that user. A trial counts as used only when the gateway reports the subscription active (for PayPal, the `ACTIVE` subscription event), so an abandoned checkout keeps it (wpuf-pro#2014).

**Code citations:** `free:includes/Admin/Subscriptions/Payment_Flow.php::reset_trial()` · `free:Lib/Gateway/Paypal.php::create_trial_payment_record()`

**Answering ADR:** [ADR-0037](../0037-a-pack-trial-is-offered-only-once-per-user.md)

**Last eval verdict:** pass (2026-12-07, pass 3).

---

### 07-pay-Q1

**Question:** A pay-per-post post is submitted. When is it published?

**Settings assumed:** pay per post 5.00, `post_status` = `publish`.

**Expected answer:** It is `pending` with payment status pending until payment is received; then it gets the form `post_status`.

**Code citations:** `free:includes/Admin/Subscriptions/Payment_Flow.php::handle_post_publish()`

**Answering ADR:** [ADR-0032](../0032-a-pay-per-post-post-stays-pending-until-its-payment-completes-and-then-gets-the-form-status.md)

**Last eval verdict:** pass (2026-12-07).

---

### 07-pay-Q2

**Question:** Which gateways does free offer?

**Settings assumed:** free only.

**Expected answer:** PayPal and bank transfer, through `wpuf_payment_gateways`; add-ons add more.

**Code citations:** `free:includes/Frontend/Payment.php::get_payment_gateways()`

**Answering ADR:** [ADR-0038](../0038-free-offers-paypal-and-bank-transfer-and-a-bank-order-completes-only-when-an-admin-accepts-it.md)

**Last eval verdict:** pass (2026-12-07).

---

### 07-pay-Q3

**Question:** When does a bank payment complete?

**Settings assumed:** bank order.

**Expected answer:** Only when an admin accepts the `wpuf_order`: a completed transaction is inserted and `wpuf_payment_received` fires; reject deletes the order.

**Code citations:** `free:includes/Platform/Transactions/TransactionService.php::accept()`

**Answering ADR:** [ADR-0038](../0038-free-offers-paypal-and-bank-transfer-and-a-bank-order-completes-only-when-an-admin-accepts-it.md)

**Last eval verdict:** pass (2026-12-07).

---

### 07-pay-Q4

**Question:** Is tax included in the transaction cost?

**Settings assumed:** 100.00 pack, 10.00 coupon, 9.00 tax.

**Expected answer:** No: cost is after discount and before tax (90.00) and tax has its own column (9.00), on every free gateway path. The PayPal post-trial record that stored tax inside cost is gone; the sale event records that payment (fixed before release, wpuf-pro#2014).

**Code citations:** `free:includes/Platform/Transactions/TransactionService.php::accept()` · `free:Lib/Gateway/Paypal.php::process_subscription_payment()`

**Answering ADR:** [ADR-0039](../0039-gateways-store-transaction-cost-before-tax-with-tax-in-its-own-column.md)

**Last eval verdict:** pass (2026-12-07, pass 3).

---

### 07-pay-Q5

**Question:** Does a free-only site charge tax or accept coupons?

**Settings assumed:** free only.

**Expected answer:** No; free shows tax only when an add-on provides it and has no coupon box.

**Code citations:** `free:includes/Frontend/Checkout/Checkout_Service.php::tax()`

**Answering ADR:** [ADR-0040](../0040-free-checkout-has-no-tax-or-coupon-logic-of-its-own-and-shows-them-only-when-an-add-on-provides-them.md)

**Last eval verdict:** pass (2026-12-07).

---

### 08-notify-Q1

**Question:** Which placeholders work in post notification mails?

**Settings assumed:** new-post notification on.

**Expected answer:** `{post_title}`, `{post_content}`, `{post_excerpt}`, `{tags}`, `{category}`, `{author}`, `{author_email}`, `{author_bio}`, `{sitename}`, `{siteurl}`, `{permalink}`, `{editlink}`, `{product_cat}` with WooCommerce, `{dashboard_link}`, `{taxonomy_<slug>}`, `{author_meta_<key>}` for allowed keys, `{custom_<meta_key>}`, and placeholders added through `wpuf_notification_placeholders`.

**Code citations:** `free:includes/Frontend/Forms/Post_Form_Handler.php::prepare_mail_body()` · `free:includes/functions/posts.php::wpuf_replace_notification_placeholders()`

**Answering ADR:** [ADR-0042](../0042-post-notification-mails-replace-fixed-placeholders-and-custom-field-placeholders.md)

**Last eval verdict:** pass (2026-12-07).

---

### 09-ai-Q1

**Question:** Can an author use the AI form builder?

**Settings assumed:** default roles.

**Expected answer:** No; administrators and editors (filter `wpuf_ai_allowed_roles`) or `manage_options` users; changing a form also needs `edit_post` on it. Providers are OpenAI, Anthropic and Google.

**Code citations:** `free:includes/AI/RestController.php::check_permission()`

**Answering ADR:** [ADR-0043](../0043-only-administrators-and-editors-may-use-the-ai-form-builder-and-ai-may-change-a-form-only-for-users-who-can-edit-it.md)

**Last eval verdict:** pass (2026-12-07).

---

### 09-ai-Q2

**Question:** How long may an AI prompt be?

**Settings assumed:** any.

**Expected answer:** 1000 characters at most (`mb_strlen`, any script), and not empty.

**Code citations:** `free:includes/AI/RestController.php::validate_prompt()`

**Answering ADR:** [ADR-0043](../0043-only-administrators-and-editors-may-use-the-ai-form-builder-and-ai-may-change-a-form-only-for-users-who-can-edit-it.md)

**Last eval verdict:** pass (2026-12-07, pass 3).

---

### 09-onb-Q1

**Question:** When does the onboarding wizard open?

**Settings assumed:** first activation.

**Expected answer:** Only on a site that never had WPUF (`wpuf_installed` missing), once; updates and reactivations never redirect; a first install stores `admin_ui` = `new`.

**Code citations:** `free:includes/Installer.php::install()`

**Answering ADR:** [ADR-0044](../0044-the-onboarding-wizard-opens-only-on-the-first-install-and-a-first-install-starts-on-the-new-ui.md)

**Last eval verdict:** pass (2026-12-07).

---

### 10-seam-Q1

**Question:** The Pro add-on is off. What do visitors see where its restriction shortcodes are?

**Settings assumed:** add-on inactive.

**Expected answer:** "This content is available to members only."; admins with `manage_options` see the content.

**Code citations:** `free:includes/Frontend/Shortcode.php::pro_restriction_fallback()`

**Answering ADR:** [ADR-0045](../0045-pro-shortcodes-left-on-a-page-show-a-members-only-notice-when-the-pro-add-on-is-off.md)

**Last eval verdict:** pass (2026-12-07).

---

### 10-seam-Q2

**Question:** Free 5.0.0 with a 4.x Pro add-on: what runs?

**Settings assumed:** add-on 4.2.x.

**Expected answer:** Free stops the add-on before it boots, runs alone and shows an "Update now" notice; nothing is force-updated.

**Code citations:** `free:includes/Platform/VersionGuard.php::stop_outdated_pro()`

**Answering ADR:** [ADR-0006](../0006-free-runs-a-pro-add-on-only-when-its-platform-version-matches-and-offers-a-one-click-update.md)

**Last eval verdict:** pass (2026-12-07).

---

### 10-seam-Q3

**Question:** What happens on PHP 7.4?

**Settings assumed:** PHP 7.4.

**Expected answer:** A notice, the plugin deactivates itself, no fatal error.

**Code citations:** `free:wpuf.php::wpuf_check_environment()`

**Answering ADR:** [ADR-0016](../0016-the-plugin-stops-before-loading-on-php-below-8-0-or-wordpress-below-6-6.md)

**Last eval verdict:** pass (2026-12-07).

---

### 10-seam-Q4

**Question:** An admin switches to the classic design. Does data change?

**Settings assumed:** switch to classic.

**Expected answer:** No; one site-wide value picks the UI and both UIs use the same data.

**Code citations:** `free:includes/Admin/Ui_Switch.php::handle_site_switch()`

**Answering ADR:** [ADR-0010](../0010-one-site-wide-switch-picks-the-new-ui-or-the-frozen-classic-ui.md), [ADR-0003](../0003-stored-data-keeps-its-4-x-shape-and-an-untouched-save-writes-nothing-new.md)

**Last eval verdict:** pass (2026-12-07).

---

### 01-post-Q8

**Question:** An admin locked a member from posting. Can the member still submit?

**Settings assumed:** user meta `wpuf_postlock` = `yes`.

**Expected answer:** No: free's `wpuf_can_post` filter (priority 20, `Pack_Display::force_pack_permission()`) refuses every new submission of a locked user; edits follow the edit rules instead.

**Code citations:** `free:includes/Admin/Subscriptions/Pack_Display.php::force_pack_permission()`

**Answering ADR:** [ADR-0046](../0046-a-locked-user-cannot-submit-any-post-and-the-wpuf-can-post-filter-has-the-last-word-on-posting.md)

**Last eval verdict:** pass (2026-12-07).

---

### 01-post-Q9

**Question:** Can an author edit their post while it waits for moderation?

**Settings assumed:** `disable_pending_edit` default.

**Expected answer:** No by default: `wpuf_dashboard[disable_pending_edit]` is `on`, so authors cannot edit pending posts; editors and admins can.

**Code citations:** `free:includes/functions/posts.php::wpuf_user_can_edit_post()`

**Answering ADR:** [ADR-0047](../0047-authors-cannot-edit-pending-posts-by-default-and-can-edit-published-posts-unless-the-site-turns-it-off.md)

**Last eval verdict:** pass (2026-12-07).

---

### 07-pay-Q6

**Question:** Can a member pay a recurring pack by bank transfer?

**Settings assumed:** only Bank active; recurring pack.

**Expected answer:** Not on the new UI: the checkout keeps only gateways that support subscriptions, so it shows "No Payment gateway found". The classic UI still offers Bank Payment, as 4.x did.

**Code citations:** `free:includes/Frontend/Checkout/Checkout_Service.php::recurring_gateways()`

**Answering ADR:** [ADR-0054](../0054-recurring-packs-offer-only-gateways-that-support-subscriptions-on-the-new-ui-while-the-classic-ui-still-offers-bank.md)

**Last eval verdict:** pass (2026-12-07).

---

### 07-pay-Q7

**Question:** A member paid a pack with a coupon and tax by bank transfer. What does the transaction row store, and what amount does the account dashboard show?

**Settings assumed:** pack 10.00, coupon 1.00, tax 0.90.

**Expected answer:** The row stores cost before tax (9.00) and tax apart (0.90). The dashboard Payments block and the payment mail show the amount paid, 9.90 (`subtotal` - `discount` + `tax`, or `cost` + `tax`; fixed before release, wpuf-pro#2032). Follow-up: for a PayPal one-time payment with a coupon the block can be low by the discount.

**Code citations:** `free:includes/Platform/Transactions/TransactionService.php::accept()` · `free:includes/Frontend/Dashboard/Dashboard_Overview.php::payments()`

**Answering ADR:** [ADR-0039](../0039-gateways-store-transaction-cost-before-tax-with-tax-in-its-own-column.md)

**Last eval verdict:** pass (2026-12-07, pass 3).

---

### 11-ud-Q1

**Question:** May a directory search or sort use a field the visitor cannot see?

**Settings assumed:** a hidden profile field.

**Expected answer:** No, that is the rule: search, sort and filter choices must only offer fields the viewer may see, like member reads. On the new UI Search By lists only fields the visitor may see and the members route accepts no other `search_by`; Sort By uses the same check (fixed before release, wpuf-pro#2029). The classic free module's keyword search also matches the e-mail column, a separate open finding.

**Code citations:** `free:includes/Platform/UserDirectory/MemberService.php::sort_meta()` · `free:includes/Platform/UserDirectory/MemberService.php::search_fields()`

**Answering ADR:** [ADR-0015](../0015-the-user-directory-runs-on-free-services-and-add-ons-extend-it-through-wpuf-ud-filters.md)

**Last eval verdict:** pass (2026-12-07, pass 3).

---

### 06-sub-Q10

**Question:** Can a member activate the same free pack twice?

**Settings assumed:** free pack.

**Expected answer:** No: the second activation says "You already have activated a Free package previously."

**Code citations:** `free:includes/Frontend/Checkout/Checkout_Service.php::activate_free_pack()`

**Answering ADR:** [ADR-0048](../0048-a-free-pack-is-activated-once-per-user-and-a-paid-pack-picked-at-registration-sends-the-user-to-payment.md)

**Last eval verdict:** pass (2026-12-07).

---

### 12-misc-Q1

**Question:** Who is sent away from wp-admin?

**Settings assumed:** `admin_access` default `read`.

**Expected answer:** Users without the capability in `wpuf_general[admin_access]` go to the home page; the default `read` blocks nobody; AJAX, admin-post and uploads stay open.

**Code citations:** `free:includes/Admin.php::block_admin_access()`

**Answering ADR:** [ADR-0051](../0051-users-without-the-admin-area-access-capability-are-sent-to-the-home-page-from-wp-admin.md)

**Last eval verdict:** pass (2026-12-07).

---

### 12-misc-Q2

**Question:** Is usage data sent without consent?

**Settings assumed:** fresh site.

**Expected answer:** No: usage tracking needs the opt-in (`<slug>_allow_tracking` = `yes`), which only a `manage_options` user can give, through links with their own nonce; deactivation feedback without opt-in sends only the reason (wpuf-pro#2003).

**Code citations:** `free:Lib/WeDevs_Insights.php::__construct()` · `free:Lib/Appsero/Insights.php::handle_optin_optout()`

**Answering ADR:** [ADR-0053](../0053-usage-tracking-is-sent-only-after-the-site-admin-opts-in.md)

**Last eval verdict:** pass (2026-12-07, pass 3).

---

### 01-post-Q10

**Question:** A member with one pack post left saves a draft, then submits it. Does the submit go through?

**Settings assumed:** pack with 1 post left for `post`; force-pack form.

**Expected answer:** Yes: Save Draft uses no pack post (the counter runs on `wpuf_add_post_after_insert`, not on `wpuf_draft_post_after_insert`), so the first Submit passes the gate and uses the last post; later edits use none.

**Code citations:** `free:includes/Admin/Subscription.php::__construct()` · `free:includes/User_Subscription.php::reset_subscription_data()`

**Answering ADR:** [ADR-0022](../0022-a-saved-draft-counts-as-a-new-submission-until-its-first-submit.md)

**Last eval verdict:** pass (2026-12-07, pass 3).

---

### 06-sub-Q11

**Question:** Can a member cancel another member's payment through the payment cancel form?

**Settings assumed:** any UI.

**Expected answer:** No: `handle_cancel_payment()` needs the nonce action `wpuf_cancel_pay` and cancels for another user only when the actor has `manage_options`, on both UIs (the classic copy since the pre-release fixes, wpuf-pro#1997).

**Code citations:** `free:includes/Frontend/Payment.php::handle_cancel_payment()` · `free:includes/Legacy/Frontend/Payment.php::handle_cancel_payment()`

**Answering ADR:** [ADR-0036](../0036-cancelling-a-subscription-ends-a-bank-pack-at-once-and-asks-the-gateway-for-other-packs.md)

**Last eval verdict:** pass (2026-12-07, pass 3).

---

### 07-pay-Q8

**Question:** PayPal sends the same webhook twice while the buyer's return arrives at the same moment. Is the payment granted twice?

**Settings assumed:** PayPal, one-time pack payment.

**Expected answer:** No: a signed event is handled once (its id is claimed atomically as a `wpuf_paypal_event_*` option row (INSERT IGNORE), released if handling fails and pruned after 30 days; older events are skipped), and `Payment::insert_payment()` checks and inserts under a named lock per transaction id and fires `wpuf_payment_received` only on the first insert; a repeat only updates the row.

**Code citations:** `free:Lib/Gateway/Paypal.php::process_webhook()` · `free:includes/Frontend/Payment.php::insert_payment()`

**Answering ADR:** [ADR-0038](../0038-free-offers-paypal-and-bank-transfer-and-a-bank-order-completes-only-when-an-admin-accepts-it.md)

**Last eval verdict:** pass (2026-12-07, pass 3).

---

### 07-pay-Q9

**Question:** Two WPUF sites share one PayPal account. Can a subscription bought on one site grant a pack on the other?

**Settings assumed:** both sites on 5.0.0, PayPal subscriptions.

**Expected answer:** No for subscriptions: each subscription carries the buying site's key (option `wpuf_paypal_site_key`) as `s` in its `custom_id`, and events with another key are ignored; a subscription made before the key existed is taken only when the site knows its subscription id for the same user. One-time orders carry the same key when it fits PayPal's 127 characters, and a capture with another site's key is ignored.

**Code citations:** `free:Lib/Gateway/Paypal.php::is_event_for_this_site()`

**Answering ADR:** [ADR-0038](../0038-free-offers-paypal-and-bank-transfer-and-a-bank-order-completes-only-when-an-admin-accepts-it.md)

**Last eval verdict:** pass (2026-12-07, pass 3).

---

### 07-pay-Q10

**Question:** An admin accepts a bank payment on a classic-UI site. Is the "Payment Received" mail sent?

**Settings assumed:** classic UI, bank order pending.

**Expected answer:** No: the classic accept records the payment through `Payment::insert_payment()`, which fires `wpuf_payment_received` and assigns the pack, but the mail listeners are not built in wp-admin requests on a classic site, as in 4.x (wpuf-pro#2033). The new UI sends the mail.

**Code citations:** `free:includes/Legacy/Admin/List_Table_Transactions.php` · `free:includes/Frontend/Payment.php::insert_payment()`

**Answering ADR:** [ADR-0038](../0038-free-offers-paypal-and-bank-transfer-and-a-bank-order-completes-only-when-an-admin-accepts-it.md)

**Last eval verdict:** pass (2026-12-07, pass 3).

---

### 13-sec-Q1

**Question:** A captcha token solved on another site that uses the same keys is posted to a form. Is it accepted?

**Settings assumed:** reCAPTCHA or Turnstile on a post form or the login form.

**Expected answer:** No: the verify answer must name a host of this site (`home_url()` or `site_url()` host, or one added through the filter `wpuf_captcha_allowed_hostnames`); otherwise it fails with `hostname-mismatch`. This holds for reCAPTCHA and Turnstile, post forms and login, on both UIs.

**Code citations:** `free:includes/functions/forms.php::wpuf_captcha_hostname_matches()`

**Answering ADR:** [ADR-0055](../0055-captcha-fields-are-checked-on-the-server-for-the-forms-that-show-them.md)

**Last eval verdict:** pass (2026-12-07, pass 3).

---

### 13-sec-Q2

**Question:** "reCAPTCHA in Login Form" is on. Can someone log in on wp-login.php without solving it?

**Settings assumed:** `login_form_recaptcha` = `on`, both reCAPTCHA keys set.

**Expected answer:** No: `Simple_Login::check_wp_login_recaptcha()` runs on `wp_authenticate_user` for every wp-login.php login; no token fails with "Empty reCaptcha Field.", a failed or foreign-host token with "noCaptcha reCAPTCHA validation failed"; a posted `wpuf_login` does not skip it. Logins outside wp-login.php (XML-RPC, application passwords) are not checked.

**Code citations:** `free:includes/Free/Simple_Login.php::check_wp_login_recaptcha()`

**Answering ADR:** [ADR-0055](../0055-captcha-fields-are-checked-on-the-server-for-the-forms-that-show-them.md)

**Last eval verdict:** pass (2026-12-07, pass 3).

---

### 13-sec-Q3

**Question:** An editor asks the AI builder to change an existing form. What may the AI change, and how often may it be called?

**Settings assumed:** editor with `edit_post` on the form.

**Expected answer:** Only the setting keys and values an editor may set when creating a form, checked for this user; guest posting is never changed and webhooks, notifications, payments and roles are never written. Post, profile and registration forms can be changed. The provider routes allow 20 calls a minute per user (key `ai_provider_call`, filter `wpuf_rate_limit`), then answer 429.

**Code citations:** `free:includes/AI/Services/Form_Writer.php::modify()` · `free:includes/AI/RestController.php::modify_form_from_ai()`

**Answering ADR:** [ADR-0043](../0043-only-administrators-and-editors-may-use-the-ai-form-builder-and-ai-may-change-a-form-only-for-users-who-can-edit-it.md)

**Last eval verdict:** pass (2026-12-07, pass 3).

---
