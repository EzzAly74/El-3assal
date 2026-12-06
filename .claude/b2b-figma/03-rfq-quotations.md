# B2B Part 2 — RFQ «طلب عرض سعر» — Figma inventory

File `6FRlQfPIncVUvNiJLn2kbT`. Read 2026-12-02. Read-only; no project files were edited.

Raw per-frame working notes are in `03-rfq-quotations-raw-notes.md` beside this file.

## 0. Coverage and important findings

| Section | Section node | Frames read |
|---|---|---|
| A · Send an RFQ (desktop) | 1667:64103 | A0 1667:64106, A1 1667:109804, A2 1667:110295, A2·e 1667:110770, A3 1667:111245 |
| B · Follow the quotation (desktop) | 1667:65935 | B1 1667:65938, B1·e 1667:67549, B2 1667:66286, B3 1667:66620, B5 1669:113086, B5·n 1669:115909, B6 1669:116322, B6·f 1669:116744, B7 1669:115220, B7·n 1669:117221 |
| C · Cart from the quote (desktop) | 1669:116319 | C1 1667:83787, C2 1667:84563 |
| D · Negotiation, one round (desktop) | 1680:101178 | D1 1680:101181, D2 1680:101525, D3 1680:101879, D4 1680:102223, D4·a 1680:104043, D5 1680:102567, D6 1680:103377 |
| A · Mobile | 1669:122984 | A0 1669:123640, A1 1669:124014, A2 1669:124365, A2·e 1669:124716, A3 1669:125067 |
| B · Mobile | 1669:122987 | B1 1669:125349, B1·e 1669:125825, B2 1669:126186, B3 1669:126488, B5 1669:126947, B5·n 1669:127394, B6 1669:128725, B6·f 1669:128949, B7 1669:127830, B7·n 1669:128279 |
| C · Mobile | 1669:122990 | C1 1669:129669, C2 1669:130222 |

**Annotations and business rules.** The "Header · RFQ" frames (1667:64104, 1667:65936, 1669:116320, 1680:101179, and the mobile ones 1669:122985, 1669:122988, 1669:122991) contain only a section title:
- "A · Send an RFQ"
- "B · Follow the quotation"
- "C · Cart from the quote"
- "D · Negotiation (one round)"
- the same titles with "· Mobile" appended

Each is DM Sans Medium 160px, white, on `bg/brand` #063196. **None of the sections contains a note or annotation text layer.** Every business rule below is taken from the UI copy, the frame names, the visible states and the arithmetic, not from written notes.

**Gaps:**
- There is **no B4 frame**. The numbering jumps from B3 to B5.
- There is **no mobile design for Part D (negotiation)**.
- There is **no mobile frame for C with a coupon (D6)**.
- No admin or back-office screens exist in Figma. All admin UI is inferred.

**Shared chrome.** Every frame uses the existing global Top Banner, Navbar and Footer. On mobile these are the Navbar instance (440×241.5) and the Footer instance. They are not RFQ-specific and are not catalogued again here.

## 1. Per-frame inventory

### Part A — Send an RFQ

**A0 · account page entry point** (1667:64106; content is Main Container 1667:64236)

This is the existing "حساب الأعمال" page from Part 1, with two additions.

1. **A new quick-link card** "Link card" (1667:64251):
   - Box: border 1px `border/subtle` #f3f3f4, radius 12, padding 16, gap 12.
   - Title (H5, 16 bold): «طلب عرض سعر».
   - Body (14 regular, `text/secondary`): «ارفع ملف Excel بالقطع اللي محتاجها واستلم عرض سعر».
   - Icon tile: 44×44, `bg/brand-subtle` #f4f7fd, radius 10, holding the excel-document icon at 22px.
   - Chevron: 20px tabler chevron-down rotated 90°, at the inline-end (left in RTL).
   - The card sits above «بيانات النشاط».
2. **A new sidebar item** "Menu · Quotes" (1680:86659): «عروض الأسعار» with the `invoice-accounting-checkmark` icon at 20px. It sits after «حساب الأعمال» and before «تسجيل الخروج».

Other copy on the page is Part 1 content and is unchanged:
- Pill «حساب شركة», title «حساب الأعمال», subtitle «بيانات حساب الأعمال وأدوات نشاطك.»
- Green status band «حسابك كشركة نشط» / «بتشتري دلوقتي بأسعار الشركات على كل المنتجات.»
- Business details table, documents, the hotline note, and «إلغاء حساب الأعمال».

**A1 · RFQ form, empty** (1667:109804)

