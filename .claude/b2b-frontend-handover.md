# B2B storefront — handover brief

> **Give this to Claude together with the Figma link.** It assumes no memory of
> the session that built the backend, and nothing from chat history.
>
> Written 2026-11-29. The backend is complete and on `main`. **Nothing
> storefront-facing exists yet** — that was deliberate: the client asked for
> dashboard-only work until the B2B Figma was ready.

---

## How to start

Read in this order, then come back here:

1. `.claude/CLAUDE.md` — the project contract. Performance is priority #1,
   Figma is the visual source of truth, RTL is not an edge case, never touch
   `vendor/`.
2. `app/code/Spartrak/B2b/README.md` — who a business customer is, and approval.
3. `app/code/Spartrak/B2bPricing/README.md` — what they pay.
4. `.claude/b2b-implementation-plan.md` — every architectural decision and the
   reasoning behind it. Read this before changing anything structural.

---

## 1. What already exists

Two modules, both admin-only:

| module | owns |
|---|---|
| `Spartrak_B2b` | account type, the application + approval workflow, 10 customer attributes, customer-group derivation, the admin **B2B › Applications** screen |
| `Spartrak_B2bPricing` | the business prices, tiers and their discounts, tier membership, discount exclusions, customer-group provisioning, the price-index integration, the runtime price projection |

The whole feature rests on one idea: **the customer group is the pricing axis.**
`catalog_product_index_price` is keyed by `(product, customer_group, website)`,
and that table backs price sorting, the layered-navigation price filter and
every product card. So a business customer is moved into a group, and the group
carries the price. Nothing is computed at render time.

```
applicant submits      →  b2b_status = pending, group = normal retail
admin approves         →  group becomes B2B Company / B2B Distributor
admin assigns a tier   →  group becomes B2B Distributor-gold (etc.)
prices follow the group, everywhere, for free
```

Only the **first** step is missing. Everything after it is built and working.

---

## 2. Read this before designing the form: registration here is phone + OTP

This is the thing most likely to be got wrong.

**This storefront has no email registration.** `Spartrak_CustomerAuth` replaces
it entirely:

* endpoint: `POST /phone-auth/account/createPost`
  (route id `spartrak_auth`, front name `phone-auth`)
* body: `phone`, `verification_token`, `firstname`, `lastname`, `password`,
  `password_confirmation`, `form_key`
* the OTP `verification_token` **is** the authorization. There is no session to
  check and nothing else in the body is trusted.
  `Spartrak\CustomerAuth\Model\Customer\Registrar::register()` redeems the token
  before any write, so an unverified or replayed request never creates an
  account.
* **the form never asks for an email.** The address is synthesized from the
  phone number inside `Registrar` (`PlaceholderEmail`). The controller does not
  even read a posted `email`, deliberately.
* `phone_number` is a `static` customer attribute with a UNIQUE index —
  "one account per phone" is a database constraint, not a hope.

**Consequences for the B2B form:**

* it must NOT post to Magento's native `customer/account/createPost`
* it must NOT invent a second way to create an account that skips OTP
* the B2B fields are **extra fields on top of the existing phone+OTP flow**

**A decision to put to the user, not to guess:** does the B2B application

* **(a)** reuse the existing signup endpoint, with the B2B fields posted
  alongside and written after `Registrar::register()` returns, or
* **(b)** get its own controller that calls the same `Registrar` and then sets
  the B2B attributes in one transaction?

(b) is probably right — it keeps B2C signup free of B2B branching — but it is
the user's call, and either way `Registrar` is the single account-creation path.

---

## 3. The data contract

### Account type — `Spartrak\B2b\Model\AccountType`

| constant | value |
|---|---|
| `COMPANY` | `company` |
| `DISTRIBUTOR` | `distributor` |

Plain strings, not EAV option ids. Option ids differ between environments and
would break the SQL in the price indexer.

### Application status — `Spartrak\B2b\Model\ApplicationStatus`

| constant | value |
|---|---|
| `PENDING` | `pending` |
| `APPROVED` | `approved` |
| `REJECTED` | `rejected` |

Legal transitions: `pending → approved`, `pending → rejected`,
`approved ↔ rejected`. **There is no way back to `pending`** — a decision that
has been made has been made.

### The 10 customer attributes — `Spartrak\B2b\Model\Customer\Attributes`

