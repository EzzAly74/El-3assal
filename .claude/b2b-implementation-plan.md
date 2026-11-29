# B2B — Backend Implementation Plan

**Status:** awaiting sign-off · **Platform:** Magento 2.4.8 Open Source · **Scope:** backend + admin only

This phase builds **no storefront UI**. Registration forms, the "انضم إلينا" navbar entry
and every B2B-facing screen wait for the Figma file. Everything below is data model,
admin dashboard, pricing engine and indexing — the layers the storefront will later
read from.

---

## 0. The constraint this repo imposes

This checkout contains `app/` and `vendor/` only — there is no `bin/magento`, no `pub/`,
no database. Nothing here can be installed, reindexed or integration-tested locally.
Every phase below is written so it can be verified on the environment where Magento
actually runs: `setup:upgrade`, `indexer:reindex catalog_product_price`, then the
checks listed per phase. **Do not treat any phase as done until it has run there.**

---

## 1. Confirmed business rules

Answered by the client, 2026-11-29:

| # | Rule |
|---|---|
| 1 | Six prices per product: `b2c (original, special)`, `distributor (original, special)`, `company (original, special)` |
| 2 | B2B registration needs admin approval — `pending → approved / rejected` |
| 3 | The tier % is the **last** step, applied to the price already in force (the special when one is active, otherwise the original) |
| 4 | A product with no B2B price falls back to its B2C price |

Two audiences: **company** and **distributor**. Tiers (gold, platinum, …) are fully
dynamic, span both audiences, and carry an additional % discount. Clients enter a tier
either manually or automatically from a rule the admin defines. Some SKUs and
categories can be excluded from the tier discount.

---

## 2. Decision 1 — the customer group *is* the pricing axis

`catalog_product_index_price` is keyed by `(entity_id, customer_group_id, website_id)`.
That one table is what feeds:

* price sorting on a category page
* the layered-navigation price filter and its range buckets
* `min_price` / `max_price` on every product card
* the price facet handed to OpenSearch
* the initial price of a quote item

A discount applied only at render time would leave a Gold distributor **sorting and
filtering on retail prices** — wrong results, not just a wrong label — and would add a
per-product PHP calculation to every listing. Encoding the audience *and* the tier in
the customer group puts every B2B price where the platform already looks for it, and
makes the runtime cost of a B2B price exactly **zero**.

This is also the pattern Adobe Commerce itself uses: a Shared Catalog provisions a
customer group per catalog. We are doing the same thing with the pieces Open Source
gives us.

### The group set

| group code | meaning | owner |
|---|---|---|
| `NOT LOGGED IN` | guest — retail | Magento |
| `General` | retail customer | Magento |
| `B2B Company` | approved company, no tier | this module |
| `B2B Distributor` | approved distributor, no tier | this module |
| `B2B Company-{code}` | one per tier | this module |
| `B2B Distributor-{code}` | one per tier | this module |

Group count = `2 + 2 × (1 + tiers)`. Five tiers → 14 groups.

**Costs, stated rather than hidden:**

* Price index rows: 8,908 SKUs × 14 groups ≈ **125k rows per website**. Trivial — the
  table is built for exactly this.
* Full-page cache: catalog HTML varies per customer group, so the number of cache
  variants for a category page rises with the group count. Variants are generated
  lazily and B2B traffic is a small share of sessions, so the real cost is a slightly
  larger FPC working set, not slower pages. Accepted.
* `customer_group.customer_group_code` is `varchar(32)` (verified:
  `vendor/magento/module-customer/etc/db_schema.xml:426`). `B2B Distributor-` is 16
  characters, so **tier `code` is validated at ≤ 16 characters, `[a-z0-9_-]+`**.

### These groups are system-owned

Created, renamed and removed by the tier model — never by hand. The Customer Groups
grid gets a plugin that refuses deletion and code edits on them, so an admin cannot
quietly detach a tier from its pricing.

A customer's `group_id` is **derived** (`account type × approval status × tier`) and
therefore read-only on the customer form for B2B accounts. One service owns the
derivation, `CustomerGroupResolver`, and it is the only writer.

**Pending and rejected applicants stay in the retail group.** They keep shopping at B2C
prices while they wait — no lost orders, and no B2B price is ever exposed to an
unapproved account.

---

## 3. Decision 2 — the business prices are EAV attributes, not a private table

The client manages 8,908 SKUs through `Spartrak_DataTransfer`'s Excel sheets, whose
`ColumnSet` builds itself from the configured attribute list. A product attribute
therefore arrives, for free, in:

* the Excel export/import round trip the client already uses
* the product form
* the product grid's **Update attributes** mass action
* native Magento import/export
* website-scope resolution, handled by the platform's own price backend model

A private `spartrak_b2b_product_price` table would mean rebuilding all five. At index
time an attribute costs one join in a set-based query — nothing a private table would
have saved.

### Attributes (group "B2B Pricing", Default attribute set)

| code | type | backend |
|---|---|---|
| `b2b_company_price` | decimal | `Catalog\Model\Product\Attribute\Backend\Price` |
| `b2b_distributor_price` | decimal | `…\Backend\Price` |

Using the platform's own `Backend\Price` means these obey `catalog/price/scope`
(global vs. website) identically to native `price` — no parallel scope logic.

### Revised after phase 4: four prices, not six

The first cut gave each audience its own original, special and from/to window — eight
attributes. The client confirmed there are **no time-limited B2B campaigns**: a
business price is negotiated, flat, and changes when the negotiation does. Six of the
eight were dropped.

What that bought: eight Excel columns over 8,908 SKUs down to two, eight product-form
fields down to two, eight index joins down to five, and a formula short enough to hold
in your head. What it cost: a scheduled offer for one audience, whose escape hatch is a
catalog price rule aimed at the B2B groups — which §5's rule-ordering decision would
have to be revisited to allow.

`Setup\Patch\Data\RemoveB2bSpecialPriceAttributes` removes the six from an install
that already has them, and invalidates `catalog_product_price` because the formula lost
an input.

---

## 4. Decision 3 — the price formula

For audience `A ∈ {b2c, company, distributor}` and tier `T` (possibly none):

```
original    = price                       -- one list price, every audience

special(A)  = A = b2c ? special_price_in_window
                      : coalesce(b2b_{A}_price, special_price_in_window)

effective   = special(A) IS NOT NULL AND special(A) < original
                  ? special(A) : original

final       = excluded(product, T) ? effective
                                   : round(effective × (1 − T.discount_percent / 100), 4)
```

Three points worth being explicit about:

* **An audience price *is* that audience's special, and it replaces the retail offer.**
  No `b2b_distributor_price` means the distributor shops on retail terms, special
  included. A `b2b_distributor_price` means the retail special does not reach them — a
  promotion aimed at the public must not move a negotiated price.
* **An audience price above the list price is ignored, not charged.** `effective` takes
  the lower of the two, so a mis-key cannot make a business account pay more than the
  public.
* **The tier discount is last** (rule 3), so it compounds on the special rather than
  competing with it.

---

## 5. Decision 4 — index integration

`Spartrak\B2bPricing\Model\Indexer\Price\B2bPriceModifier` implements
`Magento\Catalog\Model\ResourceModel\Product\Indexer\Price\PriceModifierInterface` and
is registered into **both** collection points — exactly where `Magento_CatalogRule`
registers its own (verified: `vendor/magento/module-catalog-rule/etc/di.xml:130-143`):

| injection point | covers |
|---|---|
| `…\Indexer\Price\BasePriceModifier` | simple / virtual / downloadable, via `SimpleProductPrice::executeByDimensions` |
| `…\Indexer\Price\PriceInterface` | composite types, via `DefaultPrice` |

It runs **one `UPDATE … JOIN` per audience** against the temporary index table,
restricted to that audience's customer groups. No per-row PHP, no second pass.

**Catalog price rules.** The module sequences after `Magento_CatalogRule`, so our
modifier runs after theirs. Default behaviour: B2B rows are **replaced outright** —
catalog price rules do not reach B2B groups, because contract pricing has to be
deterministic and auditable, not something a retail promo can move. A config switch
`spartrak_b2b/pricing/allow_catalog_rules` changes the write to
`LEAST(final_price, b2b_final)` for shops that want the opposite.

**Invalidation.** Product save already invalidates `catalog_product_price` natively.
We add invalidation on: tier save/delete, tier discount change, exclusion change, and
customer-group provisioning.

---

## 6. Decision 5 — runtime integration (PDP, cart, API)

The index covers every listing surface. The product detail page and the cart read the
**product object**, so one frontend-only observer on `catalog_product_load_after` and
`catalog_product_collection_load_after` projects the audience's values onto it:

| product field | set to |
|---|---|
| `price` | **left alone** — the list price is the same for everybody |
| `special_price` | `final`, but only when `final < original` |
| `special_from_date` / `special_to_date` | `null` — the window was already evaluated |