- **Page title bar** (1668:112060): `bg/surface-subtle` #f9f9f9, padding 22/46, gap 4. Title «طلب عرض سعر» in Display/Lead (20 regular, line-height 1). Round white back button 40×40 with a 29px Arrow. There is no account sidebar on this page.
- **Card** (1667:109926): 605 wide, centred. White, border 1px `border/default` #e4e3e5, Shadow/Input (0 1 1.5 #2C363506), no radius, padding 26/16/16, gap 26. Contents in order:
  1. Icon circle: 84.36×84.36, bg #e8f5ee (raw hex, no token), holding the Excel icon at 48px.
  2. Heading (H3, 20 bold, centred): «ارفع ملف Excel بالقطع اللي محتاجها».
  3. Lead (14 secondary, centred): «بأي شكل، اسم القطعة والكمية يكفوا لو مش عارف رقمها. هنراجعه ونبعتلك عرض سعر.»
  4. Field label (16 medium): «ملف الطلب (Excel) *»
  5. **Dropzone** "Upload Field (Excel)":
     - Box: height 200, radius 12, border 1px **dashed** `border/strong` #ceced2, padding 16/12, gap 12, centred column.
     - Excel icon at 34px.
     - «اسحب ملف Excel هنا أو اختاره من جهازك.» (16 medium).
     - «الصيغ المتاحة: XLSX, XLS · حتى ٥ ميجا» (12 regular secondary).
     - Button 122×36, `bg/field` #f3f3f4, label «اختار ملف» (14 medium, `action/secondary-text`).
  6. Notes field: label «ملاحظات (اختياري)» (14 medium). Textarea height 120, border default, padding 12, Shadow/Input. Placeholder «مثلاً: محتاجين الطلب قبل آخر الشهر، أو التوصيل على فرع أسيوط» (16 regular, `text/muted` #6d6c79).
  7. Submit: height 48, full width, **disabled**, `action/primary-disabled` #8faef0, label «ابعت الطلب» (16 medium, white).
  8. Footnote (14 secondary): «*ملاحظة: هيوصلك إيميل أول ما عرض السعر يجهز، وتقدر تتابعه من «عروض الأسعار». محتاج مساعدة؟ كلمنا على 12384 أو واتساب.»

**Upload rules visible in Figma:**
- Accepted types: XLSX and XLS only.
- Maximum size: 5 MB.
- One file per request.
- The file is required (the label has "*"). Notes are optional.
- **No template download is offered anywhere.**
- Any layout is accepted: «بأي شكل … اسم القطعة والكمية يكفوا». This means no parsing or validation of the file contents is implied.

**A2 · file uploaded** (card 1667:110417)
- Dropzone border is dashed **#107c41** (raw hex), and the Excel icon turns green.
- Shows the file name «elnasr_parts_list.xlsx» and the meta line «٤٨ كيلوبايت · اترفع بنجاح».
- The button becomes «غيّر الملف».
- The notes field is filled: «محتاجين الطلب قبل آخر الشهر، والتوصيل على مخزن الزقازيق.» (`text/primary`).
- Submit is **enabled**: `action/primary` #063196.

**A2·e · wrong file type** (card 1667:110892)
- Dropzone border is dashed **#d92d20** (raw hex), and the Excel icon turns red.
- Shows «price_list.pdf» with the meta line «الملف ده مش Excel».
- The button becomes «اختار ملف تاني».
- A "Hint Error" row appears below the dropzone: error-warning-line icon at 16px, gap 6, text «الملف لازم يكون Excel (xlsx أو xls). ارفعه تاني.» (14 regular, #d92d20).
- Submit stays disabled.
- No size-exceeded error is designed; the 5 MB limit message is implied only.

**A3 · sent popup** (Overlay 1667:65928)
- Scrim: `bg/scrim` rgba(12,10,32,0.2) plus background blur (effect "OVerlay/Popup" BACKGROUND_BLUR 12; the generated CSS shows 6px).
- Modal: 480 wide, white, "Container" shadow (0 3 8 #0000000D), padding 40/24/24, gap 32, no radius, centred.
- CheckCircle icon at 80px.
- Title (H1, 28 bold): «تم إرسال طلبك».
- Body (16 muted): «هنراجع الملف ونسعّر القطع، وهيوصلك إيميل أول ما عرض السعر يجهز. تقدر تتابعه من عروض الأسعار.»
- Primary button: «تابع عروض الأسعار».
- There is no close X.

### Part B — Follow the quotation

**B1 · quotes list** (1667:65938; Main Content Area 1667:66070)

The account sidebar is shown, with «عروض الأسعار» as the active item.

- **Header:**
  - Pill «حساب شركة» + H3 «عروض الأسعار».
  - Subtitle «كل طلبات عروض الأسعار اللي بعتها، والعروض اللي جهزناها ليك.»
  - Primary button (48 high, padding 0 24) «طلب عرض سعر جديد».
- **Quote row:**
  - Box: border 1px `border/subtle`, radius 8, padding 12/16, gap 12.
  - RTL order from the right:
    1. Excel-doc icon tile, 40×40, `bg/brand-subtle`, radius 8.
    2. «طلب رقم Q-1048» (16 medium), 320 wide.
    3. Total column, 220 wide: amount (16 medium, `text/brand`) plus a date line (14 secondary).
    4. Spacer.
    5. Status pill.
    6. Chevron.
  - Rows and copy:
    - Q-1048 «قيد المراجعة» shows only «هنبعتلك العرض أول ما يجهز».
    - Q-1045 «جاهز»: 21,952.00 ج.م, «وصل العرض في ٢٢ نوفمبر ٢٠٢٦».
    - Q-1039 «تم القبول»: «تم القبول في ١٥ نوفمبر ٢٠٢٦».
    - Q-1017 «تم الرفض»: «تم الرفض في ٤ أكتوبر ٢٠٢٦».
- **Pagination:**
  - 36×36 squares, radius 8, border default.
  - Active page: `bg/brand` with `text/on-brand`.
  - Disabled control: opacity 0.5.
  - Chevrons are 18px.
  - Caption (14 muted): «عرض 1–4 من 16 طلب». The page size is 4.

**B1·e · empty list** (1667:67681)
- Same header, but the button is hidden.
- Empty state (padding 48 0, gap 16):
  - Illustration at 140×140.
  - «لسه مفيش عروض أسعار» (H3).
  - «ارفع ملف Excel بالقطع اللي محتاجها، وهنبعتلك عرض سعر.» (14 muted, 420 wide).
  - Primary button, 240 wide: «طلب عرض سعر جديد».

**Quote detail page layout (B2–B7 and D)**
- No account sidebar. Main Container: white, padding 48, gap 32.
- **Back bar:** `bg/surface-subtle`, padding 4. «الرجوع لعروض الأسعار» (20 regular, line-height 1) plus the 40px round arrow button.
- Below the back bar, two columns with a gap of 24:
  - Main column, 960 wide:
    1. Status band.
    2. Header (status pill + «طلب رقم Q-xxxx» + «تم الإرسال في …»).
    3. Content.
  - Side column, 360 wide, gap 16. Cards: border 1px `border/default`, padding 16, gap 16, no radius, title 18 bold.

**B2 · in review (قيد المراجعة)** (Main Container 1667:66416)
- No status band.
- Header: pill «قيد المراجعة», «طلب رقم Q-1048», «تم الإرسال في ٢٤ نوفمبر ٢٠٢٦».
- Content: empty state with the same illustration: «لسه بنجهّز عرض السعر» / «بنراجع ملفك وبنسعّر القطع، وهيوصلك إيميل أول ما العرض يجهز.» No button.
- Side column:
  - «الملفات» card: group label «الملف اللي رفعته», then a Document row (border subtle, radius 8, padding 12/16): «تحميل» link (14 medium, underlined, `text/link`), file name «parts_needed.xlsx» (16 medium, ellipsis), and a 40px file-text icon tile.
  - «ملاحظاتك» card: «محتاجين الطلب قبل آخر الشهر، والتوصيل على مخزن الزقازيق.» (14 muted).

**B3 · ready (جاهز)** (1667:66762)
- **Status band (green):** linear gradient 180° from #EDFAF0 to transparent over `bg/surface`, border-bottom default, padding 16/24.
  - «عرض السعر جاهز» (H3).
  - «راجع الأسعار والخصم تحت. لو موافق، القطع هتتضاف لسلتك وتقدر تعدّل فيها قبل الدفع.» (16 medium muted).
- Header: pill «جاهز», «طلب رقم Q-1045», «تم الإرسال في ٢٠ نوفمبر ٢٠٢٦».
- **Items section:**
  - Title «المنتجات» (H5) with a count chip «٢٤» (`bg/brand-subtle`, radius 999, padding 2/8, 12 bold `text/brand`).
  - **Table:** border subtle, radius 12. Inner width is 1150, wider than the 912 container, so it **scrolls horizontally**. Scrollbar: rail `bg/surface-subtle` 6px radius 999; thumb `border/strong`.
  - Head row: `bg/surface-subtle`, padding 12/16, gap 16, 16 regular secondary.
  - Columns, right to left:

    | Column | Width |
    |---|---|
    | «رقم القطعة» | 104 |
    | «SKU» | 72 |
    | «الوصف» | flexible; 16 medium primary |
    | «الكمية» | 56 |
    | «سعر القطعة (ج.م)» | 150 |
    | «الخصم» | 56 |
    | «الإجمالي (ج.م)» | 100 |

  - Unit price cell: the original price struck through (#8c8c99), followed by the net price.
  - Discount cell: «10%» in #178045 (raw hex).
  - Example lines:

    | رقم القطعة | SKU | الوصف | الكمية | سعر القطعة | الخصم | الإجمالي |
    |---|---|---|---|---|---|---|
    | 3135J063 | 632 | بستم جوندير 106.5 مم بنز 35 مم كبسولة تركي | 8 | ~~810.00~~ 729.00 | 10% | 5,832.00 |
    | 4181A010 | 641 | طقم شنبر جوندير 106.5 مم | 8 | ~~500.00~~ 450.00 | 10% | 3,600.00 |
    | 04259548 | 136 | طلمبة مياة دويتس 1013 الومنيوم صيني | 4 | ~~2,050.00~~ 1,845.00 | 10% | 7,380.00 |
    | 2654407 | 334 | فلتر زيت بركنز 1104 | 20 | 95.00 | (blank) | 1,900.00 |
    | 3135X061 | 114 | طقم سبيكة كرسي ماسي سيمي SEMI 4.236 Glyco | 3 | ~~1,200.00~~ 1,080.00 | 10% | 3,240.00 |
    | 1883486M91 | 905 | سلندر هيدروليك ماسي 290 | 2 | «مش متوفرة» | (blank) | (blank) |

  - So a line can be: priced and discounted, priced without discount, or **unavailable** (no price).
  - Item pagination: «عرض 1–6 من 24 منتج». The page size is 6.
- **Sales note:** an Alert component (734:30592).
  - Box: `bg/surface-subtle`, border default, shadow 0 1 1.5 #2C363506, padding 16/16/20, gap 16.
  - Title «ملاحظة من فريق المبيعات» (16 regular).
  - Message «السلندر الهيدروليك مش متوفر دلوقتي، هنبلغك أول ما يوصل. الشحن مجاني للطلب ده.» (14 secondary).
  - Icon bubble: 36px, `bg/inverse` #0c0a20, Info icon at 20px. The close X is hidden.
- **Side card «ملخص العرض»** (totals box: border subtle, radius 12; rows padding 12/16, 16px):
  - «المجموع قبل الخصم» 24,180.00 ج.م
  - «خصم عرض السعر» 2,228.00 ج.م (value in #178045)
  - «الشحن» «مجاني»
  - Total row on `bg/surface-subtle`: «الإجمالي» 21,952.00 ج.م (20 bold, `text/brand`)
- **Actions** (gap 8):
  - Primary, height 48: «قبول عرض السعر».
  - Outline, white background, 1px `feedback/danger` #d54033 border and text: «رفض».
- Files card:
  - «عرض السعر (PDF)»: Q-1045_quotation.pdf.
  - «الملف اللي رفعته»: elnasr_parts_list.xlsx.
- «ملاحظاتك» card.

**No validity or expiry date is shown on quotes.** The only expiry in the whole flow is on the D4 coupon.

**B5 · approved (تم القبول)**, Q-1039
- Green band: «وافقت على العرض ده» / «القطع اتضافت لسلتك يوم ١٥ نوفمبر ٢٠٢٦ بسعر العرض. الخصم بيتطبق على قطع العرض بس.»
- Pill «تم القبول» (success). Subtitle «تم الإرسال في ١٢ نوفمبر ٢٠٢٦».
- Same table and totals.
- Single action: primary «الذهاب إلى السلة» with the bag-shopping-2 icon at 20px.
- Files: Q-1039_quotation.pdf and elnasr_parts_list.xlsx.

**B5·n**: same as B5, but **without the sales-note Alert**. The sales note is optional.

**B6 · decline popup** (Overlay 1667:67539; the background is the B3 page)
- Modal: 480 wide, same style as A3.
- «مش موافق على عرض السعر؟» (H1 28).
- «العرض هيتقفل والخصم مش هيتضاف لسلتك. تقدر تطلب عرض جديد في أي وقت.» (16 muted).
- Field «السبب (اختياري)», textarea height 120, placeholder «مثلاً: لقينا سعر أقل، أو مش محتاجين القطع دي دلوقتي».
- Buttons, gap 12:
  - Danger fill (`feedback/danger`, white text): «ارفض العرض».
  - Ghost (white, no border, `action/secondary-text`): «تراجع».

**B6·f**: same popup with the reason typed: «الأسعار أعلى من الميزانية.»

**B7 · declined by you (تم الرفض)**, Q-1017
- **Red band:** gradient from #FDEFEF to transparent. «رفضت العرض ده» / «رفضته يوم ٤ أكتوبر ٢٠٢٦. تقدر تطلب عرض سعر جديد في أي وقت.»
- Pill «تم الرفض» (`bg/field`, `text/primary`).
- The table and totals are still shown.
- Action: primary «اطلب عرض سعر جديد».
- New card «سبب الرفض»: «الأسعار أعلى من الميزانية.»
- Files: Q-1017_quotation.pdf and workshop_order.xlsx.

**B7·n**: no «سبب الرفض» card, because the reason was empty.

### Part C — Cart from the quote

**C1** (Main Container 1667:83934)

This is the existing Spartrak cart page with RFQ additions.

- **Alert** (with close X) at the top of the cart: «وافقت على عرض السعر Q-1045» / «القطع المتوفرة اتضافت لسلتك بخصم العرض. تقدر تشيل أي قطعة أو تغيّر الكميات قبل الدفع.»
- **Five cart lines:** the unavailable cylinder is **not** added.
  - The four discounted lines show the struck original price (18 medium, `text/price-sale` #d54033) and the net price (24 bold, `text/brand`).
  - The oil filter shows only 95.00.
- **Order summary:**
  - «المجموع الفرعي (5 منتجات)» 24,180.00 ج.م. This is the sum of the **original** prices.
  - «مصاريف الشحن» «0 ج.م (مجانا)».
  - **New row:** «خصم عرض السعر Q-1045» «- 2,228.00 ج.م» (`text/success` #049228).
  - «المجموع الكلي» 21,952.00 ج.م.
  - Button «المتابعة الي الدفع».

**C2 · cart edited**
- The Alert is gone.
- Piston quantity changed from 8 to **10** and it still gets 729.00.
- Water pump **removed**.
- New own product **«ديسك دبرياج» 2 × 765.00, with no discount**.
- Summary: subtotal 19,130.00; «خصم عرض السعر Q-1045» «- 1,570.00 ج.م»; «المجموع الكلي» 17,560.00.

Check: 10% × (8,100 + 4,000 + 3,600) = 1,570. So the discount is recalculated per quote line, at the current quantity (including more than was quoted). Removed lines drop out. Products that were not on the quote are never discounted.

### Part D — Negotiation, one round (desktop only)

**D1 · ready, three actions**
Same page as B3 (Q-1045, pill «جاهز», band «عرض السعر جاهز»). The actions are:
1. «قبول عرض السعر»
2. New secondary button «اطلب سعر أفضل»: white, 1px `border/default`, `text/primary`, with the "Price, Tag, Refresh" icon at 20px.
3. «رفض»
4. Caption (14 muted): «تقدر تطلب سعر أفضل مرة واحدة بس.»

**D2 · negotiation popup**
- «طلب تعديل السعر» (H1).
- «فريق المبيعات هيراجع ملاحظتك ويرد عليك. تقدر تطلب تعديل السعر مرة واحدة بس.»
- Field «ملاحظتك (اختياري)», shown filled with «محتاجين خصم أكبر على البساتم والطلمبات.» No placeholder is designed.
- Buttons: primary «إرسال الطلب»; ghost «تراجع».

**D3 · negotiation in review**
- **Yellow band:** #FFF6D9 (= `yellow.50` = `bg/warning-subtle`) to transparent. «تتم مراجعة طلب تعديل السعر» / «فريق المبيعات بيراجع ملاحظتك، وهيوصلك إيميل لما نرد. تقدر توافق على السعر الحالي في أي وقت.»
- Pill «قيد المراجعة».
- The table is still shown. The sales-note Alert is gone from the main column.
- Actions: «قبول عرض السعر» and «رفض». **The «اطلب سعر أفضل» button is gone.**
- The «ملاحظتك» card is replaced by a **«الملاحظات» timeline**:
  - Each entry: header 14 medium + body 14 secondary, padding-bottom 12.
  - Rail 12 wide at the inline-start, with a 10px Dot (grey for the customer, blue for the sales team) and a 2px `border/default` line. The last entry has no line.
  - Entries:
    1. «ملاحظتك»: «محتاجين الطلب قبل آخر الشهر.»
    2. «فريق المبيعات» (`text/brand`): «السلندر الهيدروليك مش متوفر حالياً.»
    3. «طلب تعديل السعر»: «محتاجين خصم أكبر على البساتم.»
  - **The sales note becomes a timeline entry.**

**D4 · coupon received**
- Green band: «وصلك خصم إضافي» / «فريق المبيعات بعتلك كوبون خصم. طبّقه من كارت الكوبون وشوف السعر الجديد.»
- Pill «جاهز». Actions: accept and decline.
- **New card «كوبون خصم ليك»:**
  - Coupon ticket: SVG "Ticket shape" 328×74, radius 12.
  - Inside, from the inline-end: an «تطبيق» button (`action/inverse` #0c0a20, white text, height 48, padding 0 24, inside 12 padding), then a 16px perforation SVG, then the code «Q1045-EXTRA5» (**JetBrains Mono Bold 16**), «خصم 5% إضافي» (12 secondary), and the Coupon icon at 24px.
  - Footer: «صالح لحد ٣٠ نوفمبر ٢٠٢٦ · لحسابك بس» (12 muted).
- Timeline gains a fourth entry: «فريق المبيعات»: «بعتنالك كوبون خصم 5%.»

**D4·a · coupon applied on the quote page**
- Band: «الكوبون اتطبق» / «وفّرت 1,097.60 ج.م زيادة. لما توافق، القطع هتتضاف لسلتك بالسعر الجديد.»
- Totals: 24,180.00 / خصم عرض السعر 2,228.00 / **«كوبون الخصم (5%)» 1,097.60 ج.م** (#178045) / الشحن مجاني / الإجمالي **20,854.40**.
  - Check: 5% × 21,952 = 1,097.60. The coupon applies to the total after the quote discount, across all priced lines.
- The coupon ticket switches to its applied variant: a different ticket-shape SVG and perforation SVG, button «إزالة», subline «اتطبق — وفّرت 1,097.60 ج.م», and a green Check icon at 24px.

**D5 · price kept, no coupon**
- **Grey band:** #F9F9F9 to transparent. «ده أفضل سعر نقدر نقدمه» / «راجعنا طلبك ومقدرناش ننزل السعر أكتر من كده. تقدر توافق على العرض أو ترفضه.»
- Pill «جاهز». Totals unchanged at 21,952.00. Actions: accept and decline only.
- The timeline ends with «فريق المبيعات»: «ده أقل سعر متاح للكميات دي.»

**D6 · cart from the quote with the coupon applied**
- Cart as in C1, with the same Alert and the same five lines.
- Summary: subtotal 24,180.00, shipping 0, «خصم عرض السعر Q-1045» -2,228.00, **«كوبون Q1045-EXTRA5» -1,097.60**, «المجموع الكلي» 20,854.40.
- The existing cart **Promo code container** is pre-filled:
  - «كوبون الخصم» (20 bold).
  - «كوبون فريق المبيعات اتطبق على طلبك — وفّرت 1,097.60 ج.م.»
  - Input showing «Q1045-EXTRA5» with the "Sale, Discount, Promotion" icon at 20px.
  - «إزالة» button (`action/inverse`).

### Mobile (440 wide; content has 16px side gutters, so containers are 408 wide)

**A**
- A0: the quick-link card wraps its body onto two lines. The business details become stacked rows (label above value). The cancel button sits below its text.
- A1/A2/A2·e:
  - Page title bar is 408 wide; the title is **16px** with line-height 1.3 (desktop: 20px).
  - The card is 408 wide. The dropzone is **176 high** (desktop: 200).
  - Same copy and states as desktop.
- A3 modal: 408 wide, at y=200 (top-aligned, not centred), horizontal padding **20**, title **20px** (desktop: 28).

**B**
- B1 list rows stack vertically:
  - Right side: icon, then the title with the amount (`text/brand`) and date below it.
  - Left side: pill and chevron.
  - Pagination is centred with the caption below it.
  - Hidden layers exist with «تم الإرسال في … · ٦ أصناف». They are hidden and **not part of the design**.
- B1·e: same empty state.
- Detail pages (B2–B7): a single column. The main column comes first, then the side cards stacked (summary + actions, decline reason, files, notes). Side-card titles are **16px** (desktop: 18). The status band is 112 high because the text wraps.
- The items table keeps all columns and **scrolls horizontally**. It is not converted to cards.
- B6/B6·f popups: 408 wide, title 20px, same copy.

**C**
- Cart lines come first; the shipping, summary and installments blocks come below.
- Line layout: image 108px, name wrapping onto two lines, struck price above the net price, quantity stepper and trash on the left.
- Same Alert and the same summary rows and numbers as desktop C1/C2.

**D: no mobile frames exist.**

## 2. Quote statuses and transitions

The customer sees only four pill states: «قيد المراجعة», «جاهز», «تم القبول», «تم الرفض». The negotiation states reuse those pills with different status bands.

| Internal status (proposed) | Pill | Band | Customer actions | Source |
|---|---|---|---|---|
| `submitted` / `in_review` | قيد المراجعة (warning) | none | none (files and notes visible) | Figma B2 |
| `ready` (priced, negotiation unused) | جاهز (brand) | green «عرض السعر جاهز» | accept, «اطلب سعر أفضل», decline | Figma D1. B3 shows the same state without the negotiate button; see note below |
| `negotiation_requested` | قيد المراجعة | yellow «تتم مراجعة طلب تعديل السعر» | accept current price, decline | Figma D3 |
| `ready` + coupon issued | جاهز | green «وصلك خصم إضافي» | apply or remove coupon, accept, decline | Figma D4 / D4·a |
| `ready` + price kept | جاهز | grey «ده أفضل سعر نقدر نقدمه» | accept, decline | Figma D5 |
| `accepted` | تم القبول (success) | green «وافقت على العرض ده» | «الذهاب إلى السلة» | Figma B5 |
| `declined` | تم الرفض (neutral) | red «رفضت العرض ده» | «اطلب عرض سعر جديد» | Figma B7 |

**Transitions:**
- submitted → (sales prices it) → ready
- ready → accepted, or ready → declined (with an optional reason)
- ready → negotiation_requested (**once only**)
- negotiation_requested → accepted or declined, at any time (the D3 copy says the customer can accept the current price at any time)
- negotiation_requested → (sales replies) → ready_with_coupon, or ready_price_kept
- From either of those → accepted or declined

**Terminal states:** accepted and declined. B3 and D1 show the same «جاهز» state with and without «اطلب سعر أفضل». The D1 frame is later (Part D) and should be treated as the canonical ready state while the one negotiation round is unused.

**Inferred (not in Figma):**
- An `expired` or `cancelled` state. There are no frames, copy or pills for it.
- A customer-side cancel of an in-review request. Nothing is designed for it.
- Whether sales can reject an RFQ outright. Nothing is designed for it.

## 3. Cart from quote: rules from the numbers

1. On accept, the **available lines** are added to the cart at the quoted quantities. Lines marked «مش متوفرة» are skipped (C1 has 5 lines; the quote had 6). (Figma)
2. Each added line remembers its quote line and discount %. Lines quoted without a discount (the oil filter) are added at the normal price. (Figma)
3. The quote discount is shown as **one totals row**, «خصم عرض السعر Q-xxxx». Struck and net prices are shown per line, and the subtotal uses the original prices. (Figma)
4. Editing the cart:
   - Removing a line drops its discount.
   - Changing the quantity, **including going above the quoted quantity**, keeps the per-unit discount.
   - Products added by the customer get no discount.

   (Figma C2 arithmetic. Whether quantities above the quoted amount should really be discounted is worth confirming with the client, but this is what the frame shows.)
5. Whether the customer may accept again or re-add after the cart is cleared is **not designed**.
6. The coupon from negotiation is a normal coupon code that is auto-applied in the cart and can be removed. It is valid for this customer only, has an expiry date, is a percentage (5%), and applies after the quote discount. Whether it covers only the quote lines or the whole cart is **ambiguous**: in D6 the cart contains only quote lines, so the frames cannot tell the two apart.

## 4. Notifications implied

| Copy | Event | Where it appears |
|---|---|---|
| «هيوصلك إيميل أول ما عرض السعر يجهز» | Email to the customer when the quote becomes ready | A1, A3, B2 |
| «هيوصلك إيميل لما نرد» | Email to the customer when sales answers a negotiation | D3 |

**Inferred:**
- Email confirming the RFQ was received.
- Email or admin notification to the sales team for a new RFQ, a negotiation request, an acceptance and a decline.
- An unread badge on «عروض الأسعار». None is designed; the sidebar item has no badge.
- An email for "the out-of-stock item has arrived" («هنبلغك أول ما يوصل»). This one is only mentioned in free-text sales notes.

## 5. Backend this requires

The project has no RFQ module (`app/code/Spartrak/*` was checked). Magento Open Source 2.4.8 has no Negotiable Quote; that is an Adobe Commerce B2B feature. So this is a new custom module, for example `Spartrak_Rfq`, which depends on `Spartrak_B2b` (business account) and `Magento_SalesRule`.

### 5.1 Tables and entities

**`spartrak_rfq_request`** (the quote header)

| Field | Notes |
|---|---|
| `entity_id` | |
| `increment_id` | "Q-1048" format, unique |
| `customer_id` | FK; must be an approved business account |
| `store_id` | |
| `status` | enum per section 2 |
| `negotiation_used` | bool; enforces one round |
| `customer_note` | text, optional |
| `decline_reason` | text, nullable |
| `sales_note` | text, nullable; the «ملاحظة من فريق المبيعات» alert |
| `subtotal_original` | |
| `discount_amount` | |
| `grand_total` | |
| `shipping_label` / `free_shipping` | B3 shows «الشحن مجاني» per quote (Figma). Whether this is a flag or an amount is inferred |
| `currency_code` | |
| `coupon_rule_id` / `coupon_code` | nullable |
| `items_count` | the «٢٤» chip |
| `submitted_at` | |
| `priced_at` | «وصل العرض في» |
| `accepted_at` | «تم القبول في»; also the date in the B5 band |
| `declined_at` | |
| `negotiation_requested_at` | |
| `negotiation_answered_at` | |
| `assigned_admin_user_id` | inferred |
| `created_at`, `updated_at` | |

**`spartrak_rfq_item`**

| Field | Notes |
|---|---|
| `item_id` | |
| `request_id` | |
| `product_id` | nullable; set when the sales team matches a catalog product |
| `part_number` | «رقم القطعة»; maps to item_code, see memory notes |
| `sku` | |
| `name` | «الوصف» |
| `qty` | |
| `original_price` | |
| `discount_percent` | nullable |
| `unit_price` | |
| `row_total` | |
| `is_available` | false shows «مش متوفرة» |
| `sort_order` | |

**`spartrak_rfq_file`**

| Field | Notes |
|---|---|
| `file_id` | |
| `request_id` | |
| `type` | `customer_upload` or `quotation_pdf` |
| `original_name` | |
| `stored_path` | outside pub/ |
| `size` | |
| `mime` | |
| `created_at` | |

The quotation PDF is either uploaded by sales or generated. Figma only shows a PDF file existing per quote; which of the two applies is inferred.

**`spartrak_rfq_message`** (the timeline)

| Field | Notes |
|---|---|
| `message_id` | |
| `request_id` | |
| `author_type` | `customer` or `sales` |
| `kind` | `note`, `negotiation_request`, `sales_reply`, `coupon_issued`, `price_kept` |
| `body` | |
| `created_at` | |

The D3–D5 timeline is rendered from this table. The B-section «ملاحظتك» card and «ملاحظة من فريق المبيعات» alert can be derived from the first entries.

**Quote–cart link:** extension attributes on `quote_item` (`rfq_request_id`, `rfq_item_id`, `rfq_discount_percent`) and on `quote` (`rfq_request_id`). These are copied to the order (`sales_order` / `sales_order_item`) for reporting. (Inferred.)

### 5.2 Service layer
- `RfqRepositoryInterface`, `RfqItemRepositoryInterface`
- `RfqManagementInterface`:
  - `submit(customerId, file, note)`
  - `accept(id)` (adds available lines to the cart)
  - `decline(id, ?reason)`
  - `requestBetterPrice(id, ?note)` (guarded by `negotiation_used`)
- `Admin\PricingService`:
  - `savePricing(items, salesNote, freeShipping, quotationPdf)` → ready
  - `answerNegotiation(id, coupon|keepPrice, message)`
- A state machine class enforces the allowed transitions.
- All customer actions check ownership, business-account status, and POST with form key.

### 5.3 Cart and price integration
- On accept: add `is_available` lines with the quoted quantity and set the quote-item extension attributes.
- **Quote discount:** implement as a custom totals collector (`spartrak_rfq_discount`) placed after the subtotal. It computes Σ(original × qty × pct) over cart items carrying an `rfq_item_id`, live from the current quantity. It is rendered as the row «خصم عرض السعر {increment_id}».
  - Per-line struck and net prices come from the same data.
  - Do not lower the catalog price itself (no custom_price), because the design keeps the subtotal at the original prices.
- Removing a line clears its link. Added products have no link, so they get no discount.
- **Coupon:** on "issue coupon" in admin, create a SalesRule:
  - Specific coupon, `uses_per_coupon` = 1, restricted to this customer (customer-specific condition or a per-customer rule), `to_date` = expiry, percent discount, applied after the RFQ discount (ordering via `sort_order` / `stop_rules_processing`).
  - The code is stored on the RFQ.
- "Apply" on the quote page only previews the saving (D4·a). On accept, the code is auto-applied to the cart (D6). The existing cart coupon block shows it with «إزالة».
- (Inferred) Decide the coupon scope: quote lines only, or the whole cart.

### 5.4 File storage and validation
- Upload: whitelist xlsx and xls by extension **and** MIME/magic bytes; maximum 5 MB.
- Store under `var/` (private) or a non-public media path. Serve downloads («تحميل») through an authenticated controller that checks ownership.
- Never parse the file automatically. «بأي شكل» means the file is reviewed by a human.
- Quotation PDF: an admin upload field, or generation (inferred).

### 5.5 Admin screens needed (all inferred; nothing is in Figma)
1. **Grid «طلبات عروض الأسعار»:** filters for status, customer or company, date and assignee; a new/unanswered indicator.
2. **Edit/price screen:**
   - Customer and company info, the customer note, and a download of the uploaded Excel.
   - An editable items grid: part number, SKU (product search), name, qty, original price, discount %, available yes/no, plus totals.
   - Sales note.
   - Free-shipping flag.
   - Quotation PDF upload.
   - "Send quote" button (sets status to ready and emails the customer).
3. **Negotiation panel:** shows the customer's request and the timeline. Two actions: "Issue coupon" (percent, expiry, message) and "Keep price" (message).
4. Read-only view for accepted and declined quotes, including the decline reason.
5. **ACL resources:** `Spartrak_Rfq::rfq`, `::view`, `::price`, `::negotiate`, `::config`.
6. **Stores › Configuration:**
   - Enable RFQ, max file size, allowed extensions.
   - Email templates and sender, sales-team notification address.
   - Default coupon validity, items-per-page (4 and 6 are hardcoded in the design captions).
   - Hotline and WhatsApp: reuse the existing config.

### 5.6 Emails (from copy, plus inferred additions)
- Customer: "quote ready" (Figma copy).
- Customer: "negotiation answered", with a coupon or a price-kept message (Figma copy).
- Customer: "RFQ received" (inferred).
- Sales team: new RFQ, negotiation request, accepted, declined (inferred).

### 5.7 Frontend routes (inferred)
- `/rfq/request/new` (A1)
- POST `/rfq/request/submit`
- `/rfq/quotes` (B1)
- `/rfq/quotes/view/id/x` (B2–D5)
- POST `accept`, `decline`, `negotiate`, `applyCoupon` / `removeCoupon`
- File download controller
- Customer-account sidebar link via layout XML, shown only for active business accounts
- A0 quick-link block on the business-account page

## 6. Assets: catalogue for export (do not redraw)

All icons are vector components and should be exported as SVG. The single colour-graded "Excel icon" set looks like one component with colour variants: navy by default, green on success, red on error. Export each variant. In the table, "×N" means the same component is repeated in N places.

| # | Layer / component | Example node id(s) | Size | Used in | Format |
|---|---|---|---|---|---|
| 1 | Files/documents-file-excel.1 | 1667:64257 (22px, A0); 1667:66091, 66103, 66115, 66151 (20px, B1); mobile 1669:123982, 1669:125619… | 22 / 20 | A0 quick link, B1 rows | SVG (main component 488:22588) |
| 2 | Excel icon, large green | 1668:111720, 1668:111773, 1668:111826, 1668:111879; mobile 1669:124275… | 48 | A1–A3 hero circle | SVG |
| 3 | Excel icon, default (navy) | 1668:111764; mobile 1669:124287 | 34 | A1 dropzone | SVG |
| 4 | Excel icon, success (green) | 1668:111817 | 34 | A2 | SVG |
| 5 | Excel icon, error (red) | 1668:111870 | 34 | A2·e | SVG |
| 6 | error-warning-line | 1668:111867 (×9 incl. hidden) | 16 | A2·e hint | SVG |
| 7 | CheckCircle | 1669:112694; mobile 1669:125136 | 80 | A3 popup | SVG |
| 8 | Illustration "Files and Folders _ magnifier, spyglass, checkmark, document, paper, page" (main component 549:12334) | instances 1680:100096, 1680:100227, 1680:100377, 1680:100508 | 140×140 (native 240) | B1·e, B2 (desktop and mobile) | SVG (multi-colour illustration) |
| 9 | Arrow (back), variant A | 1668:112064; mobile 1669:124266 | 29 | A1 page title bar | SVG |
| 10 | Arrow (back), variant B | 1667:66421 (×12 detail pages), 1680:101312… | 29 | Back bar, B2–D5 | SVG. Different export hash from #9; compare glyphs before deduplicating |
| 11 | invoice-accounting-checkmark | 1680:86661, 1667:66207, 1667:67750 | 20 | Sidebar «عروض الأسعار» | SVG (main 488:34309) |
| 12 | Files/documents-file-text.2 | I1667:66549;488:22792, I1667:66845;… | 20 | Files card rows | SVG (already used in Part 1) |
| 13 | Alert «Info» and «X / CLose» (component 734:30592; children 734:30594, 734:30598) | B3 1667:66814; C1 1667:84552; D6 1680:103629 | 20 / 16 | Sales note, cart alert | SVG (existing DS component) |
| 14 | bag-shopping-2 (in button) | I1669:113308;734:21519 | 20 | B5 «الذهاب إلى السلة» | SVG (existing header icon) |
| 15 | Price, Tag, Refresh | I1680:103188;734:21553 (main 488:33084) | 20 | D1 «اطلب سعر أفضل» | SVG |
| 16 | Dot, customer (grey) / Dot, sales (blue) | 1680:104477 / 1680:104481 (and others) | 10 | D3–D5 timeline | SVG ellipses; two colours |
| 17 | Ticket shape, unapplied / applied | 1681:104785 / 1681:104789 | 328×74 | D4 / D4·a coupon card | SVG (boolean-operation vector) |
| 18 | Perforation, unapplied / applied | 1681:104695 / 1681:104717 | 16×72 | Coupon card | SVG |
| 19 | Coupon icon | 1681:104703 (main 488:32619) | 24 | D4 | SVG |
| 20 | Check icon (green) | 1681:104779 | 24 | D4·a | SVG |
| 21 | Sale, Discount, Promotion | 1680:103931 | 20 | D6 cart promo input | SVG |
| 22 | Briefcase (pill) | I1667:66075;734:30697 | 12 | «حساب شركة» pill | SVG (existing) |
| 23 | tabler chevron-down (rotated 90° for rows), chevron-left/right (pagination) | 1667:66081; 1669:115860 / 1669:115870 | 20 / 18 | B1 rows, pagination | SVG (existing) |
| 24 | Cart page assets: Trash, Plus/Minus (488:37827 / 488:37789), shipping icon, divider, the 88px installments illustration (1667:84000) | — | — | C1/C2/D6 | Existing cart assets, reused |

- **Product images** in the cart (rasters named "fashionable-women-s-handbag…") are product data from the catalog. They are not static assets.
- **Header/footer assets** (logo raster, banner raster, social icons) are global and not RFQ-specific.

## 7. Tokens and exact values

### Colours: variables used

| Variable | Value |
|---|---|
| `text/primary` | #0c0a20 |
| `text/secondary` | #555463 |
| `text/muted` | #6d6c79 |
| `text/brand` | #063196 |
| `text/link` | #063196 |
| `text/on-brand` | #fff |
| `text/warning` | #806007 |
| `text/success` | #049228 |
| `text/price-sale` | #d54033 |
| `bg/surface` | #fff |
| `bg/surface-subtle` | #f9f9f9 |
| `bg/field` | #f3f3f4 |
| `bg/brand` | #063196 |
| `bg/brand-subtle` | #f4f7fd |
| `bg/warning-subtle` | #fff6d9 |
| `bg/success-subtle` | #effbf2 |
| `bg/inverse` | #0c0a20 |
| `bg/scrim` | rgba(12,10,32,0.2) |
| `border/default` | #e4e3e5 |
| `border/subtle` | #f3f3f4 |
| `border/strong` | #ceced2 |
| `action/primary` | #063196 |
| `action/primary-text` | #fff |
| `action/primary-disabled` | #8faef0 |
| `action/secondary` | #fff |
| `action/secondary-text` | #0c0a20 |
| `action/inverse` | #0c0a20 |
| `action/inverse-text` | #fff |
| `feedback/danger` | #d54033 |
| `feedback/success` | #049228 |
| `icon/default` | #1a144f |
| `icon/brand` | #063196 |

### Colours: raw hex with no token (flag before implementing)

| Hex | Used for | Nearest token |
|---|---|---|
| #178045 | Discount % and «خصم عرض السعر» values | `text/success` #049228 |
| #107c41 | Dropzone success border (bound to `border/strong` but overridden) | — |
| #d92d20 | Dropzone error border and error hint text | `feedback/danger` #d54033 |
| #e8f5ee | Excel hero circle | — |
| #8c8c99 | Struck original price in the quote table | — |
| #EDFAF0 | Green band gradient | — |
| #FDEFEF | Red band gradient | `red.0` is #FDF4F3 |

The yellow band #FFF6D9 equals `yellow.50` / `bg/warning-subtle`. The grey band #F9F9F9 equals `bg/surface-subtle`.

### Typography (`font/family/arabic` = Thmanyah Sans)

| Style | Size / weight / line-height | Used for |
|---|---|---|
| H1 | 28 / bold / 1.3 | Popup titles (mobile: 20) |
| H3 | 20 / bold / 1.3 | Page and band titles |
| H5 | 16 / bold / 1.3 | «المنتجات», quick-link title |
| Price/Base | 18 / bold / 1.3 | Side-card titles (mobile: 16) |
| Display/Lead | 20 / regular / 1.0 | Back-bar title (mobile: 16, line-height 1.3) |
| Body/Base | 16 / regular / 1.5 | |
| Body/Base Medium | 16 / medium / 1.5 | |
| Body/Small | 14 / regular / 1.5 | |
| Body/Small Medium | 14 / medium / 1.5 | |
| Body/XSmall | 12 / regular / 1.5 | |
| Label/Base | 12 / medium / 1.3 | Status pills |
| Label/Large | 14 / medium / 1.3 | Dropzone button |

- Total value: 20 bold, `text/brand`.
- Cart net price: H2 24 bold.
- **Coupon code: JetBrains Mono Bold 16.** It exists as the `mono` family in `.claude/design_system.json`, but loading it adds a webfont request; that is a performance cost to weigh.

### Radii, borders, effects, spacing

**Radii**
- Pills: 100
- Count chip and scrollbar: 999
- Quote rows, document rows, pagination: 8
- Quick-link card, tables, totals box, dropzone, coupon ticket: 12
- Icon tile: 10 (A0) or 8 (rows)
- Round icon buttons: 100
- Buttons, cards, side cards and modals are **square (0)**

**Borders**
- 1px `border/default` on cards and sections.
- 1px `border/subtle` on rows and inner boxes.
- Dropzone: 1px dashed.

**Shadows**
- Shadow/Input: 0 1 1.5 #2C363506 (inputs, RFQ card).
- Container: 0 3 8 #0000000D (modals).
- Shadow/Small darker: 0 1 1.5 #14141412 (alert icon bubble).
- Overlay: background blur 12 (CSS 6px).

**Spacing and layout**
- Page padding 48. Main/side gap 24. Side-card gap 16 and padding 16.
- Section padding 24. Row padding 12/16. Row gap 8. Table cell gap 16.
- Button height 48 with horizontal padding 24. Small button 36.
- Modal width 480, padding 40/24/24, gap 32.
- Desktop content: detail main column 960, side column 360, RFQ card 605.
- Mobile: 16px gutters, so containers are 408.

### Status pills (h24, padding 8/10, radius 100, Label/Base)

| Pill | Background | Text |
|---|---|---|
| قيد المراجعة | `bg/warning-subtle` #fff6d9 | `text/warning` #806007 |
| جاهز | `bg/brand-subtle` #f4f7fd | `text/link` #063196 |
| تم القبول | `bg/success-subtle` #effbf2 | `text/success` #049228 |
| تم الرفض | `bg/field` #f3f3f4 | `text/primary` #0c0a20 |
| حساب شركة | `bg/brand-subtle` | `text/link`, with the Briefcase icon at 12px |

### Status bands (padding 16/24, border-bottom default, gradient over `bg/surface`)

| Band | Gradient start | Frames |
|---|---|---|
| Green | #EDFAF0 | ready, approved, coupon received, coupon applied |
| Red | #FDEFEF | declined |
| Yellow | #FFF6D9 | negotiation in review |
| Grey | #F9F9F9 | price kept |

### Action buttons (height 48, square corners)

| Button | Style |
|---|---|
| Primary | `action/primary` |
| Disabled | `action/primary-disabled` |
| Danger outline «رفض» | white, 1px `feedback/danger`, danger text |
| Danger fill «ارفض العرض» | `feedback/danger`, white text |
| Neutral outline «اطلب سعر أفضل» | white, 1px `border/default`, `text/primary`, 20px icon |
| Ghost «تراجع» | white, no border, `action/secondary-text` |
| Inverse «تطبيق» / «إزالة» | `action/inverse` #0c0a20, white text |
| Field button «اختار ملف» | `bg/field`, 122×36 |
