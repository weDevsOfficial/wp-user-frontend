---
id: wpuf-adr-0032
title: "A pay-per-post post stays pending until its payment completes and then gets the form status"
status: "Accepted (retroactive: documents existing code; amended 2026-12-18 for security pass 3; amended 2026-12-30: a paid post stays paid)"
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [payments, post-submission]
related: [wpuf-adr-0018, wpuf-adr-0031, wpuf-adr-0038]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/includes/Admin/Subscriptions/Payment_Flow.php
  - wp-user-frontend/includes/Frontend/Forms/Post_Form_Handler.php
last_verified: 2026-12-30
---

# A pay-per-post post stays pending until its payment completes and then gets the form status

Status: Accepted (retroactive: documents existing code; amended 2026-12-18 for security pass 3; amended 2026-12-30: a paid post stays paid)

## Summary

A post submitted on a pay-per-post form, or on a force-pack form under the fallback cost, is saved as `pending` with an order id and payment status `pending`, the visitor is sent to the payment page, and when the payment is received the post gets the form `post_status`.

## Context

- Pay per post must not publish content before payment.

## Rule

- **[Free]** `Payment_Flow::set_pending()` forces `pending` for charged pay-per-post posts and for force-pack posts under the fallback (`free:includes/Admin/Subscriptions/Payment_Flow.php::set_pending()`).
- **[Free]** `::monitor_new_post()` stores an order id and payment status `pending` for those posts.
- **[Free]** On `wpuf_payment_received` for a post, `free:includes/Admin/Subscriptions/Payment_Flow.php::payment_received()` calls `free:includes/Admin/Subscriptions/Payment_Flow.php::handle_post_publish()`: payment status `completed`, and a non-published post gets the form `post_status` (`free:includes/Admin/Subscriptions/Payment_Flow.php::set_post_status()`).
- **[Free]** An edit of a post still waiting for payment saves `pending` (ADR 0018).
- **[Free]** The redirect to the payment page comes from `Payment_Flow::post_redirect()` on `wpuf_add_post_redirect` (new posts only): for a charged form when the member has no posts left or the pack expired, with an order id or the fallback cost, or always for pay per post; admins are never redirected (`free:includes/Admin/Subscriptions/Payment_Flow.php::post_redirect()`). The pay-per-post branch inside `Post_Form_Handler::send_mail_for_guest()` compares the on/off `payment_options` toggle with `enable_pay_per_post`, so it never runs.
- **[Free] Amended 2026-12-18, both UIs.** The pay page takes a payment for a post only while the post's payment status (`_wpuf_payment_status`) is `pending`: a paid post, or one an admin unpublished, is not published again by paying again (`free:includes/Frontend/Payment.php::send_to_gateway()`, `free:includes/Legacy/Frontend/Payment.php::send_to_gateway()`).
- **[Free] Amended 2026-12-24, both UIs.** The pay page shows a post's title and its payment form only to the post's author, or to a user who may edit that post. Any other logged-in user gets the plain page content, because the title may belong to a draft or a private post (`free:includes/Frontend/Checkout/Checkout_Service.php::resolve()`, `free:includes/Legacy/Frontend/Payment.php::payment_page()`). The rule holds whatever `type` the link carries, because the order summary reads the post id for every type. Before 2026-12-24 the new UI applied it to `type=post` links only and the classic copy had no such rule (found in the 5.0.0 QA run; tests `CheckoutServiceTest::test_a_post_is_offered_only_to_its_author_whatever_type_the_link_carries`, `LegacyPaymentPageOwnerTest`).
- **[Free] Amended 2026-12-30, both UIs.** A post with the payment status `completed` stays paid: the submit handlers run the methods above on every edit too, and an edit set it back to `pending`, so the next edit took the post offline. An edit, Save Draft or a submit from an old tab changes neither its payment status nor its post status, and nobody is sent to pay for it again (`free:includes/Admin/Subscriptions/Payment_Flow.php::is_paid()`).

## Settings that change it

| Setting | Where | Default | Effect |
|---|---|---|---|
| `wpuf_payment[payment_page]` | Settings > Payments | (none) | Page that renders the checkout. |
| `pay_per_post_cost` | Post form > Settings > Payment | (none) | Amount charged. |

## Worked example

- A form charges 5.00 per post with `post_status` = `publish`. A member submits: the post is pending and they go to checkout. PayPal confirms the payment: the post is published.

## Edge cases

- A bank payment completes only when an admin accepts the order (ADR 0038).

## Why

- No paid content goes live unpaid.

## Consequences and risks

- Unpaid pending posts stay until an admin removes them.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do publish paid posts only from the payment-received path.
- Do not publish a pending paid post from an edit.

## Related

- ADR 0018, ADR 0031, ADR 0038.

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
