---
id: wpuf-ref-subscriptions-payments-and-transactions
title: "Subscriptions, payments, gateways and transactions"
status: Accepted
version: 5.0.0
as_of: "free 6be7d1af"
scope: free
ui: both
areas: [subscriptions, payments, transactions]
related: [wpuf-adr-0030, wpuf-adr-0031, wpuf-adr-0032, wpuf-adr-0033, wpuf-adr-0034, wpuf-adr-0035, wpuf-adr-0036, wpuf-adr-0037, wpuf-adr-0038, wpuf-adr-0039, wpuf-adr-0040]
code_paths:
  - wp-user-frontend/includes/User_Subscription.php includes/Admin/Subscription.php includes/Admin/Subscriptions/ includes/Frontend/Payment.php includes/Frontend/Checkout/ Lib/Gateway/ includes/Platform/Transactions/
last_verified: 2026-12-09
---

# Subscriptions, payments, gateways and transactions

## 1. Purpose and ownership
**[Free]** Subscription packs (post counts, featured items, expiry, recurring billing, trials), pay per post, checkout, PayPal and bank gateways, and the transaction log.

## 2. Entry points and bootstrap
- Pack screen (React, `includes/Admin/Subscriptions/Pack_Screen.php`), plans and checkout React apps (`[wpuf_sub_pack]`, payment page), `free:includes/Frontend/Payment.php::payment_page()`.
- `free:includes/Admin/Subscriptions/Payment_Flow.php`: post gate side effects, payment received, cancel, trials, daily expiry.

## 3. Key classes
`User_Subscription` (`free:includes/User_Subscription.php::add_pack()`, `::expired()`, `::has_post_count()`, `::handle_featured_item()`), `Admin\Subscription` (facade), `Payment_Flow`, `Pack_Fields`, `Checkout_Service`, `Gateway_Manager` (`free:Lib/Gateway/Gateway_Manager.php::register_gateway()`), `Paypal`, `Bank`, `TransactionService` (`free:includes/Platform/Transactions/TransactionService.php::accept()`, `::reject()`).

## 4. Execution flow
```mermaid
sequenceDiagram
    participant M as Member
    participant C as Checkout
    participant G as Gateway
    participant P as Payment insert_payment
    participant F as Payment_Flow
    M->>C: pay for a pack or a post
    C->>G: send to gateway (PayPal or bank order)
    G-->>P: completed payment (PayPal notice or admin accepts bank order)
    P->>P: lock the transaction id, insert the wpuf_transaction row once, cost before tax
    P->>F: do_action wpuf_payment_received (first insert only)
    F->>F: post gets the form status, pack is assigned with add_pack
```
In text: checkout sends the member to a gateway; a completed payment inserts a transaction once per transaction id (under a named lock) and fires `wpuf_payment_received` on that first insert only, which publishes a paid post or assigns the pack (ADR 0032, ADR 0038, ADR 0039). PayPal webhook events are handled once each and subscription events must carry this site's key (ADR 0038).

## 5. Hooks
Fired: `wpuf_payment_gateways`, `wpuf_register_payment_gateways`, `wpuf_payment_received`, `wpuf_new_subscription`, `wpuf_cancel_subscription_<gateway>`, `wpuf_gateway_bank_order_complete`, `wpuf_<gateway>_bank_order_reject`. Scheduled: `non_recur_subs_daily`, `wpuf_remove_expired_post_hook`.

## 6. Data storage
`wpuf_subscription` posts, user meta `_wpuf_subscription_pack` and `_wpuf_used_trial`, `wpuf_order` posts, tables `wpuf_transaction`, `wpuf_subscribers` and `wpuf_webhook_log` (incoming payment webhooks and outgoing n8n, Zapier and SMS calls, 30 days); settings `wpuf_payment`, `wpuf_subscription_settings`; option `wpuf_paypal_site_key` (this site's PayPal key, made on first use); options `wpuf_paypal_event_*` (claimed webhook events, pruned after 30 days, `free:Lib/Gateway/Paypal.php::claim_event()`); transients `wpuf_paypal_order_amount_*` (order amount and currency, 30 days).

## 7. REST and AJAX endpoints
`admin/transactions`, subscribers and subscription routes, `account/subscription`, `admin/setup/subscriptions`.

## 8. Permissions
Admin routes need `Caps::MANAGE_SUBSCRIPTIONS`; cancel needs the nonce and the owner or `wpuf_admin_role()`, and the payment cancel form the nonce action `wpuf_cancel_pay` and the owner or `manage_options`, on both UIs (ADR 0036).

## 9. Classic UI
The 4.x pack, transaction and payment screens; `Payment_Flow`, `User_Subscription` and the gateways are shared.

## 10. Dependencies
PayPal APIs; WP-Cron.

## 11. Extension points
`wpuf_payment_gateways` and `wpuf_register_payment_gateways` for gateways; tax and coupons only through an add-on (ADR 0040).

## Known gaps
- Free stores but does not apply post expiration (ADR 0034).
- Fixed before release (2026-12-07): pack cancelled on its last day (ADR 0033, wpuf-pro#2019); Save Draft used a pack post (ADR 0022, wpuf-pro#2021); duplicate payment records (ADR 0038, wpuf-pro#2010); PayPal subscription events of another site (ADR 0038, wpuf-pro#2011); PayPal hooks run twice, replayed events, capture currency, trial marking and the post-trial record (ADR 0037, ADR 0039, wpuf-pro#2014); paid amount in the dashboard Payments block and the payment mail (ADR 0039, wpuf-pro#2032); classic payment cancel owner check (ADR 0036, wpuf-pro#1997).
- Decided before release: one-time orders carry the site key (wpuf-pro#2011); an expired stored amount is recomputed from the order, and only orders made before 5.0.0 are checked on currency alone (wpuf-pro#2014); forms with payments off use no pack posts (wpuf-pro#2021).
- Follow-up: the Payments block amount can be low by the discount for a PayPal one-time payment with a coupon (ADR 0039, wpuf-pro#2032).
- Classic Bank accept sends no payment mails: documented 4.x behaviour (ADR 0038, wpuf-pro#2033).

_Verified against free `6be7d1af` on 2026-12-07; checks are listed in [verification-5.0.0.md](verification-5.0.0.md)._
