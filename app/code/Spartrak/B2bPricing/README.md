# Spartrak_B2bPricing

**What a business customer pays.** Dashboard-managed tiers, each carrying an
extra percentage discount and provisioning its own pair of Magento customer
groups, plus the membership that puts a customer in one.

It knows nothing about applications or approval — `Spartrak_B2b` owns those.
The two meet at exactly one interface,
[`TierGroupResolverInterface`](../B2b/Model/Group/TierGroupResolverInterface.php),
which this module answers with
[`Model/Tier/TierGroupResolver.php`](Model/Tier/TierGroupResolver.php).

Full architecture: `.claude/b2b-implementation-plan.md`.

---

## Why a tier provisions customer groups

`catalog_product_index_price` is keyed by
`(entity_id, customer_group_id, website_id)`. That table backs price sorting,
the layered-navigation price filter, the price facet and every product card's
min/max price — so a discount that lived anywhere else would be invisible to
all of them, and would cost a PHP calculation per product on every listing.

Each tier therefore owns two groups, one per audience:

```
gold  →  B2B Company-gold
      →  B2B Distributor-gold
```

Renaming the tier's code **renames** both groups rather than replacing them,
so members keep their group and historical orders keep pointing at the same
id. Deleting the tier moves everybody back to the base group for their own
audience *first*, then drops the groups — Magento's own group delete would
drop them all the way to retail, which is not what losing a tier should mean.

Those groups are protected from the Customer Groups screen by
`Spartrak_B2b`'s plugin. This module's provisioner gets past that protection
through `ManagedGroupGuard`, so every write still goes down the normal
repository path with its events and cache invalidation intact.

## The `customer_group_code` ceiling

`customer_group.customer_group_code` is `varchar(32)`, and
`Magento\Customer\Model\Group` **truncates silently** on save. An over-long
tier code would therefore save happily and then have no pricing at all.
`B2B Distributor-` is 16 characters, so a tier code is capped at 16 — stated
in `GroupCode::MAX_TIER_CODE_LENGTH`, enforced by `Model\Tier\Validator`, and
guarded by a unit test that fails if the two ever disagree.

## Non-overlapping ranges

An automatic tier claims a half-open band, `[from, to)`. If two bands could
both claim a customer who spent 150,000, the recalculation would pick one by
collection order and that customer's discount would depend on an
implementation detail. The validator refuses the overlap at save time and
names the tier it collided with, so the question never arises:
50,000–100,000 and 100,000–200,000 are neighbours, and a customer on exactly
100,000 lands in the higher band.

## The four prices

Two product attributes, beside Magento's own two:

| | attribute | who it is for |
|---|---|---|
| list price | `price` | everybody; what a retail shopper sees struck through |
| retail offer | `special_price` + `special_from_date` / `special_to_date` | retail shoppers |
| company price | `b2b_company_price` | approved companies |
| distributor price | `b2b_distributor_price` | approved distributors |

A business price is a **negotiated net figure, not a scheduled campaign**, so
it carries no window of its own. It is that audience's **special against the
one list price** — client rule, 2026-12-06: *one original price, three
specials (retail, company, distributor)*. Every shopper sees the list price
struck through («قبل الخصم») and what they pay beside it («بعد الخصم»): list
500, distributor 350 → **500 struck, 350**; in a 10% tier → **500 struck,
315**. (The earlier reading — an untiered company sees its business price
alone, nothing struck — is withdrawn.)

The first design gave each audience an original, a special and a from/to
window — eight attributes, six prices. The client does not run time-limited
campaigns for companies or distributors, and keeping the capability cost
eight columns in the Excel round trip over 8,908 SKUs, eight fields on the
product form and eight joins on every reindex.
[`Setup/Patch/Data/RemoveB2bSpecialPriceAttributes.php`](Setup/Patch/Data/RemoveB2bSpecialPriceAttributes.php)
takes the six off an install that already has them. If a scheduled B2B offer
is ever wanted, a catalog price rule aimed at the B2B customer groups is the
mechanism — see **Known interactions**, which would have to be revisited
first.

