# Figma inventory: B2B My Account and B2B Prices (desktop and mobile)

- Figma file: 6FRlQfPIncVUvNiJLn2kbT.
- Read-only. No project files were edited and no asset files were downloaded.
- All 38 requested frames were read: 11 account desktop, 11 account mobile, 8 prices desktop and 8 prices mobile.

**How this file is laid out**
- Part A: account, desktop (written first-hand).
- Part B: account, how mobile differs from desktop.
- Part C: cross-cutting conflicts and decisions to make.
- Part D: master asset catalogue.
- Part E: implied backend capabilities.
- Appendices: the full per-frame inventories for account mobile, prices desktop and prices mobile.

The site header, navbar, category menu and footer were already inventoried in the header work. They are skipped here, except where a B2B state changes them.

---

## Part A: My Account, DESKTOP (1440 wide)

### A.0 Shared shell (all 11 frames)

**Main Container**
- `bg/surface`, p48.

**"Sidebar and Main Content"**
- Row with gap 24.
- **Main Content Area**: flex 1 (1056 wide), border 1px `var(--border/default,#e4e3e5)`, column, items-end (RTL).
- **Sidebar**: 264 wide, border 1px `border/default`, p12, gap 24, min-h 831.

**Account sidebar**
- Title **"الملف الشخصي"**: Bold `var(--size/2xl,24px)`, lh 1.3 (Heading/H2).
- Menu container: 240 wide, gap 8.
- Item: h48, px12, py8, gap 12. Label is Medium `var(--size/md,14px)`, lh 1.5, right-aligned, with a 20px icon at the right (RTL start).
  - Inactive: text `var(--text/secondary,#555463)`.
  - **Active**: bg `var(--bg/field,#f3f3f4)` + text `var(--text/primary,#0c0a20)`.

| Order | Label | Icon (asset token) | Notes |
|---|---|---|---|
| 1 | حسابي | Plan Icon 20 (active `432e8.svg`, inactive `d2a63.svg`) | active in 1 / 1c |
| 2 | طلباتي | 651cd.svg | Notification Badge 20x20, bg `var(--icon/default,#1a144f)`, 1px border `text/inverse`, "4" Medium 12 white |
| 3 | عناويني | e2b37.svg | |
| 4 | مفضلاتي | heart 8cf1d.svg | |
| **5 (NEW)** | **حساب الأعمال** (layer "Menu · Business") | **Briefcase 20**: inactive `2fddf.svg`, active `ac196.svg` | present in all 11 frames; active on every حساب الأعمال page |
| **6 (NEW, approved only)** | **عروض الأسعار** (layer "Menu · Quotes", 1680:86802) | invoice-accounting-checkmark 20 (node 1680:86804) | only in 4 Approved / 1b / 2b. Belongs to the RFQ feature. |
| bottom | تسجيل الخروج | 389e7.svg | text `var(--text/price-sale,#d54033)` |

**Header "Business Button"** (navbar, 181x40)
- Contents: "انضم كموزع أو كشركة" + a 28px `bg/brand-subtle` circle with Briefcase 16 (`7489a.svg`).
- Visible in: 1 Retail, 2 Retail and 3b Cancelled.
- Absent in: 4 Approved (the node is removed).
- Present but `hidden=true` in: 2b, and PDP pending.
- Not checked for: 1c, 2c, 3, 5, 6. Assume hidden whenever an application exists, but confirm.

**Account Header** (p24, border `border/default`, `bg/surface`)
- Title: Bold `var(--size/xl,20px)`, lh 1.3 (Heading/H3).
- Subtitle: Regular 14, lh 1.5, `text/secondary`, gap 8 under the title.
- On حساب الأعمال pages with a status, the title row is `[status pill] gap12 [title]`.

**Status pill** (Label component 734:30xxx)
- h24, px10, py8, radius 100, gap 4.
- Text: Medium `var(--size/sm,12px)`, lh 1.3 (Label/Base).
- Icon: 12px, after the text in the DOM, so it sits on the visual right in RTL.

| Variant | bg | text | icon | Used for |
|---|---|---|---|---|
| warning | `var(--bg/warning-subtle,#fff6d9)` | `var(--text/warning,#806007)` | "Mail, Email, Letter, Timer, Clock" | "لسه مكتملش" (draft), "قيد المراجعة" (pending, pending again) |
| brand | `var(--bg/brand-subtle,#f4f7fd)` | `var(--text/link,#063196)` | Briefcase 12 (`9229f.svg`) | "حساب شركة" (approved) |
| danger | `var(--action/danger-subtle,#fdf4f3)` | `var(--action/danger-hover,#b43227)` | Files/file-blank-checklist 12 (`a029d.svg`, inset −4.17%) | "محتاج تعديل" (rejected) |

**Status band** (directly under the header)
- px24, py16, gap 16, row, items-center, border-b 1px `border/default`.
- Background: `linear-gradient(180deg, <tint> 0%, <tint>/0 100%)` over `var(--bg/surface,#fff)`.
- Tints: pending `#fff6d9`, approved `#edfaf0` (raw, no token), rejected `#fdf4f3`.
- Title: Bold `var(--size/xl,20px)`, lh 1.3.
- Body: Medium `var(--size/base,16px)`, lh 1.5, `var(--text/muted,#6d6c79)`, gap 8.
- **Desktop shows a 75x75 illustration at the left (inline-end)** for pending (`a1403.svg`), rejected (`10223.svg`) and pending again (`a1403.svg`). Both were verified visible in screenshots.
- Approved has no illustration node.

**Buttons**
- Square, radius 0, h48, px24, label Medium 16.
- Primary: `var(--action/primary,#063196)` with `var(--action/primary-text,white)`.

### A.1 State 1: Retail, upgrade card on حسابي (1597:79094)

**Layout**
- Main Content Area 1597:79226, gap 24. Sidebar active item: حسابي.

**Header**
- Title "حسابي".
- Subtitle "قم بتحرير أو إكمال معلومات حسابك، بما في ذلك أمان بياناتك.".
- "تعديل" button at the visual left: h32, px12, gap 8, `bg/field`, pen-edit.2 16 (`2f4ec.svg`), label Medium 12 `var(--action/secondary-text,#0c0a20)`.

**Profile form**
- The existing read-only form, unchanged.
- Fields: اسم المستخدم, البريد الإلكتروني, رقم الهاتف (+20).
- Inputs: `bg/surface-subtle #f9f9f9`, border default, Input shadow, value 16 `text/muted`.

**Upgrade card** (NEW)
- Upgrade wrap 1597:79484: px24, pb24.
- Card 1597:79450:
  - bg `var(--bg/brand-subtle,#f4f7fd)`, border 1px `var(--border/subtle,#f3f3f4)`, radius 12, p24.
  - **Row, gap 20, items-center.**
- Contents, left to right on screen:
  1. Primary button, **240x48**: "انضم كموزع أو كشركة".
  2. Text column, flex 1, gap 6, right-aligned:
     - Title **"عندك شركة أو محل قطع غيار؟"**: Medium `var(--size/lg,18px)`, lh 1.3 (Heading/H4), `text/primary`.
     - Body **"حوّل حسابك لحساب أعمال واشتري بأسعار خاصة. بياناتك الشخصية هتتنقل تلقائياً، هتكمّل بيانات نشاطك والمستندات بس."**: Regular 16, lh 1.5, `text/secondary`.
  3. Icon tile, 56x56: `var(--bg/brand,#063196)`, radius 12, white **Briefcase 28** (`fd2ef.svg`).

### A.2 State 2: Retail, حساب الأعمال not joined (1597:79847)

**Header**
- "حساب الأعمال" with no pill.
- Subtitle "اشتري بأسعار خاصة لنشاطك، واطلب عروض أسعار بملف Excel.".

**Empty state** (px24, py48, gap 16, centered)
- Illustration "Hand gestures _ teamwork, team, hands, watch, working together", 140x140 (`ad801.svg`, node 1597:80130).
- **"لسه معندكش حساب أعمال"**: Bold 20.
- **"لو عندك شركة أو محل قطع غيار، افتح حساب أعمال واشتري بأسعار خاصة. المراجعة عادةً بتاخد من ٢ لـ ٤ أيام عمل."**: Regular 14, `text/muted`, 420 wide, centered.
- Button, 240x48: **"انضم كموزع أو كشركة"**.

### A.3 State 1c: Draft on حسابي (1651:66632, MCA 1651:66764)

Same as state 1. Only the upgrade card copy changes:
- Title **"طلب حساب الأعمال لسه مكتملش"**.
- Body **"بياناتك محفوظة. كمّل بيانات نشاطك والمستندات وابعت الطلب."**.
- Button **"كمّل الطلب"**.

There is no progress bar, step count or percentage.

### A.4 State 2c: Draft on حساب الأعمال (1651:66195, MCA 1651:66327)

- Pill **"لسه مكتملش"**, warning variant (clock icon, token `b11c0.svg`).
- Same empty-state layout as state 2:
  - **"طلبك لسه مكتملش"**.
  - **"بدأت طلب حساب الأعمال ومكملتوش. بياناتك محفوظة، كمّل من مكان ما وقفت وابعت الطلب."**.
  - Button, 240: **"كمّل الطلب"**.
- This implies a server-side saved partial application that resumes "from where you stopped".

### A.5 State 3: Pending (1598:80271, MCA 1598:80403)

**Header**
- Pill **"قيد المراجعة"**, warning variant (clock icon `09d6e.svg`).
- Subtitle **"حالة طلب حساب الأعمال وبيانات نشاطك."**.

**Status band**
- Warning gradient, plus a visible illustration (75, 1601:81616, `a1403.svg`).
- Title **"طلبك قيد المراجعة"**.
- Body **"استلمنا طلبك يوم ٢٤ نوفمبر ٢٠٢٦. المراجعة عادةً بتاخد من ٢ لـ ٤ أيام عمل، وهنبعتلك إيميل بالنتيجة. لحد ما نوافق على طلبك، تقدر تتسوق عادي بأسعار الموقع."**
- The submitted date is dynamic and uses Arabic-Indic digits.

**Account Content** (p24, gap 24)

Section **"بيانات الطلب"**: Bold 16, lh 1.3 (Heading/H5).

Details table:
- Border 1px `border/subtle`, radius 12.
- Rows: px16, py12, gap 24. **Two columns**: label Regular 16 `text/secondary` at a fixed **200** width on the right; value Medium 16 `text/primary`, flex 1.
- Zebra: odd rows `bg/surface-subtle #f9f9f9`.

| Label | Value |
|---|---|
| نوع الحساب | شركة |
| اسم الشركة / النشاط | شركة العسال للتجارة والتوريدات ومستلزمات المعدات الزراعية |
| رقم السجل التجاري | ١٨٤٠٢٣ |
| رقم البطاقة الضريبية | ٥٤٣٢١٧٦٠٩ |
| المحافظة | الشرقية |
| العنوان | ٢ شارع الجلاء، الزقازيق |
| اسم المسؤول | Mohamed Ali |
| البريد الإلكتروني للنشاط | purchasing@elnasr-tractors.com |

Section **"المستندات"** (H5). Document rows, gap 8:
- Row: border 1px `border/subtle`, radius 8, px16, py12, gap 12.
- Left: link **"عرض"**, Medium 14, underlined, `var(--text/link,#063196)`.
- Middle: label Regular 14 `text/secondary` over the filename Medium 16.
- Right: 40x40 `bg/brand-subtle` tile, radius 8, with Files/documents-file-text.2 20 (`6ac8a.svg`).
- Rows:
  - "صورة السجل التجاري" / commercial_register_2026.pdf
  - "صورة البطاقة الضريبية" / tax_card_elnasr.jpg

Note row (gap 8):
- Text, Regular 14 `text/muted`: **"محتاج تعدّل حاجة في طلبك؟ كلمنا على الخط الساخن "**, then the link **"12384"**, then **" أو على "**, then the link **"واتساب"**. Both links are underlined `text/link`.
- Headphones icon 16 (`86fb5.svg`).

No edit is possible in this state, and no tier, discount or reviewed date is shown.

### A.6 State 4: Approved (1598:80674; content replaced by Main Container 1680:86677 / MCA 1680:86679; frame height 1989)

Header changes:
- No header Business Button.
- The sidebar gains "عروض الأسعار".
- Pill **"حساب شركة"**, brand variant.
- Subtitle **"بيانات حساب الأعمال وأدوات نشاطك."**.

**Status band**
- Green gradient (`#edfaf0`), **no illustration**.
- **"حسابك كشركة نشط"** / **"بتشتري دلوقتي بأسعار الشركات على كل المنتجات."**
- **No tier name, discount %, approval date or account number.**

**Quick link card** (1680:86692)
- Full width, border 1px `border/subtle`, radius 12, p16, gap 12.
- Left: chevron 20, rotated 90° (`62ff4.svg`).
- Text, gap 4: **"طلب عرض سعر"** (Bold 16, lh 1.3) and **"ارفع ملف Excel بالقطع اللي محتاجها واستلم عرض سعر"** (Regular 14 `text/secondary`).
- Right: 44x44 `bg/brand-subtle` tile, radius 10, with Files/documents-file-excel.1 22 (`394cb.svg`).

**Section "بيانات النشاط"**
- Same 8-row table as pending.

**Section "المستندات"**
- **The structure differs from pending.** Each "File group" (gap 8) has its label ("صورة السجل التجاري" / "صورة البطاقة الضريبية", Regular 14 `text/secondary`) **above** a Document row.
- The row then shows only the filename, with the عرض link and the 40px icon tile.
- Groups are separated by gap 16.

**Note**
- **"لتعديل بيانات نشاطك كلمنا على الخط الساخن 12384 أو على واتساب"**, with 12384 and واتساب as links, plus the headphones icon.

**Cancel business account** (1680:86747, last block of the Main Content Area)
- border-t 1px `border/subtle`, p24, **row**, gap 24, items-center.
- Left: "Delete button", px24, height stretched (~49), bg `var(--action/secondary,white)`, label **"الغي حساب الأعمال"** Medium 16 `var(--feedback/danger,#d54033)`. No border.
- Right: text, gap 4:
  - **"إلغاء حساب الأعمال"**: Medium 16 `text/primary`.
  - **"حسابك هيرجع حساب عادي وهتشتري بأسعار الموقع. طلباتك وعناوينك ومفضلاتك هتفضل زي ما هي."**: Regular 14 `text/secondary`.

### A.7 State 5: Rejected, edit in place (1598:81094, MCA 1598:81226)

**Header**
- Pill **"محتاج تعديل"**, danger variant.
- Subtitle "حالة طلب حساب الأعمال وبيانات نشاطك.".

**Status band**
- Red gradient (`#fdf4f3`), plus a visible illustration (75, 1601:81766, `10223.svg`).
- **"طلبك محتاج تعديل"** / **"صلّح الحاجات اللي تحت وابعت الطلب تاني. لحد ما نوافق، حسابك شغال عادي بأسعار الموقع."**
- **Reason box** (1598:81476): `bg/surface`, radius 8, px16, py12, gap 8.
  - **"محتاجين منك تعدّل:"**: Medium 16.
  - 3 bullets, gap 8. Each has a 6px dot (`44e74.svg`) at the right and text Regular 16 `text/secondary`:
    - "صورة البطاقة الضريبية مش واضحة: الصورة مقصوصة من تحت ورقم التسجيل مش باين. صوّرها كاملة في إضاءة كويسة."
    - "رقم السجل التجاري اللي كتبته مش مطابق للرقم اللي في صورة السجل."
    - "خطاب التفويض ناقصه ختم الشركة."

**Edit-in-place form** (Account Content p24, gap 24)

The status page itself becomes the pre-filled editable form. There is no separate wizard.

Group **"بيانات النشاط"**:
- Group title: **Regular `var(--size/xl,20px)`, lh 1** (Display/Lead). It is not bold.
- Body: `bg/surface-subtle`, px12, py16, gap 16.
- **Desktop pairs fields in two columns** (gap 16):
  - Company row, full width: **اسم الشركة / النشاط \***.
  - Numbers row: left **رقم البطاقة الضريبية \*** (٥٤٣٢١٨٧٦٠), right **رقم السجل التجاري \*** (١٨٤٥٢٣).
    - The register number is in the **error state**: border `var(--border/danger,#d54033)` and hint **"الرقم مش مطابق للرقم اللي في صورة السجل التجاري."** in Regular 14 `var(--feedback/danger,#d54033)`, with Warning 16 (`819dd.svg`).
  - Location row: left **العنوان \*** (١٢ شارع الجلاء، الزقازيق), right **المحافظة \***.
    - المحافظة is a select showing "الشرقية", chevron-down 16 (`0092d.svg`), pl12, pr16.
  - Contact row: left **البريد الإلكتروني للنشاط \***, right **اسم المسؤول \***.
- Field styling:
  - Label: Medium 14, lh 1.5. The "*" is in `feedback/danger`.
  - Input: h48, px12, py8, `bg/surface`, border default, Input shadow. Value Regular 16 `text/primary`. Radius 0.
- **The account type is not in the form**, so it cannot be edited.

Group **"المستندات"** (title Regular 20; body `bg/surface-subtle`, px12, py16, gap 16):
- Uses the Upload Field component (1580:35078). Label: Medium 12, lh 1.3.
- File chip: radius 8, p12, gap 12.
- **"صورة السجل التجاري \*"**, OK chip:
  - `bg/surface`, border default.
  - Remove X 20 (`10728.svg`).
  - Text: "commercial_register_2026.pdf" (Medium 14, ellipsis) over **"١٫٢ ميجا · معاينة"** (Regular 12 `text/muted`).
  - PDF icon 24 (`1f9a7.svg`) in a `bg/brand-subtle` tile, p8, radius 8.
