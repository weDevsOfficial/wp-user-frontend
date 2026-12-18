---
id: wpuf-adr-0039
title: "Gateways store transaction cost before tax with tax in its own column"
status: "Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes)"
version: 5.0.0
as_of: "free 6be7d1af"
scope: free
ui: both
areas: [payments, transactions, tax]
related: [wpuf-adr-0038, wpuf-adr-0040]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/Lib/Gateway/Paypal.php
  - wp-user-frontend/includes/Platform/Transactions/TransactionService.php
  - wp-user-frontend/includes/functions/payments.php
last_verified: 2026-12-07
---

# Gateways store transaction cost before tax with tax in its own column

Status: Accepted (retroactive: documents existing code; amended 2026-12-07 for the pre-release fixes)

## Summary

Gateways write `cost` to `wpuf_transaction` as the price after any discount and before tax, and `tax` in its own column; screens and mails that show what the member paid add the tax back.

## Context

- Earlier versions mixed tax into cost for some gateways, so reports double-counted tax.

## Rule

- **[Free]** PayPal one-time and subscription sale payments store `cost` = amount minus tax (`free:Lib/Gateway/Paypal.php::process_payment_capture()`, `::process_subscription_payment()`). `Paypal::handle_subscription_activated()` records no payment of its own: the first payment after a trial is recorded by the sale event with its sale id and the tax in its own column, and a trial is a zero-cost row (`::create_trial_payment_record()`).
- **[Free]** A bank accept stores `cost` = the order `price`, which is after the coupon and before tax (`free:includes/Platform/Transactions/TransactionService.php::accept()`).
- **[Free]** Pending bank orders shown in lists use the same rule (`free:includes/functions/payments.php`, pending list builder).
- **[Free]** Add-on gateways follow the same rule.
- **[Free] new UI.** The account dashboard Payments block shows the amount paid, `subtotal` - `discount` + `tax` (or `cost` for a row without a subtotal) (`free:includes/Frontend/Dashboard/Dashboard_Overview.php::payments()`); the member payment mail shows `cost` + `tax` (`free:includes/Frontend/Payment.php::get_user_notification_content()`).
- **[Free] both UIs.** The `wpuf_transaction` table follows the plugin version: `Admin\Upgrades::maybe_sync_schema()` runs `Installer::create_tables()` (dbDelta, plain `CREATE TABLE`) once per version on any request, so a table left by an older install gets `discount` and `coupon_id`; `needs_update()` offers every upgrade above the installed version. `Payment::insert_payment()` logs a row it could not write (the payment is still granted) (`free:includes/Admin/Upgrades.php::maybe_sync_schema()`, `free:includes/Installer.php::create_tables()`).
- **[Free] new UI.** Payment webhook deliveries are kept 30 days in `wpuf_webhook_log` (gateway, event, status processed / ignored / failed, reference = the gateway's payment, subscription or event id, a one-line message; never the payload or secrets) through `wpuf_log_webhook()` (`free:includes/functions/payments.php`, `free:includes/Platform/Stores/TransactionStore.php::add_webhook_event()`). PayPal (free, `Lib/Gateway/Paypal.php`), Stripe and Razorpay (Pro, new-UI module code) write to it; failed rows, which include unsigned requests anyone can send, are capped at 60 an hour. Transactions shows them in a "Webhook events" section that loads only when opened, filtered by status, gateway and payment id, and a payment's details link to its events (`GET wpuf/v1/admin/transactions/webhooks`, `Caps::MANAGE_SUBSCRIPTIONS`). The table is created by the schema sync and dropped on uninstall. The same table keeps the site's own outgoing calls (`direction` = `out`, `wpuf_log_outgoing_webhook()`: sent on a 2xx answer, failed otherwise): n8n post and registration webhooks (free `includes/Integrations/WPUF_N8N_Integration.php`, Pro `includes/Integrations/N8N/`), Zapier (Pro, host only, never the Zap URL) and SMS sends (Pro, gateway and form, never the number or text), listed on Tools > Logs (`GET wpuf/v1/admin/tools/logs`, site admins). Mail and mailing-list calls are not logged.

## Settings that change it

None. The rule holds on every site.

## Worked example

- A pack costs 100.00 with a 10.00 coupon and 9.00 tax. The transaction row: subtotal 100.00, discount 10.00, cost 90.00, tax 9.00.

## Edge cases

- A row without tax has cost equal to the paid amount.

## Why

- One meaning of cost across gateways so totals add up.

## Consequences and risks

- Revenue is cost plus tax only where the gateway follows the rule.
- Any screen that shows `cost` alone shows the price before tax; lists of payments add the tax back.

## Recommendations

- None for 5.0.0.

## Known gaps

- Fixed before release (2026-12-07): PayPal recorded the first payment after a trial a second time, with no transaction id and the tax inside cost (wpuf-pro#2014); the dashboard Payments block and the payment mail showed the amount before tax (wpuf-pro#2032). An add-on's invoice list is fixed in the add-on.
- PayPal one-time payment rows store a `subtotal` that is already after the discount, so the Payments block amount (`subtotal` - `discount` + `tax`) can be too low by the discount for such a payment with a coupon; follow-up tracked (wpuf-pro#2032).

## Rules for agents

- Do store cost before tax in every new gateway.
- Do not put tax into cost.

## Related

- ADR 0038, ADR 0040.

_Verified against free `6be7d1af` (WP User Frontend 5.0.0 release candidate with the pre-release fixes) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