They are EAV attributes, not a private table, because the client manages
8,908 SKUs through `Spartrak_DataTransfer`'s Excel sheets — an attribute
arrives in that round trip, in the product form, in the grid's **Update
attributes** mass action and in Magento's own import/export for free. Every
setting is copied from native `price`, including `SCOPE_WEBSITE` and the
`Backend\Price` model, so they obey `catalog/price/scope` identically.

### The formula

```
original  = price, the one list price
special   = B2B audience: its own price, or none
            retail shopper: the retail special while its window is open
effective = special when it is actually lower, otherwise original
final     = effective − tier %
struck    = original, for every audience (the index's original-price column)
```

A stored audience price of **0** is a blank, not a free product, in both the
SQL and the PHP — the shopper falls back to the original price.

The tier percentage is **last**, so it compounds rather than competing:
list 100 → distributor 80 → gold 20% → **64**.

**The retail offer never reaches a B2B audience** (client rule, 2026-12-06).
No distributor price means that distributor falls back to the **original list
price** (less their tier percentage, if they are in a tier) — not the retail
special, which is a promotion aimed at the public. The index therefore does
not read `special_price` or its window for B2B groups at all.

**An audience price above the list price is ignored, not charged.** "Special"
means a reduction, and a mis-keyed figure must never make a business account
pay more than the public does.

### Where the formula lives — twice, on purpose

`catalog_product_index_price` is what price sorting, the layered-navigation
filter and the price facet read, so the rule has to exist in SQL. Product
pages and the cart read the product object, so it has to exist in PHP too.

| | |
|---|---|
| SQL | [`Model/Indexer/Price/B2bPriceModifier.php`](Model/Indexer/Price/B2bPriceModifier.php) — two set-based `UPDATE`s per reindex, one per audience |
| PHP | [`Model/Price/Calculator.php`](Model/Price/Calculator.php) — the rule in its smallest form |

Both round to **four** decimals, matching the index columns. The duplication
is the price of keeping listings free of per-product PHP; it is contained to
those two files, and an integration test comparing them across a matrix of
products and groups is the only thing standing between us and silent drift.

### How the storefront gets them

`Model\Price\Projector` writes the resolved figures onto the product
(`price` stays the list price, `special_price` ← final when it is lower).
`Projector::figuresFor()` returns the same figures without touching the
products, and `Model\Price\GroupPriceList` uses it to price a SKU list for one
customer group in one query (Spartrak_Rfq's sheet import). Everything
downstream is then unmodified Magento: `RegularPrice` reads
`$product->getPrice()`, `SpecialPrice` reads `$product->getSpecialPrice()`,
the quote item's original price is `$product->getPrice()`, and the final
price, the totals and the minicart follow. No plugin on the pricing pool.

Two callers. Storefront product and collection loads project under the
session's group (`Observer\ProjectB2bPrices`, frontend only, so a projected
product can never be saved back into the catalogue). Quote items project
under the **quote's** group at `sales_quote_item_set_product`, in every area
(`Observer\ProjectQuoteItemPrice`): the cart is re-totalled through REST,
where the frontend observer does not run, and before this a business cart
re-totalled by the shipping estimator fell back to retail prices.

The projector keeps the catalogue values on the product and always starts
from them, so projecting the same object twice never discounts twice, and a
retail quote gets the catalogue values back.

For a retail shopper it is one cached array lookup and a `hasData()` per
product. No query, no calculation.

### What the storefront draws (Phase 3)

| | retail / pending | company / distributor, no tier | in a tier |
|---|---|---|---|
| product page, cards | list struck, special | list struck, business price, badge | list struck, business − tier %, badge |
| cart line | as today | list struck, business price | list struck, tier price |
| cart / checkout summary | as today | subtotal at list prices, **وفرت** row, total | same |
| product page quantity | the "1" dropdown | +/− stepper from 25 | +/− stepper from 25 |

