# Spartrak_B2b

**Who a business customer is.** The company/distributor account type, the
application a prospect submits, the admin review that approves or rejects it,
and the single rule that turns those facts into a Magento customer group.

It owns no prices. `Spartrak_B2bPricing` owns those and asks this module
exactly one question — see
[`Model/Group/TierGroupResolverInterface.php`](Model/Group/TierGroupResolverInterface.php).

Full architecture: `.claude/b2b-implementation-plan.md`.

---

## The one rule

```
no b2b_account_type                  → group untouched (retail shopper)
type set, status ≠ approved          → store's default customer group
type set, status = approved, no tier → B2B Company | B2B Distributor
type set, status = approved, tier    → the tier's group (Spartrak_B2bPricing)
```

`Model\Group\GroupResolver` is the only implementation of that table, and
`Observer\DeriveCustomerGroup` is the only caller that writes it — on
`customer_save_before`, so it applies to the admin form, the storefront, REST,
imports and cron alike.

## Why the group carries the audience

`catalog_product_index_price` is keyed by
`(entity_id, customer_group_id, website_id)`, and that table backs price
sorting, the layered-navigation price filter, the price facet and every
product card's min/max price. A B2B price that lived anywhere else would be
invisible to all of them. Encoding the audience in the group makes a B2B price
an ordinary indexed price, at zero runtime cost.

## What is in the admin

| Where | What |
|---|---|
| B2B › Applications | the review queue — the customer grid narrowed to rows with an account type |
| Customers › *(a customer)* | the B2B fields, plus **Approve** / **Reject** buttons |
| Stores › Configuration › Customers › B2B Accounts | the approval/rejection notification settings |

**B2B is a top-level sidebar section**, between Customers and Marketing, with
its own icon. This module declares the parent entry and the Applications
screen; `Spartrak_B2bPricing` hangs Tiers (and later Assignments and
Exclusions) off the same id. The icon is one LESS rule in
[`view/adminhtml/web/css/source/_module.less`](view/adminhtml/web/css/source/_module.less),
whose `.item-b2b` selector is tied to the menu id — that file explains the
link, and why the glyph has to be one the Admin Icons font actually ships.

ACL: `Spartrak_B2b::applications` to read the queue, `Spartrak_B2b::review` to
decide. They are separate so support can read without being able to change
what anybody pays.

## Installing

```
bin/magento setup:upgrade
bin/magento indexer:reindex customer_grid
bin/magento cache:flush
```

In production mode the sidebar icon also needs the admin styles rebuilt:

```
bin/magento setup:static-content:deploy -a adminhtml
```

**The reindex is not optional.** The five grid-visible attributes only reach
`customer_grid_flat` when the `customer_grid` indexer rebuilds it; the data
patch invalidates the indexer so cron will also do it, and until then the
application queue shows every customer rather than failing
(`Model\ResourceModel\Application\Grid\Collection` checks for the column).

Verify afterwards:

1. A **B2B** entry appears in the sidebar with a price-tag icon, and
   B2B › Applications loads and is empty.
2. Customers › Customer Groups shows `B2B Company` and `B2B Distributor`, and
   refuses to delete either.
3. Edit a customer, set **B2B Account Type** = Company and **B2B Application
   Status** = Pending review, save → the group stays the default one.
4. Click **Approve B2B Account** → the group becomes `B2B Company` and the
   customer gets the approval email.
5. Click **Revoke B2B Account**, give a reason → the group returns to the
   default one and the reason is on the record.

## Deliberate decisions worth not re-litigating

* **None of the B2B attributes is in `customer_account_create`.** Magento
  writes every attribute listed there straight from the POST body, so listing
  `b2b_status` would let anyone register as `approved`. The storefront
  application form (Figma, later) sets them server-side after validation.
* **There is no `spartrak_b2b_application` table.** An application is the
  customer plus the fields they submitted; a second table would duplicate the
  identity and immediately raise the question of what happens when the two
  disagree.
* **No mass reject.** A rejection carries a reason that is written to the
  record and emailed; one reason pasted across twenty companies is worse than
  none.
* **The Customer Group field is not disabled on the form, only annotated.**
  The server-side derivation is unconditional; a JavaScript `disabled` binding
  would be a second, weaker copy of the same rule.

## The storefront application (2026-12-02)

`Spartrak_B2bStorefront` renders the join wizard. The rules it uses live here:

| | where |
|---|---|
| `draft` status: started in the wizard, not submitted; not reviewable | `Model\ApplicationStatus`, `AccountReader::isSubmitted()` |
| Which registration numbers each type is asked for, and which are required | Config › B2B Accounts › Application Form; `Model\Form\FieldRequirements` |
| Which documents each type uploads, and which are required | **B2B › Application Documents**; `Model\DocumentTypeRepository` |
| Terms and conditions, which are also the account-type policy | **B2B › Terms and Conditions** (rich-text editor, Arabic and English); `Model\Terms\TermsRepository` |
| Step 3 validation, run again at submit | `Model\Application\DetailsValidator` |
| Draft lifecycle and submit | `Model\Application\Draft` |
| Uploaded files: under `var/`, type sniffed from content, ACL-checked download | `Model\Document\Storage`, `UploadValidator`; the customer page's "B2B Application Documents" tab |

Phase 2 (My Account › حساب الأعمال) adds:

| | where |
|---|---|
| Review page: the application, per-field and per-document notes, "Request changes", Approve | **B2B › Applications › Review**; `Controller\Adminhtml\Application\Review` |
| What the admin asked to fix, on the exact field or document | `spartrak_b2b_review_flag`; `Model\Application\ReviewFlags` |
| The application's history ("سجل الطلب") | `spartrak_b2b_application_event`; `Model\Application\History` |
| A rejected application edited and sent again | `Draft::resubmit()` |
| The application as label/value rows, for the customer and the admin alike | `Model\Application\Summary` |
| Cancelling an approved business account | `Model\Application\Cancellation`; events `spartrak_b2b_account_cancel_before` / `spartrak_b2b_account_cancelled` |
| No account type but still in a B2B group → the default group | `GroupResolver::retailFallback()`, asked only when the save carries a cleared type |

No CMS blocks are involved anywhere (client instruction). Decision emails go
to the application's business email. An account created by phone in the
wizard starts with a synthesized address and takes the business email as its
own at Step 3 (`Spartrak_B2bStorefront`'s `Model\AccountEmail`).

## Extending it

Adding a field to the application is a data patch that registers one more
customer attribute and names it in `Model\Customer\Attributes` — no schema
change, no new screen. That is why the application lives in customer
attributes rather than a table of its own: the final field list arrives with
the Figma file.