Everything downstream is then **native, unmodified Magento**: `RegularPrice::getValue()`
reads `$product->getPrice()`, `SpecialPrice::getSpecialPrice()` reads
`$product->getSpecialPrice()` (both verified in 2.4.8), and `Type\Price::getFinalPrice`,
the quote item price, totals and the minicart all follow from there. No plugin on the
pricing pool, no override of `Type\Price`, nothing to re-check on every upgrade.

It is bound to the **frontend area** and to B2B groups only, so admin, imports, exports
and the REST write path never see a swapped value.

A single class, `Model\Price\Resolver`, holds the formula in PHP; the indexer holds the
same formula in SQL. **One integration test asserts the two agree** across a matrix of
products × groups — that test is the only thing standing between us and silent drift,
so it is not optional.

---

## 7. Decision 6 — tiers

### Schema

```
spartrak_b2b_tier
  tier_id                       int, PK
  code                          varchar(16)  UNIQUE, [a-z0-9_-]+   -- feeds the group code
  name_en, name_ar              varchar(64)                        -- project convention
  discount_percent              decimal(5,2)  0–100
  assignment_mode               varchar(16)   manual | automatic
  qualify_from                  decimal(20,4) NULL                 -- automatic only
  qualify_to                    decimal(20,4) NULL                 -- NULL = unbounded
  group_company_id              int NULL  FK customer_group        -- provisioned
  group_distributor_id          int NULL  FK customer_group        -- provisioned
  is_active, sort_order, created_at, updated_at

spartrak_b2b_tier_customer
  tier_id      FK → tier, ON DELETE CASCADE
  customer_id  FK → customer_entity, ON DELETE CASCADE, UNIQUE      -- one tier per client
  is_manual    smallint                                             -- 1 = admin pinned
  assigned_at, assigned_by

spartrak_b2b_tier_excluded_product        -- built in phase 4
  tier_id, product_id                      PK(tier_id, product_id), both FKs CASCADE

spartrak_b2b_tier_excluded_category       -- built in phase 4
  tier_id, category_id                     PK(tier_id, category_id), both FKs CASCADE
```

**The exclusion design changed during phase 4, deliberately.** It was going
to be one polymorphic table with `(entity_type, entity_id)` and a nullable
`tier_id` meaning "all tiers". Two tables with real foreign keys are better
on both counts: a polymorphic id can carry no FK, so a deleted product would
leave a row that silently excludes whatever id gets reused; and a nullable
`tier_id` breaks its own unique key, because MySQL allows repeated NULLs.
Exclusions are therefore per tier, edited on the tier form — see that
module's README for why that is also the better place for them.

Holding the two provisioned group ids **on the tier row** keeps the index UPDATE a plain
join and means no code ever re-derives a group from its name.

Category exclusions include descendants, resolved once at index time from
`catalog_category_entity.path`, so excluding "الفلاتر" excludes everything under it.

### The automatic rule

The *metric* is one global setting; the *ranges* live on the tiers. That is deliberate:
if each tier could pick its own metric, ranges would no longer be comparable and the
overlap check — the thing that makes automatic assignment unambiguous — becomes
impossible.

**Stores › Configuration › Customers › B2B › Tier qualification**

* metric: order total | order count
* window: lifetime | last *N* months
* qualifying order states (multiselect, default `complete`)
* amounts are read as `base_grand_total`, so multi-currency cannot distort a tier

A tier then carries only `qualify_from` / `qualify_to` on that metric — which is exactly
the client's example: 50k–100k → silver 10%, 100k–200k → gold 20%, 200k–500k →
platinum 30%.

### Validation

* `0 ≤ discount_percent ≤ 100`
* automatic tier: `qualify_from` required, `qualify_to` optional (unbounded top),
  `from < to`
* **no overlapping `[from, to)` ranges** across active automatic tiers — refused at save
  with the conflicting tier named
* at most one unbounded-top tier
* `code` unique, ≤ 16 chars, `[a-z0-9_-]+`; changing it renames both customer groups
* deleting a tier first moves its clients to the base B2B group of their own type, then
  drops the two groups — so a distributor can never silently become a retail customer.
  Historical orders keep the integer group id, which is Magento's own behaviour for any
  deleted group; the confirm dialog says so.

### Recalculation

Cron `spartrak_b2b_tier_recalculate`, schedule configurable, default 03:00 daily, plus a
**Recalculate now** button on the tier grid.

1. one aggregate query over `sales_order`, grouped by `customer_id`, filtered to the
   qualifying states, the window, and customers currently in a B2B group
2. match against the tier ranges in PHP (a handful of rows)
3. diff against `spartrak_b2b_tier_customer`, **skipping every `is_manual = 1` row** —
   a manual assignment is an override and the cron never touches it
