# Spartrak_Payment

Dresses payment methods for the Spartrak checkout row (Figma `551:11313`).

## What it does not do

**It does not decide which payment methods exist.** That is Magento's answer and
only Magento's — the checkout renders whatever `paymentMethods()` gives it, in
whatever order **Stores → Configuration → Sales → Payment Methods** puts them.

Figma draws four rows. The store might have one, or seven, or a Paymob gateway
plus two offline methods. All of those have to work, so nothing here contains a
list of payment methods, and nothing here filters or re-orders them.

## The problem it solves

Figma's payment row has a title, a description and a cluster of brand logos.
Magento gives a payment method a title. The other two have to come from
somewhere, and that somewhere must be editable — a merchant enabling a new
method should not need a developer.

So:

| Thing | Owner |
|---|---|
| Which methods exist and their order | Magento payment configuration |
| A method's title | Magento payment configuration |
| Its description line and brand marks | **this module**, admin-managed |
| The row's border, padding, type ramp | the theme (`_checkout.less`) |

A method with **no** configuration here still renders — under its own Magento
title, with no marks. That fallback is the important part: it is what makes
enabling a method a configuration change rather than a code change.

## Configuration

**Stores → Configuration → Sales → Checkout → Spartrak Payment Rows**

One row per method you want to dress: pick the method, write the description,
choose the marks. There is deliberately **no sort order column** — Magento
already orders payment methods, and a second ordering that could disagree with
the first would be a bug with no way to tell which had won.

## How every method ends up in the same row

`Magento_Checkout/js/view/payment/default` is the component every payment
renderer extends — verified for `Paymob_Payment`'s renderer and for core's
offline methods. A single mixin on it assigns the Figma row template after
`_super()` runs, which is what beats a subclass's own `defaults.template`.

A method that genuinely needs its own layout (a card form drawn inline, a
saved-cards picker) sets `spartrakKeepTemplate: true` in its jsLayout config and
keeps whatever template it declared.

## The brand marks

`view/frontend/web/images/payment/` — third-party trademarks, exported from
Figma at their original colours, rendered through `<img>`.

**Never re-tint them and never render them through a CSS mask.** A mask reads
only the alpha channel and would flatten Visa, Meeza and Vodafone Cash to a
single colour, which is both wrong and a misuse of someone else's mark.

The rasters were downscaled to 88px on the shorter edge — twice the 44px tile
they render in — so they stay sharp at 2× DPR without shipping the 1400px
originals Figma exports. All ten together are about 64 KB.

Adding a brand is one file plus one line in `Model/BrandMarks.php`. The *set* is
code because a mark has to be the real artwork from the brand owner; the
*mapping* is configuration because that is what a merchant changes.

## When the money is due — `Payment Timing`

**Stores → Configuration → Sales → Checkout → Payment Timing → Paid on handover**

One multiselect, holding the methods whose money arrives when the customer
receives or collects the goods. Everything left out of it is treated as paid
before dispatch.

It exists because the fulfilment flow asks a question Magento does not answer.
`Spartrak_PickupLocation`'s consignment panel will not let a dispatcher record a
driver and vehicle until the payment has been accepted — right for a manual
InstaPay transfer, which a human approves and whose approval raises the invoice.
On a method paid at the handover there is no such moment and never will be: the
money arrives when the driver hands the parcel over, long after the gate. The
panel therefore sat on *Waiting for payment approval* for the life of the order,
and the only escape it offered was to invoice it — recording money the merchant
had not received, to unlock a form.

**Nothing in the codebase names a payment method.** There is no test for
`cashondelivery`, no constant, no class check: a store may take cash through
Magento's offline method, through an acquirer's COD product, or through
something nobody has written yet. The merchant names them, once, here.

**The empty default is deliberate.** An unconfigured store behaves exactly as it
did — every order waits for its payment record — so switching this on is a
decision somebody makes, not something that happens to them. Nothing ships on an
unrecorded payment by accident.

Read through `Model\PaymentTiming`. Its consumers today are
`Spartrak\PickupLocation`'s `Model\PaymentApproval` (the panel, and the
controller behind it) and `Observer\StampPackedOnPaymentApproval`, which stops
treating an invoice as "payment accepted, now pack" on an order where the
invoice means the journey has *finished*.

Like the presentation rows, it lives under **Checkout** rather than under each
method's own group, for the reason recorded at the top of `etc/adminhtml/system.xml`:
those groups are generated by the modules that own them, and a COD product
shipped by a future acquirer would have one no third party can add a field to.

## Relationship to `Paymob_Payment`

Paymob registers one gateway method (`paymob_payment`) and ships its own
Knockout template with an inline `<style>` block. The mixin re-templates it like
any other method, so it gets the Figma row and its description and logo become
admin configuration. Paymob's own component — its `placeOrder`, its redirect to
the hosted page — is untouched.

## Files worth reading first

| File | Why |
|---|---|
| `Model/PresentationCatalog.php` | The boundary between "which methods exist" and "how a row looks", and why this is config rather than an entity. |
| `view/frontend/web/js/view/payment/method-row-mixin.js` | Why the mixin is on the base renderer, and why it assigns in `initialize()`. |
| `Model/BrandMarks.php` | Why the marks live here, and why they are never masked. |
| `Model/PaymentTiming.php` | Why "when is the money due" is admin configuration rather than a method code in an `if`. |

## The order page reuses this module's marks

`ViewModel\OrderPaymentBrand` answers one question for
`Spartrak_CustomerAccount`'s order page: which 44px logo goes on the
`وسيلة الدفع` card (Figma `573:21506`). It reads `Model\PresentationCatalog` —
the same admin rows the checkout's payment row uses — so the two surfaces cannot
disagree about what a method looks like, and enabling a method with a new logo
stays a configuration change.

It returns the FIRST configured mark, not the list: the checkout's row
legitimately shows a strip (a card row carries Visa, Mastercard and Meeza
together), while the order card draws a single avatar. `null` when a method has
no mark, and the template then draws no ring rather than an empty one.

The card's TITLE and its line of explanation are deliberately not here. They come
from the payment method's own Magento info block, which
`.spartrak-order-panel__payment` already styles to Figma's metrics — and that
block is shared with the order confirmation email, so re-rendering the title from
here would have put the method's name on the page twice and forced a choice
between duplicating and suppressing the email's copy.
