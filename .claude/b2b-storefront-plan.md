# B2B storefront — implementation plan

Written 2026-12-02. Continues `.claude/b2b-frontend-handover.md`, which
documents the backend. Figma readings: `.claude/b2b-figma/`. Decisions and
client rules: `.claude/b2b-figma/README.md`.

| phase | scope | state |
|---|---|---|
| 1 | Join wizard: entry links, 4/3-step wizard, application received page, admin-managed fields, documents and terms | **code complete 2026-12-02; not yet deployed or verified on the server** (see "Phase 1 — verification" below) |
| 2 | My Account "حساب الأعمال": draft, pending, approved, rejected (edit in place), resubmit, cancel; admin per-field and per-document flags | **code complete 2026-12-02; not yet deployed or verified on the server** (see "Phase 2 — verification" below) |
| 3 | Prices per Figma: the business price as the base price, the tier strikes the business price, the cart savings row, the business default quantity | **code complete 2026-12-02; not yet deployed or verified on the server** (see "Phase 3" below) |
| 4 | RFQ (`Spartrak_Rfq`) — see `.claude/b2b-figma/03-rfq-quotations.md` and the module README | **code complete 2026-12-03; not yet deployed or verified on the server** (see "Phase 4" below) |

---

## Phase 1 architecture

### Module split

| module | owns |
|---|---|
| `Spartrak_B2b` (exists) | the domain: statuses incl. the new **draft**, the new attributes, **document types** (admin-managed), **document storage**, **form requirements** config, **terms** config, the `Application\Submitter` service, the admin document download. |
| `Spartrak_B2bStorefront` (new) | the storefront only: the `business/*` routes, thin JSON controllers, view models, templates, the header "Join" entry, the HTTP-context flag. It depends on `Spartrak_B2b` **and** `Spartrak_CustomerAuth`. |

Why split: `Spartrak_B2b`'s module.xml deliberately has no dependency on
CustomerAuth. The B2B signup *must* call `Registrar` (handover §2), and that
dependency belongs to the storefront layer, not the domain.

### Status lifecycle

```
(none) ──Step 2 / Step 1 signed-in──▶ draft ──submit──▶ pending ──admin──▶ approved | rejected
```

* `draft` is new. The derivation already sends any non-approved status to the
  retail group, so a draft customer keeps shopping at B2C prices.
* The admin **cannot** approve or reject a draft (`Reviewer` guard). A draft is
  an unfinished form, not an application.
* While in draft the account type may still change; the details and documents
  are re-validated against the type at submit.
* The resume step is **derived**, not stored: details incomplete → Step 3,
  otherwise → Step 4.

### Client rules → where they live (`.claude/b2b-figma/README.md`)

| rule | implementation |
|---|---|
| Registration numbers (commercial register, tax card, authorization number) are dynamic per type | Store config `spartrak_b2b/form/<field>_<type>` = hidden / optional / required. Website scope: a business rule, not a translation. Server-side validation reads the same config. |
| Documents are dynamic per type | DB entity `spartrak_b2b_document_type` (code, sort, per-type requirement hidden/optional/required, active) + `spartrak_b2b_document_type_label` (per-store label). Admin: **B2B › Application Documents**. Seeded with Figma's four. |
| Terms are dynamic; the company policy *is* the terms | Table `spartrak_b2b_terms` (one row per type, `content_en` / `content_ar`), edited at **B2B › Terms and Conditions** with a rich-text editor. Never CMS (user, 2026-12-02). Seeded from Figma's copy. The same text renders in Step 1's policy panel and Step 4's terms popup, filtered to an allow-list of tags. |

Fixed fields (not dynamic, per the client): company name, governorate,
address and business email are all required. **"اسم المسؤول" is removed**
(user, 2026-12-02): the account's first and last name, collected in Step 2,
is the contact person. Tax card: 9
digits. Arabic-Indic digits are normalised to ASCII server-side before any
check.

### New customer attributes (`adminhtml_customer` only — handover §4.1)

`b2b_authorization_number`, `b2b_governorate` (region id), `b2b_address`,
`b2b_business_email`, `b2b_submitted_at`, `b2b_terms_accepted_at`.
`b2b_business_phone` stays, unused by the form: the login mobile is the
business phone.