4. bulk upsert the delta, bulk-update `customer_entity.group_id` for the delta only
5. `customer_grid` reindex for the changed ids; one event per change so notifications
   can hook in later

No per-customer `CustomerRepository::save` loop — a 10,000-customer run is a handful of
queries, not 10,000 model saves.

---

## 8. Decision 7 — accounts (`Spartrak_B2b`)

### Customer attributes

| code | type |
|---|---|
| `b2b_account_type` | select — `company` \| `distributor`; empty = retail |
| `b2b_status` | select — `pending` \| `approved` \| `rejected` |
| `b2b_company_name` | text |
| `b2b_tax_id` | text |
| `b2b_commercial_register` | text |
| `b2b_contact_person` | text |
| `b2b_business_phone` | text |
| `b2b_rejection_reason` | text |
| `b2b_reviewed_at` / `b2b_reviewed_by` | datetime / int |

The application form's exact field list comes from Figma. Because every field is a
customer attribute, adding one later is a data patch — not an architecture change.

### Admin

* **B2B › Applications** — a TOP-LEVEL sidebar section (between Customers and
  Marketing, with its own icon), because the feature spans applications,
  tiers, membership and discount exclusions — only the first of which is a
  customer record. The grid carries status, type, company and submitted date,
  with filters,
  mass approve/reject, a form showing the submitted profile with Approve / Reject
  (reason required) actions
* Approve → set status → `CustomerGroupResolver` writes the derived group → email/SMS
* The customer edit form gains a **B2B** fieldset; the group selector is read-only for
  B2B accounts, with a line saying why
* Customer grid gains **Account type**, **B2B status**, **Tier** columns

### ACL

```
Magento_Backend::admin
  └── Spartrak_B2b::b2b                     (the top-level section)
        ├── Spartrak_B2b::applications      read the queue
        ├── Spartrak_B2b::review            approve / reject
        ├── Spartrak_B2bPricing::tiers
        ├── Spartrak_B2bPricing::assignments
        └── Spartrak_B2bPricing::exclusions
Spartrak_B2b::config                        (Stores › Configuration)
```

---

## 9. Module split

| module | owns |
|---|---|
| `Spartrak_B2b` | account type, application + approval workflow, customer attributes, group derivation, admin applications screen |
| `Spartrak_B2bPricing` | the business prices, tiers, assignments, exclusions, group provisioning, price indexer, runtime resolver |

Two modules because they are two concerns with one narrow seam: `Spartrak_B2bPricing`
asks `Spartrak_B2b` "what type is this customer, and are they approved?" and nothing
else. Identity has no opinion about money, and pricing has no opinion about paperwork.

---

## 10. Performance budget

| surface | cost added |
|---|---|
| category / search listing | **0 queries, 0 PHP** — prices come from the index that was already being read |
| PDP, cart | one in-request-cached tier lookup, one array projection per product |
| price index | ≈ 125k extra rows per website; one extra `UPDATE … JOIN` per audience per reindex |
| storefront JS / CSS | **none in this phase** |
| cron | one aggregate + a bulk update, nightly |

LCP, INP and CLS are untouched by this phase: no storefront markup, asset or script
changes at all.

---

## 11. Build order

| phase | deliverable | verified on the server by |
|---|---|---|
| 1 ✅ built | `Spartrak_B2b` — attributes, status model, group resolver, applications grid + approve/reject (see the module's own README for the install + verification steps) | create a customer, approve, confirm the group changes |
| 2 ✅ built | `Spartrak_B2bPricing` — schema, tier CRUD, validation, group provisioning, and the `TierGroupResolver` that closes the seam with `Spartrak_B2b` (see that module's README for install + verification) | save a tier, confirm two groups appear and are protected |
| 3 ✅ built | the eight price attributes, the price-index modifier, the runtime projection, and index invalidation on tier changes | set a distributor price, reindex, compare PLP / PDP / cart **and price sorting** for each group |
| 4 ✅ built | assignments (manual mass action + automatic nightly run with its own config), per-tier exclusions, bulk group sync | assign manually, run the cron, exclude a category, reindex |
| 5 | unit + integration tests, README per module, i18n `en_US` / `ar_EG` | `bin/magento dev:tests:run` |

---

## 12. Open items

* **Application form fields** — final list comes from Figma. The core set above is
  implemented now; extras are data patches.
* **Notification channel on approve/reject** — email template is in scope; whether SMS
  goes out through `Spartrak_CustomerAuth`'s gateway is a question for the client.
* **Per-customer price overrides** (one client, one negotiated price) are *not* in this
  plan. If that is ever wanted it is a different mechanism from tiers and should be
  designed separately rather than bolted on.
