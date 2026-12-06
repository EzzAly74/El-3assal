# B2B join wizard: Figma asset map

Exported 2026-12-02 from file `6FRlQfPIncVUvNiJLn2kbT` with the Figma MCP (`get_design_context` instance exports, plus `download_assets` on main components).
Raw downloads are in `.claude/b2b-figma/assets-staging/` (`*-inst.svg` = exported from the instance in the wizard frame; `*-main.svg` = main component).
Theme folder: `app/design/frontend/Spartrak/spartrak/web/images/icons/` (paths below are relative to it).

## How "reused" was decided

A Python script (`python -I`) parsed every staged SVG and every theme icon. It compared the viewBox and each `path d` / `rect` / `circle` geometry, with numbers rounded to 0.001. It also compared paint type (stroke or fill) and `stroke-width`, because both change the alpha shape of a CSS mask. Colour, ids, `style`, `preserveAspectRatio` and whitespace were ignored. Only an exact match counts as "reused". The script also reports a geometry match with a different stroke width, and the same shape at a different scale. Both of those are listed below as **not** identical.

Figma keeps `stroke-width` 1.5 when an icon is resized. So a stroked icon at 20 px is **not** a scaled 24 px icon. Each rendered size of a stroked icon is its own export. Two exceptions are scale-exact. CheckCircle is a filled shape. The back arrow's stroke is scaled with it: 1.8125/29 = 1.0875/17.4 = 0.0625. One file covers each of those at every size.

## Map