### Documents

* Table `spartrak_b2b_document`: document_id, customer_id (FK, cascade),
  type_code, original_name, file_path, mime_type, file_size, created_at.
* Files live under `var/spartrak_b2b/documents/<customer_id>/<random>.<ext>`,
  **never under `pub/`**. A customer can preview only their own files
  (`business/document/view`); the admin downloads through an ACL-checked
  controller (`Spartrak_B2b::applications`).
* Validation: an extension whitelist **and** the content-sniffed MIME (finfo),
  both of pdf/jpg/png; size ≤ config `spartrak_b2b/documents/max_size_mb`
  (default 5). The server is authoritative; the client checks only for speed.
* One current file per slot: uploading to a filled slot replaces it, and the
  old file is deleted.

### Storefront endpoints (`Spartrak_B2bStorefront`, frontName `business`)

| method | path | auth | does |
|---|---|---|---|
| GET | `business/join` | any | the wizard page; resumes a draft; redirects a pending/approved/rejected customer to the account page |
| GET | `business/join/received` | customer, pending | the "استلمنا طلبك" page, server-rendered from the record |
| POST | `business/account/createPost` | OTP token | guest Step 2: `Registrar::register()` with the B2B attributes (type + draft) applied in the same `createAccount()` save, then a session start |
| POST | `business/application/type` | customer | signed-in Step 1: set type, status → draft |
| POST | `business/application/details` | customer, draft | Step 3 |
| POST | `business/document/upload` | customer, draft | Step 4 slot upload |
| POST | `business/document/remove` | customer, draft | Step 4 slot remove |
| GET | `business/document/view` | customer, owner | preview |
| POST | `business/application/submit` | customer, draft | terms + completeness → pending |

All POSTs are form-key protected (no `CsrfAwareActionInterface`) and return
the CustomerAuth JSON envelope. OTP send/verify reuse
`phone-auth/otp/send|verify` with `purpose=signup`.

### Registrar change

`Registrar::register()` gains an optional `array $customAttributes`, applied to
the customer *before* `createAccount()`. That makes the account and its B2B
attributes one save, and lets `DeriveCustomerGroup` see the type on the first
save. Identity attributes (`phone_number`, `phone_verified_at`) cannot be
overridden through it. B2C signup passes nothing and is unchanged.

### Header "Join" entry: cache-safe visibility

Figma: visible to retail customers and guests, hidden once an application is
submitted. FPC varies by HTTP context, so the header can be rendered
server-side with no JS and no CLS:

* HTTP-context key `spartrak_b2b_applied` (default `0`, so guests and normal
  retail customers do not fragment the cache).
* It is set from a **customer-session** flag, so no DB read per request. The
  flag is written on `customer_login` (from the model the event already
  carries), on submit, and on account creation.
* Admin decisions only move pending → approved | rejected, which never flips
  the flag back, so the session copy cannot go stale in a way that matters.
  Phase 2's self-service cancel clears it in the customer's own session.

### Page performance

* The wizard page is `cacheable="false"`: per-customer state, a low-traffic
  form page, the same choice Magento makes for checkout. The header stays
  cached, because it is a separate request path.
* LCP = the step heading (text). No images on the page; the icons are small
  SVG masks/imgs with fixed dimensions. No new webfont.
* JS: one small widget for the wizard (no Knockout, no UI components). It is
  loaded only on `business/join`.
* CSS: one component file, `_b2b-join.less`, scoped under `.spartrak-b2b`.

### Assets

Export from Figma per the catalogue in `01-join-wizard.md` §7. Reuse a theme
icon **only** where it is the same Figma component (verify the node). The flag
is `phone-country-flag.svg` (user instruction).

---

## Phase 1: what changed from this plan while building

* **Terms are NOT CMS** (user, 2026-12-02): table `spartrak_b2b_terms`, with
  an admin editor at B2B › Terms and Conditions (content_en / content_ar). No
  Magento_Cms dependency.
* **"اسم المسؤول" removed** from Step 3; the Step 2 first and last name is the
  contact person.
* **English digits** on every display.
* **Phone flag** is the login popup's `phone-country-flag.svg`, not Figma's.
  Caveat: per `_login-modal.less` that file is Figma's `syria` variant.