| code | label | input | who writes it |
|---|---|---|---|
| `b2b_account_type` | B2B Account Type | select | **the form** (company / distributor) |
| `b2b_status` | B2B Application Status | select | **the server only** — see §4.1 |
| `b2b_company_name` | Company Name | text | the form |
| `b2b_tax_id` | Tax Registration Number | text | the form |
| `b2b_commercial_register` | Commercial Register Number | text | the form |
| `b2b_contact_person` | Contact Person | text | the form |
| `b2b_business_phone` | Business Phone | text | the form |
| `b2b_rejection_reason` | B2B Rejection Reason | textarea | admin, on reject |
| `b2b_reviewed_at` | B2B Reviewed At | datetime | server |
| `b2b_reviewed_by` | B2B Reviewed By (admin user id) | int | server |

Never name these codes by hand in new code — use the `Attributes` constants.

**If the Figma adds a field that is not in this list, it needs a new data
patch.** That is the one piece of backend work the storefront will still pull
in.

### Customer groups

Created and maintained by the modules. Codes come from
`Spartrak\B2b\Model\Group\GroupCode`:

```
B2B Company              base, approved companies with no tier
B2B Distributor          base, approved distributors with no tier
B2B Company-gold         one pair per tier, provisioned automatically
B2B Distributor-gold
```

* **Never hardcode a group id.** Ask `Spartrak\B2b\Model\Group\BaseGroups`, or
  let the derivation do it.
* `customer_group.customer_group_code` is `varchar(32)` and Magento
  **truncates silently**, which is why a tier code is capped at 16 characters
  (`GroupCode::MAX_TIER_CODE_LENGTH`).
* These groups are protected from the Customer Groups screen — deleting one
  would drop every member to retail prices without warning.

### Product price attributes

Four prices per product, two of them custom:

| | attribute |
|---|---|
| list price (struck through, everybody) | `price` |
| retail offer | `special_price` + `special_from_date` / `special_to_date` |
| company price | `b2b_company_price` |
| distributor price | `b2b_distributor_price` |

A business price is a negotiated net figure, not a scheduled campaign, so it
carries no window of its own. It acts as that audience's special.

---

## 4. Rules that cannot be broken

### 4.1 `used_in_forms` stays `adminhtml_customer` only

The 10 attributes are registered with `used_in_forms => ['adminhtml_customer']`
and **nothing else**.

Magento's registration controller writes every attribute listed in
`customer_account_create` straight from the POST body. Listing `b2b_status`
there would let anyone register with `b2b_status=approved` and buy the entire
catalogue at distributor prices.

So the storefront form **must set these server-side, in its own controller,
after validating them**. Do not "fix" the attribute registration to make the
form simpler.

### 4.2 Never set `group_id` yourself

`Spartrak\B2b\Observer\DeriveCustomerGroup` runs on `customer_save_before` and
derives the group from `(account type, status, tier)`. A new applicant must be
saved with `b2b_status = pending` and otherwise left alone — the observer puts
them in the store's default retail group, so they keep shopping at B2C prices
while they wait. No lost orders, and no B2B price is ever exposed to an
unapproved account.

If the derivation throws it logs and lets the save continue: the failure
direction is always "keeps the group they had", never "silently demoted".

### 4.3 The usual, from `CLAUDE.md`

* CSRF on every state-changing form (`FormKeyValidator`)
* escape all output (`$block->escapeHtml()` / `escapeUrl()`)
* validate and sanitize every input server-side, whatever the client checks do
* RTL and Arabic-first; every string through `__()`, with entries in both
  `i18n/en_US.csv` and `i18n/ar_EG.csv`
* no business logic in `.phtml`, no database queries in templates
* never modify `vendor/`, never reparent the theme
* identify the LCP element of any new page before writing it

---

## 5. Prices need no frontend work at all

Do not build price rendering. It is done.

`Spartrak\B2bPricing\Observer\ProjectB2bPrices` runs on
`catalog_product_load_after` and `catalog_product_collection_load_after`,
**frontend area only** — a safety boundary rather than an optimisation, see the
note in `B2bPricing/etc/frontend/events.xml`. It leaves `price` untouched and
writes the resolved figure into `special_price`, which gives the strike-through
for free.

Everything downstream is unmodified Magento: `RegularPrice` reads
`$product->getPrice()`, `SpecialPrice` reads `$product->getSpecialPrice()`, and
the final price, the quote item, the totals and the minicart all follow.

For a retail shopper the observer is one array lookup against a cached map and
then a return. No query, no calculation.