* **وفرت** is `Model\Quote\Total\Savings` (`spartrak_b2b_savings`, after the
  subtotal): Σ (line original price − paid) × qty, business shoppers only.
  **Display only**: it never touches the grand total and is not copied to
  the order. Spartrak_Checkout's subtotal row adds back every `*_savings`
  segment for display, so the summary reads subtotal − savings = total, as
  Figma writes it. Lines with a custom price (a quotation) are not counted.
  The row itself is Spartrak_Checkout's generic
  `Spartrak_Checkout/js/view/summary/savings` component (config
  `segment: spartrak_b2b_savings`), shared with Spartrak_Rfq's «خصم عرض
  السعر» row; this module only places it in the cart and checkout layouts.
* The starting quantity is **Stores › Configuration › Customers › B2B
  Accounts › Business Prices on the Storefront** (default 25, website
  scope). A starting value, not a minimum; an enforced minimum is Magento's
  per-group *Minimum Qty Allowed in Shopping Cart*.

### Known interactions

* **Catalog price rules do not reach B2B customer groups.** This module
  sequences after `Magento_CatalogRule`, so its index modifier runs second
  and overwrites. That is deliberate — contract pricing must not be movable
  by a retail promotion, and ordering that depended on which module loaded
  first would not be auditable. A rule assigned to a B2B group has no effect.
* **Quantity tier prices set on a B2B group are honoured**, as a floor. An
  admin setting one on `B2B Distributor` has made an explicit decision about
  that product.
* **Composite products** (configurable, bundle, grouped) are not repriced
  directly: their index rows are aggregated from children, which are
  repriced, and Magento indexes every non-composite type first
  (`Product\Type::getTypesByPriority()`). Discounting the parent too would
  apply the tier percentage twice.

### When an approval reaches the shopper

An approval, a tier move or the nightly recalculation changes the customer's
group in the admin or cron. Magento flags the session for refresh but only
consumes the flag on a **POST**, so an approved distributor kept browsing at
retail until their first add-to-cart. `Spartrak_B2bStorefront`'s
`Plugin\SyncCustomerGroup` syncs the session group (and re-prices the cart)
on the next request of any method, before the HTTP context is built.

One limit remains, and it is Magento's: a page already in the full-page
cache is served before any controller runs, chosen by the group recorded in
the shopper's `X-Magento-Vary` cookie. Until a request that does reach a
controller (the customer-data refresh, an add-to-cart, any form) rewrites that
cookie, a cached page can still show the old group's prices. Signing out and
in always settles it.

### When a price looks wrong

```
bin/magento spartrak:b2b:explain-price <customer id or email> <sku>
```

Walks the chain the storefront uses and marks the first broken link with
`!!`: account type and status → the group the account should be in → the group
it is in → whether that group is in the cached B2B group map → the product's
list and audience prices and type → what the group pays
(`Projector::figuresFor`) → the price index row for that group and website.
Exits non-zero when anything is wrong. `--flush-group-map` rebuilds the
cached map first, to tell a stale cache from wrong data. The map is also
dropped automatically whenever a tier or a customer group is saved or
deleted.

## Who is in a tier

Two ways in, and they do not fight.

**By hand** — B2B › Tier Assignments is the approved B2B customers with a
Tier column and one mass action. It is a grid rather than a bespoke
multi-select form because that is Magento's own answer to the same shape
(Customers › Assign a Customer Group) and it comes with filtering, search,
paging and *select all matching*: picking the fifty distributors in one
governorate is a filter and two clicks.

**Automatically** — each tier can carry a band on one shared metric, and a
nightly run sorts customers into it:

```
Stores › Configuration › Customers › B2B Accounts › Automatic Tier Qualification
    Measure customers by     total order value │ number of orders
    Look back                0 months = lifetime
    Orders that count        Complete (by default)
    Run schedule             0 3 * * *
```

A manual assignment always wins: the recalculation checks `is_manual` and
leaves those rows alone. Without that flag the first cron run after an admin
hand-picks a strategic account would quietly undo the decision, and the only
person who would notice is the customer whose discount vanished.

The run is a handful of set-based queries whatever the size of the shop — one
aggregate, one upsert per destination tier, one delete, then one UPDATE per
destination customer group. No per-customer load, no per-customer save.

