# B2B storefront — Figma inventories

Frame-by-frame readings of the B2B Figma (file `6FRlQfPIncVUvNiJLn2kbT`), made
2026-12-02 so that later sessions, or work on another machine, can continue
without re-reading the Figma file. Each file records the exact copy, the
fields, the states, the tokens and an asset catalogue with node ids.

These are **readings, not the source of truth.** Figma remains the SSOT
(`.claude/CLAUDE.md` §3). Re-open the node before implementing it, and export
every asset from Figma itself. The catalogues say which node to export; they
are not the assets.

| file | Figma section | frames |
|---|---|---|
| [01-join-wizard.md](01-join-wizard.md) | `1618:51416` desktop, `1650:62403` mobile, entry popups `1650:61248` / `1669:120169` | 42 |
| [02-account-and-prices.md](02-account-and-prices.md) | My Account `1597:78295` / `1650:62406`, prices `1605:113751` / `1650:62409` | 38 |
| [03-rfq-quotations.md](03-rfq-quotations.md) (+ [raw notes](03-rfq-quotations-raw-notes.md)) | Part 2 RFQ `1667:64100`, mobile `1672:130764` | 42 |

Links to the sections: `.claude/figma-b2b.md`. Backend handover:
`.claude/b2b-frontend-handover.md`.

## Business rules set by the client (2026-12-02), which override Figma

1. The registration-number fields (commercial register, tax card, authorization
   number) are configured in the admin per account type: which ones are shown,
   and which are required.
2. The Step 4 documents are configured in the admin per account type, including
   which are required.
3. The terms and conditions are managed in the admin.
4. "سياسة حساب الشركة" (the company account policy) is the same content as the
   terms and conditions, not a separate text.

So the field and document lists drawn in Figma are examples of the visual
treatment, not the contract.

## Decisions taken with the user (2026-12-02)

| question | decision |
|---|---|
| Step 2 creates the account, but Figma has no name fields there | Add **first name and last name to Step 2**, using the same Figma input component. A deliberate deviation from Figma: Magento requires a name, and the 2g "account created, locked" state stays as designed. |
| "اسم المسؤول" (contact person) in Step 3 | **Removed entirely.** The customer's first and last name from Step 2 is the contact person. `b2b_contact_person` stays as an admin-only attribute; the storefront never writes it (one name, stored once). |
| Digits | **English digits everywhere on display** (1, 2, 3 — not ١، ٢، ٣), including copy that Figma writes in Arabic-Indic, e.g. "2 لـ 4 أيام عمل", "+20", "5 ميجا". Input still accepts Arabic-Indic digits and stores them as ASCII (`Model\Form\Digits`). |
| Price display | **Follow Figma.** For B2B the business price is the base price; a tier strikes the business price, not the list price; a company without a tier sees no strike; the cart shows the "وفّرت" savings row. This reverses the backend's "list price struck for everybody" choice. |
| Phasing | 1. Join wizard, with fields, documents and terms managed in the admin. 2. My Account business section and the admin review changes. 3. Prices. 4. RFQ, as its own later phase. |
| Signup endpoint (handover §2) | Option **(b)**: a dedicated B2B controller that calls the same `Registrar`, so B2C signup carries no B2B branching. |

## Phone-field flag (user instruction, 2026-12-02)

Do **not** use the wizard's Figma flag: it is Indonesia (`549:8578`). The
wizard uses the same file as the login popup,
`web/images/icons/phone-country-flag.svg` in the Spartrak theme. One file
serves both places, so the day it is replaced, both update together.

Caveat recorded in `_login-modal.less`: that file is Figma's export of the
`Property = syria` variant (two green stars, not Egypt's gold eagle). The flag
set `549:8414` has no Egypt variant. Replacing that one SVG fixes the popup and
the wizard at the same time.