- **"صورة البطاقة الضريبية \*"**, ERROR chip:
  - `var(--bg/danger-subtle,#fdf4f3)` with border `border/danger`.
  - Retry control: **"تغيير الملف"**, Medium `var(--size/xs,10px)`, lh 1.3, `var(--letter-spacing/wide,0.5px)`, `text/link`, with Arrow Repeat 16 (`7ad08.svg`).
  - Text: "tax_card_elnasr.jpg" plus **"الصورة مقصوصة ورقم التسجيل مش باين. ارفع صورة كاملة وواضحة."** (Regular 12, danger).
  - File-warning icon 24 (`68017.svg`) in a `bg/surface` tile.
- **"خطاب تفويض (اختياري)"**, ERROR chip:
  - "authorization_letter.pdf" plus **"الخطاب ناقصه ختم الشركة. ارفع نسخة مختومة."**
  - This optional document does not appear in the pending or approved views.

Actions:
- A **full-width** primary button, h48: **"أعد إرسال الطلب"**.

### A.8 State 6: Pending again after resubmit (1604:87650, MCA 1604:87782)

Same as pending, with these changes:
- Clock icon token `4020c.svg`.
- Status band (warning, illustration `a1403.svg` 1604:87790):
  - Title **"استلمنا التعديلات وطلبك قيد المراجعة تاني"**.
  - Body **"بعت التعديلات يوم ٢٦ نوفمبر ٢٠٢٦. المراجعة عادةً بتاخد من ٢ لـ ٤ أيام عمل، وهنبعتلك إيميل بالنتيجة. لحد ما نوافق، تقدر تتسوق عادي بأسعار الموقع."**
  - **New history line**, Regular 14 `text/muted`: **"سجل الطلب: اتبعت ٢٤ نوفمبر · محتاج تعديل ٢٥ نوفمبر · اتعدّل واتبعت ٢٦ نوفمبر"**.
- Section title **"بيانات الطلب (بعد التعديل)"**.
- The values are the corrected ones.
- Documents: commercial_register_2026.pdf and **tax_card_elnasr_v2.jpg**, the re-uploaded version. The authorization letter is not listed.
- Same "محتاج تعدّل حاجة…" note.

### A.9 Cancel flow (1605:109813 → 1605:110184 → 1605:111295)

**1b**
- Pixel-identical to 4 Approved; the screenshots were compared.
- The entry point is the "الغي حساب الأعمال" button in the Cancel section.

**2b confirm** (Overlay 1605:110523)

Overlay:
- Full frame, `var(--bg/scrim,rgba(12,10,32,0.2))`, backdrop-blur 6px (effect OVerlay/Popup, BACKGROUND_BLUR 12).
- **Modal centred on both axes.**