| # | Figma component | Node id (main / instance exported) | Rendered size(s) | Theme file | Status | Mask / img |
|---|---|---|---|---|---|---|
| 1 | Files/Documents, File (stepper "documents") | 488:22211 / 1618:51553 | 20 | `b2b-file-20.svg` (vb 0 0 20 20) | new export | mask-safe, single colour |
| 2 | Interface, Essential/document-text (stepper "business") | 488:52106 / 1618:51561 | 20 | `b2b-document-text-20.svg` (vb 20; uses a `<rect>`) | new export | mask-safe |
| 3 | User/User,Profile (stepper "login") | 486:1605 (remote) / 1618:51569 | 20 | `b2b-user-profile-20.svg` (vb 20) | new export | mask-safe |
| 4 | Store, Square (stepper + company card) | 488:32664 / 1618:51577 (20), I1618:51600;1584:44288 (24) | 20 (stepper, M card), 24 (D card) | `b2b-store-20.svg`, `b2b-store-24.svg` | new export ×2 (stroke 1.5 at both sizes) | mask-safe |
| 5 | Warehouse, Delivery (distributor card) | 488:30847 / I1618:53029;1681:104811 (20), I1618:51599;1584:44304 (24) | 20 M, 24 D | `b2b-warehouse-20.svg`, `b2b-warehouse-24.svg` | new export ×2 | mask-safe geometry. **Note:** the D 24 export has mixed stroke colours (one path #1A144F, five #063196), which looks like a missed override. A mask renders it in one colour. |
| 6 | CheckCircle (completed step, verified, done hero) | 488:28541 / 1618:52132 (20); also 1618:54464 (16), 1650:61223 (64), 1650:61220 (80) | 16, 20, 64, 80 | `b2b-check-circle.svg` (vb 20, fill-only) | new export. The 16/64/80 exports are exact uniform scales of it, so one file serves every size. | mask-safe. The check is a hole in the fill, so it masks correctly. |
| 7 | tabler-icon-chevron-up (policy accordion) | 488:28497 / 1669:117637 | 20 | `chevron-up-20.svg` | **reused (identical paths)**; stroke 1.5 | mask-safe |
| 8 | Headphones, Customer, support | 488:36924 / 1618:51605 | 18 | `b2b-headphones-18.svg` (vb 18) | new export | mask-safe |
| 9 | Arrow in Primary Button (Next) | 102:6619 (remote) / I1618:51602;734:21519 | 20 | `b2b-arrow-next-20.svg` (vb 20, stroke 1.5) | new export. Not the same as theme `arrow-next.svg` (16 px, stroke 1.25). | mask-safe. **The raw asset points right. Figma mirrors the instance horizontally (`rotate(180) scaleY(-1)`), so in the RTL button it points left.** |
| 10 | Stepper back arrow (frame `Arrow`, not a component) | 1618:51583 (D), 1618:52982 (M) | 29 D, 17.4 M | `b2b-stepper-back-arrow.svg` (vb 29, stroke 1.8125) | new export. The M export (`stepper-back-arrow-mobile.svg`, vb 17.4, stroke 1.0875) is an exact 0.6× scale of it, so one file covers both. | mask-safe. Points right, no mirror in Figma. |
| 11 | Eye (password toggle) | 486:1611 (remote) / I1618:53687;734:23633 | 20 | `password-eye.svg` | **reused (identical paths)**. The theme copy adds `fill-rule="evenodd"` to a stroke-only path, which changes nothing. | mask-safe |
| 12 | error-warning-line (OTP hint) | 486:3369 (remote) / I1618:53685;734:23792 | 16 | `error-warning-line.svg` | **reused (identical paths)** | mask-safe (fill) |
| 13 | Warning (field error) | 486:3374 (remote) / I1618:53880;734:24185 | 16 | `b2b-warning-16.svg` (vb 16, stroke 1.25) | new export | mask-safe |
| 14 | tabler-icon-chevron-down (governorate select) | 102:6059 (remote) / I1618:51793;734:24563 | 16 | `b2b-chevron-down-16.svg` (stroke 1.25) | new export. Theme `chevron-down-16.svg` has the same path but stroke **1.5**, so it is not identical. | mask-safe |
| 15 | X / CLose (remove uploaded file) | 488:52253 / layer "Remove" 1580:35081 in Upload Field | 20 | `b2b-close-20.svg` (stroke 1.5) | new export. Theme `close.svg` has the same path but stroke **1.25**, so it is not identical. | mask-safe |
| 16 | Files/Documents, File, Pdf | 488:22016 / 1580:35088 | 24 | `b2b-file-pdf-24.svg` | new export | mask-safe |
| 17 | Arrow, Download, Save, Upload | 488:18505 / 1580:35039 (24), 1586:70131 (18) | 24 (dropzone tile), 18 (choose-file) | `b2b-upload-arrow-24.svg`, `b2b-upload-arrow-18.svg` | new export ×2 | mask-safe. The arrow points **down** in Figma. |
| 18 | Interface, Essential/camera (M "صوّر المستند") | 488:28490 / 1580:35049 | 18 (export vb 18.0075 because the group is inset −0.02%) | `b2b-camera-18.svg` | new export, kept as exported | mask-safe |
| 19 | Arrow, Repeat, Rotate (retry) | 488:18467 / 1580:35105 | 16 | `b2b-rotate-retry-16.svg` | new export | mask-safe |
| 20 | Files/Documents, File, Warning | 488:21935 / 1580:35117 | 24 | `b2b-file-warning-24.svg` | new export | mask-safe (single colour #D54033) |
| 21 | Checkbox checked → `check` | 549:5249 → 549:3690 / 549:5250 | 12 (inset 20% of 20) | `check-12.svg` | **reused (identical paths)** | mask-safe |
| 22 | Mail, Email, Letter, Timer, Clock (pending pill) | 488:18881 / I1650:61226;734:30643 | 12 | `b2b-timer-clock-12.svg` (vb 12; strokes 1 and 0.75) | new export | mask-safe geometry. **Note:** the export has mixed colours (four paths #976600, one #1A144F). A mask renders it in one colour. Confirm with design whether the pill icon is meant to be a single colour. |
| 23 | Briefcase, header Business Button | 488:48477 / 1618:52064 (= 1597:79161 in 02 doc, `7489a.svg`) | 16 in a 28 circle | `b2b-briefcase-16.svg` | new export | mask-safe |
| 24 | Briefcase, Join Link (entry modals) | 488:48477 / 1580:35191 (Join Link component 1580:35189) | 20 | `b2b-briefcase-20.svg` | new export (stroke 1.5, so it is not a scale of the 16 px file) | mask-safe |
| 25 | Google "Logos" (frame, not a component) | 1650:61734 | 20 | `google.svg` | **reused (identical paths and fills)**. Only `style`/`preserveAspectRatio` differ. | **multicolour, so use `<img>`, not a mask** |

## Not exported / notes

- **BLOCKED / REQUIRES FIGMA ASSET: Egypt flag.** This carries over from 01-join-wizard.md §7. The phone field uses Indonesia/Syria flags, and the Flag set 549:8414 has no Egypt variant. Nothing was exported and nothing was substituted.
- The X/Close main component (488:52253) exports as two separate line SVGs (`_x-close-part1/2.svg`, 13.5 px). The single-file icon is the "Remove" instance export at 20 px, which has the same proportions (lines 5→15 in 20 = 6→18 in 24).
- The check main-component `download_assets` export (`check-12-main.svg`, 18×13, stroke 2) is a raw vector bounding-box render. It is not what the checkbox shows. The 12 px instance export was used, and it matches `check-12.svg`.
- The theme icons `checkmark-circle-16.svg` (outline circle plus check) and `arrow-next.svg` (16 px, stroke 1.25) are **different** assets from CheckCircle and the Next arrow. Do not use them for the wizard.
- Radio dot, stepper tiles and lines, and dividers are CSS shapes, not assets (01-join-wizard.md §7).
- Nothing else is blocked. Every listed component was exported from the Figma file itself.

## Phase 2 (My Account) assets

Exported 2026-12-02 from file `6FRlQfPIncVUvNiJLn2kbT` with the Figma MCP (`get_design_context` on each instance, then the asset URL downloaded with curl). Desktop frames: pending 1598:80271, approved 1598:80674 / 1680:86677, rejected 1598:81094, not-joined 1597:79847, retail upgrade 1597:79094, cancel success 1605:111295.
Raw downloads were staged outside the repo (session scratchpad), not in `assets-staging/`. Files were copied unchanged; none had an XML comment to strip.
"Reused" uses the same script rule as Phase 1: viewBox + every shape's geometry (rounded to 0.001) + paint type + `stroke-width` must match. Colour, ids, `style` are ignored. Icons are in `web/images/icons/`, illustrations in `web/images/illustrations/` (no existing illustration matched any export).

| # | Figma component | Node id (instance exported) | Rendered size | Theme file | Status | Mask / img | Intrinsic size |
|---|---|---|---|---|---|---|---|
| P2-1 | Briefcase, account sidebar "حساب الأعمال" | 1597:79354 (inactive, #6D6C79), 1597:80034 (active, #1A144F); also 1598:81335 | 20 | `b2b-briefcase-20.svg` | **reused (identical paths, stroke 1.5)**. Both states are the same geometry; only colour changes. | mask | 20×20 |
| P2-2 | Briefcase, "حساب شركة" status pill | I1680:86683;734:30697 | 12 | `b2b-briefcase-12.svg` | new export (stroke **1**, not 1.5) | mask (export colour #3427AC Primary/700) | 12×12 |
| P2-3 | Briefcase, white, in 56 px upgrade-card tile | 1597:79471 | 28 | `b2b-briefcase-28.svg` | new export (stroke 1.5) | mask (export colour white) | 28×28 |
| P2-4 | Files/file-blank-checklist, danger pill "محتاج تعديل" | I1598:81230;734:30700 (group 488:22883) | 12 (export is inset −4.17%, so 13) | `b2b-file-checklist-12.svg` | new export, kept as exported | mask-safe geometry. **See notes: it draws a stroked 12×12 square box, and has mixed colours.** | 13×13 (vb 0 0 13 13) |
| P2-5 | Mail, Email, Letter, Timer, Clock, warning pill "قيد المراجعة" | I1598:80555;734:30643 | 12 | `b2b-timer-clock-12.svg` | **reused (identical paths and stroke widths 1 / 0.75)**. Same mixed colours as Phase 1 #22. | mask | 12×12 |
| P2-6 | Status illustration, pending | 1601:81616 | 75 | `illustrations/b2b-status-pending.svg` | new export (141 KB, 149 fill shapes) | **img** (multicolour: #063196, #1A144F, #FCE5E3, #FFD900) | 75×75 |
| P2-7 | Status illustration, rejected | 1601:81766 | 75 | `illustrations/b2b-task-management.svg` (shared with P2-9) | new export (84 KB, 77 fill shapes). **Same artwork as P2-9** at 0.3125× (only ±0.001 rounding differs). | **img** (multicolour, same 4 colours) | 75×75 |
| P2-8 | Hand gestures _ teamwork, team, hands, watch, working together (not-joined empty state) | 1597:80130 | 140 | `illustrations/b2b-not-joined.svg` | new export (97 KB, 122 fill shapes) | **img** (multicolour, same 4 colours) | 140×140 |
| P2-9 | Task management _ website, browser, window, checkmark, checklist, list (cancel-success modal) | 1605:113657 (component 549:16211) | 120 | `illustrations/b2b-task-management.svg` (shared with P2-7) | same artwork as P2-7, so ONE file serves both (decided 2026-12-02, saves 84 KB). Exports at the main component's native 240 size; fill-only, so it scales exactly to 120. | **img** (multicolour, same 4 colours) | 240×240 |
| P2-10 | Files/documents-file-text.2, 40 px document tile | 1598:80635 | 20 (export inset −0.02% → 20.0083) | `b2b-file-text-20.svg` | new export. Different drawing from `b2b-document-text-20.svg` and `b2b-file-20.svg`. Uses a `<rect rx=3>`. | mask (export colour #063196) | 20.0083×20.0083 |
| P2-11 | Headphones, Customer, support, note row | 1598:80659 | 16 | `b2b-headphones-16.svg` | new export. Same geometry as `b2b-headphones-18.svg` scaled ×0.889, but stroke stays 1.5, so not identical. Not the same drawing as `account-support.svg`. | mask (#6D6C79) | 16×16 |
| P2-12 | Dot wrap, reason bullet | 1601:81846 (ellipse 1601:81847) | 6 | `b2b-dot-6.svg` | new export. **It is only a filled circle r=3 (#555463) inside a 6×6 clip-path.** | mask or a CSS circle | 6×6 |
| P2-13a | Warning (field error, rejected form) | I1604:87511;734:24185 | 16 | `b2b-warning-16.svg` | **reused (identical, stroke 1.25)** | mask | 16×16 |
| P2-13b | tabler-icon-chevron-down (governorate select) | I1604:87514;734:24563 | 16 | `b2b-chevron-down-16.svg` | **reused (identical, stroke 1.25)**. Theme `chevron-down-16.svg` is still the 1.5 stroke, so do not use it. | mask | 16×16 |
| P2-13c | Remove X (uploaded file chip) | I1604:87523;1580:35081 | 20 | `b2b-close-20.svg` | **reused (identical, stroke 1.5)** | mask | 20×20 |
| P2-13d | Files/Documents, File, Pdf | I1604:87523;1580:35088 | 24 | `b2b-file-pdf-24.svg` | **reused (identical)** | mask | 24×24 |
| P2-13e | Arrow, Repeat, Rotate ("تغيير الملف") | I1604:87524;1580:35105, I1604:87525;1580:35105 | 16 | `b2b-rotate-retry-16.svg` | **reused (identical)** | mask | 16×16 |
| P2-13f | Files/Documents, File, Warning | I1604:87524;1580:35117, I1604:87525;1580:35117 | 24 | `b2b-file-warning-24.svg` | **reused (identical)** | mask (#D54033) | 24×24 |
| P2-14 | pen-edit.2, "تعديل" button | 1597:79229 (group 1597:79230, inset −0.02%) | 16 (→ 16.0067) | `b2b-pen-edit-16.svg` | new export. Theme `pen-edit.svg` has the same stroke 0.833 and shape, but every coordinate is offset by up to +0.0009, so it fails the exact-match rule. The difference cannot be seen. | mask (#0C0A20) | 16.0067×16.0067 |

### Phase 2 notes

- **One file for P2-7 and P2-9.** The rejected-status 75px illustration and the cancel-success 120px one are the same Figma artwork (component 549:16211), so only `illustrations/b2b-task-management.svg` ships; `b2b-status-rejected.svg` and `b2b-cancelled.svg` were removed.
- **The danger pill icon (`b2b-file-checklist-12.svg`) draws a square outline.** Its first path is a 12px box stroked in the pill colour; a 4x Figma render of the pill shows the same box, so the export matches Figma. Confirm with design that the box is intended.

- **File-checklist 12 draws a box.** The export's first path is `M0.5 0.5H12.5V12.5H0.5V0.5Z` with stroke #B22E23. That is a 12×12 square outline around the file glyph, and it is the reason for the 13 px viewBox. The 4× Figma render of the pill (1598:81230) shows the square too, so the file is exactly what Figma draws. It looks like the pill's colour override also hit the icon's invisible bounding rectangle. Ask design to confirm before shipping.
- **Mixed colours, same pattern as Phase 1:** file-checklist 12 has 5 paths #B22E23 and 2 paths #1A144F (the top checklist row). The clock 12 is unchanged from Phase 1 (four #976600, one #1A144F). A mask renders each in one colour.
- Rejected 75 (P2-7) and cancelled 240 (P2-9) are the same fill-only illustration. One file could serve both with `<img width/height>`. Both were delivered as requested.
- The briefcase uses two stroke widths: 1 at 12 px (pill) and 1.5 at 16, 20 and 28 px. Each size is its own file.
- No instance in Phase 2 is mirrored or rotated: none of the exports or instance styles has a transform.
- Nothing is blocked.

## Phase 3 (prices)

| Figma | node | file | notes |
|---|---|---|---|
| Plus (stepper, 20) | component 488:37827 in 1605:115767 | `web/images/icons/b2b-stepper-plus-20.svg` | export `d29ec`, stroke #063196; used at 14px on mobile |
| Minus (stepper, 20) | component 488:37789 in 1605:115767 | `web/images/icons/b2b-stepper-minus-20.svg` | export `0dba6`, fill #1A144F |
| Savings info "i" | 1616:140384 | existing `savings-info.svg` | already in the theme (cart-rule savings row) |
| Strike lines | many | — | CSS `<s>` / existing old-price styles, as Part C.7 recommends |


## Phase 4 (RFQ)

Exports come from the exact asset URL `get_design_context` returns for each instance (not the whole-node render, which carries the canvas background). Files live in `web/images/icons/` unless noted. Mask-safe = one colour, no fill+stroke mix, so it can go through `.spartrak-icon()` (CSS mask); mixed or baked-fill assets must be `<img>` or `background-image`.

| Figma layer | node | file | size | colours | notes |
|---|---|---|---|---|---|
| Files/documents-file-excel.1 (A0 quick link) | 1667:64257 | `rfq-file-excel.svg` | 22.0092×22.0092 | stroke #063196 | new. Mask-safe. Frame is 22px, glyph has inset -0.02%. |
| Excel icon, large green | 1668:111720 | `rfq-excel-48.svg` | 48×48 | stroke #107C41 | new. Mask-safe. |
| Excel icon, default | 1668:111764 | `rfq-excel-34.svg` | 34×34 | stroke #1A144F | new. Mask-safe. |
| Excel icon, success | 1668:111817 | `rfq-excel-34-success.svg` | 34×34 | stroke #107C41 | new. Mask-safe. Same paths as default; only the colour differs. |
| Excel icon, error | 1668:111870 | `rfq-excel-34-error.svg` | 34×34 | stroke #D92D20 | new. Mask-safe. |
| error-warning-line | 1668:111867 | `rfq-error-warning-16.svg` | 16×16 | fill #D92D20 | new. Existing `error-warning-line.svg` has the same glyph (coordinates rounded) but a baked #6D6C79 fill; as a mask it could be tinted red instead. Mask-safe. |
| CheckCircle (A3 popup) | 1669:112694 | `rfq-check-circle-80.svg` | 80×80 | fill #049228 (clip rect white) | new. Mask-safe. Existing `b2b-check-circle.svg` is a 20px white-fill variant, not the same asset. |
| Illustration "Files and Folders" | 1680:100096 (main 549:12334) | `illustrations/rfq-files-folders.svg` | 240×240 native, shown 140 | multi-colour fills | new, 141 KB. Use `<img width=140 height=140>`. Not mask-safe. |
| Arrow back, variant A | 1668:112064 | reused `b2b-stepper-back-arrow.svg` | 29×29 | stroke #1A144F | reused. Same glyph and colour; coordinates differ by up to 0.0005 (Figma export rounding). |
| Arrow back, variant B | 1667:66421 | reused `b2b-stepper-back-arrow.svg` | 29×29 | stroke #1A144F | reused. A and B differ from each other only by the same 0.0005 rounding. No `rfq-back-arrow.svg` created. |
| invoice-accounting-checkmark (sidebar «عروض الأسعار») | 1680:86661 | `rfq-quotes-20.svg` | 20.0083×20.0083 | stroke #063196 (1 path) + #1A144F (4 paths) | new. Sidebar icons are CSS masks (`_account.less`), so this one file serves active and inactive states. The mask paints one colour; the two baked colours are lost. |
| Alert Info | I1667:66814;734:30594 | `rfq-info-20.svg` | 20×20 | fill white | new. Sits on a #0C0A20 circle (36px high, p12). Mask-safe. Differs from `savings-info.svg`. |
| X / CLose | I1667:66814;734:30598 | `rfq-close-16.svg` | 16×16 | stroke #898989, width 1.25 | new. Geometry differs from `close.svg` (20px, #9E9DA6) and `b2b-close-20.svg`. Mask-safe. The sales-note instance has `showCloseIcon=false`, so it only appears in alerts that do show it. |
| Price, Tag, Refresh | I1680:103188;734:21553 | `rfq-price-refresh-20.svg` | 20×20 | stroke #0C0A20 | new. **The instance is rotated 180° and flipped on Y (a net horizontal mirror); the file is the unflipped master.** CSS must apply `transform: scaleX(-1)`. Mask-safe. |
| Ticket shape, unapplied | 1681:104785 | `rfq-ticket.svg` | 328×74 | fill #F9F9F9, stroke #E4E3E5 (width 2, masked) | new. Notch at x 112–128. Not mask-safe: use as `<img>`/background (or build the shape with CSS). |
| Ticket shape, applied | 1681:104789 | `rfq-ticket-applied.svg` | 328×74 | fill #F9F9F9, stroke #E4E3E5 | new. Same shape with the notch at x 98–114. Not mask-safe. |
| Perforation, unapplied and applied | 1681:104695, 1681:104717 | `rfq-perforation.svg` | 16×72 | stroke #E4E3E5, width 1.5 | new. The applied export is byte-identical, so only one file ships and the applied card places it at its own x. Mask-safe. |
| Coupon icon | 1681:104703 | `rfq-coupon-24.svg` | 24×24 | stroke #0C0A20 | new. Mask-safe. |
| Check icon (green) | 1681:104779 | `rfq-check-24.svg` | 24×24 | fill #049228 (clip rect white) | new. Mask-safe. |
| Sale, Discount, Promotion | 1680:103931 | reused `promo-discount.svg` | 17.9183×17.9183 | stroke #1A144F | reused. Path data is identical; the layer is 20px with an 8.33% inset, so the glyph box is 17.9183px. Used by the checkout coupon block. |
