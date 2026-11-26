# Spartrak_OrderNotification

Emails the store's team every time an order is placed.

## Admin

**Stores > Configuration > Sales > Sales Emails > SpareTrak New Order Alert**

| Field | Scope | Notes |
|---|---|---|
| Enabled | store view | Off by default. |
| Send Alerts To | store view | **One** address. Validated on save, server side (`Model\RecipientAddress`): no spaces, commas, semicolons or line breaks (header injection), ≤ 254 characters, a valid local part and a real domain with its top-level domain checked. Required while the alert is enabled. Re-checked before every send. |
| Alert Email Sender | store view | Any of the store's email identities (default: Sales Representative). |
| Alert Email Template | store view | Default `sales_email_spartrak_order_alert_template`; can be customised in Marketing > Email Templates like any Magento template. |

## Language

The email is written in the **order's** store language: an order from the Arabic store produces an Arabic, right-to-left email; an order from the English store an English one. Magento's email pipeline emulates the order's store while it renders, so the `{{trans}}` strings (this module's `i18n/`), the items table and the prices all follow that store. The recipient can differ per store view.

## What the email contains

Order number and date, grand total, item count, status, customer name (and whether they checked out as a guest), phone, email, payment and delivery method, shipping and billing addresses, and Magento's own order items table (`sales_email_order_items`, the same one the customer's confirmation uses). There is no "open in admin" button: with "Add Secret Key to URLs" on (Magento's default), an admin link built outside an admin session lands on the dashboard, not the order. The email says where to find the order instead.

## Performance: never inside checkout

The checkout request does one thing: an `INSERT … ON DUPLICATE KEY` of the order id into `spartrak_order_alert` (`Observer\QueueOrderAlert`, on `sales_model_service_quote_submit_success`, which fires for storefront and admin-created orders after the order is committed). No SMTP, no template rendering. A failure to queue is logged and never surfaces to the shopper.

`Cron\SendOrderAlerts` (every minute, `default` group) sends what is queued:

- oldest first, at most 50 per run, one run at a time (its own lock on top of cron's);
- the order id is the primary key, so an order can never be alerted twice;
- up to 5 attempts, one per run, each counted before the send; the last error is kept on the row (`last_error`), and after the fifth the row is marked failed (status 2) and logged;
- rows are removed with their order (foreign key, cascade).

**Requires cron**, like every Magento email sent asynchronously.