* `otp/send` now answers a registered number with
  `PhoneAlreadyRegisteredException` (`field: phone`, `reason:
  phone_registered`), so the wizard can show the 2d sign-in box without
  matching on message text.
* `PostLoginDestinations` gained `business` (→ `business/join`) for that box.
* The notifier emails the application's business email first.

## Phase 1: verification

Done locally (PHP 8.3): php -l on everything; phpcs Magento2 at severity 7
with no errors (only the project's existing `final` value-object pattern is
flagged); phpstan level 6 with only known Magento false positives; lessc
compiles `spartrak-b2b.less` (4.4 KB gzipped) and `spartrak-components.less`;
the template minifier-safety scan is clean; new unit tests
(`DetailsValidatorTest`, `UploadValidatorTest`, 12 tests) plus all existing
B2b, B2bPricing, CustomerAuth and CustomerAccount suites pass.

**Not verifiable here** (no `bin/magento`, no database): setup:upgrade and the
schema/patches, DI compile, rendering, desktop/mobile/RTL visual comparison
against Figma, Lighthouse/LCP. Do these on the server after deploying:

1. Deploy (handover §8), then reindex `customer_grid`.
2. Admin: B2B › Application Documents lists 4 seeded documents; B2B › Terms
   and Conditions shows both texts; Config › B2B Accounts › Application Form.
3. As a guest: header button → wizard; company → Step 2 (send code; the log
   gateway's code is in var/log/spartrak_otp.log) → account created → Step 3
   errors (empty name, short tax card, bad email) → Step 4 uploads (try a
   .pdf that is really a PNG: refused) → terms popup → submit → received
   page; the header button is gone.
4. Leave at Step 3, sign in again: the wizard resumes at Step 3.
5. Admin customer page: the "B2B Application Documents" tab downloads each
   file; Approve/Reject are hidden for a draft.
6. Compare each step against Figma at 1440 and 440, in Arabic and English,
   and run Lighthouse on /business/join (LCP = the step heading).

---

## Phase 2 architecture (2026-12-02)

Figma: desktop `1597:78295`, mobile `1650:62406`; readings in
`.claude/b2b-figma/02-account-and-prices.md` Part A/B. The rejected frame
(`1598:81226`) was re-verified against Figma before building.

### States → what the page renders (`/business/account`, rail item "حساب الأعمال")

| customer | حسابي (`customer/account`) | حساب الأعمال |
|---|---|---|
| retail (no type) | upgrade card "عندك شركة أو محل قطع غيار؟" → wizard | empty state 140px illustration, "لسه معندكش حساب أعمال" |
| draft | upgrade card "طلب حساب الأعمال لسه مكتملش" / "كمّل الطلب" | pill "لسه مكتملش" + empty state "طلبك لسه مكتملش" |
| pending | nothing | pill "قيد المراجعة", warning band + 75px illustration, details table, documents, hotline note |
| pending after a resubmit | nothing | same, band "استلمنا التعديلات…", history line "سجل الطلب: …", section "بيانات الطلب (بعد التعديل)" |
| rejected | nothing | pill "محتاج تعديل", danger band + reasons box, **edit-in-place form** (details + document slots, type locked), "أعد إرسال الطلب" |
| approved | nothing | pill "حساب شركة/موزع", green band, RFQ container (Phase 4 fills it), details, documents (file-group variant), note, **cancel section** + confirm dialog |
| just cancelled | — | not-joined state with the 3b success dialog open (one-time session flag) |

"اسم المسؤول" is left out of the table and the form (client decision). The
table shows only the registration numbers configured as shown for the type.
Digits stay English. The "طلب عرض سعر" card and the "عروض الأسعار" rail item
belong to Phase 4: this phase leaves a named container for them, no dead link.

### Domain additions (`Spartrak_B2b`)

* `spartrak_b2b_application_event` — (customer, event, created_at); events
  `submitted`, `changes_requested`, `resubmitted`, `approved`. Drives the
  "سجل الطلب" line and the "pending again" variant. `Model\Application\History`.
* `spartrak_b2b_review_flag` — (customer, target field|document, code,
  message). Written by the admin's "request changes"; replaced on every
  rejection, cleared on resubmit, approval and cancel.
  `Model\Application\ReviewFlags`. A document flag stops applying once that
  slot holds a file uploaded **after** the flag (derived, not stored).
* The reasons box bullets = the existing rejection reason, one bullet per line.
* `Draft`: details/uploads/removal allowed in **draft or rejected**;
  `resubmit()` validates the posted details and the documents together and
  moves rejected → pending (no terms re-acceptance; type cannot change).
* `Model\Application\Cancellation`: approved only (Figma draws it only there).
  Dispatches `spartrak_b2b_account_cancel_before` (Phase 4: cancel open
  quotes), clears every B2B attribute, deletes documents, flags and history,
  then `spartrak_b2b_account_cancelled` (B2bPricing drops tier membership).
* Group: `GroupResolver` gains one rule — **no account type but sitting in a
  B2B-managed group → the store's default group**. That is how a cancelled
  (or admin-cleared) account returns to retail prices while
  `DeriveCustomerGroup` stays the only writer of the group.

### Admin

* **B2B › Applications → Review** (`spartrak_b2b/application/review`): the
  application read-only (fields + document downloads) and a "Request changes"
  form — reasons (one per line, required, emailed), an optional note per
  field and per uploaded document. Approve is on the same page. The customer
  page's Reject button opens this page for a submitted application; "Revoke"
  on an approved account keeps its reason prompt.

### Storefront (`Spartrak_B2bStorefront`)

* GET `business/account` (customer_account handle), POST
  `business/application/resubmit`, POST `business/account/cancel`.
* Rail link via the module's `customer_account.xml` (core SortLink, theme
  link template, modifier `business`). Upgrade card via
  `customer_account_index.xml` into the dashboard info block.
