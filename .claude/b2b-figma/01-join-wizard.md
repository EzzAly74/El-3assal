# B2B "Join as distributor / company" wizard — Figma inventory

File key `6FRlQfPIncVUvNiJLn2kbT`, page **Production**. All 42 requested frames were read (node-level dump of every visible layer via Plugin API + design context on Step 1 + screenshots of 2a, Step 4 errors, Terms popup, Done, Login modal, Mobile Step 4). Header/footer were skipped (they are the shared site header/footer instances). Directions: everything is RTL Arabic; there is **no English copy** apart from file names/e-mail examples.

Notation: `D` = desktop 1440 frame, `M` = mobile 440 frame. Colour names are the Figma variable names (value in brackets).

---

## 1. Flow & navigation

```
Header "انضم كموزع أو كشركة" / footer "انضم كموزع أو شركة" / modal "Join Link"
  → Step 1 نوع الحساب (account type)
  → Step 2 بيانات الدخول (phone + OTP + password)   ← skipped when signed in
  → Step 3 بيانات النشاط (business details)
  → Step 4 المستندات (documents + terms)
  → Done استلمنا طلبك (pending review)
```

- Guest = 4 steps (frames 1618:51419 … 1618:51998). Signed-in = 3 steps, login step removed (1651:64968, 1651:65191, 1651:65420 / M 1651:65641, 1651:65815, 1651:65995). Signed-in content is identical to the guest step of the same number (verified: same structure/copy).
- Step 2 Next creates the customer account. Going back from Step 3 shows Step 2 **locked** (2g) with note "حسابك اتعمل خلاص … تقدر تكمّل طلب حساب الأعمال من حسابك في أي وقت" ⇒ application must persist as a resumable draft.
- Buttons: `التالي` (Next) → next step; `السابق` (Previous) → previous step; `الرجوع` (Back, in stepper bar) → previous page/step; Step 4 `إرسال الطلب` → submit → Done; Done `تابع حالة طلبك` → account B2B-status page (not in these frames); `متابعة التسوق` → continue shopping (home). 2d login-link box → login, then apply from account page (signed-in flow).
- Button order (both D and M): primary is first child = visual **left** (inline-end in RTL), secondary on the right. D: `justify-content: space-between`, Next 240 / Prev 160. M: two buttons side-by-side, gap 12, 197 / 199. Step 1 has only Next (full width). Done: two stacked full-width buttons (D, gap 12) / side-by-side (M).
- Arrow icon in Next: present on D Steps 1, 2, 2a–2g, 3 (default). **Absent** on D Step-3-Errors Next, Step-4 "إرسال الطلب", Done, and on **all mobile** buttons.

## 2. Entry frames

