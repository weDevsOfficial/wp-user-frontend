---
id: wpuf-ref-subscriptions-payments-and-transactions
title: "Subscriptions, payments, gateways and transactions"
status: Accepted
version: 5.0.0
as_of: "free 6f5b6dec"
scope: free
ui: both
areas: [subscriptions, payments, transactions]
related: [wpuf-adr-0030, wpuf-adr-0031, wpuf-adr-0032, wpuf-adr-0033, wpuf-adr-0034, wpuf-adr-0035, wpuf-adr-0036, wpuf-adr-0037, wpuf-adr-0038, wpuf-adr-0039, wpuf-adr-0040]
code_paths:
  - wp-user-frontend/includes/User_Subscription.php includes/Admin/Subscription.php includes/Admin/Subscriptions/ includes/Frontend/Payment.php includes/Frontend/Checkout/ Lib/Gateway/ includes/Platform/Transactions/
last_verified: 2026-12-07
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
    P->>P: insert wpuf_transaction row, cost before tax
    P->>F: do_action wpuf_payment_received
    F->>F: post gets the form status, pack is assigned with add_pack
```
In text: checkout sends the member to a gateway; a completed payment inserts a transaction and fires `wpuf_payment_received`, which publishes a paid post or assigns the pack (ADR 0032, ADR 0038, ADR 0039).

## 5. Hooks
Fired: `wpuf_payment_gateways`, `wpuf_register_payment_gateways`, `wpuf_payment_received`, `wpuf_new_subscription`, `wpuf_cancel_subscription_<gateway>`, `wpuf_gateway_bank_order_complete`, `wpuf_<gateway>_bank_order_reject`. Scheduled: `non_recur_subs_daily`, `wpuf_remove_expired_post_hook`.

## 6. Data storage
`wpuf_subscription` posts, user meta `_wpuf_subscription_pack`, `wpuf_order` posts, tables `wpuf_transaction` and `wpuf_subscribers`; settings `wpuf_payment`, `wpuf_subscription_settings`.

## 7. REST and AJAX endpoints
`admin/transactions`, subscribers and subscription routes, `account/subscription`, `admin/setup/subscriptions`.

## 8. Permissions
Admin routes need `Caps::MANAGE_SUBSCRIPTIONS`; cancel needs the nonce and the owner or `wpuf_admin_role()` (ADR 0036).

## 9. Classic UI
The 4.x pack, transaction and payment screens; `Payment_Flow`, `User_Subscription` and the gateways are shared.

## 10. Dependencies
PayPal APIs; WP-Cron.

## 11. Extension points
`wpuf_payment_gateways` and `wpuf_register_payment_gateways` for gateways; tax and coupons only through an add-on (ADR 0040).

## Known gaps
- Free stores but does not apply post expiration (ADR 0034).
- Pack cancelled on its last day (wpuf-pro#2019); Save Draft uses a pack post (wpuf-pro#2021).
- Duplicate payment records (wpuf-pro#2010); webhooks accept events of another site on the same merchant account (wpuf-pro#2011); PayPal subscription activation stores tax inside cost and trial marking (wpuf-pro#2014).
- Invoice amounts differ between new and classic lists (wpuf-pro#2032); classic Bank accept sends no admin mail (wpuf-pro#2033).
- A security fix for the classic cancel path is tracked before release (wpuf-pro#1997).

_Verified against free `6f5b6dec` on 2026-12-07; checks are listed in [verification-5.0.0.md](verification-5.0.0.md)._
