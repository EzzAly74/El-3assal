# Spartrak_B2bStorefront

The storefront side of business accounts: the **"انضم كموزع أو كشركة"** entry
points, the **join wizard** at `/business/join`, and the **application
received** page at `/business/join/received`.

Every rule lives in `Spartrak_B2b`: the statuses, the per-type requirements,
documents and terms, and the submit check. This module renders, routes and
calls it. Figma: desktop `1618:51416`, mobile `1650:62403`, readings in
`.claude/b2b-figma/01-join-wizard.md`; plan and decisions in
`.claude/b2b-storefront-plan.md`.

## Flow

```
guest:      نوع الحساب → بيانات الدخول → بيانات النشاط → المستندات → استلمنا طلبك
signed in:  نوع الحساب →                 بيانات النشاط → المستندات → استلمنا طلبك
```

* Step 2 creates the account through `Spartrak_CustomerAuth`'s `Registrar`
  (OTP remains the only way to create an account). The same save opens the
  business **draft**: `Controller\Account\CreatePost` extends the B2C sign-up
  controller and adds only the draft attributes.
* Step 3's business email becomes the **account email** when the account
  still has CustomerAuth's synthesized `phone-…@…invalid` address
  (`Model\AccountEmail`, same save as the details; an address another
  account owns is refused on the field). A real email is never replaced.
  `Setup\Patch\Data\AdoptBusinessEmails` applies it to existing accounts.
* A draft resumes at Step 3 or 4, whichever is still incomplete. That step is
  derived, never stored.
* Submit moves draft → **pending**; then the admin reviews (B2B ›
  Applications).

## My Account › حساب الأعمال (Phase 2)

`/business/account` is an account page (customer_account shell, rail item
"حساب الأعمال" from `layout/customer_account.xml`). One state at a time, from
`ViewModel\BusinessAccount`: not joined, draft, pending, pending again (after a
resubmission), rejected (the application edited in place, with the admin's
reasons and per-field / per-document notes), approved (with the cancel
section). حسابي carries the join card (`account/join-card.phtml`) for retail
and draft customers. Figma: desktop `1597:78295`, mobile `1650:62406`.

* The rejected form reuses the wizard's field and upload components; the slot
  is one shared template (`application/document-slot.phtml`) and the upload /
  request / error code one shared widget (`js/application-form.js`).
* Cancel (`account/cancel`) runs `Spartrak_B2b`'s `Cancellation`, then
  `Model\GroupChangeSync` moves the customer's own session and cart to the new
  group, and the next page opens the "اتلغى حساب الأعمال" dialog once.
* The approved page's quote tools plug into the `spartrak.b2b.account.tools`
  container (Phase 4).

## Endpoints (`frontName` business)

| | path | |
|---|---|---|
| GET | `join`, `join/received`, `account` | pages, not full-page cached (per customer) |
| POST | `account/createPost` | guest Step 2 |
| POST | `application/type`, `application/details`, `application/submit` | Steps 1 (signed in), 3, 4 |
| POST | `application/resubmit` | the rejected form's "أعد إرسال الطلب" |
| POST | `account/cancel` | "الغي حساب الأعمال" (approved only) |
| POST | `document/upload`, `document/remove` | document slots (draft or rejected) |
| GET | `document/view/id/<n>` | the owner's preview; 404 for anyone else |

POSTs are form-key protected (no `CsrfAwareActionInterface`). The response
envelope is CustomerAuth's, plus an `errors` map for multi-field failures.

## The header button and the HTTP context

`Plugin\ApplicationStateContext` adds `spartrak_b2b_submitted` to the HTTP
context, from customer-session flags (`Model\ApplicationState::hasJoined()`:
one lookup per session and per group change, none per request). It is set once
an application is in, or when the shopper is in any B2B customer group (base or
tier), so an account an admin moved into a business group without the wizard
does not see the button either. The cached header varies on it, so the Join
button is rendered server-side, with no JavaScript and no layout shift. The default `0` keeps guests and ordinary
shoppers on their existing cache entries.

## Session group after an approval

A customer's group lives in two places Magento only refreshes at sign-in: the
session, and the `X-Magento-Vary` cookie that picks their copy of a page out
of the full-page cache. Without help, an approved distributor kept seeing
retail prices until they signed out and in again.

Every group change (approval, tier assignment, recalculation, admin edit)
renews one token after it commits (`Spartrak_B2b`'s `MembershipVersion` /
`MembershipChange`). The browser keeps the token it was last served under in
the `spartrak_membership` cookie (`Model\MembershipCookie`). On the next page
view of a browser with an older token:

1. `Plugin\PageCache\RenderStaleMembership` renders the page instead of
   serving the copy cached for the old group;
2. `Plugin\SyncCustomerGroup` (sortOrder 5, before Magento's ContextPlugin)
   reads the customer once, moves the session to the new group and re-prices
   the cart (`Model\GroupChangeSync`);
3. `Plugin\RenewMembershipCookie` renews the token right after Magento writes
   the new vary cookie, and renews `private_content_version` so the mini cart
   reloads.

The page is cached under the new group, so the following view is a cache hit
again. Cost: one cache read per page view for browsers that carry a vary
cookie, nothing for other guests; after a change, one rendered page and one
customer read per browser. This relies on the built-in page cache (the one in
use). Behind Varnish, cache hits never reach PHP and would need the same check
in VCL.

## Front end

* Template `join/wizard.phtml` renders every step for both account types. The
  script `js/wizard.js` only switches steps and the root's `data-b2b-type`;
  the stylesheet shows that type's fields and requirement markers.
* Styles: `css/spartrak-b2b.css` in the Spartrak theme, enqueued only on these
  two pages. The header button and the popup link live in the theme's global
  components bundle.
* Icons: Figma exports, `web/images/icons/b2b-*.svg` (map:
  `.claude/b2b-figma/assets-map.md`).

## Deploy

`setup:upgrade` (new module, schema and patches), `setup:di:compile`, static
content for `en_US ar_EG`, cache flush, and `indexer:reindex customer_grid` for
the new grid columns.