### D 1650:61251 Login modal + join link / M 1669:120172
Overlay `bg/scrim` (#0c0a20 @20%) + background blur 12 over the page. Panel `Forms and Content` 480 wide (M 408), white, radius 0, padding 40/24/24/24 (M 40/20/24/20), gap 32, shadow 0 3 8 #000 @5%. M overlay top padding 200, horizontally centred.
- Title `مرحبًا بعودتك!` Bold 28/130% (Heading/H1) (M Bold 20). Sub `سجّل الدخول الآن واشتري العناصر التي حفظتها في سلة التسوق الخاصة بك.` Regular 16 `text/muted`.
- Field `رقم الهاتف` (phone input, country `+20` + **Syria flag**), placeholder `من فضلك ادخل رقم الهاتف`.
- Field `كلمة المرور` (password with Eye icon), placeholder `من فضلك ادخل كلمة المرور`.
- Primary `التالي` full width. `ليس لديك حساب؟` (Regular 16 muted) + `انشئ حساب` (Medium 16 primary) → sign-up modal.
- **Join Link** component (#1580:35189): Briefcase icon 20 + `انضم كموزع أو شركة` Medium 12/130% `text/link` (#063196) → wizard Step 1.
- Divider: two 1px `border/default` lines + `او المتابعة بواسطة` Regular 14 muted.
- `المتابعة بواسطة جوجل` button (bg `bg/field` #f3f3f4, 48h, Regular 16) + Google "Logos" 20×20 → **Google sign-in (not in backend)**.

### D 1650:61746 Sign-up modal + join link / M 1669:120679
Same shell. Title `إنشاء حساب جديد`; sub `أنشئ حسابًا جديدًا الآن لتتمكن من حفظ العناصر في سلة التسوق الخاصة بك والشراء بسهولة.`; phone field only; Next **disabled** (`action/primary-disabled` #8faef0); divider; Google button; Join Link at the bottom (below Google, unlike login where it is under the sign-up prompt).

## 3. Stepper ("Progress bar")

| | Desktop | Mobile |
|---|---|---|
| Container | 1440×97, white, bottom border 1 `border/default`, H-auto-layout gap 16, padding 16/48, centred | 440×123, white, vertical gap 10, padding 12/16 |
| Back | absolute right (x 1291): `الرجوع` Regular 20 lh 100% `text/primary` + 40px white circle, 29px arrow (icon/default #1a144f) | own row 408×24 at top: `الرجوع` Regular 16/150% `text/link`(#063196) + 24px circle, 17.4px arrow `icon/brand` |
| Step | width 62 (first, no line) / 188 (line 148 + gap 12 + tile 28), label 12px below | width 62 / 88 (line 48), gap 16, row padding 0/16 |

Order (RTL right→left): `نوع الحساب` → `بيانات الدخول` → `بيانات النشاط` → `المستندات`. Signed-in: `نوع الحساب` → `بيانات النشاط` → `المستندات`.

States:
- **Upcoming**: tile 28×28 radius 28, bg `bg/surface-subtle` (#f9f9f9), padding 4, step icon 20 stroke `icon/muted` (#6d6c79); label Medium 14/130% `text/muted`.
- **Current**: tile `action/primary` (#063196), icon stroke `text/on-brand` (white); label `text/primary`.
- **Completed**: tile `action/primary`, icon swapped to **CheckCircle**; label `text/primary`; its connector line fill = `action/primary`.
- Connector line: 4px, track `border/default` (#e4e3e5), fill rectangle `action/primary` when the step it belongs to is complete. The line sits on the inline-end side (left) of each step except the first.
- Step icons: Store, Square (account type), User/User,Profile (login), Interface, Essential/document-text (business), Files/Documents, File (documents).

## 4. Page layout (all steps)

- D: page bg `bg/page` #f7f8fa; header block, 6px gap, stepper, Main Container white; Form section padding 48/360/80/360 (content column **720**), vertical gap 32. Done: padding-top 64.
- Section gap 24 → Heading (gap 12, centred): title Bold 24/130% (Heading/H2) `text/primary`, sub Regular 14/150% `text/secondary` #555463.
- Body card: bg `bg/surface-subtle` #f9f9f9, padding 16/12, gap 16, radius 0. Rows: H auto-layout gap 16; half-width fields 340, full 696.
- Help line (every step): `محتاج مساعدة؟ اتصل بالخط الساخن 12384 أو كلمنا على واتساب` Regular 14 muted; `12384` and `واتساب` are `text/link` underlined links; Headphones icon 18 `icon/muted`, gap 6, centred.
- M: Form section white, padding 24/16/32/16, gap 24; section gap 20 (24 in the M error frames — inconsistent); heading Bold 18; body 408 wide (fields 384, single column); Help line inside form section.

## 5. Frame-by-frame

### Step 1 — نوع الحساب — D 1618:51419 / M 1618:52975 (signed-in D 1651:64968, M 1651:65641 identical)
- Title `نوع حساب الأعمال`; sub `اختار نوع نشاطك عشان نعرضلك الأسعار المناسبة ليك.`
- Two **Account Type Cards** (radio group, required, default selected = شركة): `شركة` (Store, Square icon) and `موزع` (Warehouse, Delivery icon). Visual RTL order: شركة right, موزع left.
- **Policy accordion** (frame named "expanded (default; text from dashboard)"): white, border 1 `border/subtle` #f3f3f4, radius 12, padding 20/24, gap 12; header `سياسة حساب الشركة` Medium 16 + chevron-up 20 (`text/secondary` stroke); bullet list Regular 14 / line-height 170% `text/secondary`:
  - `حساب الشركة للشركات اللي بتشتري قطع الغيار لتشغيل وصيانة معداتها.`
  - `الأسعار الخاصة بتظهر بعد مراجعة بيانات الشركة وتفعيل الحساب.`
  - `محتاجين سجل تجاري وبطاقة ضريبية سارية.`
  Only the شركة variant is drawn — **distributor policy text is not designed** (admin-managed per type).
- Action: `التالي` full width (D with arrow; M without).
- M differences: cards "Size=Small" 185/187×99/101, padding 16, gap 8, icon tile 36 (p8) with 20 icon, label **Bold 16** (D Medium 18); cards gap 12; accordion 384 wide.

### Step 2 — بيانات الدخول — D 1618:53241 / M 1618:53434
- Title `بيانات الدخول`; sub `سجّل رقم موبايلك وكلمة مرور. هتستخدمهم عشان تسجّل دخول وتتابع حالة طلبك.`
- Row: phone input `رقم الموبايل *` (520 wide; M 248) + secondary button `ابعت الكود` (160; M 120) aligned to the input bottom (wrapper padding-top 27). Phone input: country segment `+٢٠` (Arabic-Indic digits) + flag (**Indonesia flag component**), divider right/left border 1; placeholder `01xxxxxxxxx`.
- `كلمة المرور *` placeholder `٨ حروف أو أرقام على الأقل` + Eye toggle.
- `تأكيد كلمة المرور *` placeholder `اكتب كلمة المرور تاني` + Eye toggle.
- Actions Next (with arrow) + `السابق`.
- Required marker: `*` in `feedback/danger` (#d54033).

### 2a Code sent — D 1618:53500 / M 1618:54668
- Phone filled `01012345678`; send button → **disabled** `ابعته تاني` (text `action/disabled-text` #9e9da6).
- New full-width field `كود التحقق *`, **Focused** state (border `border/focus` #063196), placeholder `اكتب الكود المكوّن من ٤ أرقام` ⇒ **single text input, 4 digits** (not 4 boxes).
- Hint (muted, error-warning-line 16 icon): `بعتنالك كود على 01012345678 · تقدر تبعته تاني بعد 00:45` ⇒ resend cooldown countdown mm:ss starting 00:45.
### 2b Wrong code — D 1618:53695 / M 1618:54736
- Resend enabled `ابعته تاني`; OTP **Error** value `4821`; error `الكود غلط، اتأكد منه وجرّب تاني.` (Warning 16 icon, `feedback/danger`).
### 2c Code expired — D 1618:53890 / M 1618:54804
- Same, error `الكود ده انتهت صلاحيته. دوس «ابعته تاني» وهيوصلك كود جديد.`
### 2d Phone already has an account — D 1618:54085 / M 1618:54872
- Phone input **Error** (border `border/danger`), error `الرقم ده عليه حساب بالفعل.`; button back to `ابعت الكود`; note the Error variant shows `+20` Latin digits and a different internal order (component inconsistency).
- Info box (`Login link`): bg `bg/brand-subtle` #f4f7fd, radius 8, padding 12/16, text Medium 14 `text/link`: `سجّل دخول وقدّم على حساب الأعمال من صفحة حسابك` → login.
- Password fields shown default.
### 2e Phone verified — D 1618:54280 / M 1618:54940
- Phone input full width (send button removed), OTP field removed; status `تم تأكيد الرقم` Medium 14 `text/success` #049228 + CheckCircle 16; passwords filled `••••••••••`.
### 2f Password errors — D 1618:54474 / M 1618:55007
- Password `••••` error `كلمة المرور لازم تكون ٨ حروف أو أرقام على الأقل.`; confirm `••••••••` error `كلمة المرور مش متطابقة.`
### 2g Account created — locked — D 1651:64047 / M 1651:64456
- Success note at top: bg **#edfaf0**, border 1 **#c6ebd0** (both raw, no token), radius 8, padding 12/14, gap 8, CheckCircle 20; title `حسابك اتعمل خلاص` Bold 14; body `البيانات دي اتحفظت ومش هتتغير من هنا. لو خرجت من الصفحة، تقدر تكمّل طلب حساب الأعمال من حسابك في أي وقت.` Medium 13 / 160% `#555463` (raw, no text style).
- Phone + passwords **Disabled** variant (bg #f3f3f4, text #9e9da6, Eye removed), `تم تأكيد الرقم` kept. Next/Prev unchanged.

### Step 3 — بيانات النشاط — D 1618:51607 / M 1618:53036 (signed-in identical)
- Title `بيانات النشاط`; sub `البيانات دي هتظهر في حسابك وعلى فواتيرك.`
- Fields (all text inputs unless noted; **no `*` on any label**; sample values in Arabic-Indic digits):

| Label | Type | D layout | Sample | Validation shown |
|---|---|---|---|---|
| `اسم الشركة / النشاط` | text | full 696 | شركة العسال للتجارة والتوريدات ومستلزمات المعدات الزراعية | required: `من فضلك اكتب اسم الشركة أو النشاط` |
| `رقم السجل التجاري` | text/numeric | half, right | ١٨٤٥٢٣ | — |
| `رقم البطاقة الضريبية` | numeric | half, left | ٥٤٣٢١٨٧٦٠ | `رقم البطاقة الضريبية ٩ أرقام` (exactly 9 digits) |
| `المحافظة` | **dropdown** (chevron-down 16) | half, right | الشرقية | — |
| `العنوان` | text | half, left | ١٢ شارع الجلاء، الزقازيق | — |
| `اسم المسؤول` | text | half, right | Mohamed Ali | — |
| `البريد الإلكتروني للنشاط` | email | half, left | purchasing@elnasr-tractors.com | `اكتب إيميل صحيح، مثال: name@company.com` |

  Reading order is identical on mobile (single column: company, CR, tax, governorate, address, contact name, email).
- Errors frame D 1618:52193 / M 1669:118146: company empty, tax `٥٤٣٢١٨` (6 digits), email `purchasing@elnasr`. Next has no arrow here. **M error frame uses 40px-high inputs (others 48)** — inconsistency.

### Step 4 — المستندات — D 1618:51804 / M 1618:53106 (signed-in identical)
- Title `المستندات`; sub `ارفع صور واضحة. هنراجعها خلال ٢ لـ ٤ أيام عمل.`
- **Company (شركة) — 3 upload fields** (single file each):
  1. `صورة السجل التجاري *` (required) — shown Uploaded `commercial_register_2026.pdf`
  2. `صورة البطاقة الضريبية *` (required) — Uploaded `tax_card_elnasr.jpg`
  3. `خطاب تفويض (اختياري)` (optional) — Empty
- **Distributor (موزع) — 4 fields** (D 1618:52390 / M 1669:118521): the same three (#3 shown uploaded `authorization_letter.pdf`) + 4. `رخصة مزاولة النشاط (اختياري)` (optional) — Empty.
- Accepted formats/size (dropzone helper): `PDF أو JPG أو PNG · حتى ٥ ميجا` ⇒ pdf/jpg/png, max 5 MB per file.
- Upload Field states:
  - **Empty (D)**: label Medium 12; dropzone bg `bg/surface-subtle`, border 1 dashed 6/4 `border/strong` #ceced2, radius 8, padding 12, gap 12; upload-icon tile 40 (bg `bg/brand-subtle`, radius 8, icon 24 `icon/brand`); `اسحب الملف هنا أو اختاره من جهازك` Medium 14 + helper Regular 12 muted; button `اختار ملف` (white, border 1 `action/secondary-border`, radius 6, padding 6/12, Medium 10 + upload icon 18 `icon/default`).
  - **Empty (M, base frame + Terms + signed-in)**: text `اضغط لاختيار ملف`, button `صوّر المستند` with camera icon 18 `icon/brand` (camera capture). The M distributor and M errors frames instead reuse the desktop texts and a 90px-tall dropzone — **inconsistent; needs design decision**.
  - **Uploaded**: File Chip white, border 1 `border/default`, radius 8, padding 12, gap 12; tile 40 `bg/brand-subtle` + PDF file icon 24 `icon/brand` (also used for the .jpg); file name Medium 14; meta `١٫٢ ميجا · معاينة` (size · "preview" link) Regular 12 muted; Remove (X) 20 `icon/muted`.
  - **Error** (D 1618:52585 / M 1669:118831): chip bg `bg/danger-subtle` #fdf4f3, border `border/danger`; tile white with "File, Warning" icon 24; name `tax_card_scan_high_res.jpg`; meta `تعذّر رفع الملف · الحجم أكبر من ٥ ميجا` danger; action `إعادة المحاولة` Medium 10 `text/link` + rotate icon 16 (replaces Remove).
- **Terms**: checkbox 20 (round! radius 100) + `أوافق على ` + link `شروط وأحكام حسابات الأعمال` (`text/link`, underline) → opens terms popup. Checked = `action/primary` fill + white check 12. Unchecked = white, border 1 `border/strong`, shadow 0 1 1.5 #2c3635 @3%. Error: `لازم توافق على الشروط عشان نقدر نراجع طلبك` Regular 14 danger, below the row.
- Actions `إرسال الطلب` (no arrow) + `السابق`.

### Step 4 — Terms popup — D 1669:117643 / M 1669:119749 (frame name "text from dashboard")
- Same overlay/panel style. D panel **640** wide, M 408. Title `شروط وأحكام حسابات الأعمال` Bold 28 (M 18); sub `اقرأ الشروط دي قبل ما توافق عليها.`
- Scroll region (D 592×360, M 368×440) of clauses (heading Bold 16, body Regular 14/170% `text/secondary`, gap 6, clause gap 16):
  1. `١. التسجيل والمراجعة` — `البيانات والمستندات اللي بتبعتها لازم تكون صحيحة وسارية. فريق العسال بيراجع الطلب، وممكن يطلب منك مستندات إضافية.`
  2. `٢. الأسعار والخصومات` — `أسعار حسابات الأعمال خاصة بصاحب الحساب ومش مسموح مشاركتها. الأسعار ممكن تتغير من غير إشعار مسبق.`
  3. `٣. عروض الأسعار` — `عرض السعر بيتطبق على القطع والكميات اللي فيه بس، والقطع المتوفرة بتتضاف لسلتك لما توافق عليه.`
  4. `٤. الدفع والتوصيل` — `الدفع والتوصيل حسب سياسات الدفع والشحن المعلنة على الموقع.`
  5. `٥. إيقاف الحساب` — `من حق العسال يوقف الحساب لو البيانات طلعت غير صحيحة أو لو في إساءة استخدام.`
- Buttons: `موافق` (primary; fill bound to `bg/brand`) → checks the checkbox & closes; `إغلاق` (secondary, **no border** here) → close. D stacked full width gap 12; M side by side 178/178 gap 12.

### Done — استلمنا طلبك — D 1618:51998 / M 1618:53173
- All four steps completed (CheckCircle). CheckCircle 80 (M 64) in `text/success` green.
- Title `استلمنا طلبك`; body `هنراجع بياناتك خلال ٢ لـ ٤ أيام عمل ونبعتلك إيميل بالنتيجة. لحد ما يتفعّل حسابك، تقدر تتسوق عادي بأسعار التجزئة.` Regular 16 secondary.
- Status box bg `bg/surface-subtle`, radius 8, padding 16, gap 16; rows label (Regular 14 secondary, right) / value (Medium 12 primary, left):
  - `نوع الحساب` → `شركة`
  - `اسم النشاط` → `شركة العسال للتجارة والتوريدات ومستلزمات المعدات الزراعية`
  - `المستندات` → `سجل تجاري + بطاقة ضريبية`
  - `حالة الطلب` → Label pill **`قيد المراجعة`** (bg `bg/warning-subtle` #fff6d9, text `text/warning` #806007 Medium 12, radius 100, padding 8/10, gap 4, Timer/clock icon 12).
- Buttons `تابع حالة طلبك` (primary) and `متابعة التسوق` (secondary).

## 6. Mobile vs desktop summary
- Stepper: own block, back link moves to a top row in brand colour (16px), 48px connectors, steps 88 wide.
- Headings Bold 18 (vs 24); modals 408 wide, titles Bold 20 / 18 (vs 28), modal top offset 200.
- Single column fields; account cards "Small" variant; send-code button 120.
- Action buttons side by side 197/199 (Done too); no arrow icons anywhere.
- Mobile dropzone has camera capture (`صوّر المستند`) + `اضغط لاختيار ملف` (base frame); inconsistent in other M frames.
- M Step 3 errors: 40px inputs (bug in design). Section gap 20 vs 24 between M frames.

## 7. ASSETS (catalogue — nothing exported)

**No raster images** exist in any wizard content area (Plugin-API scan of every visible node: 0 IMAGE fills). Every asset is a **vector (SVG)**. Raster images in these frames belong only to the shared header/footer (logo, top banner, avatar) — out of scope here.

| # | Component / layer | Main component id | Rendered size(s) | Colour in use | Used in |
|---|---|---|---|---|---|
| 1 | Files/Documents, File (stepper: documents) | 488:22211 | 20 | icon/muted / white | all stepper frames (D+M, 36) |
| 2 | Interface, Essential/document-text (stepper: business) | 488:52106 | 20 | icon/muted / white | stepper until step 3 complete |
| 3 | User/User,Profile (stepper: login) | 486:1605 (remote library) | 20 | icon/muted / white | guest frames |
| 4 | Store, Square (stepper step 1 + company card) | 488:32664 | 20 (stepper, M card), 24 (D card) | white | Step 1 frames |
| 5 | Warehouse, Delivery (distributor card) | 488:30847 | 24 D / 20 M | icon/default #1a144f | Step 1 frames |
| 6 | CheckCircle (completed step, verified, success note, done hero) | 488:28541 | 16, 20, 64 (M done), 80 (D done) | text/success / white | ~34 frames |
| 7 | tabler-icon-chevron-up (policy accordion) | 488:28497 | 20 | text/secondary | Step 1 frames |
| 8 | Headphones, Customer, support (help line) | 488:36924 | 18 | icon/muted | every step frame |
| 9 | Arrow (inside Primary Button, Next) | 102:6619 (remote) | 20 | action/primary-text white | D steps 1–3 |
| 10 | Back arrow (stepper "Cart" button) — **not a component**: frame `Arrow` 1618:51583 (D, 29×29) / 1618:52982 (M, 17.4×17.4), group of 4 vector paths | — | 29 / 17.4 | icon/default (D) / icon/brand (M) | all stepper frames |
| 11 | Eye (password toggle) | 486:1611 (remote) | 20 | #0c0a20 | login modal, Step 2 frames |
| 12 | Flag / **indonesia** (phone input country) | 549:8578 (set Flag 549:8414) | 20 | multi | Step 2 frames |
| 13 | Flag / **syria** (login/sign-up modal phone) | 549:9655 | 20 | multi | entry modals |
| 14 | error-warning-line (OTP hint) | 486:3369 (remote) | 16 | #6d6c79 | 2a |
| 15 | Warning (field error) | 486:3374 (remote) | 16 | danger | 2b, 2c, 2d, 2f, step-3 errors |
| 16 | tabler-icon-chevron-down (governorate dropdown) | 102:6059 (remote) | 16 | #0c0a20 | Step 3 frames |
| 17 | X / CLose (remove uploaded file) | 488:52253 | 20 | icon/muted | Step 4 frames |
| 18 | Files/Documents, File, Pdf (uploaded file tile) | 488:22016 | 24 | icon/brand | Step 4 frames |
| 19 | Arrow, Download, Save, Upload (dropzone tile 24 + choose-file button 18) | 488:18505 | 24, 18 | icon/brand / icon/default | Step 4 frames |
| 20 | Interface, Essential/camera (mobile "صوّر المستند") | 488:28490 | 18 | icon/brand | M 1618:53106, 1669:119749, 1651:65995 |
| 21 | Arrow, Repeat, Rotate (retry upload) | 488:18467 | 16 | icon/brand | Step 4 errors D+M |
| 22 | Files/Documents, File, Warning (failed upload tile) | 488:21935 | 24 | (component colours) | Step 4 errors D+M |
| 23 | Checkbox (checked) incl. `check` 549:3690 12×12 white | 549:5249 (unchecked 549:5245 has no glyph) | 20 | action/primary | Step 4 frames |
| 24 | Mail, Email, Letter, Timer, Clock (pending pill) | 488:18881 | 12 | icon/default | Done D+M |
| 25 | Briefcase (Join Link) | 488:48477 | 20 | brand | entry modals |
| 26 | Google "Logos" — **not a component**: frame 1650:61734 (also 1650:62224, 1669:120561, 1669:121063), 4 coloured vector paths | — | 20 | Google multicolour | entry modals |

UI primitives drawn as shapes (CSS, not assets): radio selected dot (8px white ellipse on 22px `action/primary` circle), radio unselected (22px, 1.5px `border/strong`), stepper tiles/lines, dividers.

**BLOCKED / REQUIRES FIGMA ASSET — Egypt flag.** The phone field shows `+20`/`+٢٠` but uses the **Indonesia** flag (wizard) and **Syria** flag (modals). The Flag component set (549:8414, 49 variants) has **no Egypt variant**. The correct Egypt flag must be supplied in Figma before implementing the country segment.

## 8. TOKENS

Colour variables (value): `bg/page` #f7f8fa · `bg/surface` #ffffff · `bg/surface-subtle` #f9f9f9 · `bg/field` #f3f3f4 · `bg/brand` #063196 · `bg/brand-subtle` #f4f7fd · `bg/danger-subtle` #fdf4f3 · `bg/warning-subtle` #fff6d9 · `bg/scrim` #0c0a20 @20% · `action/primary` #063196 · `action/primary-text` #fff · `action/primary-disabled` #8faef0 · `action/secondary` #fff · `action/secondary-border` #e4e3e5 · `action/disabled-text` #9e9da6 · `border/default` #e4e3e5 · `border/strong` #ceced2 · `border/subtle` #f3f3f4 · `border/focus` #063196 · `border/danger` #d54033 · `feedback/danger` #d54033 · `text/primary` #0c0a20 · `text/secondary` #555463 · `text/muted` #6d6c79 · `text/link` #063196 · `text/on-brand` #fff · `text/success` #049228 · `text/warning` #806007 · `icon/default` #1a144f · `icon/muted` #6d6c79 · `icon/brand` #063196.
Raw (un-tokenised) values: success note bg #edfaf0 / border #c6ebd0; disabled input bg #f3f3f4 (= bg/field); account-created note texts and policy/terms texts have no text style.

Typography — family `font/family/arabic` = **thmanyah_sans** (Regular 400 / Medium 500 / Bold 700), letter-spacing `normal` 0 (Label/Small uses `wide`). Sizes: `size/2xs` 7, `xs` 10, `sm` 12, `md` 14, `base` 16, `lg` 18, `xl` 20, `2xl` 24, `3xl` 28. Styles: Heading/H1 Bold 28/130% (modal titles) · Heading/H2 Bold 24/130% (step titles) · Heading/H4 Medium 18/130% · Display/Lead Regular 20/100% (D back) · Body/Base Regular 16/150% · Body/Base Medium 16/150% (buttons) · Body/Small Regular 14/150% · Body/Small Medium 14/150% (field labels) · Label/Large Medium 14/130% (stepper labels) · Label/Base Medium 12/130% (upload labels, pills) · Label/Small Medium 10 wide (retry, choose-file). Policy/terms body 14/170%; note body Medium 13/160%; mobile headings Bold 18/130%.

Components:
- **Inputs** (Text Input #734:23630 normal, #734:23716 phone; height 48 D/M, radius **0**): container label→field gap 6; field white, border 1 `border/default`, padding 8/12, gap 12, shadow 0 1 1.5 #2c3635 @3%; value Regular 16 `text/primary`, placeholder `text/muted`. Focused #734:23784: border `border/focus` (1px). Error #734:24178 / phone #734:24280: border `border/danger`, hint row (gap 6) Warning 16 + Regular 14 `feedback/danger`. Filled #734:23938 / phone #734:24356. Disabled/locked #734:24024 / phone #734:24110: bg #f3f3f4, text `action/disabled-text`, no eye. Phone country segment 77–84 wide, padding 8/14/8/12, gap 8, divider border 1 on the inline-start side. Dropdown #734:24558: padding 8/16/8/12, gap 8, chevron 16.
- **OTP**: the normal Text Input (single field, 4 digits) — no special component. Resend timer is plain hint text with error-warning-line icon (`text/muted`), `00:45` inline.
- **Buttons** (Primary Buttons set, Large, radius **0**, height 48, padding 0/24, gap 8, label Medium 16/150%): Primary #734:21518 bg `action/primary` text white; Primary disabled #734:21782 bg `action/primary-disabled`; Secondary #734:21550 bg white, border 1 `action/secondary-border` (the in-field `ابعت الكود` and popup `إغلاق` instances show no border override), text `text/primary`; Secondary disabled #734:21814 text `action/disabled-text`. Google button bg `bg/field`, Regular 16.
- **Account Type Card** (#1584:44300 / selected #1584:44283; M Small #1681:104807 / #1681:104790): radius 16, padding 20 (M 16), gap 12 (M 8); unselected bg white border 1 `border/default`; selected bg `bg/brand-subtle` border **2** `border/focus`; icon tile 48 radius 12 padding 12 (M 36, p8) bg `bg/surface-subtle` → `action/primary` when selected; radio 22.
- **Upload dropzone / chip**: see Step 4 (Upload Field set: Empty #1580:35036, Uploaded #1580:35078, Error #1580:35100); field label→box gap 8, fields gap 16.
- **Checkbox**: 20×20, radius 100 (circular), see Step 4.
- **Modal**: scrim `bg/scrim` + backdrop blur 12; panel white, radius 0, padding 40/24/24/24 (M 40/20/24/20), gap 32, shadow 0 3 8 rgba(0,0,0,.05); widths 480 (login/sign-up), 640 (terms), M 408.
- **Info boxes**: login-link box `bg/brand-subtle` r8 p12/16; success note #edfaf0/#c6ebd0 r8 p12/14; status box `bg/surface-subtle` r8 p16; policy accordion white `border/subtle` r12 p20/24.
- **Success screen**: CheckCircle 80/64, title H2, body Body/Base secondary, status pill (Label Yellow Small #734:30642).
- Spacing seen: 2, 4, 6, 8, 12, 16, 20, 24, 32, 40, 48, 64, 80.

## 9. Backend gap analysis (vs existing contract)

Existing: signup = phone + OTP + firstname + lastname + password + confirmation (no email). Planned B2B contract: account type (company|distributor), company name, tax registration number, commercial register number, contact person, business phone, status pending/approved/rejected + rejection reason.

Figma fields **not** in the contract:
1. `العنوان` address (free text).
2. `المحافظة` governorate (dropdown — needs a governorate source list).
3. `البريد الإلكتروني للنشاط` business e-mail (validated). The Done copy promises "نبعتلك إيميل بالنتيجة" ⇒ result e-mail notification to this address.
4. Documents: commercial-register image (required), tax-card image (required), authorization letter (optional), trading licence `رخصة مزاولة النشاط` (optional, distributor only). PDF/JPG/PNG ≤ 5 MB, one file per slot, preview link, remove, retry ⇒ **secure private document storage**, upload endpoint, per-type document rules, admin review/download.
5. Terms acceptance checkbox (required) ⇒ store accepted-at / terms version; **terms text managed in admin** ("text from dashboard").
6. Policy accordion per account type ⇒ **admin-managed policy text** per type (only company version designed).

Contract fields with **no Figma field**: `business_phone` (only the login mobile exists — reuse it or drop it); firstname / lastname — **Step 2 creates the account but has no name fields**; the only name is `اسم المسؤول` in Step 3 ⇒ conflict with current signup requirements, must be resolved.

New behaviour implied:
- Account created at end of Step 2, application continues after ⇒ **draft / resumable application** tied to the customer ("تقدر تكمّل … من حسابك في أي وقت"), locked Step 2 on back-navigation.
- Signed-in path (3 steps) ⇒ apply from an existing account; 2d sends existing-phone users to login then account page.
- OTP specifics: 4-digit code, 45 s resend cooldown, distinct wrong vs expired errors, "phone already has an account" check before sending.
- Password rule: min 8 "letters or numbers"; confirmation must match.
- Validation: tax card exactly 9 digits; e-mail format; company name required; others' required status unmarked in design (no `*` in Step 3) — needs a decision. Inputs must accept Arabic-Indic digits.
- Status "قيد المراجعة" + `تابع حالة طلبك` ⇒ application-status page in My Account (rejected state/reason UI not in these frames). Review SLA copy "٢ لـ ٤ أيام عمل" (could be admin-config).
- Google sign-in button in both entry modals ⇒ social login not in backend.

## 10. Design inconsistencies to raise with design
- Wrong flags (Indonesia/Syria) for +20; no Egypt flag in library (BLOCKED).
- `+٢٠` vs `+20` digits between component states; modal label `رقم الهاتف` vs wizard `رقم الموبايل`.
- M Step 3 errors: 40px inputs; M section gap 20 vs 24.
- M dropzone: camera variant in base frame vs desktop variant in distributor/errors frames.
- Next arrow present/absent inconsistently.
- Secondary button border missing on `ابعت الكود` and popup `إغلاق`.
- Distributor policy accordion text not designed; rejected/approved states not in these frames.
- Raw colours/texts outside the system (success note, policy & terms copy).