It **refuses rather than guesses** in three cases: no automatic tiers, no
qualifying order states, no B2B groups. Each would produce a mathematically
valid result — everybody measures zero and is demoted out of every tier — and
that result is a shop silently losing all of its negotiated pricing
overnight. **Recalculate now** on the tier grid runs exactly the same
service, so an admin testing a new band sees what tonight will do.

## What a tier does not discount

The tier form's **Not discounted** fieldset takes categories (descendants
included) and SKUs. Those products keep the tier's *price list* and lose only
its extra percentage.

Exclusions live on the tier because an exclusion only means anything beside
the discount it cancels — "gold gets 20%, except on filters" is one decision,
and a separate screen would split it in two. It also avoids a scope that is
not a tier: *apply to every tier* sounds convenient until the model carries a
nullable `tier_id`, the unique key stops working (MySQL allows repeated
NULLs) and the SQL grows a branch.

A SKU that does not exist is **refused on save**, not ignored — otherwise an
admin would believe a product was excluded when it was not.

In the index this is a second pass: the same builder re-run with the discount
forced to zero, for the excluded rows only, and only for tiers that exclude
anything. At runtime it is one query per page of products, never one per
product.

## What is in the admin

| Where | What |
|---|---|
| B2B › Tiers | the tier grid, the add/edit form, **Recalculate now** |
| B2B › Tier Assignments | approved B2B customers, their tier, and the assign/remove mass action |
| Catalog › *(a product)* › **B2B Pricing** | the two business prices, in their own fieldset |
| Stores › Configuration › Customers › B2B Accounts | how automatic qualification measures customers |

ACL: `Spartrak_B2bPricing::tiers` and `::assignments`, separate from each
other and from `Spartrak_B2b::review`. Approving an application decides
*whether* somebody gets business prices; assigning a tier decides *who* gets
a discount; editing a tier decides what *every* member of it pays. A sales
manager can be trusted with the middle one long before the last.

## Installing

```
bin/magento setup:upgrade
bin/magento indexer:reindex catalog_product_price
bin/magento cache:flush
```

Verify afterwards:

0. Edit a product → a **B2B Pricing** fieldset holds the two B2B prices.
   Set a distributor price below the retail one, save, reindex, then compare
   the category listing, the product page and the cart while signed in as a
   distributor and as a retail shopper. Sorting by price must also change
   for the distributor — that is the half a render-time discount would miss.
1. B2B › Tiers loads and is empty.
2. Add a tier with code `gold`, both names, 20%, assignment **manual** →
   Customers › Customer Groups now shows `B2B Company-gold` and
   `B2B Distributor-gold`, and refuses to delete either.
3. Rename the code to `golden` → both groups are **renamed**, not replaced
   (same customer group ids).
4. Try a second automatic tier whose range overlaps an existing one → the
   save is refused and the message names the other tier.
5. Try a 17-character code → refused before anything is written.
6. B2B › Tier Assignments → pick an approved distributor, **Assign to
   tier → gold** → their customer group becomes `B2B Distributor-gold` and
   the Tier column shows it.
7. On the tier, exclude a category → reindex → a product in that branch is
   priced for the audience but without the extra percentage, while a product
   outside it keeps the full discount.
8. **Recalculate now** → the message says how many were measured, moved and
   left alone. Assign somebody by hand first and confirm the run reports
   them under "left alone".
9. Delete the tier → both groups disappear, and any member is back in
   `B2B Company` / `B2B Distributor` rather than the default retail group.

## Not here yet

* **The parity integration test** between the SQL and the PHP formula, and
  one for the recalculation against real orders. Both need a database, so
  neither can be written or run from this repository.
* **A customer rejected after being tiered keeps their membership row.**
  Their group drops to retail immediately (Spartrak_B2b's derivation), so
  they pay retail — but re-approving them silently restores the old tier.
  That is arguably the kinder behaviour; it is recorded here because it was
  a choice, not an oversight.
* **Per-customer negotiated prices** — one client, one price, outside the
  tier ladder. A different mechanism from tiers; it should be designed on
  its own rather than bolted onto this one.
