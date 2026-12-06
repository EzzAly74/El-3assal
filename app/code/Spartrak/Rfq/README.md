# Spartrak_Rfq — «طلب عرض سعر» / «عروض الأسعار»

Requests for quotation for approved business accounts (Figma B2B Part 2:
A0–A3, B1–B7, C1–C2, D1–D6; inventory in
`.claude/b2b-figma/03-rfq-quotations.md`).

The customer uploads an Excel file with the parts they need. The sales team
prices it in the admin and sends a quotation. The customer accepts it (the
parts go to the cart at the quoted net prices), declines it, or asks once for
a better price. The sales team answers that with a one-customer coupon or by
keeping the price.

## Flow

| Step    | Who      | Where                                        | What happens                                                                                                                                             |
| ------- | -------- | -------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------- |
| A1–A3   | customer | `/rfq/request/create`                        | Excel (xlsx/xls, size from config) + optional note → request `in_review`, emails to the customer and the sales team, the one-time «تم إرسال طلبك» dialog |
| —       | sales    | B2B › Quotations › edit                      | lines (part number, SKU, description, qty, original price, discount %), sales note, free shipping, optional PDF → «Save and send» = `ready` + email      |
| —       | sales    | same, «Import parts from Excel»              | an uploaded .xlsx or the customer's own file → rows in the table, priced for the account (see below); nothing saved until «Save»                         |
| B1      | customer | `/rfq/quote` (account rail «عروض الأسعار»)   | paged list, pill per status                                                                                                                              |
| B3 / D1 | customer | `/rfq/quote/view/id/N`                       | table (scrolls sideways), summary, accept / ask for a better price (once) / decline                                                                      |
| D2 → D3 | customer | same                                         | `negotiating`, yellow band, timeline                                                                                                                     |
| —       | sales    | edit page, «Answer the better-price request» | coupon (percent + expiry) → D4, or keep the price → D5; back to `ready` + email                                                                          |
| D4·a    | customer | same                                         | «تطبيق» / «إزالة» preview the coupon on the quotation                                                                                                    |
| C1      | customer | accept → cart                                | available, catalogue-matched lines added at the net price; the cart alert once; the coupon set on the cart if applied                                    |
| B6 / B7 | customer | decline dialog                               | `declined`, optional reason                                                                                                                              |

A cancelled business account cancels its open requests
(`Observer\CancelOpenRequests` on `spartrak_b2b_account_cancel_before`).

## How the money works

- `Model\QuoteMath` is the only arithmetic. Net = original × (1 − discount%),
  line total = net × qty, and the coupon is a percentage of the total after
  the quotation discount. Figma's own numbers are in `Test/Unit/Model/QuoteMathTest`.
- **Accept**: `Model\Cart\QuoteToCart` adds each available line whose SKU
  matches a catalogue product. The line gets the net price as its custom
  price, plus `quote_item.spartrak_rfq_item_id` / `spartrak_rfq_request_id`
  and a custom option that keeps it from merging with the same product added
  normally. Removed lines drop their discount and the customer's own products
  are never discounted (Figma C2).
- **A quoted line's quantity is fixed** (`Model\Cart\QuotedLine`; client
  decision 2026-12-06, replacing Figma C2, which raised a quoted 8 to 10 at
  the quoted price). A quotation prices a quantity, so the cart line keeps
  `quote_item.spartrak_rfq_qty` and `Plugin\Quote\KeepQuotedQty` refuses any
  other quantity on `Quote\Item::setQty()` — the one method the cart page,
  mini cart, REST, GraphQL and the admin's order screen all end in — and any
  reconfiguration through `Quote::updateItem()`. The cart shows the quantity
  as fixed with a link to the quotation (`ViewModel\QuotedCartLine`, theme
  `Magento_Checkout/templates/cart/item/default.phtml`); the mini cart shows it
  as plain text (`Plugin\Checkout\QuotedMinicartLine`). A different quantity
  is a new quotation; the same product bought outside the quote is its own
  line at the customer's own price. `Setup\Patch\Data\LockQuotedCartLines`
  locked the quoted lines already in open carts, putting any changed quantity
  back to the quoted one.
  Magento's own stock and salability rules still apply. A part that cannot go
  in is reported to the customer with its reason (a cart warning, or the
  error when nothing fits) and is logged in `var/log/system.log`. «Save and
  send» refuses a quotation in which no priced part is linked to a catalogue
  product, because such a quotation could never be accepted.