**If a price looks wrong on the storefront it is an indexing or grouping
problem, not a template problem.** Check that `catalog_product_price` is
reindexed, and check which customer group the session is actually in.

---

## 6. What the storefront has to build

Confirmed with the client, pending the Figma:

1. **A "Join us" entry in the navbar** that opens the B2B flow.
2. **The B2B registration form** — picks `company` or `distributor`, collects
   the business fields, and creates a `pending` application.

Not yet decided — ask:

3. What the applicant sees immediately after submitting (a thank-you page? a
   banner on their account?).
4. What a `pending` customer sees when they log in, and what a `rejected` one
   sees — including whether the rejection reason is shown to them at all.
5. Whether My Account gains a B2B section (their tier, account type, company
   details).
6. Whether the "Join us" entry hides itself for a customer who already applied.

---

## 7. Send me this with the Figma

1. **The Figma link**, plus the page or frame names for the B2B flow
   specifically — not the whole file.
2. **The exact field list of the registration form.** This is the one that
   drives backend work: any field not in the table in §3 needs a new data patch.
3. **Answers to the open questions in §6.**
4. Which option in §2 the B2B signup should take.

---

## 8. State of things, and known gaps

* **Emails exist.** Approval and rejection notices are sent in the customer's
  own store and language, configured under
  *Stores › Configuration › Customers › B2B Accounts*. A mail failure never
  undoes an approval.
  The template ids in `etc/email_templates.xml` are forced to be the config
  paths with slashes turned into underscores. When they disagree, the whole
  configuration section renders as a blank page with no error on screen — the
  file carries a long note about it, because it cost an afternoon once.
* **A customer rejected after being tiered keeps their membership row.** Their
  group drops to retail immediately so they pay retail, but re-approving them
  silently restores the old tier. That was a choice, not an oversight.
* **Catalog price rules do not reach B2B customer groups.** The price-index
  modifier sequences after `Magento_CatalogRule` and overwrites it, so contract
  pricing cannot be moved by a retail promotion. If a scheduled B2B campaign is
  ever wanted, this is the decision to revisit first.
* **No integration tests.** The SQL formula and the PHP formula express one rule
  twice, deliberately, and the test that would compare them needs a database.
  Unit tests cover the arithmetic; 31 of them skip until `setup:di:compile` has
  generated the collection factories.

### Deploying

```bash
php bin/magento maintenance:enable && \
php bin/magento setup:upgrade && \
php bin/magento setup:di:compile && \
php -d memory_limit=8G bin/magento setup:static-content:deploy -f en_US ar_EG --jobs=4 && \
php bin/magento cache:flush && \
php bin/magento indexer:reindex customer_grid catalog_product_price && \
php bin/magento maintenance:disable
```

Both reindexes matter. `customer_grid` is what puts the 10 attributes into
`customer_grid_flat`, without which the Applications screen cannot filter.
`catalog_product_price` is what makes any B2B price appear at all.

Let `setup:static-content:deploy` finish. In production mode Magento reads
minified templates out of `var/view_preprocessed` without checking they exist,
so an interrupted deploy leaves that directory half-built and every page that
hits a missing template dies with "Something went wrong". Adding
`'force_html_minification' => 1` to `app/etc/env.php` makes Magento regenerate a
missing one instead of fataling.

---

## 9. Where things live

```
app/code/Spartrak/B2b/
  Model/AccountType.php                     company | distributor
  Model/ApplicationStatus.php               pending | approved | rejected
  Model/Customer/Attributes.php             the 10 attribute codes
  Model/Group/GroupCode.php                 group naming + the 32-char ceiling
  Model/Group/GroupResolver.php             THE derivation rule
  Model/Application/Reviewer.php            approve() / reject()
  Observer/DeriveCustomerGroup.php          customer_save_before
  Setup/Patch/Data/                         attributes, base groups

app/code/Spartrak/B2bPricing/
  Model/Price/Audience.php                  the attribute code per audience
  Model/Price/Calculator.php                the formula, in PHP
  Model/Indexer/Price/B2bPriceModifier.php  the formula, in SQL
  Observer/ProjectB2bPrices.php             the frontend projection
  Model/Tier/                               tiers, membership, exclusions, recalculation
  etc/db_schema.xml                         4 tables

app/code/Spartrak/CustomerAuth/             the phone+OTP signup this plugs into
  Controller/Account/CreatePost.php
  Model/Customer/Registrar.php
```