* `business/join` now redirects a submitted customer to `business/account`.
* JS: the upload/request/error code of `wizard.js` moves into a base widget
  (`js/application-form.js`); `wizard.js` and the new `js/business-account.js`
  extend it. One document-slot template is shared by both pages.
* CSS: the account-page states go in `spartrak-b2b.less`, which the account
  page also loads (the slot/field components are already there).

## Phase 2: what changed from this plan while building

* **Card name:** the حسابي card template is `account/join-card.phtml` (a file
  named `upgrade*` trips Magento's phpcs "obsolete upgrade script" sniff).
* **One illustration file** serves the rejected band (75px) and the cancel
  success dialog (120px): Figma uses the same artwork for both
  (`illustrations/b2b-task-management.svg`).
* **New design tokens** (Figma variables that had no project token yet):
  `--color-action-danger-hover` (#b43227, the danger pill label) and
  `--color-bg-brand` (#063196, the upgrade card's icon tile).
* **Cancel also re-prices the session:** `Model\GroupChangeSync` updates the
  customer session's group and re-totals the active cart, and
  `business/account/cancel` invalidates every private section. Without it the
  session and cart would keep business prices until the next login.
* **The pending page needs no script**; only rejected, approved and the
  one-time cancelled dialog mage-init `js/business-account.js`.
* **Revoke** (approved → rejected, customer page) keeps its reason prompt; the
  customer then sees the edit-in-place page with that reason as the bullets.
* The wizard's Step 4 slot markup moved to the shared
  `application/document-slot.phtml`, which adds the `is-flagged` state; the
  wizard JS moved its upload/request/error code into `js/application-form.js`.

## Phase 2: verification

Done locally (PHP 8.3): php -l on every file; phpcs Magento2 severity 7 clean
on the new code; phpstan level 6 shows only the known Magento false positives
(generated factories, magic methods, Phrase vs string); `node --check` on the
JS; lessc compiles `spartrak-b2b.less` (5.8 KB gzipped, was 4.4),
`spartrak-account.less`, `spartrak-components.less` and
`spartrak-foundations.less`; XML well-formed; template minifier scan clean.
Unit tests: new `ReviewFlagsTest`, `CancellationTest`, `DraftResubmitTest`
(built on the REAL customer data object, `Test/Unit/RealCustomer.php`) and
new GroupResolver/observer cases; B2b 52, B2bPricing 52 (31 known skips),
CustomerAuth 53, CustomerAccount 5 — all pass.

**Not verifiable here** (no `bin/magento`, no database). On the server:

1. Deploy (setup:upgrade creates `spartrak_b2b_application_event` and
   `spartrak_b2b_review_flag`; di:compile; static content `en_US ar_EG`).
2. Rail: "حساب الأعمال" appears after مفضلاتي on every account page, desktop
   and the mobile tab strip.
3. Retail customer: حسابي shows the join card; حساب الأعمال shows the
   not-joined empty state. Start the wizard and leave at Step 3: both show the
   draft copy and "كمّل الطلب" resumes at Step 3.
4. Submit → حساب الأعمال shows "قيد المراجعة", the date (English digits), the
   table and the documents ("عرض" opens the file).
5. Admin: B2B › Applications → Review: notes on one field and one document,
   reasons on two lines → Request changes. The email arrives.
6. Customer: red band with two bullets, the field shows the admin's note, the
   flagged document chip is red with "تغيير الملف". Replace that file: the
   chip turns normal. Resubmit with a bad tax card: errors inline; fix and
   resubmit → "استلمنا التعديلات…" with the history line.
7. Admin approves → green band, "حساب شركة" pill, cancel section.
8. Cancel → confirm dialog → page reloads on the not-joined state with the
   "اتلغى حساب الأعمال" dialog; the header join button is back; the cart and
   product prices are retail; the documents are gone from
   `var/spartrak_b2b/documents/<id>`; the tier membership row is gone.
9. Compare each state at 1440 and 440, Arabic and English, against Figma
   (desktop 1597:78295, mobile 1650:62406); Lighthouse on /business/account.

### Open points for the client/design

* The danger pill icon export draws a square box around the glyph (matches
  Figma's render; probably a colour override leaking onto the frame).
* Figma's mobile account frames have no account navigation; the existing
  mobile tab strip carries "حساب الأعمال". The header account menu and the
  mobile drawer (`ViewModel\AccountMenu`) do not list it — not in any frame.
* The review time "2 to 4 working days" is translatable copy, as in Phase 1,
  not admin config.
* The wizard's dialog backdrop uses blur 12px; Figma's OVerlay/Popup radius 12
  is CSS blur 6px, which the new account dialogs use. Worth aligning.

---

## Phase 3: prices per Figma (2026-12-02)

Figma: desktop 1605:113754 … 1606:117779, mobile 1669:121256 … 1616:140629;
readings in `.claude/b2b-figma/02-account-and-prices.md` Appendices 2–3.
Module: `Spartrak_B2bPricing` (README "How the storefront gets them" and
"What the storefront draws").

### The one change that carries most of it

The projection used to leave `price` = list price and put the business/tier
price in `special_price`, so every business account saw the list price
struck. Now `price` ← **reference** (the audience price when the product has
one below the list price, otherwise the list price) and `special_price` ←
the final price when lower. Magento's own regular/special/final prices, the
theme's badge arithmetic (regular vs final) and the cart line's original
price then give exactly the Figma states:

* company/distributor, no tier: one price, no strike, no badge (desktop 3, 4);
* company in a tier: business price struck, tier price, badge = tier %;
* retail and pending: unchanged.

The SQL index modifier writes the same reference into the original-price
column (`Calculator::reference()` is the PHP half).

### Also built

* `Model\Price\Projector`: the projection as a service, idempotent (keeps
  the catalogue values and always starts from them).
* `Observer\ProjectQuoteItemPrice` (`sales_quote_item_set_product`, every
  area, quote's group). **Fixes a pre-existing bug**: the cart re-totalled
  through REST (shipping estimator, checkout) had no projection, so business
  carts fell back to retail prices there.
* `Model\Quote\Total\Savings` (`spartrak_b2b_savings`, display-only) + the
  savings row in the cart and checkout summaries (`js/view/summary/
  savings.js`, the theme's existing `.spartrak-total--savings` markup).
  Spartrak_Checkout's subtotal mixin adds back every `*_savings` segment, so
  the subtotal reads before savings (shared with Phase 4's quote discount).
* Business quantity stepper on the product page, starting at the configured
  quantity (default 25): `ViewModel\BusinessQuantity`, the theme's
  `addtocart.phtml` branch, `js/qty-stepper.js`, `_pdp.less`. Icons:
  Figma Plus/Minus `d29ec` / `0dba6` → `b2b-stepper-plus-20.svg` /
  `b2b-stepper-minus-20.svg`.

### Decisions on Figma's conflicts (02-account-and-prices.md Part C)

1. **Distributor PDP, desktop vs mobile**: desktop wins (one price, no
   badge), the same rule as the company. Mobile 1669:122408's struck list
   price and "15%" do not match its own numbers (22%).
2. **Savings row placement and spelling**: the mobile version — under the
   subtotal, "وفرت" with the info icon, label secondary, amount green —
   because the theme already draws exactly that row for the cart-rule
   discount (`Magento_SalesRule/summary/discount.html`), and the business row
   reuses its markup. Desktop draws it between shipping and total with a
   green label and no icon.
3. **Quantity**: a starting value, admin config, not an enforced minimum.
4. **The Trends pill missing on the tier PDP** (desktop 5 only): treated as a
   designer edit; not built.
5. **Checkout summary**: Figma has no B2B checkout frame. The savings row is
   added there too, because the subtotal component is shared and the
   summary would not add up without it.
6. **Mobile cart line in a tier** stacks struck over price (column, gap 2);
   the existing cart line keeps its row. Not changed in this phase.

### Verification

Done locally: php -l; phpcs Magento2 severity 7 (no errors); phpstan level 6
(only known Magento PHPDoc false positives and pre-existing items in the
index modifier); `node --check`; lessc `spartrak-pdp.less` (6.6 KB gz);
XML well-formed. Unit tests: new `ProjectorTest` (real Product),
`SavingsTest` (real quote Item and Product), `BusinessQuantityTest`, new
`CalculatorTest` cases; B2bPricing 75 (31 known skips), B2b 52 — all pass.

**On the server** (after deploy and `indexer:reindex catalog_product_price`):

1. A product with list 896.25, special 849.99, company price 810.
   Retail: 896.25 struck, 849.99, "خصم 5%". Approved company: 810.00 alone,
   no badge, on the PDP, the category card and search.
2. Assign the company to a 10% tier: 810.00 struck, 729.00, "خصم 10%"; the
   category sorted by price uses 729.
3. PDP quantity: business → stepper at 25 (+/− step, can go below 25);
   retail → the dropdown at 1. Edit a cart line: its own quantity is kept.
4. Cart with three tiered lines: each line shows business struck + tier
   price; summary subtotal = sum of business prices, "وفرت -x", total =
   subtotal − x. Open the shipping estimator (REST re-total): prices stay
   business. Same rows in the checkout summary.
5. Untiered company cart: no strike, no وفرت row.
6. Cancel the business account (Phase 2): cart and product prices return to
   retail.
7. Compare at 1440 and 440 against the frames above; Lighthouse on a PDP
   (LCP is the gallery image; the stepper adds one ~0.5 KB script).



---

## Phase 4: RFQ (code complete 2026-12-03)

Module `app/code/Spartrak/Rfq` (frontName `rfq`, admin route `spartrak_rfq`).
Its README has the flow, the money rules, configuration and known limits.
The Figma inventory is `.claude/b2b-figma/03-rfq-quotations.md`; assets are
in the Phase 4 table of `.claude/b2b-figma/assets-map.md`.

### Decisions (kept from the handover)

* **Accept** adds the available, catalogue-matched lines to the cart with
  the quoted net price as the custom price. The lines are linked through
  `quote_item.spartrak_rfq_item_id` / `spartrak_rfq_request_id`, and the
  custom option `spartrak_rfq_item_id` stops them merging with normal lines.
* **«خصم عرض السعر Q-xxxx»** is the display-only total `spartrak_rfq_savings`
  (sort 160, totals_sort 16).
* Free shipping per quotation: a plugin on `FreeShippingInterface`. The
  Spartrak carrier now prices 0 when the request is free.
* Negotiation coupon: a SalesRule with a specific code, used once, every
  customer group, and an SKU action condition. `CustomerCouponGuard` limits
  it to the owner.
* Statuses: in_review → ready → accepted | declined; ready → negotiating
  (once) → ready | accepted | declined. `cancelled` comes from a business
  account cancel.
* The raw Figma hexes with no theme token (#178045, #107c41, #d92d20,
  #e8f5ee, #8c8c99, #fdefef, #effbf2, #898989) are named LESS variables at
  the top of `spartrak-rfq.less`. The green band uses the existing
  `--color-bg-success-wash`.
  - Promoting the rest to semantic tokens means editing
    `foundations/_semantic.less`. That file is shared, so it is left as a
    follow-up.

### Built in this phase

* **Admin**
  - The B2B › Quotations grid.
  - The edit page: a lines table with add-row JS, sales note, free shipping,
    PDF, «Save and send».
  - The better-price answer: coupon or keep the price.
  - Controllers: Index, Edit, Save, Answer, Download.
  - Four email templates.
* **Storefront**
  - Pages:
    - A0 card in `spartrak.b2b.account.tools`
    - rail link «عروض الأسعار» (`Block\Account\QuotesLink`, modifier `quotes`)
    - A1–A3 request form
    - B1 list
    - B2–B7 / D1–D5 quotation page
    - C1 cart alert (`Block\Cart\AcceptedAlert`, which also adds the CSS)
  - Shared pieces: the pager is the child block `Spartrak_Rfq::pager.phtml`;
    the one-time flags are `Model\Storefront\Flash`.
* **Shared savings row**
  - B2bPricing's `savings.js`/`.html` moved to Spartrak_Checkout as the
    generic `js/view/summary/savings` (options `segment`, `useSegmentTitle`).
  - Both rows use it.
* **Theme**
  - `web/css/spartrak-rfq.less`
  - the `&__link--quotes` icon rule in `source/components/_account.less`
  - new Figma exports:
    - `rfq-bag-20.svg` (bag-shopping-2, white, stroke 1.5; the header's
      `cart.svg` is stroke 1.25)
    - `rfq-file-excel-20.svg` (the B1 row size)
    - `rfq-chevron-left-18.svg` and `rfq-chevron-right-18.svg` (pager
      1669:115860 / 115870, the 6×10.5 glyphs)
    - `rfq-dot-10.svg` (the timeline dot; one geometry, coloured by mask)
* **i18n**: `en_US.csv` / `ar_EG.csv` (235 phrases, Figma copy).
* **Tests**: QuoteMath, Status, UploadValidator, Pager, Savings and
  CustomerCouponGuard, on real Magento models. 44 tests.
* **Code changes made during this phase**
  - UploadValidator now uses the driver-level sniffer
    `Filesystem\Driver\File\Mime`, as Spartrak_B2b does.
  - Status and Pill are no longer `final`.
  - A failed upload deletes the request through `RequestRepository::delete`.

### Verification (local only)

* `php -l`: clean.
* phpcs Magento2 severity 7: 0 errors. 13 warnings remain:
  - static helpers
  - `ob_start` in the admin row template
  - basename / pathinfo in Storage
* phpstan level 6: only Magento's usual false positives:
  - generated factories
  - Phrase passed as string
  - magic setters
  - `setActiveMenu`
* phpunit: 44/44.
* lessc: `spartrak-rfq.less` and `spartrak-account.less` compile.
* `node --check`: all four scripts pass.

**Not verified:** nothing has been run on a server. Still to do there:

* `setup:upgrade`, which creates the tables and the two quote_item columns.
* `setup:di:compile`.
* Static content deploy for en_US and ar_EG.
* Every frame checked against Figma at desktop, mobile and RTL.
* The full flow: submit, price, accept, cart totals, coupon, checkout with
  free shipping, and the emails.
* Lighthouse on `/rfq/quote/view`.

### Open questions for the client (from the Figma inventory)

* Should quantities above the quoted amount keep the discount? Figma C2 says
  yes, and the custom price does that.
* Coupon scope: quote lines only (built, through the SKU action condition)
  or the whole cart?
* Can a customer cancel a request in review? Can sales reject one outright?
  Do quotes expire? Nothing is designed, and nothing is built.
* D6's cart coupon block copy is not customized (Magento's standard copy).

---

## Fixes to Phases 1–3 (client feedback, 2026-12-03)

1. **Registration numbers managed in B2B › Application Fields** (its own
   admin screen, like Application Documents; the first attempt as Stores ›
   Configuration groups was rejected by the client as unusable and removed).
   Table `spartrak_b2b_application_field` (PK `code`: commercial_register,
   tax_card, authorization_number = رقم التفويض; label_en/ar,
   placeholder_en/ar, company_requirement, distributor_requirement,
   sort_order). Three fixed rows seeded by
   `Setup/Patch/Data/SeedApplicationFields` (carries over any default-scope
   `spartrak_b2b/form/*` config, then deletes it; the authorization number
   starts shown and optional for both types). Grid
   `spartrak_b2b_application_field_listing` (Edit only, no Add/Delete:
   each field is a customer attribute with its own format rule), form
   `spartrak_b2b_application_field_form`, controllers
   `Controller/Adminhtml/Applicationfield/{Index,Edit,Save}`, ACL
   `Spartrak_B2b::application_fields`, menu sortOrder 55.
   `FieldRequirements` reads the table once per request: requirement per
   account type, labels and placeholders shared by both types (as for the
   documents), order from sort_order (`fields()`), label falls back to the
   other language then the built-in name. Used by the wizard, the rejected
   edit form, Summary rows and the validator's messages.
   **Every mandatory field shows a red `*`** (client rule; overrides Figma
   1618:51607, which drew none on the numbers): CSS in `spartrak-b2b.less`
   now shows `*` for `[data-b2b-req-<type>="required"]`; company name,
   governorate, address and business email got `*` and placeholders.
   Tests: FieldRequirementsTextTest; DetailsValidatorTest and
   DraftResubmitTest use `Test/Unit/ApplicationFieldRows` for the table.
2. **Buttons losing their label on hover.** Cause: Porto's global
   `a:hover{color:#044776}` (0,1,1) beat `.spartrak-b2b__button--primary`
   (0,1,0) on link-buttons, so navy text sat on the navy hover fill. Also
   core's `button:focus,button:active{background:#e2e2e2}` turned clicked
   primary `<button>`s grey. `spartrak-b2b.less` now restates each variant's
   colours for hover/focus/active/visited (plus the account cancel and danger
   buttons).
3. **Real "Reject" on the admin review page.** New status
   `ApplicationStatus::DECLINED` ('declined', label "Rejected"); `REJECTED`
   is now labelled "Changes requested". `Reviewer::decline()` (required
   reason, clears review flags, history `declined`, event
   `spartrak_b2b_application_declined`, emails the reason with the existing
   `rejected_template`) behind `Controller/Adminhtml/Application/Decline`
   (ACL `Spartrak_B2b::review`), its own form on the review page.
   "Request changes" no longer has a reason box: at least one field/document
   note is required, and the notes are emailed with the new
   `changes_template` (`application_changes.html`). Storefront: a declined
   account shows a red band «طلب حساب الأعمال بتاعك اترفض» with the reason,
   read only, no illustration (Figma has no frame for it).
4. **Email logo.** The theme had no `Magento_Email/web/logo_email.png`, so
   it fell back to Porto's LUMA one. `Spartrak/spartrak/Magento_Email/web/logo_email.png`
   is now the header logo (`web/images/spartrak-logo.png`, 135×152). If a
   logo was ever uploaded in Content › Design › Configuration › Transactional
   Emails, that upload still wins and must be cleared there.

Verified locally: php -l, phpcs (no new errors), phpstan (only the known
Phrase false positives), B2b unit tests 58/58 (new: FieldRequirementsTextTest,
ReviewerDecisionTest), lessc, node --check. NOT verified on the server:
setup:upgrade, static deploy, the rendered pages and the emails.

5. **Join button in the mobile menu drawer** (client, 2026-12-03). Figma's
   mobile header and drawer (645:39265) have no join entry, so the drawer
   reuses the header Business Button unchanged (`header/join-button.phtml`
   with `modifier=drawer`, child `spartrak.b2b.drawer_join` of the theme's
   `spartrak.mobile_nav_drawer`, printed between the menu rows and the
   profile row). The drawer block is ttl-cached, so it opts in with
   `vary_by_b2b_application_state` and `Plugin\TopmenuApplicationStateCacheKey`
   adds the submitted-application flag to its cache key (two entries). CSS in
   `_mobile-drawer.less`. Test: TopmenuApplicationStateCacheKeyTest.