- **«خصم عرض السعر Q-xxxx»** is `Model\Quote\Total\Savings`
  (`spartrak_rfq_savings`, sort 160). It is **display only**:
  Σ (base original price × qty − row total) over the quoted lines. The grand
  total is already right through the custom prices. The row is Spartrak_Checkout's
  generic `js/view/summary/savings` component (`segment`, `useSegmentTitle`).
  Spartrak_Checkout's subtotal mixin adds every `*_savings` segment back to
  the subtotal, so the subtotal reads as the sum of the struck prices.
- **Free shipping** per quotation: `Plugin\FreeShipping` on
  `FreeShippingInterface::isFreeShipping`. Spartrak_Shipping's carrier now
  prices every method at 0 when the request says free shipping, so cart-rule
  free shipping works there too.
- **The negotiation coupon** (`Model\Coupon\Issuer`): a SalesRule with a
  specific code, one use, every customer group, and an action condition on
  the quotation's SKUs. `Plugin\SalesRule\CustomerCouponGuard` limits it to
  the quotation's customer («لحسابك بس»).

## Importing parts from Excel

`Controller\Adminhtml\Request\Import` (ACL `::price`) → `Model\Admin\SheetImport`:

- Reads the first sheet of an .xlsx (Spartrak_DataTransfer's reader; .xls must
  be re-saved as .xlsx). The header row is found, not assumed: a quantity
  column plus a SKU or part-number column, Arabic or English; description
  optional; any price column in the sheet is ignored.
- Prices every part with **the requesting account's price list** — its
  company/distributor price, tier percentage and tier exclusions against the
  one list price — through Spartrak_B2bPricing's `GroupPriceList`, i.e. the
  same `Projector` rule the cart uses. One collection query per sheet.
- A line gets `original_price` = list price and the discount percentage from
  `QuoteMath::discountFor()`, which reproduces the account price to the
  piastre when Pricing recalculates on save (exact for any original up to
  10,000 per unit; above that the line carries a note).
- Unknown SKUs and unpriced products come in as *not available* with a note;
  bad quantities are skipped and listed. The admin reviews, edits and saves.

## Configuration

Stores › Configuration › Customers › B2B Accounts › Requests for Quotation
(`spartrak_b2b/rfq/*`):

- enabled
- maximum Excel size (MB; keep it within PHP's `upload_max_filesize`)
- quotations per page (4)
- quoted parts per page (6)
- coupon validity in days
- email sender, the sales-team address, and the four email templates

ACL: `Spartrak_Rfq::requests`, `::price`, `::negotiate`.

## Files

Uploads are stored under `var/spartrak_rfq/<request id>/` with random names.
Excel is checked by extension and by sniffed content (`Model\File\UploadValidator`).
The quotation PDF is uploaded by the sales team, not generated. The only file
that is parsed is a sheet the sales team imports (below). Downloads are ownership-checked (`Controller\File\Download`) or
ACL-checked in the admin.

## Front end

| File                                     | What it is                                                                                                                                                |
| ---------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Theme bundle `web/css/spartrak-rfq.less` | Loaded only on the RFQ pages, the approved «حساب الأعمال» page (A0 card), and the cart view that shows the C1 alert (`Block\Cart\AcceptedAlert` adds it). |
| `js/request-form.js`                     | Dropzone states.                                                                                                                                          |
| `js/quote-view.js`                       | The native `<dialog>`s.                                                                                                                                   |
| `js/dismiss.js`                          | The alert's X.                                                                                                                                            |

The scripts are plain DOM: no widgets, no Knockout.

Every form posts normally with the form key. LCP on every page is text. The
140px illustration is a lazy `<img>`, and the icons are CSS masks of the Figma
exports (`.claude/b2b-figma/assets-map.md`).

## Known limits

- Free shipping makes every method free, express included (core behaviour of
  the free-shipping flag).
- An issued coupon covers the customer groups that exist when it is issued; a
  group created later is not in it.
- The cart's own coupon block shows Magento's standard copy, not Figma D6's
  «كوبون فريق المبيعات اتطبق…».
- The coupon code is drawn in the system monospace: the theme ships no
  JetBrains Mono webfont, and one code does not justify the extra request.
- Not designed, so not built: a customer cancelling a request in review, the
  sales team rejecting a request outright, quotations expiring.