Modal 1605:110524:
- **480 wide**, `bg/surface`, drop-shadow `0 3px 4px rgba(0,0,0,.05)` (effect "Container": #0000000D, 0 3 8).
- pt40, px24, pb24, gap 32. **Radius 0. No close X.**

Content:
- Title **"متأكد إنك عايز تلغي حساب الأعمال؟"**: Bold `var(--size/3xl,28px)`, lh 1.3 (Heading/H1), centered.
- Description **"حسابك هيرجع حساب عادي. لو حبيت ترجع، تقدر تقدّم تاني في أي وقت."**: Regular 16 `text/muted`, centered, gap 12.
- Loss box: `bg/danger-subtle #fdf4f3`, radius 8, p16, gap 8, 14px, right-aligned.
  - **"هتفقد:"** in Medium `text/primary`.
  - Regular `text/secondary` lines (bullet, then two spaces, pre-wrap):
    - **"•  أسعار الشركات وأدوات حساب الأعمال"**
    - **"•  عروض الأسعار اللي لسه مفتوحة هتتلغي"**
    - **"•  بيانات نشاطك والمستندات اللي رفعتها"**
- Note, Regular 14 `text/secondary`: **"طلباتك وعناوينك ومفضلاتك هتفضل في حسابك. والفواتير الضريبية بتفضل محفوظة، ونقدر نبعتهالك لو طلبتها على 12384."**
- Actions, gap 12, full width, h48:
  - Destructive: bg `var(--feedback/danger,#d54033)`, label **"الغي حساب الأعمال"** white.
  - Ghost: `var(--action/secondary,white)`, label **"تراجع"** `action/secondary-text`.
- Underneath, the approved page stays in place. The Business Button node is hidden.

**3b cancelled** (Overlay 1605:113610, modal 1605:113611; 480 wide, same tokens)
- Illustration "Task management _ website, browser, window, checkmark, checklist, list" (component 549:16211), **120x120** (`b26c0.svg`).
- **"اتلغى حساب الأعمال"**: Bold 28 (H1).
- **"حسابك دلوقتي حساب عادي وبتشتري بأسعار الموقع. تقدر تقدّم على حساب أعمال تاني في أي وقت."**: Regular 16 muted.
- Full-width primary button **"تمام"**.
- The underlay is the **state 2 not-joined page**:
  - The header Business Button is visible again.
  - The sidebar no longer has عروض الأسعار.
- **The outcome is a modal confirmation and the account reverts to retail.**

---

## Part B: My Account, how MOBILE (440 wide) differs from desktop

The full mobile inventory is in Appendix 1. The state map is confirmed:

| State | Mobile node |
|---|---|
| 1 | 1606:119821 |
| 2 | 1606:120050 |
| 1c | 1651:67296 |
| 2c | 1651:67037 |
| 3 | 1606:120318 |
| 4 | 1606:120679 |
| 5 | 1606:120997 |
| 6 | 1606:121477 |
| 1b | 1606:123355 |
| 2b | 1606:123548 |
| 3b | 1606:123646 |

| Aspect | Desktop | Mobile |
|---|---|---|
| Account navigation | Sidebar: 5 items + logout, plus "عروض الأسعار" when approved | **No account nav in any frame.** The page opens straight on the header card. The entry to حساب الأعمال must come from the mobile burger or drawer, which is not part of these frames. **Open question.** |
| Page shell | p48 container, 1056 main column | Content px16, py24; main area 408 wide. Page bg sampled #f7f8fa. |
| Page title | Bold 20 (`size/xl`) | Bold **18 raw** (not a token) |
| Status title | Bold 20 | Bold 18 |
| Status illustration 75px | **Visible** for pending, rejected and pending again | Present but **hidden** in every state |
| Upgrade card | Row, gap 20: button 240 / text / 56 tile; title Medium **18** | **Column**, gap 16, right-aligned: 56 tile, then text, then a **full-width** (310) button; title Medium **16 raw**; card 360 wide inside 24px insets |
| Draft upgrade card | Same as state 1, new copy | Same, new copy |
| Details table | Two columns: label w200 at right, value flex | **Stacked**: label above value, rows gap 4 |
| Approved documents | "File group" label above the row | Label inside the row (same as pending) |
| Rejected form | Two columns: tax/register, address/governorate, email/contact; group title Regular **20**, lh 1 | **Single column**, in order company, register, tax, governorate, address, contact, email; group title Regular **16**, lh 1.3 |
| Resubmit button | Full width of the content (1008) | Full width (360) |
| Cancel section | Row, p24: text right, button left | Column, px16, py24, gap 16: text, then a hug-width (172) button aligned right; sits outside the content card (page bg shows through) |
| Confirm modal 2b | 480 wide, **centred vertically**; title **28** (H1); px24 | **408 wide, top offset 200**; title **20 raw**; **px20** |
| Success modal 3b | 480 wide; title 28 | 408 wide; title 20 |
| Pills, gradients, copy, data | Same | Same |

All Arabic copy is identical between desktop and mobile in every state.

---

## Part C: Cross-cutting conflicts and decisions to make (flag these before building)

1. **The distributor PDP conflicts between desktop and mobile.**
   - Desktop 1606:116424 shows only 699.00, with the struck price and the "خصم 15%" pill hidden.
   - Mobile 1669:122408 shows the struck 896.25 and a **visible** "خصم 15%" badge.
   - The badge maths is also wrong: (896.25 − 699) / 896.25 = 22%.
   - Company-no-tier is consistent: both show a single price with no strike or badge.
   - A design ruling is needed.
2. **The savings row differs between desktop and mobile.**
   - Desktop label: **"وفّرت"** (with shadda), Regular 16 `text/success #049228`. Value: **"- 229.50 ج.م"** (minus, space, number), Medium 16 green. Position: between shipping and total. No icon.
   - Mobile label: **"وفرت"** (no shadda), Regular 16 `text/secondary`. It has a 16px info icon (`15012.svg`). Value: **"-229.50 ج.م"**, green. Position: directly under the subtotal.
   - Pick one spelling and one placement.
3. **The quantity control differs for retail.**
   - Desktop retail and pending: a "1" **dropdown** (83 wide).
   - Mobile retail and pending: a 110-wide stepper set to "1".
   - Every B2B state: a stepper set to **25** (desktop 148 wide; mobile 110, plus a 25 in the sticky bar).
4. **Badge wording.**
   - The PDP pill reads "خصم 5%" / "خصم 10%".
   - Home and related cards read "12% خصم".
   - Guest "خصم 5%" against a computed 5.16% is a rounding rule that needs confirming.
5. **The category/Trends pill disappears only in the desktop tier PDP.** This is probably a designer edit; confirm before adding any hide rule.
6. **No price labels anywhere.** No frame (desktop or mobile) contains:
   - "سعر الأعمال" or "سعر الموزع"
   - a tier name or tier discount line
   - a pending notice
   - a retail teaser inside the price block

   The only retail teaser is the header "انضم كموزع أو كشركة" Business Button, plus the upgrade card in My Account. **The account pages never show a tier name or discount % either.** The tier is visible only through the struck business price and the image % pill.
7. **Asset-token variants of the same glyph.** The pending clock icon exports as `b11c0`, `09d6e` and `4020c`. Strike-line vectors export as `9a602`, `ecc79`, `7b192`, `927ad`, `828ca` and `c5b00`. These are per-instance exports of the same glyph or line:
   - Export the clock icon once, from the component.
   - Implement the strike with CSS `text-decoration: line-through` in `--text/price-sale` (geometric 0.5px line), not as image files.

   Visual equality was not verified byte-for-byte.

---

## Part D: Master asset catalogue (account + prices; deduplicated by Figma export token)

All of these are vectors (SVG) unless marked otherwise. None were downloaded. Product photos are Magento catalog data and must not be exported.

| Asset (layer name) | Example node | Size | Where | Type / token |
|---|---|---|---|---|
| Briefcase, white (upgrade card) | 1597:79471 / 1606:120027 | 28 | Account 1, 1c (D+M) | SVG `fd2ef` |
| Briefcase, blue (approved pill) | I1680:86683;734:30697 | 12 | Account 4, 1b, 2b (D+M) | SVG `9229f` |
| Briefcase (sidebar, inactive / active) | 1597:79354 / 1597:80034 | 20 | Account sidebar (D) | SVG `2fddf` / `ac196` |
| Briefcase (header Business Button) | 1597:79161 / 1605:113842 | 16 in a 28 circle | Header, retail (D) | SVG `7489a` |
| Plan Icon حسابي (active / inactive) | 1597:79311 / 1597:79991 | 20 | Sidebar (D) | SVG `432e8` / `d2a63` |
| طلباتي / عناويني / مفضلاتي heart / logout | 1597:79321 / 79337 / 79347 / 79357 | 20 | Sidebar (D) | SVG `651cd` / `e2b37` / `8cf1d` / `389e7` |
| invoice-accounting-checkmark ("عروض الأسعار") | 1680:86804 | 20 | Sidebar, approved (D) | SVG, token not fetched (RFQ scope) |
| pen-edit.2 ("تعديل") | 1597:79229 | 16 | Account 1, 1c | SVG `2f4ec` |
| Hand gestures _ teamwork, team, hands, watch, working together (illustration) | 1597:80130 | 140 | Account 2, 2c, 3b underlay (D+M) | SVG `ad801` |
| Status illustration, pending | 1601:81616, 1604:87790 | 75 | Account 3, 6 (D visible; M hidden) | SVG `a1403` |
| Status illustration, rejected | 1601:81766 | 75 | Account 5 (D visible; M hidden) | SVG `10223` |
| Task management _ website, browser, window, checkmark, checklist, list (component 549:16211) | 1605:113657 / 1606:123662 | 120 (component default 240) | Account 3b success modal (D+M) | SVG `b26c0` |
| Mail, Email, Letter, Timer, Clock (warning pill) | I1598:80555;734:30643 | 12 | Account 2c, 3, 6 | SVG `4020c` (also `b11c0`, `09d6e`); export once from the pill component 734:30643 |
| Files/file-blank-checklist (danger pill) | I1598:81230;734:30700 | 12 | Account 5 | SVG `a029d` |
| Files/documents-file-text.2 (document tile) | 1598:80635 | 20 in a 40 tile | Account 3, 4, 6, 1b, 2b | SVG `6ac8a` |
| Files/documents-file-excel.1 (quick link) | 1680:86698 | 22 in a 44 tile | Account 4, 1b, 2b | SVG `394cb` |
| tabler-icon-chevron-down, rotated 90° (quick link) | 1680:86693 | 20 | Account 4 | SVG `62ff4` |
| Headphones, Customer, support (note) | 1598:80659 | 16 | Account 3, 4, 6 | SVG `86fb5` |
| Dot wrap (reason bullet) | 1601:81846 | 6 | Account 5 | SVG `44e74` |
| Warning (field error) | I1604:87511;734:24185 | 16 | Account 5 | SVG `819dd` |
| tabler-icon-chevron-down (select) | I1604:87514;734:24563 | 16 | Account 5 | SVG `0092d` |
| Remove X (file chip) | 1580:35081 | 20 | Account 5 | SVG `10728` |
| Files/Documents, File, Pdf | 1580:35088 | 24 | Account 5 | SVG `1f9a7` |
| Arrow, Repeat, Rotate ("تغيير الملف") | I1604:87524;1580:35105 | 16 | Account 5 | SVG `7ad08` |
| Files/Documents, File, Warning | I1604:87524;1580:35117 | 24 | Account 5 | SVG `68017` |
| Plus / Minus (stepper, desktop 20px) | components 488:37827 / 488:37789 | 20 | PDP 3–5, cart (D) | SVG `d29ec` / `0dba6` |
| Plus / Minus (stepper, mobile 14px) | 1669:121397 / 121403 | 14 | PDP and cart (M) | SVG `2653e` / `d41de` |
| tabler-icon-chevron-down (retail qty dropdown) | 1605:113986 | 20 | PDP 1, 2 (D) | SVG `ceb67` |
| Savings info "i" | 1616:140384 | 16 | Mobile tier cart only | SVG `15012` |
| Strike-line vectors | 1605:113939 etc. | ~86–96 x 0.5 | PDP and cart struck prices | SVG, many tokens; build in CSS (see C.7) |
| Dividers (summary, PDP) | 1606:125927 / 1605:113941 | 452 / 480 | Cart summary / PDP | SVG `23ea7` / `ec373` (mobile dotted `0fe0c`) |
| Promo Label pill | 1606:125218 | ~90x28 (M 45x14) | PDP image | No asset; CSS fill plus blurred "Glow" bars |
| Product photos (PDP gallery, cart 108, home card 260) | various | — | PDP, cart, home | Raster PNG, **catalog data** |

The prices appendices also list PDP furniture that is unchanged by B2B: stars, shipping, payment, returns, payment logos.

---

## Part E: Implied backend capabilities that do not exist yet

**Today the storefront can only do this:** strike the Magento list price, and project the B2B or tier price into special_price. Nothing else exists.

### B2B account and application lifecycle

1. A **B2B application entity** per customer and store/website, with these statuses:
   - none
   - draft
   - pending (submitted)
   - needs_changes (rejected with reasons)
   - pending_resubmitted
   - approved (active)
   - cancelled

   Retail is "none" or "cancelled".
2. **Account type**: company or distributor. It drives the approved pill label ("حساب شركة"; the distributor label is not drawn) and the price list.
3. **Draft persistence**: a partially completed application is saved server-side and can be resumed from حسابي (upgrade card) and from حساب الأعمال (empty state) with "كمّل الطلب", returning to the last completed step.
4. **Carry-over of personal data** from the customer record ("بياناتك الشخصية هتتنقل تلقائياً").
5. **Business fields** (all required in the edit form): company or activity name, commercial register number, tax card number, governorate (a select backed by a source list), address, contact person and business email.
6. **Documents**:
   - Commercial register image (required), tax card image (required), authorization letter (optional).
   - Store the original filename, size (shown as "١٫٢ ميجا"), MIME type (pdf/jpg) and a secure view/preview URL ("عرض" / "معاينة").
   - Support remove and replace, and keep a version on re-upload (`_v2`).
   - Documents must not be publicly accessible: serve them through an ACL- and customer-checked controller.
7. **Admin review workflow** (with ACL):
   - Approve.
   - Request changes, with a general reasons list (bullets), per-field errors (e.g. register-number mismatch) and per-document rejection notes.
   - Customer email on every outcome ("وهنبعتلك إيميل بالنتيجة").
   - Show the **rejection reasons to the customer**.
8. **Resubmission**: the customer edits in place (account type locked), re-uploads the flagged documents and resubmits ("أعد إرسال الطلب"). The status returns to pending, with the resubmitted date.
9. **Status history and timeline**: submitted date, needs-changes date and resubmitted date ("سجل الطلب: …"), rendered with Arabic-Indic digits and Arabic month names in the ar locale.
10. **Lock while pending or approved**: no self-edit. Changes go through the hotline (12384) or WhatsApp. The phone number and WhatsApp link must be configurable, not hardcoded.
11. **Approval effects**: move the customer into the B2B customer group or price list; unlock "طلب عرض سعر" (RFQ) and the "عروض الأسعار" menu item.
12. **Cancel business account** (customer self-service; POST with form key; confirm step):
    - Revert the customer to the retail group and prices.
    - **Cancel open quotations (RFQs).**
    - **Delete the business data and uploaded documents.**
    - Keep orders, addresses and wishlist.
    - **Retain tax invoices**, available on request.
    - Allow re-application later. The 3b underlay shows the not-joined state again.
13. **Configurable copy**: the review SLA "من ٢ لـ ٤ أيام عمل" should be admin config.
14. **Customer-section data** (private, cache-safe) exposing the B2B status. It drives:
    - the header Business Button (visible for retail; hidden for draft, pending and approved — confirm)
    - the sidebar items
    - which PDP and cart price variant to show

    Do not use full-page-cache-breaking blocks for this.

### Pricing

15. **Business price lists per account type**: company 810.00 vs distributor 699.00 for the same SKU.
16. **Tiers** inside a business account: a tier % (here 10%) applied to the business price.
    - The tier **name is never shown**.
    - The **struck reference must be the business price, not the list price**.
    - This is impossible once the tier price is projected into special_price, because the business base is then lost.
17. **Strike suppression** for approved B2B without a tier: a single price on PDP, cart lines, home and listing cards.
18. **Computed % badge per audience**:
    - Retail: list vs sale.
    - B2B no tier: hidden (mobile distributor conflicts, see C.1).
    - Tier: tier %.
19. **Default or minimum quantity 25** for B2B groups. This could be the Magento per-group min_sale_qty if it is a true MOQ. The PDP stepper and the sticky stepper prefill it, and the control switches from dropdown to stepper.
20. **Cart reference price per line** (struck business price) in the tier state.
21. **Cart "وفّرت" savings total** = Σ (business − tier) × qty.
    - The **subtotal is kept at business prices** (2,295.00) and the total is reduced (2,065.50).
    - The row is shown only when savings > 0.
    - This needs a custom totals collector or segment (or a discount-style total), which Magento's special_price approach cannot produce.
22. **Not required** (do not build): price labels, tier name, tier discount line, pending notice on the PDP, per-line savings text, a price in the sticky bar, and a teaser inside the buy box.

---


# Appendix 1 — Account MOBILE full inventory

# B2B / My Account — MOBILE Figma inventory (read-only)

fileKey 6FRlQfPIncVUvNiJLn2kbT. All frames 440 px wide (mobile artboard). Every frame = `Navbar` instance (241.5 px, inventoried elsewhere) + `Content` frame + `Footer` instance (inventoried elsewhere). Delete 2b / 3b add a full-screen `Overlay` (440x1024).
Method: get_metadata on every frame, get_design_context on every content sub-node (headers, status bands, cards, forms, docs, popups), screenshots for 1b vs 4 comparison.

## 0. State map (verified from frame names)

| Mobile node | Frame name | State |
|---|---|---|
| 1606:119821 | B2B/Account · Mobile · 1 Retail — upgrade card | 1 Retail, upgrade card on "حسابي" |
| 1606:120050 | B2B/Account · Mobile · 2 Retail — not joined | 2 Retail, "حساب الأعمال" empty state |
| 1651:67296 | B2B/Account · Mobile · 1c Draft — حسابي (continue the request) | 1c Draft on حسابي |
| 1651:67037 | B2B/Account · Mobile · 2c Draft — حساب الأعمال (request not finished) | 2c Draft on حساب الأعمال |
| 1606:120318 | B2B/Account · Mobile · 3 Pending | 3 Pending |
| 1606:120679 | B2B/Account · Mobile · 4 Approved | 4 Approved |
| 1606:120997 | B2B/Account · Mobile · 5 Rejected — edit in place | 5 Rejected (edit in place) |
| 1606:121477 | B2B/Account · Mobile · 6 Pending again | 6 Pending again after resubmit |
| 1606:123355 | B2B/Account · Mobile · Delete · 1b حساب الأعمال — cancel business account | Delete 1b (entry point) |
| 1606:123548 | B2B/Account · Mobile · Delete · 2b Confirm — cancel business account | Delete 2b confirm popup |
| 1606:123646 | B2B/Account · Mobile · Delete · 3b Business account cancelled | Delete 3b cancelled |

The supplied order matches the desktop order exactly.

## 0.1 Mobile account navigation (applies to all frames)

- **There is NO account navigation on mobile in any of the 11 frames**: no sidebar, no menu-list page, no tabs, no back header, no breadcrumb. The `Content` frame starts directly with the page's `Account Header` card (title + description).
- "حساب الأعمال" appears only as the **page title** (Bold 18, `text/primary`) of the business-account page, never as a nav item, so its Briefcase nav icon is not shown on mobile. The Briefcase icon appears only (a) in the upgrade card (28 px, white on brand) and (b) in the "حساب شركة" pill (12 px).
- So the way to reach حسابي / حساب الأعمال on mobile must come from the global header (burger `Interface, Essential/menu-burger-Right-Align`, profile slot) or the bottom nav. Both are outside this scope and were NOT inspected here. **Open question:** check the mobile burger/drawer frames for the account menu and whether "حساب الأعمال" is in it.

## 0.2 Shared mobile page shell (all states)

- `Content`: flex column, `px 16`, `py 24`, no fill (page bg shows through; sampled **#f7f8fa** in screenshots, the same around the Cancel section).
- `Main Content Area`: width 408 (440 − 2×16), `border 1px var(--border/default,#e4e3e5)`, overflow clip, items-end (RTL right alignment). No radius, no fill.
  - State 1/1c (حسابي) uses `gap 24` between sections. State 2+ (حساب الأعمال) uses gap 0 (sections stacked and separated by their own borders).
- `Account Header`: `bg var(--bg/surface,white)`, `border 1px var(--border/default,#e4e3e5)`, `p 24`, flex row justify-end.
  - Title: `font var(--font/family/arabic,'thmanyah_sans')` Bold, 18px (raw value, not a size token), lh 1.3, `var(--text/primary,#0c0a20)`.
  - Description: Regular, `var(--size/md,14px)`, lh 1.5, `var(--text/secondary,#555463)`, gap 8 under title.
  - On حساب الأعمال pages with a status, the title row is `[pill][gap 12][title]` (pill on the visual left of the title in RTL).
- `Account Content`: `bg surface white`, `border 1px border/default`, `p 24`, `gap 24` (column).
- Every full-width primary CTA: `h 48`, `px 24`, `bg var(--action/primary,#063196)`, label Medium `var(--size/base,16px)` lh 1.5 `var(--action/primary-text,white)`. **No border radius on buttons** (square), centered.

---

## 1. 1606:119821 — 1 Retail, upgrade card on "حسابي"

Content `1606:120028` (440x845). Main Content Area `1606:119941` gap 24.

**Account Header** `1606:119942` (p 24, gap 8, row):
- Edit button `1606:119943` "Primary Buttons": h 32, px 12, gap 8, `bg var(--bg/field,#f3f3f4)`, no radius. Icon `pen-edit.2` 16px (asset `2f4ec.svg`) + label **"تعديل"** (Medium `var(--size/sm,12px)` lh 1.3 `var(--action/secondary-text,#0c0a20)`). Sits on the visual LEFT (row start in LTR coordinates x=24), title block on the right.
- Title **"حسابي"**. Description **"قم بتحرير أو إكمال معلومات حسابك، بما في ذلك أمان بياناتك."**

**Account Content** `1606:119961` (h 319, p 24): read-only profile form `Account Form`, fields gap 16:
- Label **"اسم المستخدم"** (Medium 14, lh 1.5, text/primary, right-aligned) / field value **"Mohamed Ahmed "**.
- Label **"البريد الإلكتروني"** / value **"Mohamed Ahmed "** (Figma placeholder text duplicated, real data = email).
- Label **"رقم الهاتف"** / phone group: value **"01207245632"** + country-code box **"+20"** (Medium 16 text/primary; box 56 wide, `bg surface white`, `border-l 1px border/default`, `pl 12 pr 14`).
- Input (disabled look): h 48, px 12 py 8, `bg var(--bg/surface-subtle,#f9f9f9)`, `border 1px border/default`, `drop-shadow 0 1px 0.75px rgba(44,54,53,0.03)` (style "Input field": DROP_SHADOW #2C363506, y 1, blur 1.5), value Regular `var(--size/base,16px)` `var(--text/muted,#6d6c79)`. No radius. Gap label→input 6.
- Phone group container: `bg surface white`, `border 1px border/default`, `shadow 0 1px 1.5px rgba(44,54,53,0.03)`, overflow clip.

**Upgrade wrap** `1606:120020`: `px 24 pb 24` (so card = 360 wide inside the 408 area). This is the new B2B piece.
**Upgrade card** `1606:120021` (360x285):
- `bg var(--bg/brand-subtle,#f4f7fd)`, `border 1px var(--border/subtle,#f3f3f4)`, `radius 12`, `p 24`, column `gap 16`, items-end (right aligned), overflow clip.
- Icon tile `1606:120026`: 56x56, `bg var(--bg/brand,#063196)`, `radius 12`, centered **Briefcase** 28x28 (`1606:120027`, white, asset `fd2ef.svg`). Positioned at the right (RTL start).
- Text `1606:120023` gap 6, right-aligned:
  - **"عندك شركة أو محل قطع غيار؟"** Medium, 16px raw, lh 1.3, text/primary.
  - **"حوّل حسابك لحساب أعمال واشتري بأسعار خاصة. بياناتك الشخصية هتتنقل تلقائياً، هتكمّل بيانات نشاطك والمستندات بس."** Regular `var(--size/base,16px)` lh 1.5 `var(--text/secondary,#555463)`.
- Button `1606:120022` **full width** (310) h 48: **"انضم كموزع أو كشركة"** (primary style).
Mobile vs desktop: card is stacked (icon / text / full-width button) and full-width inside the 24 px inset.

## 2. 1606:120050 — 2 Retail, حساب الأعمال not joined (empty state)

Content `1606:120180` (440x548). Main Content Area `1606:120170` (gap 0).
- Header `1606:120171`: title **"حساب الأعمال"** (no pill), description **"اشتري بأسعار خاصة لنشاطك، واطلب عروض أسعار بملف Excel."**
- Account Content `1606:120175`: `px 24 py 48`, column, `gap 16`, items-center (centered empty state):
  - Illustration **"Hand gestures _ teamwork, team, hands, watch, working together"** `1606:120176`, 140x140, asset `ad801.svg`.
  - **"لسه معندكش حساب أعمال"** Bold `var(--size/xl,20px)` lh 1.3 text/primary, centered (style Heading/H3).
  - **"لو عندك شركة أو محل قطع غيار، افتح حساب أعمال واشتري بأسعار خاصة. المراجعة عادةً بتاخد من ٢ لـ ٤ أيام عمل."** Regular 14 lh 1.5 `var(--text/muted,#6d6c79)` centered.
  - Button `1606:120179` **fixed width 240**, h 48, centered: **"انضم كموزع أو كشركة"**.

## 3. 1651:67296 — 1c Draft, حسابي (continue the request)

Content `1651:67298` (440x821). Header `1651:67300` identical to state 1 (verified: "حسابي", "قم بتحرير أو إكمال معلومات حسابك، بما في ذلك أمان بياناتك.", "تعديل" button). Profile form `1651:67319` structurally identical to state 1 (same node structure/sizes).
Upgrade card `1651:67379` (360x261), same tokens/layout as state 1, copy changed:
- Title **"طلب حساب الأعمال لسه مكتملش"** (Medium 16 lh 1.3).
- Body **"بياناتك محفوظة. كمّل بيانات نشاطك والمستندات وابعت الطلب."**
- Button full width **"كمّل الطلب"**.
- Same Briefcase tile (`fd2ef.svg`).
Draft UI: **no progress bar, no step indicator, no percentage** on mobile. Only the copy says data is saved, and the CTA resumes. Implies a saved draft application that the CTA deep-links back into (at the last step).

## 4. 1651:67037 — 2c Draft, حساب الأعمال (request not finished)

Content `1651:67039` (440x549).
- Header `1651:67041` title row: pill **"لسه مكتملش"** + title **"حساب الأعمال"**; description **"اشتري بأسعار خاصة لنشاطك، واطلب عروض أسعار بملف Excel."**
  - Pill (warning variant) `1651:67147`: h 24, `px 10 py 8`, `radius 100`, gap 4, `bg var(--bg/warning-subtle,#fff6d9)`, text Medium `var(--size/sm,12px)` lh 1.3 `var(--text/warning,#806007)`, icon **"Mail, Email, Letter, Timer, Clock"** 12x12 (asset `4020c.svg`) on the right of the text (icon after the text in DOM, so visually right-side in RTL).
- Empty-state body identical layout to state 2 (px 24 py 48, gap 16, centered):
  - Hand gestures illustration 140 (`ad801.svg`).
  - **"طلبك لسه مكتملش"** (Bold 20).
  - **"بدأت طلب حساب الأعمال ومكملتوش. بياناتك محفوظة، كمّل من مكان ما وقفت وابعت الطلب."** (Regular 14 muted).
  - Button 240 wide **"كمّل الطلب"**.

## 5. 1606:120318 — 3 Pending

Content `1606:120497` (440x1277). Main Content Area `1606:120438` (gap 0).
- Header `1606:120439`: pill **"قيد المراجعة"** (warning variant, Clock icon `4020c.svg`) + **"حساب الأعمال"**; description **"حالة طلب حساب الأعمال وبيانات نشاطك."**
- **Status band** `1606:120445` (408x136): `px 24 py 16`, `border-b 1px border/default`, background = `linear-gradient(180deg, #fff6d9 0%, rgba(255,246,217,0) 100%)` over `var(--bg/surface,#fff)` (warning-subtle fading to white). Contains a HIDDEN `Illustration` instance 75x75 (`1606:120446`, hidden=true, not rendered).
  - **"طلبك قيد المراجعة"** Bold 18 lh 1.3 text/primary.
  - **"استلمنا طلبك يوم ٢٤ نوفمبر ٢٠٢٦. المراجعة عادةً بتاخد من ٢ لـ ٤ أيام عمل، وهنبعتلك إيميل بالنتيجة. لحد ما نوافق على طلبك، تقدر تتسوق عادي بأسعار الموقع."** Medium `var(--size/base,16px)` lh 1.5 `var(--text/muted,#6d6c79)`. (Submitted date is dynamic, Arabic-Indic digits.)
- Account Content `1606:120450` (p 24, gap 24):
  - `Business details` (gap 16):
    - Section title **"بيانات الطلب"** Bold `var(--size/base,16px)` lh 1.3 (Heading/H5).
    - Details table `1606:120453`: `border 1px var(--border/subtle,#f3f3f4)`, `radius 12`, overflow clip. Rows `px 16 py 12`, gap 4, label Regular 16 `text/secondary`, value Medium 16 `text/primary`; **zebra**: odd rows `bg var(--bg/surface-subtle,#f9f9f9)`, even rows transparent. Label stacked above value (mobile; one column).
      1. **نوع الحساب** → **شركة**
      2. **اسم الشركة / النشاط** → **شركة العسال للتجارة والتوريدات ومستلزمات المعدات الزراعية**
      3. **رقم السجل التجاري** → **١٨٤٠٢٣**
      4. **رقم البطاقة الضريبية** → **٥٤٣٢١٧٦٠٩**
      5. **المحافظة** → **الشرقية**
      6. **العنوان** → **٢ شارع الجلاء، الزقازيق**
      7. **اسم المسؤول** → **Mohamed Ali**
      8. **البريد الإلكتروني للنشاط** → **purchasing@elnasr-tractors.com**
    - Section title **"المستندات"** (H5).
    - Documents list (gap 8), each Document card: `border 1px border/subtle`, `radius 8`, `px 16 py 12`, gap 12, row: [link **"عرض"** (Medium 14 lh 1.5 `var(--text/link,#063196)` underlined, on the left)] [text column gap 2: doc label Regular 14 text/secondary + file name Medium 16 text/primary] [icon tile 40x40 `bg brand-subtle #f4f7fd` `radius 8` with `Files/documents-file-text.2` 20px (`6ac8a.svg`), on the right].
      - **صورة السجل التجاري** / **commercial_register_2026.pdf**
      - **صورة البطاقة الضريبية** / **tax_card_elnasr.jpg**
      - No thumbnails; generic file icon for both PDF and JPG.
  - Note `1606:120494` (row gap 8): icon **"Headphones, Customer, support"** 16px (`86fb5.svg`) on the right + text Regular 14 lh 1.5 muted: **"محتاج تعدّل حاجة في طلبك؟ كلمنا على الخط الساخن "** + link **"12384"** (underlined, text/link) + **" أو على "** + link **"واتساب"** (underlined, text/link).
- **No in-app edit in Pending** — edits only via hotline/WhatsApp. No tier, no discount %, no reviewed date shown.

## 6. 1606:120679 — 4 Approved

Content `1680:87241` (440x1537). Main Content Area `1680:87242`.
- Header `1680:87243`: pill **"حساب شركة"** (brand/info variant) + **"حساب الأعمال"**; description **"بيانات حساب الأعمال وأدوات نشاطك."**
  - Brand pill `1680:87246`: h 24, `px 10 py 8`, `radius 100`, gap 4, `bg var(--bg/brand-subtle,#f4f7fd)`, text Medium 12 lh 1.3 `var(--text/link,#063196)`, icon **Briefcase** 12x12 (asset `9229f.svg`, blue variant). Style hint in design: "Primary/700: #3427AC" listed (unused in rendered code).
  - Implies the pill label is account-type driven ("حساب شركة" for company; likely a distributor variant exists, not shown in these frames).
- **Status band** `1680:87249` (408x88): gradient `linear-gradient(180deg, #edfaf0 0%, rgba(237,250,240,0) 100%)` over surface white (success-subtle fade), `border-b border/default`, `px 24 py 16`. Hidden Illustration 75x75 (`1680:87250`).
  - **"حسابك كشركة نشط"** (Bold 18).
  - **"بتشتري دلوقتي بأسعار الشركات على كل المنتجات."** (Medium 16 muted).
  - **No tier name, no discount %, no approval date** shown on mobile.
- Account Content `1680:87254` (p 24, gap 24):
  - **Quick link card** `1680:87256` (360x101): `border 1px border/subtle`, `radius 12`, `p 16`, gap 12, row: [chevron `tabler-icon-chevron-down` 20px rotated 90° (`62ff4.svg`), on the left; points left = "forward" in RTL] [text gap 4: **"طلب عرض سعر"** Bold 16 lh 1.3 text/primary + **"ارفع ملف Excel بالقطع اللي محتاجها واستلم عرض سعر"** Regular 14 lh 1.5 text/secondary] [icon tile 44x44 `bg brand-subtle`, `radius 10`, `Files/documents-file-excel.1` 22px (`394cb.svg`), on the right].
  - Business details: title **"بيانات النشاط"** (H5; was "بيانات الطلب" in pending). Same 8 rows/values and the same 2 documents as Pending (`commercial_register_2026.pdf`, `tax_card_elnasr.jpg`, "عرض" links).
  - Note: **"لتعديل بيانات نشاطك كلمنا على الخط الساخن 12384 أو على واتساب"** (12384 and واتساب as underlined links), headphones icon 16.
- **Cancel business account** section `1680:87309` (408x183), placed OUTSIDE Account Content, at the bottom of Main Content Area: `border-t 1px var(--border/subtle,#f3f3f4)`, `px 16 py 24`, gap 16, no own fill (page bg #f7f8fa shows).
  - **"إلغاء حساب الأعمال"** Medium 16 lh 1.5 text/primary.
  - **"حسابك هيرجع حساب عادي وهتشتري بأسعار الموقع. طلباتك وعناوينك ومفضلاتك هتفضل زي ما هي."** Regular 14 text/secondary (gap 4).
  - "Delete button" `1680:87313`: h 48, `px 24`, **hug width (172)**, NOT full width, positioned at the right (items-end), `bg var(--action/secondary,white)`, no border, label **"الغي حساب الأعمال"** Medium 16 `var(--feedback/danger,#d54033)`.

## 7. 1606:120997 — 5 Rejected, edit in place

Content `1606:121168` (440x1762).
- Header `1606:121118`: pill **"محتاج تعديل"** (danger variant) + **"حساب الأعمال"**; description **"حالة طلب حساب الأعمال وبيانات نشاطك."**
  - Danger pill `1606:121121`: h 24, `px 10 py 8`, `radius 100`, gap 4, `bg var(--action/danger-subtle,#fdf4f3)`, text Medium 12 lh 1.3 `var(--action/danger-hover,#b43227)`, icon **Files/file-blank-checklist** 12x12 (asset `a029d.svg`, rendered with inset -4.17%). Style hint "Alert/Error/200: #B22E23".
- **Status band** `1606:121124` (408x336): gradient `linear-gradient(180deg, #fdf4f3 0%, rgba(253,244,243,0) 100%)` over surface white, `border-b border/default`, `px 24 py 16`. Hidden Illustration 75x75.
  - **"طلبك محتاج تعديل"** (Bold 18).
  - **"صلّح الحاجات اللي تحت وابعت الطلب تاني. لحد ما نوافق، حسابك شغال عادي بأسعار الموقع."** (Medium 16 muted).
  - **Reason box** `1606:121129`: `bg var(--bg/surface,white)`, `radius 8`, `px 16 py 12`, gap 8:
    - **"محتاجين منك تعدّل:"** Medium 16 text/primary.
    - Bullets (row gap 8; 6x6 dot `Dot wrap`, asset `44e74.svg`, on the right top; text Regular 16 lh 1.5 text/secondary):
      - **"صورة البطاقة الضريبية مش واضحة: الصورة مقصوصة من تحت ورقم التسجيل مش باين. صوّرها كاملة في إضاءة كويسة."**
      - **"رقم السجل التجاري اللي كتبته مش مطابق للرقم اللي في صورة السجل."**
      - **"خطاب التفويض ناقصه ختم الشركة."**
- Account Content `1606:121143` (p 24, gap 24) = the **edit-in-place form**:
  - `Group · بيانات النشاط` `1606:121144`: group title **"بيانات النشاط"** (**Regular** 16px raw, lh 1.3, text/primary; NOT bold here). Body: `bg var(--bg/surface-subtle,#f9f9f9)`, `px 12 py 16`, gap 16, no radius. Sub-groups Company / Numbers / Location / Contact each gap 16. All fields required (red **"*"** `var(--feedback/danger,#d54033)` after label). Label Medium 14 lh 1.5; input h 48, `px 12 py 8`, `bg surface white`, `border 1px border/default`, input-field shadow, value Regular 16 text/primary, no radius.
    - **اسم الشركة / النشاط \*** → "شركة العسال للتجارة والتوريدات ومستلزمات المعدات الزراعية" (text wraps past the 48px box in Figma; design artefact).
    - **رقم السجل التجاري \*** → "١٨٤٥٢٣" — **error state**: `border 1px var(--border/danger,#d54033)` + hint row (gap 6, right-aligned): **"الرقم مش مطابق للرقم اللي في صورة السجل التجاري."** Regular 14 `feedback/danger` + **Warning** icon 16 (`819dd.svg`).
    - **رقم البطاقة الضريبية \*** → "٥٤٣٢١٨٧٦٠"
    - **المحافظة \*** → select "الشرقية" with `tabler-icon-chevron-down` 16 (`0092d.svg`) on the left; `pl 12 pr 16`, gap 8.
    - **العنوان \*** → "١٢ شارع الجلاء، الزقازيق"
    - **اسم المسؤول \*** → "Mohamed Ali"
    - **البريد الإلكتروني للنشاط \*** → "purchasing@elnasr-tractors.com"
    - No "نوع الحساب" field in the edit form (account type not editable on resubmit).
  - `Group · المستندات` `1606:121158`: title **"المستندات"** (Regular 16 lh 1.3). Body `bg surface-subtle`, `px 12 py 16`. Documents list gap 16. Each Upload Field: label Medium `var(--size/sm,12px)` lh 1.3 (+ red "*" when required), gap 8, then a **File Chip** (`radius 8`, `p 12`, gap 12, row):
    1. **"صورة السجل التجاري \*"** — OK chip: `bg surface white`, `border 1px border/default`; [**Remove** X 20px (`10728.svg`) on the left] [text gap 4: **"commercial_register_2026.pdf"** Medium 14 text/primary + **"١٫٢ ميجا · معاينة"** Regular 12 text/muted] [file icon tile `p 8`, `radius 8`, `bg brand-subtle #f4f7fd`, **Files/Documents, File, Pdf** 24px (`1f9a7.svg`)].
    2. **"صورة البطاقة الضريبية \*"** — ERROR chip: `bg var(--bg/danger-subtle,#fdf4f3)`, `border 1px var(--border/danger,#d54033)`; [Retry: **"تغيير الملف"** Medium `var(--size/xs,10px)` lh 1.3 `letter-spacing var(--letter-spacing/wide,0.5px)` `text/link` + **Arrow, Repeat, Rotate** 16 (`7ad08.svg`), gap 4] [**"tax_card_elnasr.jpg"** Medium 14 + error **"الصورة مقصوصة ورقم التسجيل مش باين. ارفع صورة كاملة وواضحة."** Regular 12 feedback/danger] [file icon tile `bg surface white`, **Files/Documents, File, Warning** 24 (`68017.svg`)].
    3. **"خطاب تفويض (اختياري)"** (optional, no asterisk) — ERROR chip: **"authorization_letter.pdf"** + **"الخطاب ناقصه ختم الشركة. ارفع نسخة مختومة."**, same "تغيير الملف" retry + warning file icon.
  - Actions `1606:121166`: full-width (360) primary button h 48 **"أعد إرسال الطلب"**.
- Edit-in-place behaviour: the rejected page itself becomes the editable form, pre-filled with the submitted data; per-field and per-document rejection messages are attached to the specific field/document; the user fixes and resubmits from the same page (no separate wizard). Note the authorization letter (optional doc) is present here but absent in the pending/approved document lists.

## 8. 1606:121477 — 6 Pending again (after resubmit)

Content `1606:121657` (440x1327).
- Header `1606:121598`: identical to Pending (pill **"قيد المراجعة"** warning + Clock icon; **"حساب الأعمال"**; **"حالة طلب حساب الأعمال وبيانات نشاطك."**).
- Status band `1606:121604` (408x186), warning gradient (#fff6d9 fade), hidden Illustration:
  - **"استلمنا التعديلات وطلبك قيد المراجعة تاني"** (Bold 18).
  - **"بعت التعديلات يوم ٢٦ نوفمبر ٢٠٢٦. المراجعة عادةً بتاخد من ٢ لـ ٤ أيام عمل، وهنبعتلك إيميل بالنتيجة. لحد ما نوافق، تقدر تتسوق عادي بأسعار الموقع."** (Medium 16 muted).
  - **Request history line** (new): **"سجل الطلب: اتبعت ٢٤ نوفمبر · محتاج تعديل ٢٥ نوفمبر · اتعدّل واتبعت ٢٦ نوفمبر"** Regular `var(--size/md,14px)` lh 1.5 text/muted.
- Account Content `1606:121610` (same layout as Pending):
  - Title **"بيانات الطلب (بعد التعديل)"** (H5).
  - Same 8 rows: نوع الحساب شركة / اسم الشركة … / رقم السجل التجاري **١٨٤٠٢٣** (corrected) / رقم البطاقة الضريبية **٥٤٣٢١٧٦٠٩** / المحافظة الشرقية / العنوان **٢ شارع الجلاء، الزقازيق** / اسم المسؤول Mohamed Ali / purchasing@elnasr-tractors.com.
  - المستندات: **صورة السجل التجاري / commercial_register_2026.pdf**; **صورة البطاقة الضريبية / tax_card_elnasr_v2.jpg** (re-uploaded version). Authorization letter NOT listed.
  - Note: **"محتاج تعدّل حاجة في طلبك؟ كلمنا على الخط الساخن 12384 أو على واتساب"**.

## 9. 1606:123355 — Delete 1b, حساب الأعمال (cancel business account)

Content `1680:87314`. **Visually identical to 4 Approved** (both content screenshots compared side by side: same header with "حساب شركة" pill, green status band, quick link, details, documents, note and the bottom "إلغاء حساب الأعمال" section with the white "الغي حساب الأعمال" danger-text button `1680:87386`). The frame is the flow's starting screen: the entry point is the Cancel section at the bottom of the Approved page. No pressed/hover state is drawn.

## 10. 1606:123548 — Delete 2b Confirm popup

Underlying content `1680:87387` = Approved page (unchanged). `Overlay` `1606:123631` (440x1024, viewport-sized):
- Scrim: `bg var(--bg/scrim, rgba(12,10,32,0.2))` + `backdrop-blur 6px` (effect style "OVerlay/Popup": BACKGROUND_BLUR radius 12). Sampled rendered colour ~#c7c8cd.
- **Centered modal, NOT a bottom sheet**: dialog aligned to top with `pt 200` (y=200 in a 1024 viewport), width **408** (16 px side gutters), `bg surface white`, **no radius**, `drop-shadow 0 3px 4px rgba(0,0,0,0.05)` (style "Container": DROP_SHADOW #0000000D, y 3, blur 8), `pt 40 pb 24 px 20`, gap 32, items-center. Height 504.
  - Title **"متأكد إنك عايز تلغي حساب الأعمال؟"** Bold 20px raw, lh 1.3, text/primary, centered.
  - Description **"حسابك هيرجع حساب عادي. لو حبيت ترجع، تقدر تقدّم تاني في أي وقت."** Regular 16 lh 1.5 text/muted, centered (gap 12).
  - Body (gap 16):
    - "What you lose" box: `bg var(--bg/danger-subtle,#fdf4f3)`, `radius 8`, `p 16`, gap 8, right-aligned, 14px:
      - **"هتفقد:"** Medium 14 text/primary
      - **"•  أسعار الشركات وأدوات حساب الأعمال"**
      - **"•  عروض الأسعار اللي لسه مفتوحة هتتلغي"**
      - **"•  بيانات نشاطك والمستندات اللي رفعتها"** (bullet glyph inline, two spaces; Regular 14 text/secondary)
    - **"طلباتك وعناوينك ومفضلاتك هتفضل في حسابك. والفواتير الضريبية بتفضل محفوظة، ونقدر نبعتهالك لو طلبتها على 12384."** Regular 14 text/secondary, right-aligned.
    - Actions (column gap 12, both full width 368, h 48):
      - Destructive: `bg var(--feedback/danger,#d54033)`, label **"الغي حساب الأعمال"** white Medium 16.
      - Cancel: `bg var(--action/secondary,white)`, label **"تراجع"** Medium 16 `var(--action/secondary-text,#0c0a20)` (no border).
- No close (X) icon on the dialog.

## 11. 1606:123646 — Delete 3b Business account cancelled

Underlying content `1606:123648` = **state 2 empty state** (header "حساب الأعمال" without pill, Hand gestures illustration, "لسه معندكش حساب أعمال", "لو عندك شركة أو محل قطع غيار، افتح حساب أعمال واشتري بأسعار خاصة. المراجعة عادةً بتاخد من ٢ لـ ٤ أيام عمل.", button "انضم كموزع أو كشركة"). So after cancellation the user is back to Retail/not-joined.
Overlay `1606:123660` = success popup (same scrim/modal tokens as 2b, height 382):
- Illustration **"Task management _ website, browser, window, checkmark, checklist, list"** instance `1606:123662` (main component 549:16211, default 240), rendered **120x120**, asset `b26c0.svg`.
- Title **"اتلغى حساب الأعمال"** (Bold 20, centered).
- Description **"حسابك دلوقتي حساب عادي وبتشتري بأسعار الموقع. تقدر تقدّم على حساب أعمال تاني في أي وقت."** (Regular 16 muted, centered).
- Full-width primary button **"تمام"** (368 x 48).
- Outcome is a modal confirmation, not a toast.

---

## Tokens (exact, as get_design_context reports them)

Colours
- `var(--bg/surface, white)` — cards, header, content, modal, inputs (edit form), reason box
- `var(--bg/surface-subtle, #f9f9f9)` — disabled profile inputs, zebra rows, rejected-form group bodies
- `var(--bg/field, #f3f3f4)` — "تعديل" button bg
- `var(--bg/brand, #063196)` — upgrade-card icon tile
- `var(--bg/brand-subtle, #f4f7fd)` — upgrade card bg, approved pill bg, document/quick-link icon tiles, PDF chip icon tile
- `var(--bg/warning-subtle, #fff6d9)` — pending/draft pill bg; status gradient start #fff6d9
- `var(--action/danger-subtle, #fdf4f3)` — rejected pill bg; rejected status gradient start #fdf4f3
- `var(--bg/danger-subtle, #fdf4f3)` — error file chip bg, "هتفقد" box
- success status gradient start **#edfaf0** (raw rgb(237,250,240), no token name given)
- `var(--bg/scrim, rgba(12,10,32,0.2))` — popup overlay
- `var(--border/default, #e4e3e5)` — page shell borders, inputs, status-band bottom border
- `var(--border/subtle, #f3f3f4)` — upgrade card, details table, document cards, quick link, cancel-section top border
- `var(--border/danger, #d54033)` — error input / error file chip
- `var(--text/primary, #0c0a20)`, `var(--text/secondary, #555463)`, `var(--text/muted, #6d6c79)`
- `var(--text/link, #063196)` — "عرض", 12384, واتساب, approved pill text, "تغيير الملف"
- `var(--text/warning, #806007)` — pending/draft pill text
- `var(--action/danger-hover, #b43227)` — rejected pill text
- `var(--feedback/danger, #d54033)` — required "*", error hints, cancel-button text, destructive popup button bg
- `var(--action/primary, #063196)` / `var(--action/primary-text, white)` — primary buttons
- `var(--action/secondary, white)` / `var(--action/secondary-text, #0c0a20)` — secondary buttons ("تراجع", "الغي حساب الأعمال" outline-less text button, "تعديل" text)
- Page background behind the content (sampled): #f7f8fa (token not exposed in these nodes)

Typography (family `var(--font/family/arabic,'thmanyah_sans')`; letter-spacing `var(--letter-spacing/normal,0px)`)
- Page title: Bold 18px raw, lh 1.3
- Status title: Bold 18, lh 1.3
- Empty-state title / popup title: Bold `var(--size/xl,20px)` (popup uses raw 20px), lh 1.3 (Heading/H3)
- Section title (read view): Bold `var(--size/base,16px)` lh 1.3 (Heading/H5)
- Section title (rejected edit form): Regular 16px raw lh 1.3
- Upgrade-card title: Medium 16px raw, lh 1.3
- Body/Base: Regular 16 lh 1.5; Body/Base Medium: Medium 16 lh 1.5 (status descriptions, buttons, values)
- Body/Small: Regular `var(--size/md,14px)` lh 1.5; Body/Small Medium: Medium 14 lh 1.5 (form labels)
- Body/XSmall: Regular `var(--size/sm,12px)` lh 1.5 (file meta/error)
- Label/Base: Medium `var(--size/sm,12px)` lh 1.3 (pills, "تعديل", upload-field labels)
- Label/Small: Medium `var(--size/xs,10px)` lh 1.3, `var(--letter-spacing/wide,0.5px)` ("تغيير الملف")
- Weights: `var(--font/weight/regular)`, `var(--font/weight/medium)`, `var(--font/weight/bold)`

Radii: upgrade card 12; upgrade icon tile 12; details table 12; quick-link card 12; quick-link icon tile 10; document cards 8; document icon tile 8; reason box 8; "هتفقد" box 8; file chips 8; status pills 100 (full); **buttons, inputs, account cards, modal: 0 (square)**.

Effects
- Input field: DROP_SHADOW #2C363506, 0 1 1.5 (rendered as `drop-shadow 0 1px 0.75px rgba(44,54,53,0.03)` or `shadow 0 1px 1.5px`)
- Container (modal): DROP_SHADOW #0000000D, 0 3 8 (rendered `drop-shadow 0 3px 4px rgba(0,0,0,0.05)`)
- OVerlay/Popup: BACKGROUND_BLUR 12 (rendered `backdrop-blur 6px`)

Spacing summary (mobile): page gutter 16; content-card padding 24; status band `16/24`; card inner gaps 16/24; pill `h24 px10 py8 gap4`; buttons h48 px24; edit button h32 px12; modal `pt40 pb24 px20`, gap 32, top offset 200, width 408.

## Assets (content areas only; deduplicated)

All are SVG (asset URLs end in .svg). None downloaded.

| Layer name | Node id(s) | Rendered size | Frames | Token |
|---|---|---|---|---|
| pen-edit.2 ("تعديل" button) | 1606:119944, 1651:67302 | 16x16 | 1, 1c | 2f4ec.svg |
| Briefcase (upgrade card, white) | 1606:120027, 1651:67381 | 28x28 (in 56 tile) | 1, 1c | fd2ef.svg |
| Briefcase (approved pill, blue) | I1680:87246;734:30697 (+1b/2b copies 1680:87319, 1680:87392) | 12x12 | 4, 1b, 2b | 9229f.svg |
| Hand gestures _ teamwork, team, hands, watch, working together (illustration) | 1606:120176, 1651:67046, 1606:123655 | 140x140 | 2, 2c, 3b (underlay) | ad801.svg |
| Mail, Email, Letter, Timer, Clock (pending/draft pill) | I1651:67147;734:30643, I1606:120442;734:30643, I1606:121601;734:30643 | 12x12 | 2c, 3, 6 | 4020c.svg |
| Files/documents-file-text.2 (document tile) | 1606:120486/120493, 1680:87298/87305, 1606:121646/121653 (+1b/2b) | 20x20 (in 40 tile) | 3, 4, 6, 1b, 2b | 6ac8a.svg |
| Headphones, Customer, support (note) | 1606:120496, 1680:87308, 1606:121656 (+1b/2b) | 16x16 | 3, 4, 6, 1b, 2b | 86fb5.svg |
| tabler-icon-chevron-down (quick link, rotated 90°) | 1680:87257 (+1680:87330, 1680:87403) | 20x20 | 4, 1b, 2b | 62ff4.svg |
| Files/documents-file-excel.1 (quick link) | 1680:87262 (+1680:87335, 1680:87408) | 22x22 (in 44 tile) | 4, 1b, 2b | 394cb.svg |
| Files/file-blank-checklist (rejected pill) | I1606:121121;734:30700 | 12x12 | 5 | a029d.svg |
| Dot wrap (reason bullet) | 1606:121133, 1606:121137, 1606:121141 | 6x6 | 5 | 44e74.svg |
| Warning (field error hint) | I1606:121151;734:24185 | 16x16 | 5 | 819dd.svg |
| tabler-icon-chevron-down (governorate select) | I1606:121154;734:24563 | 16x16 | 5 | 0092d.svg |
| Remove (file chip X) | I1606:121163;1580:35081 | 20x20 | 5 | 10728.svg |
| Files/Documents, File, Pdf (OK file chip) | I1606:121163;1580:35088 | 24x24 | 5 | 1f9a7.svg |
| Arrow, Repeat, Rotate ("تغيير الملف") | I1606:121164;1580:35105, I1606:121165;1580:35105 | 16x16 | 5 | 7ad08.svg |
| Files/Documents, File, Warning (error file chip) | I1606:121164;1580:35117, I1606:121165;1580:35117 | 24x24 | 5 | 68017.svg |
| Task management _ website, browser, window, checkmark, checklist, list (success illustration; component 549:16211) | 1606:123662 | 120x120 (component default 240) | 3b | b26c0.svg |
| Illustration (status band) — HIDDEN | 1606:120446, 1680:87250, 1606:121125, 1606:121605 (+1b/2b) | 75x75 | 3, 4, 5, 6 | not exported (hidden=true) |

Notes: the briefcase exists in two colour exports (fd2ef white 28 px vs 9229f blue 12 px); the generic document icon (6ac8a) is used for both PDF and JPG in read views, while the edit view uses the specific PDF (1f9a7) / warning (68017) icons. No raster images, no logos, no thumbnails in content areas.

## Implied backend capabilities

1. **B2B application entity per customer** with status enum: none, draft, pending (submitted), needs_changes (rejected-with-reasons), pending_resubmitted, approved (active), cancelled. Retail is "none" or "cancelled".
2. **Account type** on the application (شركة shown; the join CTA "انضم كموزع أو كشركة" implies company vs distributor). Approved pill label is driven by type ("حساب شركة").
3. **Draft persistence**: partial application saved server-side ("بياناتك محفوظة"), resumable from both حسابي (upgrade card variant) and حساب الأعمال (empty-state variant) via "كمّل الطلب"; resume at last step. No progress % needed on mobile.
4. **Personal data carry-over** from the customer account into the application ("بياناتك الشخصية هتتنقل تلقائياً").
5. **Business fields**: company/activity name, commercial register no., tax card no., governorate (select, source list), address, contact person name, business email. All required in the edit form.
6. **Documents**: commercial register image (required), tax card image (required), authorization letter (optional). Store filename, size (shown as "١٫٢ ميجا"), MIME (pdf/jpg), preview/view URL ("عرض"/"معاينة"), versioning on re-upload (tax_card_elnasr_v2.jpg), remove/replace.
7. **Review workflow (admin)**: approve, or request changes with a **general reason list** (bullets) **plus per-field errors** (e.g. register number mismatch) **and per-document rejection notes**; customer email notification of the result ("وهنبعتلك إيميل بالنتيجة").
8. **Resubmission**: the customer edits in place and resubmits ("أعد إرسال الطلب"); re-enters pending with a resubmitted date.
9. **Status history / timeline**: submitted date, needs-changes date, resubmitted date ("سجل الطلب: اتبعت ٢٤ نوفمبر · محتاج تعديل ٢٥ نوفمبر · اتعدّل واتبعت ٢٦ نوفمبر"), rendered with Arabic-Indic digits and Arabic month names.
10. **Pending lock**: no self-edit while pending/approved; changes only via hotline 12384 / WhatsApp (both configurable links, not hardcoded).
11. **Approved effects**: customer moved to a B2B customer group / company pricing ("بأسعار الشركات على كل المنتجات"); access to "طلب عرض سعر" (Excel RFQ upload) tool. No tier name or discount % shown on mobile frames.
12. **Cancel business account** (customer self-service): reverts the customer to retail pricing/group; cancels open quotations (RFQs) ("عروض الأسعار اللي لسه مفتوحة هتتلغي"); removes business data and uploaded documents ("بيانات نشاطك والمستندات اللي رفعتها"); keeps orders, addresses, wishlist; **retains tax invoices** (available on request via 12384); allows re-application later ("تقدر تقدّم تاني في أي وقت"). Needs a POST + form key (CSRF) and a confirm step.
13. **Review SLA copy** "من ٢ لـ ٤ أيام عمل" (should be admin-configurable, not hardcoded).
14. Retail shopping continues at site prices during pending/needs-changes.

## Gaps / open questions
- No mobile account navigation in these frames (see 0.1). The mobile account menu (and the "حساب الأعمال" entry + Briefcase icon there) must come from another frame (burger drawer / bottom nav).
- No distributor variant, tier name, or discount % on mobile.
- Hidden 75x75 status "Illustration" in every status band: hidden, so not rendered. Do not implement unless Figma un-hides it.
- 1b has no visual difference from 4 Approved. It only marks the flow start.
- Rejected form company-name value overflows its 48 px input in Figma (a design artefact; real input would be single-line or a textarea).


# Appendix 2 — Prices DESKTOP full inventory

# B2B Prices — desktop Figma inventory (file 6FRlQfPIncVUvNiJLn2kbT)

Read-only inventory. All 8 frames read (metadata + design context on price sub-nodes + full-frame screenshots).
Frame names in Figma (verbatim, they state the intent):

| # | Node | Figma frame name |
|---|------|------------------|
| 1 | 1605:113754 | `B2B/Prices · 1 PDP — guest / retail` |
| 2 | 1605:114650 | `B2B/Prices · 2 PDP — pending (retail price, no teaser)` |
| 3 | 1605:115537 | `B2B/Prices · 3 PDP — approved company (business price, no tier)` |
| 4 | 1606:116424 | `B2B/Prices · 4 PDP — approved distributor (business price, no tier)` |
| 5 | 1606:124871 | `B2B/Prices · 5 PDP — approved company in a tier (tier discount)` |
| 6 | 1606:117311 | `B2B/Prices · 6 Cart — approved company (business prices, no tier)` |
| 7 | 1606:125752 | `B2B/Prices · 7 Cart — approved company in a tier (all lines discounted + وفّرت)` |
| 8 | 1606:117779 | `B2B/Prices · 8 Home — approved company (business prices, no tier)` |

PDP frames are 1440x1500 (clip of a 2763px page); content below y=1500 (tabs table, "New arrivals" related cards) is outside the visible frame.
All frames show a logged-in user "Karim" in the header (so "guest / retail" = a logged-in retail customer with no B2B application, not an anonymous visitor).

**Important negative finding:** there is NO price label/badge text anywhere in these frames — no "سعر الأعمال", no "سعر الموزع", no tier name, no "join as business to get prices" teaser inside the buy box, no pending notice. The B2B states are expressed only through (a) which price is struck, (b) the image promo % pill, (c) the quantity control, and (d) the header "Business Button".

---

## Frame 1 — PDP guest / retail (1605:113754)

Buy box = `1605:113920` (480x748, left column; product image column `1605:114072` 816 wide on the right of it in LTR coordinates — in RTL render the buy box is on the LEFT of the page and image gallery on the RIGHT, as the screenshot shows).

Order top→bottom inside buy box (`1605:113921`, gap 28):
1. Category label pill `1605:113925` ("Trends" gradient chip with TrendUp icon + "بساتم" link text) — above title.
2. Title `1605:113935`: "بستم جوندير 106.5 مم بنز 35 مم كبسولة تركي" — 24px bold, `--text/primary`.
3. **Price row** `1605:113936` (directly BELOW title, gap 12 from title block, row gap 12, align center, right-aligned in RTL):
   - Final price `1605:113940`: **"849.99 ج.م"** — `--text/brand #063196`, 24px (`--size/2xl`), bold, lh 1.3 (style Heading/H2). Sits at the inline-START (right in RTL).
   - Struck list price `1605:113937`/`1605:113938`: **"896.25 ج.م"** — `--text/price-sale #d54033`, 18px (`--size/lg`), medium, lh 1.3 (Heading/H4), with a strike line drawn as a separate vector `1605:113939` "Vector 7" (96x0.5, asset 9a602.svg) at vertical centre (+0.75px). Sits at inline-END (left of final price in RTL).
   - Currency text: "ج.م" after the number, same style as the number.
4. Divider (`Vector 8`, ec373.svg), reviews row ("(3,171 تقييم)" + "4.5" + 5 stars), divider.
5. Info tabs row: "التوفر في المخزون  متوفر" (متوفر in `--feedback/success #049228`) | "رقم المنتج  632".
6. **Quantity + ATC** `1605:113983` (gap 12): quantity **dropdown** `1605:113984` "Tab - Option" (83x48, text "1" + chevron-down 20px ceb67.svg, px 24, gap 8) + primary button `1605:113988` "اضافة الي عربة التسوق" (bag icon 99fa7.svg).
7. "خيارات المنتج" box (shipping/payment/returns) — unchanged in all frames.

Image gallery: **Promo Label** pill `1605:114100` on the main image, top-right corner (x=722,y=24 in 816 frame): **"خصم 5%"** (visible). 849.99 vs 896.25 = 5.16% → it is the list-vs-sale %.

Header: **"Business Button"** `1605:113839` (181x40) visible next to the profile chip: text **"انضم كموزع أو كشركة"** + briefcase icon in a 28px circle. This is the only B2B teaser/upsell in the retail state (it is in the header, not the price block).

Related products (`New arrivals section`, below the 1500 clip): cards carry Promo Labels "12% خصم" / "18% خصم" (visible) and placeholder price "$1,399.00" — out of visible area, catalogue only.

## Frame 2 — PDP pending B2B application (1605:114650)

Buy box `1605:114816` is structurally and visually **identical to frame 1**: "849.99 ج.م" brand + struck "896.25 ج.م" price-sale, quantity dropdown "1", ATC button, Trends label, promo pill "خصم 5%" on image (visible, `1605:114996`).

Only delta: header **Business Button `1605:114735` is hidden** (`hidden="true"`, along with its text) → search bar shifts (Left Menu x 482.4 → 385.9). No pending notice anywhere (frame name says "no teaser").

## Frame 3 — PDP approved company, no tier (1605:115537)

Buy box `1605:115703`, top container `1605:115704`:
- Trends label + title unchanged (title still 24 bold).
- **Price row `1605:115719`: single price "810.00 ج.م"** `1605:115723` — `--text/brand #063196`, 24px bold, lh 1.3. **No struck price** (the "Original Price" container `1605:115720`, 95x23, exists but is hidden). No label.
- **Quantity control = Quantity Stepper `1605:115767`** (148x48, justify-between, px 14, py 16, bg `--bg/surface`, border 1px `--border/default`, shadow Shadow/Input): Plus icon (20px, instance of component 488:37827) at x=14, value **"25"** (16 medium `--text/primary`) centred, Minus icon (488:37789) at x=114. As rendered: "+" on the left, "25" centre, "—" on the right.
- ATC button shrinks to 320 wide (stepper 148 + gap 12).
- Image **Promo Label `1605:115883` "خصم 10%" is hidden**; all 6 related-card Promo Labels hidden too.
- Header: no Business Button node at all.

## Frame 4 — PDP approved distributor, no tier (1606:116424)

Identical layout to frame 3. Delta: **price "699.00 ج.م"** (`1606:116610`, brand 24 bold); struck container `1606:116607` hidden; image promo label `1606:116770` **"خصم 15%" hidden**; related-card promo labels hidden; stepper "25"; no Business Button. No "distributor" label/badge anywhere — company vs distributor differ ONLY by the price value (810 vs 699).

## Frame 5 — PDP approved company in a tier (1606:124871)

Buy box `1606:125037` (480x704 — 44px shorter):
- **Trends/category label pill removed** (title block `1606:125041` now contains only the title).
- Title `1606:125052` unchanged text/style.
- **Price row `1606:125053`** (gap 12): final **"729.00 ج.م"** `1606:125057` (`--text/brand`, 24 bold) + struck **"810.00 ج.م"** `1606:125055` (`--text/price-sale #d54033`, 18 medium, strike vector `1606:125056` asset ecc79.svg, 95x0.495). → the struck value is the **company business price (810.00 = frame 3 price)**, NOT the retail list price (896.25). 729 = 810 × 0.90.
- Image **Promo Label `1606:125218` visible: "خصم 10%"** = the tier discount % (vs business price). Related-card promo labels visible again ("12% خصم"/"18% خصم").
- Stepper "25", ATC 320 wide, no Business Button.
- No tier name, no "tier" text, no discount line in the buy box — the only tier indicators are the struck business price + the image "خصم 10%" pill.

## Frame 6 — Cart, approved company, no tier (1606:117311)

Layout: cart section right (in RTL) `1606:117573` 816 wide; order summary left `1606:117459` 612 wide.

Cart header: "عربة التسوق لديك" (title) + "مسح الكل" (clear all, red).

3 line items (`Card - Cart Product`, 720x140, border 1px `--border/default`, px 12, gap 16):
| Line | Name | Unit price shown | Qty |
|---|---|---|---|
| 1 `1606:117580` | ديسك دبرياج | **765.00 ج.م** | 1 |
| 2 `1606:117618` | طلمبة زيت فائقة التحمل من DIESEL HOUSE، تضمن تدفقاً مثالياً للزيت وتزييت كامل لأجزاء المحرك في أشق ظروف التشغيل. | **720.00 ج.م** | 1 |
| 3 `1606:117656` | بستم جوندير 106.5 مم بنز 35 مم كبسولة تركي | **810.00 ج.م** | 1 |

- Price: single value, `--text/brand #063196` 24 bold lh 1.3, right-aligned under the name (row `Price and Buttons`, justify-end). A hidden "Discounted price" layer (`1606:117691`, struck 810.00) exists in line 3 → same component has the struck variant.
- No separate row total; no struck price; no per-line savings. (Qty is 1 on every line, so unit vs row total is not disambiguated by the design.)
- Left column per line: trash button (32x32, border, radius 4) above a Quantity Stepper (148x48, "1").
- Product thumbnail 108x108, bg `--bg/field #f3f3f4` — catalog image.

Order summary `1606:117477` ("ملخص الطلب"):
| Row | Label (regular 16, `--text/secondary #555463`) | Value |
|---|---|---|
| Subtotal | "المجموع الفرعي (3 منتجات)" | "2,295.00 ج.م" (16 medium, `--text/primary`) |
| Shipping | "مصاريف الشحن" | "0 ج.م (مجانا)" (16 medium, `--text/success #049228`) |
| Total | "المجموع الكلي" (18 medium `--text/secondary`) | "2,295.00 ج.م" (20 bold `--text/link #063196`) |
Button "المتابعة الي الدفع". Below: coupon box "لديك كوبون؟" and "خطط التقسيط المتاحة" (unchanged between 6 and 7).

## Frame 7 — Cart, company in a tier (1606:125752)

Lines (struck business price + tier price, on every line):
| Line | Struck (business) | Final (tier) |
|---|---|---|
| 1 `1606:126027` ديسك دبرياج | **765.00 ج.م** (`1606:126221`) | **688.50 ج.م** (`1606:126062`) |
| 2 `1606:126065` طلمبة زيت … | **720.00 ج.م** (`1606:126224`) | **648.00 ج.م** (`1606:126100`) |
| 3 `1606:126103` بستم جوندير … | **810.00 ج.م** (`1606:126139`) | **729.00 ج.م** (`1606:126141`) |

- All exactly −10%. Styling identical to PDP: final 24 bold `--text/brand`; struck 18 medium `--text/price-sale #d54033` + strike vector (line 3: 7b192.svg). Order in RTL: final price at inline-start (right), struck to its left, gap 12.
- No per-line "وفّرت"/savings text — savings appear ONLY in the summary.

Order summary `1606:125918`:
| Row | Label | Value |
|---|---|---|
| Subtotal | "المجموع الفرعي (3 منتجات)" (`--text/secondary`) | **"2,295.00 ج.م"** (`--text/primary` medium) — i.e. sum of BUSINESS prices, pre-tier |
| Shipping | "مصاريف الشحن" | "0 ج.م (مجانا)" (`--text/success`) |
| **Saved row** `1606:125934` (NEW, between shipping and total, own divider) | **"وفّرت"** — 16 regular, `--text/success #049228` | **"- 229.50 ج.م"** — 16 medium, `--text/success #049228` (note literal "- " prefix with a space) |
| Total | "المجموع الكلي" | **"2,065.50 ج.م"** (20 bold `--text/link`) = 2,295.00 − 229.50 |

Summary panel grows 316 → 372 (one 24px row + 16 gap + divider + 16 gap).

## Frame 8 — Home, approved company, no tier (1606:117779)

Visible sections (1440x3050 clip of 5951): hero banner, "تصفح جميع الماركات", vehicle finder "بتدور علي ايه؟", "الفئات الأكثر بحثا" (category cards with "تصفح الكل", no prices), **"الأكثر مبيعا"** product carousel (`Flash Deals Section` `1606:118203`, 6 `Card - Product` instances), start of "عروض مميزة".

Product card (component instance, e.g. `1606:118212`, 260x402): image 260x260 (`--bg/field`), like button; name 18 medium 2 lines ellipsis; rating "4.2" + "(٢٥٨ مبيع)" + stars; **Price and Button row**: price text **"900 ج.م"** — 16px (`--size/base`) medium, lh 1.5, `--text/primary #0c0a20` (NOT brand blue), at inline-start (right); round add button 36px `--action/primary` with Plus 16px at inline-end (left).
Visible prices: 540 ج.م, 540 ج.م, 900 ج.م, 1170 ج.م, 2070 ج.م (no decimals, no struck price).
- Card component has **no struck-price layer and no promo label layer** (the only hidden child is a "Label" chip). So for a B2B no-tier customer the home card shows one business price, no strike, no badge, no label.
- Buyer section (`1606:118009`, horizontal cards 532x140) and Top Products cards are below the 3050 clip → not visible in this frame.

---

## Deltas between audience states

| Element | 1 Retail | 2 Pending | 3 Company no tier | 4 Distributor no tier | 5 Company in tier |
|---|---|---|---|---|---|
| Header "انضم كموزع أو كشركة" button | **visible** | hidden | absent | absent | absent |
| Category/Trends pill above title | visible | visible | visible | visible | **removed** |
| Final price (brand 24 bold) | 849.99 | 849.99 | **810.00** | **699.00** | **729.00** |
| Struck price (price-sale 18 medium) | 896.25 (list) | 896.25 (list) | none | none | **810.00 (business price)** |
| Price label / badge text | none | none | none | none | none |
| Image promo pill (`--feedback/danger`) | "خصم 5%" visible | "خصم 5%" visible | hidden ("خصم 10%") | hidden ("خصم 15%") | **"خصم 10%" visible (tier %)** |
| Related-card promo pills | visible | visible | hidden | hidden | visible |
| Quantity control | dropdown "1" + chevron, 83px | dropdown "1" | **stepper +/−, "25", 148px** | stepper "25" | stepper "25" |
| ATC button width | 385 | 385 | 320 | 320 | 320 |
| Pending notice | — | none | — | — | — |

| Cart element | 6 Company no tier | 7 Company in tier |
|---|---|---|
| Line price | business unit price only (765 / 720 / 810) | struck business + tier (765→688.50, 720→648.00, 810→729.00) |
| Subtotal | 2,295.00 | 2,295.00 (unchanged: pre-tier business sum) |
| "وفّرت" row | absent | "- 229.50 ج.م", green |
| Total | 2,295.00 | 2,065.50 |
| Per-line savings | none | none |

---

## Tokens (exact, as returned by design context)

Typography (font family always `var(--font/family/arabic, 'thmanyah_sans')`, letter-spacing `var(--letter-spacing/normal, 0px)`):
| Use | Size var | Weight var | LH | Colour | Figma text style |
|---|---|---|---|---|---|
| PDP/cart final price | `--size/2xl` 24px | `--font/weight/bold` 700 | 1.3 | `--text/brand` #063196 | Heading/H2 |
| PDP/cart struck price | `--size/lg` 18px | `--font/weight/medium` 500 | 1.3 | `--text/price-sale` #d54033 | Heading/H4 |
| Home card price | `--size/base` 16px | medium 500 | 1.5 | `--text/primary` #0c0a20 | Body/Base Medium |
| Promo pill text | `--size/md` 14px | medium | 1.3 | `--text/inverse` white | Label/Large |
| Business button text | `--size/md` 14px | medium | 1.3 | `--text/primary` | Price/Small |
| Summary title "ملخص الطلب" | `--size/xl` 20px | bold | 1.3 | `--text/primary` | Heading/H3 |
| Summary row label | `--size/base` 16 | regular 400 | 1.5 | `--text/secondary` #555463 | Body/Base |
| Summary row value | `--size/base` 16 | medium | 1.5 | `--text/primary` | Body/Base Medium |
| Shipping value "0 ج.م (مجانا)" | 16 | medium | 1.5 | `--text/success` #049228 | |
| **وفّرت label** | 16 | regular | 1.5 | `--text/success` #049228 | Body/Base |
| **وفّرت value "- 229.50 ج.م"** | 16 | medium | 1.5 | `--text/success` #049228 | Body/Base Medium |
| Total label "المجموع الكلي" | `--size/lg` 18 | medium | 1.3 | `--text/secondary` | Heading/H4 |
| Total value | `--size/xl` 20 | bold | 1.3 | `--text/link` #063196 | Heading/H3 |
| Stepper value / qty "1" | 16 | medium | 1.5 | `--text/primary` | Body/Base Medium |
| Cart line name | 18 | medium | 1.3 | `--text/primary` | Heading/H4 |

Layout / components:
- PDP price row: flex, gap 12px, align-items center; title→price gap 12 (`1605:113923` gap 12); title block gap 16 (label→title).
- Strike line: separate 0.5px vector centred at 50%+0.75px across the full width of the struck text (colour baked in SVG). Container is flex-col items-start, position relative.
- Cart line price row: `Price and Buttons` flex justify-end; `Price` flex gap 12 items-center. Content container gap 12, py 4; Main container gap 24, py 16. Card: border 1px `--border/default` #e4e3e5, px 12, gap 16.
- Promo Label pill: bg `--feedback/danger` #d54033, radius 100px, h 28, px 12, gap 16, overflow clip; decorative "Glow": two bars bg `--bg/on-media` rgba(255,255,255,0.15), blur 2px, 12x64 and 6x64, gap 4, rotated 30°, opacity 0.18, mix-blend soft-light, centred. Position: 24px from top/inline-start of the 816x624 main image (top-right in RTL).
- Quantity Stepper: w 148, h 48, px 14, py 16, justify-between, bg `--bg/surface` white, border 1px `--border/default`, shadow `0 1px 1.5px rgba(44,54,53,0.03)` (Shadow/Input), no radius.
- Quantity dropdown (retail): h 48, px 24, py 16, gap 8, same bg/border/shadow.
- Order summary container: bg `--bg/surface`, drop-shadow `0 1px 1.5px rgba(0,0,0,0.15)` (Medium/Darker, radius 3), p 24, gap 28 (title→items→button); items gap 16; each row flex justify-between items-start; dividers between rows (452 wide, asset 23ea7.svg); total row lh 1.3.
- Checkout button: bg `--action/primary` #063196, h 48, px 24, text `--action/primary-text` white 16 medium.
- Header Business Button: bg `--bg/surface`, border 1px `--border/default`, radius 100px, pl 14, pr 6, gap 8, 181x40; icon circle 28px bg `--bg/brand-subtle` #f4f7fd radius 100; briefcase 16px.
- Trends pill: outer bg `--blue/0` #f4f7fd radius 100 h 28; inner gradient `from #063196 to #044776` (raw hex, no token) radius 100, pl 10 pr 12 py 4 gap 4, text 12 medium `--text/inverse`; link text "بساتم" 12 regular `--text/link`.
- Home card add button: 36px circle radius 1000, bg+border `--action/primary`, Plus 16px.

---

## Assets (deduplicated)

| Layer name | Node (example) | Size | Frames | Type | File token |
|---|---|---|---|---|---|
| Vector 7 (strike line, 96px) | 1605:113939 | 96x0.5 | 1, 2 (PDP struck list price) | SVG | 9a602.svg |
| Vector 7 (strike line, 95px) | 1606:125056 | 95x0.495 | 5 (PDP struck business price) | SVG | ecc79.svg |
| Vector 7 (strike line, 95px, cart) | 1606:126140 | 95x0.495 | 7 (cart line 3) | SVG | 7b192.svg |
| Vector 8 divider (480) | 1605:113941 | 480x0 | 1–5 PDP | SVG | ec373.svg |
| Vector 8 divider (452) | 1606:125927 | 452x0 | 6, 7 order summary | SVG | 23ea7.svg |
| Plus (component 488:37827) | 1609:126788 | 20x20 | 3,4,5 PDP stepper; 6,7 cart stepper | SVG | d29ec.svg |
| Minus (component 488:37789) | 1609:126786 | 20x20 | 3,4,5,6,7 | SVG | 0dba6.svg |
| tabler-icon-chevron-down (qty dropdown) | 1605:113986 | 20x20 | 1, 2 | SVG | ceb67.svg |
| Briefcase (Business Button) | 1605:113842 | 16x16 | 1 (header; hidden in 2) | SVG | 7489a.svg |
| TrendUp (category pill) | 1605:113927 | 16x16 | 1–4 | SVG | 24d91.svg |
| bag-shopping-2 (ATC) | 1605:113989 | 20x20 | 1–5 | SVG | 99fa7.svg |
| Trash, Delete, Bin | 1606:126107 | 24x24 | 6, 7 | SVG | 5e06e.svg |
| Plus (home card add) | I1606:118212;…8042:37260 | 16x16 | 8 | SVG | f2725.svg |
| heart (home card like) | I1606:118212;…549:7904 | 20x20 | 8 | SVG | 503cf.svg |
| Promo Label pill | 1606:125218 | 89–90x28 | 1,2,5 visible; 3,4 hidden | no asset (CSS: fill + blurred bars) | — |
| Product photo (cart thumb) | 1606:126143 | 108x108 | 6, 7 | PNG | 54472.png — catalog data (Magento) |
| Product photo (home card) | I1606:118212;734:26798 | 260x260 | 8 | PNG | b37aa.png — catalog data |
| PDP gallery/thumbnail photos | 1605:114075 etc. | 816x624 / 124x124 | 1–5 | raster | catalog data |

Not price-related but inside the buy box (unchanged across states, already used by the PDP): stars ca316/c2f16/f609f/21024.svg, shipping 6f206.svg, payment 5f161.svg, returns 6dc04.svg, payment logos 13622.png (valU), 22bac.svg (Apple), 0e499.png (InstaPay), 25565.svg (Mastercard), 67345.svg (Visa).
No B2B-specific icon exists in these frames other than the header Briefcase (7489a.svg).
Note: strike lines are exported per-instance vectors with slightly different widths (three different tokens for the same visual); they are geometric 0.5px lines in `--text/price-sale` colour, so a single implementation is expected rather than three files.

---

## Backend gaps (vs. "list price struck + B2B/tier price projected into special_price")

1. **Strike suppression for B2B no-tier (frames 3, 4, 6, 8).** Design shows ONLY the business price, no struck list price, on PDP, cart lines and home cards. The current backend (B2B price in special_price) would render list price struck + business price. Needs a per-customer flag "do not show reference price" for approved B2B without tier.
2. **Tier reference price = business price, not list price (frames 5, 7).** Struck value must be the customer-type business price (810.00), not the catalog list price (896.25). Backend has no notion of "business base price" separate from the final tier price once the tier price is projected into special_price.
3. **Distinct company vs distributor price lists (frames 3 vs 4: 810.00 vs 699.00).** Verify the backend has separate B2B prices per account type; if it only has one B2B price, this is a gap.
4. **Image promo % pill semantics.** Retail/pending: list-vs-sale % ("خصم 5%"). B2B no tier: pill hidden (also on related-product cards). Tier: pill shows tier % vs business price ("خصم 10%"). Needs the % source switched per audience and a hide rule for B2B no-tier.
5. **Header "انضم كموزع أو كشركة" button visibility** depends on B2B application state: shown for retail customers with no application, hidden for pending, absent for approved. Needs B2B application status exposed to the (private, cache-safe) customer section data.
6. **Quantity control switch + default 25 (frames 3–5).** B2B gets a +/− stepper starting at 25; retail gets a "1" dropdown. Needs per-customer-group min/default sale qty (Magento has min_sale_qty per customer group in stock config — confirm whether 25 is an MOQ to configure there) and a template switch by audience.
7. **Cart "وفّرت" savings row and pre-tier subtotal (frame 7).** Subtotal shows the sum of BUSINESS prices (2,295.00), a separate green "وفّرت … - 229.50 ج.م" row shows Σ(business − tier) × qty, and total = 2,065.50. If the tier price is projected into special_price, Magento's subtotal would already be 2,065.50 and there is no discount row. Needs either a total collector/segment for tier savings with the subtotal kept at business prices, or a computed presentation segment — not producible today.
8. **Per-line struck business price in cart (frame 7) vs none (frame 6).** Cart line renderer needs the per-item reference (business) price and the same tier/no-tier rule.
9. **Category/Trends pill removed in the tier PDP (frame 5) only.** Probably a designer edit rather than a rule (it stays in 3/4); flag for confirmation before implementing any audience-based hide.
10. Items the design does NOT require (do not build): price labels ("سعر الأعمال"/"سعر الموزع"), tier names, a tier discount line in the buy box, a pending-state notice, per-line savings text, or any business teaser inside the buy box.


# Appendix 3 — Prices MOBILE full inventory

# B2B Prices — MOBILE frames inventory (Figma file 6FRlQfPIncVUvNiJLn2kbT)

Read-only inventory. All 8 frames were read (screenshot + metadata + design context on the price nodes).
Frame width is 440 on every frame; content gutter 16px (content width 408).
Header, footer and bottom nav were skipped as asked (they are inventoried elsewhere).

## Node → state mapping (taken from the Figma frame names)

| Node | Exact Figma frame name | State |
|---|---|---|
| 1669:121256 | `B2B/Prices · M-1 PDP mobile — guest / retail` | PDP, guest / retail |
| 1669:121832 | `B2B/Prices · M-2 PDP mobile — pending (retail price)` | PDP, B2B application pending |
| 1615:138542 | `B2B/Prices · M1 PDP mobile — company no tier` | PDP, approved company, no tier |
| 1669:122408 | `B2B/Prices · M-4 PDP mobile — approved distributor (no tier)` | PDP, approved distributor |
| 1615:139179 | `B2B/Prices · M2 PDP mobile — company in a tier` | PDP, company in a tier |
| 1616:139816 | `B2B/Prices · M3 Cart mobile — company no tier` | Cart, company, no tier |
| 1616:140218 | `B2B/Prices · M4 Cart mobile — company in a tier` | Cart, company in a tier |
| 1616:140629 | `B2B/Prices · M5 Home mobile — company no tier` | Home, company, no tier |

The frames use two naming series. The `M-n` frames (1669:*) are guest, pending and distributor. The `Mn` frames (1615/1616:*) are company no tier, tier, the two carts and home. The order in the brief matches.

---

## 1. 1669:121256 — PDP guest / retail (M-1)

**Price block** `1669:121332`. It sits at x=198, y=79 inside the info column `1669:121317`, below the title and above the first divider. It is a flex row with gap 12 and align center. In RTL the current price is on the right and the struck price on the left.
- Struck list price `1669:121334` "Original Price": **`896.25 ج.م`**. Style: Price/XSmall, `var(--text/price-sale,#d54033)`, Bold 16 (`var(--size/base,16px)`), line-height 1.3. The strike is a separate vector `1669:121335` "Vector 7": an 87×0.5 line at the vertical middle (+0.75px), asset `927ad.svg`.
- Current price `1669:121336` "Price": **`849.99 ج.م`**. Style: Price/Medium, `var(--text/brand,#063196)`, Bold 20 (`var(--size/xl,20px)`), line-height 1.3.
- Currency text is `ج.م`. It follows the number after a space, in the same text node.
- There is no label, no "سعر الأعمال" badge, no tier line, no teaser and no upsell.

**Discount badge on the image** `1669:121303` "Promo Label". It is at the top-right corner of the 408×440 image (x=361, y=12), size 42×14. Text **`خصم 5%`**, see Tokens for its style.

**Other rows**
- Quantity stepper `1669:121396`: 110×48, default value **`1`**.
- Add-to-cart button: `اضافة الي عربة التسوق`.
- Sticky bottom bar `1669:121775`, inside "Toolbar - Bottom - iPhone" `1669:121774`: white, padding 10/16. It holds the quantity stepper (`1`) and the add-to-cart button. **It shows no price.**
- Related products carousel "منتجات أخري من جون دير" (`1669:121550`): each card shows a single price, **`720 ج.م`** (`1669:121618`). Style: `var(--text/primary,#0c0a20)`, Bold 20, Price/Medium, with no strike. The cards are 248 wide and include a 36px round "+" button.

**Stacking order:** breadcrumbs → gallery (408×440 plus 88px thumbnails) → Trends/category pill → title (Bold 18, `var(--size/lg)`) → **price row** → divider → rating row → divider → 2×2 spec grid → quantity + add-to-cart → shipping/payment/returns card → tabs → related carousel → sticky bar.

## 2. 1669:121832 — PDP pending (retail price) (M-2)

- **Identical to M-1.** Metadata, node structure (node ids are M-1 + 576) and screenshot all match.
- Price block `1669:121908`: struck `896.25 ج.م` (`1669:121910`, price-sale, 16 Bold) and `849.99 ج.م` (`1669:121912`, brand, 20 Bold).
- Badge `1669:121879`: `خصم 5%`, visible.
- Quantity stepper default `1`.
- **No pending notice, banner, label or teaser exists anywhere in the frame.** Mobile pending shows the retail price only.

## 3. 1615:138542 — PDP company no tier (M1)

- Price block `1615:138618`: 108×26 at x=300, so it is right-aligned in RTL.
  - Only one price shows, **`810.00 ج.م`** (`1615:138622`). Style: `var(--text/brand,#063196)`, Bold 20, Price/Medium.
  - The struck container `1615:138619` (Original Price + Vector 7) is present but **hidden**.
- Badge `1615:138589` "Promo Label": **hidden**. The text in the hidden node is `خصم 15%`.
- Quantity stepper `1615:139161`: default **`25`**. The sticky-bar stepper `1615:139170` also shows `25`. The stepper is 110 wide with px 12 and gap 8. The plus icon moves from x=30 to x=24 only because "25" is wider.
- Sticky bar `1615:139109`: stepper (25) and add-to-cart. No price.
- Related cards still show `720 ج.م` (`1615:138899`), unchanged from M-1.
- There is no "سعر الأعمال" label, no business badge and no tier line.

## 4. 1669:122408 — PDP approved distributor (no tier) (M-4)

- Price block `1669:122484`:
  - Struck **`896.25 ج.م`** (`1669:122486`, price-sale, Bold 16, strike vector `1669:122487` = `927ad.svg`).
  - Current price **`699.00 ج.م`** (`1669:122488`, brand, Bold 20).
- Badge `1669:122455`: visible, 45×14, text **`خصم 15%`**.
- Quantity stepper `1669:122548` and sticky stepper `1669:122930`: default **`25`**.
- There is no "سعر الموزع" label or distributor badge. The only difference from guest is the numbers and the badge %.
- ⚠ **The numbers disagree with the badge.** (896.25 − 699.00) / 896.25 = **22.0%**, but the badge says 15%. Guest has the same issue: 849.99 vs 896.25 is 5.16%, shown as 5%. Ask design or business which is correct before computing the badge.

## 5. 1615:139179 — PDP company in a tier (M2)

- Price block `1615:139255`, 208×26:
  - Struck **`810.00 ج.م`** (`1615:139257`, price-sale, Bold 16; strike vector `1615:139258` 86×0.494, asset `828ca.svg`).
  - Current price **`729.00 ج.م`** (`1615:139259`, brand, Bold 20).
  - **The struck reference here is the company price, 810.00, not the retail list price of 896.25.**
- Badge `1615:139226`: visible, 46×14, text **`خصم 10%`**. This matches the math exactly: 810 × 0.9 = 729.
- Quantity stepper `1616:139798` and sticky stepper `1616:139807`: **`25`**.
- There is no tier name, no "سعر الأعمال" label and no separate tier-discount line. The tier shows only through the struck company price and the `خصم 10%` image badge.
- Related cards: `720 ج.م` (`1615:139536`, `1615:139591`).

## 6. 1616:139816 — Cart company no tier (M3)

**Structure:** cart header (`عربة التسوق لديك`, plus `مسح الكل` in red) → 3 line cards in `1616:139822` (gap 16) → order summary section `1616:139953` → coupon → installments → sticky `المتابعة الي الدفع` bar ("Toolbar - Bottom - iPhone" instance `1616:140170`, no price).

**Line card** `1616:139823` "Card - Cart Product", 407×140:
- Card: white `var(--bg/surface,white)`, 1px border `var(--border/default,#e4e3e5)`, px 12, gap 16, no radius.
- RTL layout, right to left: 108×108 image (`var(--bg/field,#f3f3f4)`) → name (Medium 16, line-height 1.5, ellipsis, 2 lines) → price → left column with a 32px trash button and a 74×26 stepper.
- Per-line price is a single value, Price/Base: `var(--text/brand,#063196)`, Bold 18 (`var(--size/lg,18px)`), line-height 1.3.
  - Line 1 `1616:139863`: **`765.00 ج.م`** (ديسك دبرياج جون ديير - في أشق ظروف التشغيل)
  - Line 2 `1616:139906`: **`720.00 ج.م`** (طلمبة زيت فائقة التحمل من DIESEL HOUSE…)
  - Line 3 `1616:139949`: **`810.00 ج.م`** (بستم جوندير 106.5 مم بنز 35 مم كبسولة تركي)
- There is no strike, no per-line saving and no per-line row total. Quantity is `1` on every line.

**Order summary** `1616:139971`:
- Container: white, padding 24, gap 28, drop-shadow "Medium/Darker" `0 1px 1.5px rgba(0,0,0,0.15)`.
- Title `ملخص الطلب`: Bold 20, `var(--text/primary)`.
- Rows have gap 16 and are separated by divider `0fe0c.svg`, which renders dotted in the screenshot.
  - `المجموع الفرعي (3 منتجات)`: label Regular 16 `var(--text/secondary,#555463)`; value **`2,295.00 ج.م`** Medium 16 `var(--text/primary)`.
  - **Savings Row `1616:139979` is present but HIDDEN** (it holds the `وفرت` row).
  - `مصاريف الشحن`: value **`0 ج.م (مجانا)`**, Medium 16, `var(--text/success,#049228)`.
  - `المجموع الكلي`: label Medium 18 `var(--text/secondary)` (Heading/H4); value **`2,295.00 ج.م`** Bold 20 `var(--text/link,#063196)` (Heading/H3).
- Button `المتابعة الي الدفع`: 48 high, `var(--action/primary,#063196)`.

## 7. 1616:140218 — Cart company in a tier (M4)

**Line cards** are 407×**152**, 12px taller than no tier. The price block `1616:140264` is a **column**, gap 2, items-end:
- Struck "Original Price" (price-sale `#d54033`, Bold 16, line-height 1.3, strike vector).
- Below it, the tier price (brand `#063196`, Bold 18).

| Line | Struck original | Tier price | Strike vector |
|---|---|---|---|
| 1 | `765.00 ج.م` (`1616:140621`) | `688.50 ج.م` (`1616:140265`) | `1616:140622`, 88×0.494, `c5b00.svg` |
| 2 | `720.00 ج.م` (`1616:140624`) | `648.00 ج.م` (`1616:140308`) | `1616:140625`, 89 wide |
| 3 | `810.00 ج.م` (`1616:140627`) | `729.00 ج.م` (`1616:140351`) | `1616:140628`, 86 wide |

All three lines are exactly 10% off the company price. **There is no per-line "وفرت" or saving text; the saving appears only in the summary.**

**Order summary** `1616:140373`, items in `1616:140376`:
- `المجموع الفرعي (3 منتجات)`: **`2,295.00 ج.م`**. ⚠ This is the sum of the *pre-tier* (company) prices.
- **Savings Row `1616:140381`, visible.** It sits directly under the subtotal, in the same "Subtotal container" (gap 12):
  - Label text **`وفرت`** (`1616:140387`). Figma spells it **without the shadda**, not "وفّرت". Style: Regular 16, line-height 1.5, `var(--text/secondary,#555463)`.
  - An info icon "Savings info" `1616:140384` (16×16, asset `15012.svg`) sits before the label, gap 8. In RTL the icon is on the left of the label.
  - Value **`-229.50 ج.م`** (`1616:140382`). Style: Medium 16, line-height 1.5, **`var(--text/success,#049228)`** (green). The minus sign comes first.
- Divider → `مصاريف الشحن`: `0 ج.م (مجانا)` (success green) → divider.
- `المجموع الكلي`: **`2,065.50 ج.م`** (`1616:140397`), Bold 20, `var(--text/link,#063196)`. The summary box is 352 high, vs 316 with no tier.
- Math check: 2,295.00 − 229.50 = 2,065.50 ✓. 229.50 = 76.50 + 72.00 + 81.00 ✓.

## 8. 1616:140629 — Home company no tier (M5)

Frame height is 4290. Sections:
- Hero
- Brands
- "Fork Row" (`بتدور علي ايه؟` finder)
- Categories carousel (`1616:140677`)
- `الأكثر مبيعا` (`1616:140776`)
- Promo block plus product carousel (`1616:141080`)
- Video section `شاهد المنتج، وأحكم بنفسك` (`1616:141406`)
- `عروض مميزة` (`1616:141552`)

**Product cards** ("Card - Product", 260 wide):
- Each shows a single price, e.g. `600 ج.م` (`1616:140852`), `1,300 ج.م` (`1616:140906`), `1000 ج.م` (`1616:140969`), `2,300 ج.م` (`1616:141077`).
- Price style: `var(--text/primary,#0c0a20)`, Bold 20 (Price/Medium). The Price frame has gap 8.
- Each card has two **HIDDEN** sub-layers, which shows a discount variant exists but is turned off in this state:
  - "Discounted Promo Container" (e.g. `1616:140849`, 59×24, text `600 ج.م`): a struck or old-price slot.
  - "Promo Label" on the image (e.g. `1616:140794`, 89×28, text `12% خصم`; `1616:140911` `18% خصم`). Note the word order is `12% خصم` here vs `خصم 10%` on the PDP.
- There is no business label or tier line on any card.

**Video-section mini product card** price `1616:141462` → `400 ج.م` (`1616:141463`). Style: `var(--text/brand,#063196)`, Bold 18 (Price/Base), px 2, justify end.

The category cards in the categories carousel carry no price.

---

## Deltas between states (mobile)

| Element | Guest M-1 | Pending M-2 | Company no tier M1 | Distributor M-4 | Tier M2 |
|---|---|---|---|---|---|
| Struck price | 896.25 ج.م (visible) | 896.25 ج.م | **hidden** | 896.25 ج.م | **810.00 ج.م** (company price) |
| Current price (brand, 20 Bold) | 849.99 ج.م | 849.99 ج.م | **810.00 ج.م** | **699.00 ج.م** | **729.00 ج.م** |
| Image badge "Promo Label" | `خصم 5%` | `خصم 5%` | **hidden** | `خصم 15%` | `خصم 10%` |
| Quantity stepper default (PDP + sticky) | 1 | 1 | **25** | **25** | **25** |
| Label / tier name / teaser / pending notice | none | none | none | none | none |
| Sticky bar price | none | none | none | none | none |
| Related cards price | 720 ج.م | 720 | 720 | 720 | 720 (unchanged in every state) |

| Cart element | Company no tier M3 | Tier M4 |
|---|---|---|
| Line card height | 140 | 152 |
| Per-line price | one price (brand 18 Bold) | struck company price (sale 16 Bold) above tier price (brand 18 Bold), column, gap 2 |
| Savings row `وفرت` | hidden | visible: green `-229.50 ج.م` with an info icon |
| Subtotal | 2,295.00 | 2,295.00 (pre-tier) |
| Total | 2,295.00 | 2,065.50 |

Mobile layout notes:
- The price row sits under the title, after the gallery, not beside it.
- Cart price is 18px (desktop sizes not compared here).
- No mobile frame hides any price element. The only state-driven hiding is the struck price and the badge.
- Every price uses `dir="auto"` and `whitespace-nowrap`.

---

## Tokens (exact, from design context)

**Type** (font family `var(--font/family/arabic,'thmanyah_sans')`, letter-spacing `var(--letter-spacing/normal,0px)`)

| Style | Weight | Size | Line-height | Used for |
|---|---|---|---|---|
| Price/Medium | `var(--font/weight/bold)` 700 | `var(--size/xl,20px)` | 1.3 | PDP current price; card price |
| Price/XSmall | Bold 700 | `var(--size/base,16px)` | 1.3 | struck price (PDP and cart) |
| Price/Base | Bold 700 | `var(--size/lg,18px)` | 1.3 | cart line price; video mini card |
| Label/Micro | Bold 700 | `var(--size/2xs,7px)` | 1.3 | promo badge text |
| Body/Base | Regular 400 | 16 | 1.5 | summary labels; `وفرت` |
| Body/Base Medium | Medium 500 | 16 | 1.5 | summary values; savings value |
| Heading/H3 | Bold 700 | 20 | 1.3 | `ملخص الطلب`; total value |
| Heading/H4 | Medium 500 | 18 | 1.3 | `المجموع الكلي` label |
| Label/Large | Medium 500 | 14 | 1.3 | stepper digit |

**Colours**
- `var(--text/price-sale,#d54033)`: struck price
- `var(--text/brand,#063196)`: current, B2B and tier price
- `var(--text/primary,#0c0a20)`: card prices, subtotal value
- `var(--text/secondary,#555463)`: summary labels, `وفرت`
- `var(--text/success,#049228)`: savings value, free shipping
- `var(--text/link,#063196)`: total value
- `var(--text/inverse,white)`: badge text
- `var(--feedback/danger,#d54033)`: badge background
- `var(--bg/on-media,rgba(255,255,255,0.15))`: badge glow bars
- `var(--bg/surface,white)`, `var(--bg/field,#f3f3f4)`, `var(--border/default,#e4e3e5)`, `var(--action/primary,#063196)`, `var(--action/primary-text,white)`

**Price row layout**
- PDP: flex row, gap 12, align center. The struck price wraps in a relative column with an absolute strike line at `top: calc(50% + 0.75px)`, height 0.5 (0.494 on the tier frame), rotated −0.33° and skewed 0.44°.
- Cart tier: flex column, gap 2, items-end.

**Promo badge ("Promo Label", PDP)**
- Height 14, width 42–46 (hugs the text), px 6, radius 50px, `overflow-clip`.
- Background `var(--feedback/danger)`.
- Text 7px Bold white.
- Decorative glow: a 25.5×33.2 group rotated 30°, mix-blend soft-light. It holds two bars (6×32 and 3×32, gap 2) in `var(--bg/on-media)`, with blur 1px and opacity 0.18.
- On home cards the hidden badge variant is 89×28.

**Quantity stepper**
- 110×48, white, 1px `var(--border/default)` border, radius 4, px 12, py 4, gap 8.
- Shadow "Shadow/Input" `0 1px 1.5px rgba(44,54,53,0.03)`.
- Cart stepper: 74×26, same style.

**Sticky PDP bar:** `var(--bg/surface)`, px 16, py 10. Stepper, then gap 12, then the 48-high primary button.

**Order summary:** padding 24, gap 28, drop-shadow `0 1px 1.5px rgba(0,0,0,0.15)` (Medium/Darker). Row gap 16. Subtotal and savings gap 12. Savings detail gap 8.

---

## Assets (deduplicated, price-relevant areas only — none downloaded)

| Layer name | Node(s) | Rendered size | Frames | Type | Token |
|---|---|---|---|---|---|
| Vector 7 (strike line, PDP) | 1669:121335, 1669:121911, 1669:122487 | 87×0.5 | M-1, M-2, M-4 | SVG | `927ad.svg` |
| Vector 7 (strike line, PDP tier) | 1615:139258 | 86×0.494 | M2 | SVG | `828ca.svg` |
| Vector 7 (strike line, cart line 1) | 1616:140622 (line 2 `1616:140625` is 89 wide, line 3 `1616:140628` is 86 wide; their own tokens were not fetched) | 88×0.494 | M4 cart | SVG | `c5b00.svg` |
| Savings info (info "i" icon) | 1616:140384 (also hidden at 1616:139982 in M3) | 16×16 | M4 cart (M3 hidden) | SVG | `15012.svg` |
| Divider "Vector 8", PDP | 1669:121338, etc. | 408×0 | PDP frames | SVG | `f7bae.svg` |
| Divider "Vector 8", summary (dotted) | 1616:139987, 1616:140389, etc. | 357×0 | cart frames | SVG | `0fe0c.svg` |
| Plus / Minus (stepper) | 1669:121397/121403, 1615:139171/139177, 1616:139838/139844 | 14×14 | all PDP and cart frames | SVG | `2653e.svg` / `d41de.svg` |
| bag-shopping-2 (add-to-cart) | 1669:121406, 1615:139117 | 20×20 | PDP frames | SVG | `99fa7.svg` |
| Plus (card "+" button) | 1669:121612 | 20×20 | PDP related cards | SVG | `f97b1.svg` |
| Plus (home card "+") | 1616:140843 | 20×20 | M5 home | SVG | `d6152.svg` |
| Trash, Delete, Bin | 1616:139827 | 24×24 | cart frames | SVG | `5e06e.svg` |
| Product photo (cart line) | 1616:139865 | 108×108 | cart | PNG | `8626f.png` (**catalog data**) |

- The strike lines are just thin rules. They could be implemented as a pseudo-element, but per the project rules the Figma vector is the source; whoever implements it should decide and document the choice.
- The badge glow is CSS, not an image.
- There is **no B2B-specific icon or illustration** in any of the 8 mobile frames.
- All other product images (PDP gallery, related and home cards) are catalog data.

---

## Backend gaps (current backend does: list price struck through + B2B/tier price projected into `special_price`; nothing else)

1. **Company no-tier must show one price with no strike.** If the company price is projected into `special_price`, Magento renders 896.25 struck with 810.00. Figma shows only `810.00 ج.م`, with no old price and no badge. The storefront needs a per-audience rule: "B2B base price, do not render the old price".
2. **Tier strikes the company price, not the retail list price.** Figma shows `810.00` struck → `729.00`. The backend currently strikes the list price (896.25). A "reference price per audience" is needed: company price for tier members, list price for guest and distributor.
3. **Discount % badge `خصم N%` on the PDP image.** It is visible for guest/pending (5%), distributor (15%) and tier (10%), and hidden for company no tier. Magento has no native discount-percent badge; it needs a computed % from reference and final price, plus a per-audience on/off. ⚠ Figma's guest and distributor percentages don't match the prices shown (5.16% and 22.0%). Get a ruling first.
4. **Pending = retail.** Pending accounts must resolve to the retail price and badge, never the B2B price. No pending notice exists on mobile, so the only requirement is correct group or price resolution while pending.
5. **Default quantity 25 for every approved B2B audience** (company, distributor, tier), on both the PDP stepper and the sticky stepper. Guest and pending use 1. This needs per-customer-group minimum or default quantity:
   - Magento's per-group `min_sale_qty` config could supply it.
   - The PDP must prefill the stepper with it.
   - Verify existing support; not assumed.
6. **Cart line strike-through.** Each line shows the struck reference price (company price) above the tier price. Magento's cart item renderer shows only the item price, so the cart needs the per-item reference price.
7. **Cart `وفرت` savings row.** It shows the total saving `-229.50 ج.م`, as Σ (reference − final) × qty, in green, with an info icon. It appears only when the saving is above 0 (hidden in the no-tier cart). This is not a native total, so it needs a custom totals segment or extension attribute available to the cart page (and checkout if reused).
8. **Subtotal shown at reference prices.** The tier cart shows subtotal `2,295.00` (pre-tier), then savings `-229.50`, then total `2,065.50`. Natively, with the tier price in `special_price`, Magento's subtotal would already be 2,065.50. A "subtotal before savings" display value is needed, or the design must change.
9. **Listing and home cards for company no tier** show one price with no strike (same as gap 1, applied to product lists and widgets). The hidden "Discounted Promo Container" and "Promo Label" (`12% خصم`) slots imply a card discount variant whose state rules are not defined in these frames.
10. **Related products on the PDP** show `720 ج.م` in every state, apparently unchanged copy. Confirm whether related and upsell cards should use audience pricing; presumably yes, under the same rules as gaps 1 and 2.
11. **Not present on mobile (no backend needed for mobile):** "سعر الأعمال" or "سعر الموزع" labels, tier name, tier discount line, retail teaser or upsell, pending notice, price in the sticky bar, per-line savings text. If the desktop frames have any of these, mobile drops them.


# Appendix 4 — Account DESKTOP raw notes

# Account DESKTOP raw notes (mine)

Shell (all desktop account frames 1440): Main Container p48 bg/surface; "Sidebar and Main Content" gap24; Main Content Area flex-1 (1056w) border 1px border/default, column, items-end; Sidebar 264w border default p12 gap24 min-h 831.
Sidebar title "الملف الشخصي" Bold var(--size/2xl,24px) lh1.3 (Heading/H2). Menu Container 240w gap8; item h48 px12 py8 gap12, label Medium 14 lh1.5 right; inactive text/secondary #555463; ACTIVE bg/field #f3f3f4 + text/primary. Items: حسابي (Plan Icon 20; active asset 432e8.svg, inactive d2a63.svg) / طلباتي (badge 20x20 bg icon/default #1a144f border 1 text/inverse, "4" Medium 12; icon 651cd.svg) / عناويني (e2b37.svg) / مفضلاتي (heart 8cf1d.svg) / NEW "Menu · Business" "حساب الأعمال" Briefcase 20 (inactive 2fddf.svg, active ac196.svg) / bottom logout "تسجيل الخروج" text/price-sale #d54033 icon 389e7.svg.
Active item: frame1 & 1c = حسابي; frame 2, 2c, 3.. = حساب الأعمال.

## 1 Retail 1597:79094 (Main Content Area 1597:79226, gap 24)
Header 1597:79227 p24 border default, row: Edit button (h32 px12 gap8 bg/field, pen-edit.2 16 2f4ec.svg, "تعديل" Medium 12 action/secondary-text) at left; title "حسابي" Bold var(--size/xl,20px) lh1.3; sub "قم بتحرير أو إكمال معلومات حسابك، بما في ذلك أمان بياناتك." Regular 14 text/secondary.
Account Content h319 p24 form (same as mobile).
Upgrade wrap 1597:79484 px24 pb24; Upgrade card 1597:79450: bg/brand-subtle #f4f7fd, border 1 border/subtle #f3f3f4, radius 12, p24, ROW gap20 items-center: [button 240x48 "انضم كموزع أو كشركة" left] [text flex-1 gap6: title "عندك شركة أو محل قطع غيار؟" Medium var(--size/lg,18px) lh1.3 (Heading/H4); body Regular 16 lh1.5 text/secondary "حوّل حسابك لحساب أعمال واشتري بأسعار خاصة. بياناتك الشخصية هتتنقل تلقائياً، هتكمّل بيانات نشاطك والمستندات بس."] [icon tile 56 bg/brand radius12 Briefcase 28 fd2ef.svg at right]
Header Business Button (navbar) 1597:79158: "انضم كموزع أو كشركة" + 28 avatar bg/brand-subtle w/ Briefcase 16 (7489a.svg) - pill 40h radius100 pl14 pr6.

## 2 Retail not joined 1597:79847 (MCA 1597:79979, gap 0)
Header: "حساب الأعمال" (no pill) / "اشتري بأسعار خاصة لنشاطك، واطلب عروض أسعار بملف Excel."
Content px24 py48 gap16 centered: Hand gestures 140 (ad801.svg, node 1597:80130); "لسه معندكش حساب أعمال" Bold 20; body 14 muted w420 "لو عندك شركة أو محل قطع غيار، افتح حساب أعمال واشتري بأسعار خاصة. المراجعة عادةً بتاخد من ٢ لـ ٤ أيام عمل."; button 240x48 "انضم كموزع أو كشركة".

## 1c Draft 1651:66632 (MCA 1651:66764) = state 1 with card copy: title "طلب حساب الأعمال لسه مكتملش" (Medium 18), body "بياناتك محفوظة. كمّل بيانات نشاطك والمستندات وابعت الطلب.", button 240 "كمّل الطلب". Briefcase fd2ef. Sidebar active حسابي.

## 2c Draft 1651:66195 (MCA 1651:66327)
Title row gap12: pill "لسه مكتملش" (bg/warning-subtle #fff6d9, text/warning #806007, h24 px10 py8 radius100 gap4, Medium 12; Clock icon 12 "Mail, Email, Letter, Timer, Clock" asset b11c0.svg node I1651:66483;734:30643) + "حساب الأعمال" Bold 20. Sub "اشتري بأسعار خاصة لنشاطك، واطلب عروض أسعار بملف Excel."
Empty state: Hand gestures 140 (1651:66333 ad801); "طلبك لسه مكتملش"; "بدأت طلب حساب الأعمال ومكملتوش. بياناتك محفوظة، كمّل من مكان ما وقفت وابعت الطلب." w420; button 240 "كمّل الطلب".

## 3 Pending 1598:80271 (MCA 1598:80403)
Pill "قيد المراجعة" warning (Clock asset 09d6e.svg node I1598:80555;734:30643). Sub "حالة طلب حساب الأعمال وبيانات نشاطك."
Status band 1598:80586: px24 py16 gap16 row items-center, border-b default, bg linear-gradient(180deg,#fff6d9 0%,rgba(255,246,217,0) 100%) over bg/surface. Illustration 75x75 node 1601:81616 asset a1403.svg (LEFT of text) [CHECK VISIBILITY]. Title "طلبك قيد المراجعة" Bold var(--size/xl,20px) lh1.3; body Medium 16 muted "استلمنا طلبك يوم ٢٤ نوفمبر ٢٠٢٦. المراجعة عادةً بتاخد من ٢ لـ ٤ أيام عمل، وهنبعتلك إيميل بالنتيجة. لحد ما نوافق على طلبك، تقدر تتسوق عادي بأسعار الموقع."
Account Content p24 gap24: "بيانات الطلب" Bold 16 (H5); Details table border subtle radius12, rows px16 py12 gap24 TWO-COLUMN: label Regular 16 text/secondary fixed w200 at RIGHT, value Medium 16 text/primary flex-1; zebra odd rows bg/surface-subtle. Same 8 rows as mobile (شركة / شركة العسال ... / ١٨٤٠٢٣ / ٥٤٣٢١٧٦٠٩ / الشرقية / ٢ شارع الجلاء، الزقازيق / Mohamed Ali / purchasing@elnasr-tractors.com).
"المستندات" H5; documents gap8, Document row border subtle radius8 px16 py12 gap12: "عرض" link Medium 14 underline text/link (left); text col gap2 label Regular 14 secondary + filename Medium 16; icon tile 40 bg/brand-subtle radius8 + Files/documents-file-text.2 20 (6ac8a.svg). commercial_register_2026.pdf / tax_card_elnasr.jpg.
Note row gap8: "محتاج تعدّل حاجة في طلبك؟ كلمنا على الخط الساخن " + "12384"(link underline) + " أو على " + "واتساب"(link) Regular 14 muted; Headphones 16 (86fb5.svg).

## 5 Rejected 1598:81094 (MCA 1598:81226)
Pill "محتاج تعديل" bg action/danger-subtle #fdf4f3 text action/danger-hover #b43227, icon Files/file-blank-checklist 12 (a029d.svg, inset -4.17%). Sub "حالة طلب حساب الأعمال وبيانات نشاطك."
Status band gradient #fdf4f3→0; Illustration 75 node 1601:81766 asset 10223.svg [CHECK]; "طلبك محتاج تعديل" Bold 20; "صلّح الحاجات اللي تحت وابعت الطلب تاني. لحد ما نوافق، حسابك شغال عادي بأسعار الموقع." Medium 16 muted; Reason box 1598:81476 bg/surface radius8 px16 py12 gap8: "محتاجين منك تعدّل:" Medium 16 primary; 3 bullets (gap8, Dot wrap 6px 44e74.svg right, text Regular 16 secondary) same copy as mobile.
Form: group title "بيانات النشاط" REGULAR var(--size/xl,20px) lh 1 (Display/Lead) ; body bg/surface-subtle px12 py16 gap16. DESKTOP 2-COLUMN rows gap16: Company (full) "اسم الشركة / النشاط *"; Numbers: [رقم البطاقة الضريبية * ٥٤٣٢١٨٧٦٠ (left)] [رقم السجل التجاري * ١٨٤٥٢٣ ERROR border/danger + hint "الرقم مش مطابق للرقم اللي في صورة السجل التجاري." Regular 14 feedback/danger + Warning 16 819dd (right)]; Location: [العنوان * ١٢ شارع الجلاء، الزقازيق (left)] [المحافظة * select الشرقية chevron 16 0092d pl12 pr16 (right)]; Contact: [البريد الإلكتروني للنشاط * purchasing@... (left)] [اسم المسؤول * Mohamed Ali (right)]. Labels Medium 14 + red * feedback/danger. Inputs h48 px12 py8 bg/surface border default input shadow, value Regular 16 text/primary.
"المستندات" group title Regular 20; body surface-subtle px12 py16, list gap16; Upload Field (component 1580:35078) label Medium 12 lh1.3; chips same as mobile: commercial_register_2026.pdf "١٫٢ ميجا · معاينة" (Remove X 20 10728, PDF icon 24 1f9a7 in brand-subtle tile p8 r8); tax_card_elnasr.jpg ERROR (bg/danger-subtle, border/danger; Retry "تغيير الملف" Medium 10 ls 0.5 text/link + Arrow Repeat 16 7ad08; error "الصورة مقصوصة ورقم التسجيل مش باين. ارفع صورة كاملة وواضحة." Regular 12 danger; icon tile bg/surface w/ File Warning 24 68017); "خطاب تفويض (اختياري)" authorization_letter.pdf ERROR "الخطاب ناقصه ختم الشركة. ارفع نسخة مختومة.".
Actions h48 FULL WIDTH primary "أعد إرسال الطلب".

## 4 Approved 1598:80674 (Main Container REPLACED: 1680:86677; MCA 1680:86679; frame h1989)
Navbar Right Menu: NO "Business Button" (only fav/cart/profile) for approved.
Sidebar (1680:86752): adds "Menu · Quotes" 1680:86802 "عروض الأسعار" icon invoice-accounting-checkmark 20 (node 1680:86804), after حساب الأعمال. Active = حساب الأعمال.
Header: pill "حساب شركة" (bg/brand-subtle #f4f7fd, text/link #063196, Briefcase 12 asset 9229f.svg I1680:86683;734:30697) + "حساب الأعمال"; sub "بيانات حساب الأعمال وأدوات نشاطك."
Status 1680:86686 green gradient 180deg rgb(237,250,240)→0 over bg/surface, px24 py16, border-b default; NO illustration node at all. "حسابك كشركة نشط" Bold 20; "بتشتري دلوقتي بأسعار الشركات على كل المنتجات." Medium 16 muted. NO tier/discount/approval date.
Account Content p24 gap24: Quick link card full-width 1008x80 border subtle radius12 p16 gap12: chevron 20 rotated 90 (62ff4.svg) left; text gap4 "طلب عرض سعر" Bold 16 lh1.3 / "ارفع ملف Excel بالقطع اللي محتاجها واستلم عرض سعر" Regular 14 secondary; icon tile 44 bg/brand-subtle radius10 + Files/documents-file-excel.1 22 (394cb.svg) right.
"بيانات النشاط" H5 + same 8-row 2-col table. "المستندات" H5; Documents gap16 of "File group" (gap8): group label Regular 14 secondary ("صورة السجل التجاري"/"صورة البطاقة الضريبية") ABOVE a Document row (عرض link / filename Medium 16 only / 40 tile 6ac8a). [differs from pending where label is inside the row]
Note: "لتعديل بيانات نشاطك كلمنا على الخط الساخن 12384 أو على واتساب" + headphones 86fb5.
Cancel business account 1680:86747: border-t border/subtle, p24, ROW gap24 items-center: [Delete button (h stretch ~49, px24, bg action/secondary white, label "الغي حساب الأعمال" Medium 16 feedback/danger #d54033) LEFT] [text flex-1 gap4: "إلغاء حساب الأعمال" Medium 16 primary; "حسابك هيرجع حساب عادي وهتشتري بأسعار الموقع. طلباتك وعناوينك ومفضلاتك هتفضل زي ما هي." Regular 14 secondary] — inside MCA, no own bg.

## 6 Pending again 1604:87650 (MCA 1604:87782)
= Pending layout. Pill قيد المراجعة (Clock 4020c.svg). Status band warning gradient + Illustration 75 (1604:87790, a1403.svg). Title "استلمنا التعديلات وطلبك قيد المراجعة تاني"; body "بعت التعديلات يوم ٢٦ نوفمبر ٢٠٢٦. المراجعة عادةً بتاخد من ٢ لـ ٤ أيام عمل، وهنبعتلك إيميل بالنتيجة. لحد ما نوافق، تقدر تتسوق عادي بأسعار الموقع."; history line Regular 14 muted "سجل الطلب: اتبعت ٢٤ نوفمبر · محتاج تعديل ٢٥ نوفمبر · اتعدّل واتبعت ٢٦ نوفمبر".
Section "بيانات الطلب (بعد التعديل)"; same 8 rows (corrected values); docs commercial_register_2026.pdf, tax_card_elnasr_v2.jpg (no authorization letter). Note "محتاج تعدّل حاجة في طلبك؟ ..." 

## Delete 1b 1605:109813: screenshot dk-1b identical to 4 Approved (frame 1440x1989). Entry = Cancel section at bottom.
## Delete 2b 1605:110184: underlay = approved (Main Container 1680:86949; Business Button 1605:110248 present but hidden=true; sidebar incl. Quotes). Overlay 1605:110523 full frame: bg/scrim rgba(12,10,32,0.2) + backdrop-blur 6px (OVerlay/Popup BACKGROUND_BLUR 12); flex CENTER both axes. Modal 1605:110524 480w (h490) bg/surface, drop-shadow 0 3 4 rgba(0,0,0,.05) (Container 0 3 8 #0000000D), pt40 px24 pb24 gap32, NO radius.
 Title "متأكد إنك عايز تلغي حساب الأعمال؟" Bold var(--size/3xl,28px) lh1.3 (Heading/H1) center; desc "حسابك هيرجع حساب عادي. لو حبيت ترجع، تقدر تقدّم تاني في أي وقت." Regular 16 muted center (gap12).
 Body gap16: What-you-lose box bg/danger-subtle #fdf4f3 radius8 p16 gap8 14px right: "هتفقد:" Medium primary; "•  أسعار الشركات وأدوات حساب الأعمال" / "•  عروض الأسعار اللي لسه مفتوحة هتتلغي" / "•  بيانات نشاطك والمستندات اللي رفعتها" Regular secondary (pre-wrap, 2 spaces).
 Note Regular 14 secondary "طلباتك وعناوينك ومفضلاتك هتفضل في حسابك. والفواتير الضريبية بتفضل محفوظة، ونقدر نبعتهالك لو طلبتها على 12384."
 Actions gap12 full width h48: danger bg feedback/danger #d54033 text action/primary-text white "الغي حساب الأعمال"; ghost bg action/secondary white text action/secondary-text "تراجع". No close X.
## Delete 3b 1605:111295 (frame h1649): screenshot dk-3b: underlay = state 2 not-joined (header business button "انضم كموزع أو كشركة" VISIBLE again; sidebar without Quotes; active حساب الأعمال). Success modal centered ~408? (visually ~580px in 1223 render => ~480w) with task-management illustration ~120, "اتلغى حساب الأعمال", "حسابك دلوقتي حساب عادي وبتشتري بأسعار الموقع. تقدر تقدّم على حساب أعمال تاني في أي وقت.", primary full "تمام".
