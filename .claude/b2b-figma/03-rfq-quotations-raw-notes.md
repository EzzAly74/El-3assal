# RAW NOTES (working file)

Section ids: A desktop 1667:64103, B 1667:65935, C 1669:116319, D 1680:101178. Header·RFQ frames = only title text ("A · Send an RFQ", "B · Follow the quotation", "C · Cart from the quote", "D · Negotiation (one round)") on bg/brand #063196, DM Sans Medium 160px. NO business-rule annotations in any desktop section.
Desktop frame chrome: Top Banner + Navbar (Frame 2147235936) + Footer Links; all reused global header/footer.

## A0 1667:64106 (Main Container 1667:64236)
Account page "حساب الأعمال" with sidebar. Title row: pill "حساب شركة" (bg/brand-subtle #f4f7fd, text/link #063196, 12px medium, h24 px10 radius100, Briefcase icon 12px node I1667:64242;734:30697) + H3 "حساب الأعمال"; sub "بيانات حساب الأعمال وأدوات نشاطك."
Status band (gradient linear 180deg #EDFAF0 -> transparent over bg/surface): "حسابك كشركة نشط" / "بتشتري دلوقتي بأسعار الشركات على كل المنتجات."
Quick link card (NEW for RFQ) 1667:64251: border 1px border/subtle #f3f3f4 radius12 p16 gap12; title H5 "طلب عرض سعر" ; body 14 secondary "ارفع ملف Excel بالقطع اللي محتاجها واستلم عرض سعر"; icon tile 44x44 bg/brand-subtle radius10 with 22px "Files/documents-file-excel.1" (1667:64257); chevron 20px (tabler-icon-chevron-down rotated 90, 1667:64252) at the leading(left) end.
Rest: business details table, documents (commercial_register_2026.pdf, tax_card_elnasr.jpg, "عرض" link), note "لتعديل بيانات نشاطك كلمنا على الخط الساخن 12384 أو على واتساب", cancel business account block. (Existing Part 1 content.)
Sidebar: new item "Menu · Quotes" 1680:86659 "عروض الأسعار" icon invoice-accounting-checkmark 20px (1680:86661) – after "حساب الأعمال", before logout. Active item bg/field #f3f3f4 text/primary.

## A1 1667:109804 empty
Page title bar 1668:112060: bg/surface-subtle #f9f9f9, px46 py22, gap4, "طلب عرض سعر" Display/Lead 20px regular lh1; back button 40x40 white radius100 with Arrow 29px (1668:112064) – no account sidebar on this page.
Card "Payment container" 1667:109926 605 wide centered: bg white, border 1px border/default #e4e3e5, shadow 0 1 1.5 #2C363506 (Shadow/Input), pt26 px16 pb16 gap26, no radius.
- Icon circle bg #e8f5ee (raw hex, no token) p18.18 radius 113.6 → 84.36 circle with Excel icon 48px (1668:111720) green.
- H3 20 bold center "ارفع ملف Excel بالقطع اللي محتاجها"
- 14 secondary center "بأي شكل، اسم القطعة والكمية يكفوا لو مش عارف رقمها. هنراجعه ونبعتلك عرض سعر."
- Label 16 medium "ملف الطلب (Excel) *"
- Dropzone 200h radius12 border 1px dashed border/strong #ceced2, py16 px12 gap12: Excel icon 34px (1668:111764, dark/navy), "اسحب ملف Excel هنا أو اختاره من جهازك." 16 medium; "الصيغ المتاحة: XLSX, XLS · حتى ٥ ميجا" 12 regular secondary; button 122x36 bg/field #f3f3f4 "اختار ملف" 14 medium action/secondary-text #0c0a20 (radius 0).
- Notes field: label "ملاحظات (اختياري)" 14 medium; textarea 120h border default, p12, shadow input; placeholder "مثلاً: محتاجين الطلب قبل آخر الشهر، أو التوصيل على فرع أسيوط" 16 muted #6d6c79
- Submit 48h full width, DISABLED bg action/primary-disabled #8faef0, text white "ابعت الطلب" 16 medium
- footnote 14 secondary right "*ملاحظة: هيوصلك إيميل أول ما عرض السعر يجهز، وتقدر تتابعه من «عروض الأسعار». محتاج مساعدة؟ كلمنا على 12384 أو واتساب."
## A2 1667:110295 uploaded (card 1667:110417)
dropzone border dashed #107c41 (bound to var border/strong but override value - green); Excel icon 34 green (1668:111817); filename "elnasr_parts_list.xlsx" 16 medium; "٤٨ كيلوبايت · اترفع بنجاح" 12; button "غيّر الملف". Notes filled "محتاجين الطلب قبل آخر الشهر، والتوصيل على مخزن الزقازيق." (text/primary). Submit enabled bg action/primary #063196 text action/primary-text white.
## A2·e 1667:110770 wrong file (card 1667:110892)
dropzone border dashed #d92d20; Excel icon red 34 (1668:111870); "price_list.pdf"; "الملف ده مش Excel"; button "اختار ملف تاني"; Hint Error row below dropzone gap6: error-warning-line 16px icon (1668:111867) + "الملف لازم يكون Excel (xlsx أو xls). ارفعه تاني." 14 regular #d92d20 (raw hex). Submit disabled.
## A3 1667:111245 sent popup (Overlay 1667:65928)
Overlay bg/scrim rgba(12,10,32,0.2) + backdrop blur (effect "OVerlay/Popup" BACKGROUND_BLUR 12; css 6px). Modal 480w white, shadow "Container" 0 3 8 #0000000D, pt40 px24 pb24 gap32, no radius, centered.
CheckCircle 80px icon (1669:112694) green. "تم إرسال طلبك" H1 28 bold; "هنراجع الملف ونسعّر القطع، وهيوصلك إيميل أول ما عرض السعر يجهز. تقدر تتابعه من عروض الأسعار." 16 muted; button primary 48h full "تابع عروض الأسعار". No close X.

## B1 1667:65938 list (Main Content Area 1667:66070), account sidebar present (Quotes item active)
Account Header p24 border default: title row pill "حساب شركة" + H3 "عروض الأسعار"; sub 14 secondary "كل طلبات عروض الأسعار اللي بعتها، والعروض اللي جهزناها ليك."; leading-end primary button 48h px24 "طلب عرض سعر جديد" (bg action/primary, radius 0).
Account Content p24 gap32. Quotes list gap8. Row: border 1px border/subtle #f3f3f4 radius8 px16 py12 gap12 (RTL order from right): icon tile 40x40 bg/brand-subtle radius8 w/ Files/documents-file-excel.1 20px; "طلب رقم Q-1048" 16 medium primary (col w320); Total col w220: price 16 medium text/brand #063196 "21,952.00 ج.م" + 14 secondary date line; spacer; status pill; chevron 20 (rotated chevron-down = points left).
Rows: Q-1048 قيد المراجعة → text only "هنبعتلك العرض أول ما يجهز" (14 secondary); Q-1045 جاهز "21,952.00 ج.م" "وصل العرض في ٢٢ نوفمبر ٢٠٢٦"; Q-1039 تم القبول "تم القبول في ١٥ نوفمبر ٢٠٢٦"; Q-1017 تم الرفض "تم الرفض في ٤ أكتوبر ٢٠٢٦".
Status pills (h24 px10 py8 radius100 gap4, 12 medium lh1.3):
- قيد المراجعة: bg/warning-subtle #fff6d9, text/warning #806007
- جاهز: bg/brand-subtle #f4f7fd, text/link #063196
- تم القبول: bg/success-subtle #effbf2, text/success #049228
- تم الرفض: bg/field #f3f3f4, text/primary #0c0a20
Pagination: 36x36 squares radius8 border default bg surface, 14 regular; active bg/brand #063196 text/on-brand white; prev disabled opacity .5; chevron 18px; caption "عرض 1–4 من 16 طلب" 14 muted. (Next button = chevron-left at far left in RTL.)
## B1·e 1667:67549 empty (1667:67681)
Header without the button (Submit instance hidden). Empty state py48 gap16 centered: illustration "Files and Folders _ magnifier, spyglass, checkmark, document, paper, page" (component 549:12334) at 140x140; "لسه مفيش عروض أسعار" H3 20 bold; "ارفع ملف Excel بالقطع اللي محتاجها، وهنبعتلك عرض سعر." 14 muted w420; primary button w240 "طلب عرض سعر جديد".

## Quote detail page layout (B2+): NO account sidebar. Main Container bg/surface p48 gap32.
Back bar 1667:66417: bg/surface-subtle #f9f9f9 p4 gap4 full width: "الرجوع لعروض الأسعار" Display/Lead 20 regular lh1 + 40x40 white round button with Arrow 29px (asset e21cb.svg here; A1 title bar Arrow = b4572.svg — check if same glyph).
Then row gap24: Main Content Area w960 (border default) + Side column w360 gap16 (cards border 1px default p16 gap16, no radius; title 18 bold "Section Title").
## B2 1667:66286 in review (Main Container 1667:66416)
Header: pill قيد المراجعة + H3 "طلب رقم Q-1048"; sub "تم الإرسال في ٢٤ نوفمبر ٢٠٢٦".
Content: Empty state·quote not ready 1669:115602 (same illustration 140px): "لسه بنجهّز عرض السعر" / "بنراجع ملفك وبنسعّر القطع، وهيوصلك إيميل أول ما العرض يجهز." (no button)
Side: "الملفات" card: group label "الملف اللي رفعته" (14 secondary) + Document row (border subtle radius8 px16 py12 gap12): link "تحميل" 14 medium underline text/link; filename "parts_needed.xlsx" 16 medium ellipsis; icon tile 40 bg/brand-subtle radius8 w/ Files/documents-file-text.2 20px.
"ملاحظاتك" card: customer note 14 muted "محتاجين الطلب قبل آخر الشهر، والتوصيل على مخزن الزقازيق."
## B3 1667:66620 ready (Sidebar and Main Content 1667:66762)
Status band (green gradient #EDFAF0→0 over white, border-b default, px24 py16): "عرض السعر جاهز" H3 / "راجع الأسعار والخصم تحت. لو موافق، القطع هتتضاف لسلتك وتقدر تعدّل فيها قبل الدفع." 16 medium muted.
Header: pill جاهز + "طلب رقم Q-1045"; "تم الإرسال في ٢٠ نوفمبر ٢٠٢٦".
Items: title "المنتجات" H5 16 bold + Count chip (bg/brand-subtle radius999 px8 py2, 12 bold text/brand) "٢٤".
Items table: border subtle radius12, inner width 1150 (wider than 912 → horizontal scroll), Head row bg/surface-subtle px16 py12 gap16, 16 regular secondary. Columns RTL from right: "رقم القطعة" w104 | "SKU" w72 | "الوصف" flex (16 medium primary) | "الكمية" w56 | "سعر القطعة (ج.م)" w150 | "الخصم" w56 | "الإجمالي (ج.م)" w100.
Rows px16 py12 16 regular secondary; discount "10%" color #178045 (raw hex, no token); unit price shows struck original #8c8c99 line-through then "  729.00".
 Data: 3135J063|632|بستم جوندير 106.5 مم بنز 35 مم كبسولة تركي|8|810.00→729.00|10%|5,832.00
 4181A010|641|طقم شنبر جوندير 106.5 مم|8|500.00→450.00|10%|3,600.00
 04259548|136|طلمبة مياة دويتس 1013 الومنيوم صيني|4|2,050.00→1,845.00|10%|7,380.00
 2654407|334|فلتر زيت بركنز 1104|20|95.00|(blank)|1,900.00   ← no discount line
 3135X061|114|طقم سبيكة كرسي ماسي سيمي SEMI 4.236 Glyco|3|1,200.00→1,080.00|10%|3,240.00
 1883486M91|905|سلندر هيدروليك ماسي 290|2|"مش متوفرة"|blank|blank  ← unavailable line
Scrollbar: rail bg/surface-subtle h6 radius999, thumb border/strong #ceced2 w698.
Pagination (same component) "عرض 1–6 من 24 منتج" → 6 lines per page.
Sales note: Alert component (734:30592) bg/surface-subtle border default shadow 0 1 1.5 #2C363506 pt16 pb20 px16 gap16; title 16 regular "ملاحظة من فريق المبيعات"; message 14 secondary "السلندر الهيدروليك مش متوفر دلوقتي، هنبلغك أول ما يوصل. الشحن مجاني للطلب ده."; icon container 36h bg/inverse #0c0a20 radius100 p12 shadow 0 1 1.5 #14141412 with Info 20px icon. close X hidden.
Side "ملخص العرض" card: Totals box border subtle radius12: rows px16 py12 gap12 16: "المجموع قبل الخصم" 24,180.00 ج.م; "خصم عرض السعر" 2,228.00 ج.م (value color #178045); "الشحن" "مجاني"; total row bg/surface-subtle: "الإجمالي" + 20 bold text/brand "21,952.00 ج.م".
Actions gap8: primary 48h "قبول عرض السعر"; secondary 48h bg action/secondary white border 1px feedback/danger #d54033 text danger "رفض".
"الملفات": groups "عرض السعر (PDF)" → Q-1045_quotation.pdf (تحميل) ; "الملف اللي رفعته" → elnasr_parts_list.xlsx. "ملاحظاتك" card.

## B5 1669:113086 approved (Q-1039)
Status band green gradient: "وافقت على العرض ده" / "القطع اتضافت لسلتك يوم ١٥ نوفمبر ٢٠٢٦ بسعر العرض. الخصم بيتطبق على قطع العرض بس."
Header pill تم القبول (success) "طلب رقم Q-1039" / "تم الإرسال في ١٢ نوفمبر ٢٠٢٦". Same items table + pagination + sales note.
Side: ملخص العرض same totals; Actions single button primary 48h with bag-shopping-2 icon 20px (flipped -scaleY rotate180; asset cb887.svg; node I1669:113308;734:21519) + "الذهاب إلى السلة". Files: Q-1039_quotation.pdf, elnasr_parts_list.xlsx. ملاحظاتك card.
## B5·n 1669:115909: identical to B5 but NO sales-note Alert (sales note optional; block simply omitted).
## B6 1669:116322 decline popup — background = B3 ready page (2 actions). Overlay 1667:67539 (same scrim). Modal 1667:67540 480w pt40 px24 pb24 gap32 white shadow Container:
Title H1 28 bold center "مش موافق على عرض السعر؟"; desc 16 muted "العرض هيتقفل والخصم مش هيتضاف لسلتك. تقدر تطلب عرض جديد في أي وقت."
Text Input: label "السبب (اختياري)" 14 medium; textarea 120h border default p12 shadow input; placeholder "مثلاً: لقينا سعر أقل، أو مش محتاجين القطع دي دلوقتي".
Actions gap12: danger button 48h bg feedback/danger #d54033 text white "ارفض العرض"; ghost button bg action/secondary white (no border) text action/secondary-text #0c0a20 "تراجع".
## B6·f 1669:116744: same with typed value "الأسعار أعلى من الميزانية." (text/primary).
## B7 1669:115220 declined by you (Q-1017)
Status band RED gradient linear 180deg #FDEFEF → transparent over white: "رفضت العرض ده" / "رفضته يوم ٤ أكتوبر ٢٠٢٦. تقدر تطلب عرض سعر جديد في أي وقت."
Header pill تم الرفض (bg/field) "طلب رقم Q-1017" / "تم الإرسال في ٣ أكتوبر ٢٠٢٦". Same table (prices still displayed), sales note shown.
Side: totals same; Actions single primary "اطلب عرض سعر جديد"; NEW card "سبب الرفض" (18 bold) + "الأسعار أعلى من الميزانية." 14 muted; Files: Q-1017_quotation.pdf, workshop_order.xlsx; ملاحظاتك.
## B7·n 1669:117221: same as B7 but NO "سبب الرفض" card (reason empty → card omitted).

## C1 1667:83787 cart from approved quote (Main Container 1667:83934) — existing Spartrak cart page reused
Layout: Order summary section (left, 612, p48) + Cart section (816, border-r default).
Cart header px48 py24 border-b: "عربة التسوق لديك" 20 bold; "مسح الكل" 18 medium text/price-sale #d54033.
Cart content p48 gap48: Alert (734:30592, WITH close X 16px "X / CLose" 64c06.svg) title "وافقت على عرض السعر Q-1045" message "القطع المتوفرة اتضافت لسلتك بخصم العرض. تقدر تشيل أي قطعة أو تغيّر الكميات قبل الدفع."
Cart items (Card - Cart Product, border default px12 gap16): image 108x108 bg/field (product image, dynamic raster), name 18 medium, price row: struck original 18 medium text/price-sale #d54033 with strike vector + discounted 24 bold text/brand; trash button 24px icon in 4px-radius bordered box; qty stepper 148x48 (Plus/Minus 20px).
 Lines: بستم 8 × 810→729 ; طقم شنبر 8 × 500→450 ; طلمبة مياة 4 × 2,050→1,845 ; فلتر زيت بركنز 1104 20 × 95.00 (NO strike → no discount) ; طقم سبيكة 3 × 1,200→1,080. Unavailable line (سلندر) NOT added to cart.
Order summary: shipping box "الشحن الي" / "ميدان رمسيس, القاهرة" + 56px round icon; card "ملخص الطلب" 20 bold: "المجموع الفرعي (5 منتجات)" 24,180.00 ج.م (= sum of ORIGINAL prices); "مصاريف الشحن" "0 ج.م (مجانا)" text/success #049228; NEW row "خصم عرض السعر Q-1045" "- 2,228.00 ج.م" (both text/success #049228); dividers; "المجموع الكلي" 18 medium secondary + 20 bold brand "21,952.00 ج.م"; primary "المتابعة الي الدفع". Installment card "خطط التقسيط المتاحة"/"اضغط هنا لرؤية خطط التقسيط من خلال شركائنا"/"اضغط هنا" with 88px illustration (existing).
=> discount presented as a separate totals row (cart-level discount line labelled with quote number) AND per-line strike-through prices. Math: 10% × (6480+4000+8200+3600)=2228.

## C2 1667:84563 cart edited (Main Container 1667:84710) — from screenshot
Alert GONE (dismissed/one-time). Lines: بستم qty 8→10 still 810→729 (discount follows line at ANY qty, even above quoted qty); طقم شنبر 8 (450); طلمبة مياة REMOVED; فلتر زيت 20 × 95 (no discount); طقم سبيكة 3 (1,080); NEW own product "ديسك دبرياج" 2 × 765.00 ج.م (no strike, no discount).
Summary: "المجموع الفرعي (5 منتجات)" 19,130.00 ج.م; shipping 0 (مجانا); "خصم عرض السعر Q-1045" "- 1,570.00 ج.م"; "المجموع الكلي" 17,560.00 ج.م.
Math check: 10%×(8100+4000+3600)=1570 ✓ → discount recalculated live per quote-line × current qty; removed lines drop out; non-quote products never discounted.

## D1 1680:101181 ready — 3 actions (Q-1045, pill جاهز, same status band text as B3 "عرض السعر جاهز")
Side Actions 1680:101429 gap8: primary "قبول عرض السعر"; NEW secondary 48h bg white border 1px border/default text/primary "اطلب سعر أفضل" + icon "Price, Tag, Refresh" 20px (I1680:103188;734:21553, asset adf2f.svg, flipped); danger-outline "رفض"; caption 14 muted center "تقدر تطلب سعر أفضل مرة واحدة بس."
Sales note Alert present; files; ملاحظاتك.
## D2 1680:101525 popup (Overlay 1680:101869, modal 1680:101870) — bg is ready page
"طلب تعديل السعر" H1 28; "فريق المبيعات هيراجع ملاحظتك ويرد عليك. تقدر تطلب تعديل السعر مرة واحدة بس." 16 muted.
Label "ملاحظتك (اختياري)"; textarea filled "محتاجين خصم أكبر على البساتم والطلمبات." (placeholder not shown on desktop).
Buttons: primary "إرسال الطلب"; ghost "تراجع".
## D3 1680:101879 negotiation in review
Status band YELLOW gradient #FFF6D9 → transparent: "تتم مراجعة طلب تعديل السعر" / "فريق المبيعات بيراجع ملاحظتك، وهيوصلك إيميل لما نرد. تقدر توافق على السعر الحالي في أي وقت."
Header pill قيد المراجعة (warning) "طلب رقم Q-1045" "تم الإرسال في ٢٠ نوفمبر ٢٠٢٦". Items table shown (prices). NO sales-note Alert in main column.
Side Actions: "قبول عرض السعر" + "رفض" (no negotiate button — one round consumed).
Side "الملاحظات" card 1680:104454 replaces "ملاحظتك" — Timeline (RTL: text right, rail 12px wide at right edge): entries gap12; each: header 14 medium + body 14 regular secondary, pb12; rail: Dot 10px SVG (grey 9a165.svg for customer entries; blue b3bbf.svg for sales team) + 2px line bg border/default; last entry no line.
 Entries: "ملاحظتك" — "محتاجين الطلب قبل آخر الشهر." | "فريق المبيعات" (text/brand) — "السلندر الهيدروليك مش متوفر حالياً." | "طلب تعديل السعر" — "محتاجين خصم أكبر على البساتم."
## D4 1680:102223 coupon received
Status band GREEN: "وصلك خصم إضافي" / "فريق المبيعات بعتلك كوبون خصم. طبّقه من كارت الكوبون وشوف السعر الجديد."
Pill back to جاهز. Actions: "قبول عرض السعر" + "رفض".
NEW card "كوبون خصم ليك" 1680:104618: Coupon ticket 328x74 (Ticket shape SVG 1681:104785, 91993.svg, radius12) : [Button «تطبيق» bg action/inverse #0c0a20 text action/inverse-text white 48h px24, inside p12] | Perforation SVG 16w (0e2da.svg) | code "Q1045-EXTRA5" JetBrains Mono Bold 16 text/primary + "خصم 5% إضافي" 12 secondary + Coupon icon 24px (I1681:104703;488:32619, 18b70.svg). Under: "صالح لحد ٣٠ نوفمبر ٢٠٢٦ · لحسابك بس" 12 muted.
Timeline adds 4th entry: "فريق المبيعات" — "بعتنالك كوبون خصم 5%." 

## D4·a 1680:104043 coupon applied (on quote page, before accepting)
Status GREEN: "الكوبون اتطبق" / "وفّرت 1,097.60 ج.م زيادة. لما توافق، القطع هتتضاف لسلتك بالسعر الجديد."
Totals: المجموع قبل الخصم 24,180.00 | خصم عرض السعر 2,228.00 (#178045) | NEW "كوبون الخصم (5%)" 1,097.60 ج.م (both label+value #178045, label w125) | الشحن مجاني | الإجمالي 20,854.40 ج.م. (5% × 21,952 = 1,097.60 → coupon % applies to the post-quote-discount total of all priced lines)
Actions: قبول عرض السعر + رفض.
Coupon card applied variant 1680:104643: Ticket shape 1681:104789 (b8c74.svg — different file from unapplied 91993.svg), Perforation 42019.svg (vs 0e2da.svg), button "إزالة" (action/inverse), code Q1045-EXTRA5, sub "اتطبق — وفّرت 1,097.60 ج.م", Check icon 24px (1681:104779, c8092.svg, green check circle) replaces coupon tag icon. Footer "صالح لحد ٣٠ نوفمبر ٢٠٢٦ · لحسابك بس".
## D5 1680:102567 price kept (no coupon)
Status band GREY gradient #F9F9F9 → transparent: "ده أفضل سعر نقدر نقدمه" / "راجعنا طلبك ومقدرناش ننزل السعر أكتر من كده. تقدر توافق على العرض أو ترفضه."
Pill جاهز Q-1045. Totals unchanged 21,952.00. Actions قبول + رفض (no negotiate). No sales-note Alert in main column. "الملاحظات" timeline: ملاحظتك / فريق المبيعات «السلندر الهيدروليك مش متوفر حالياً.» / طلب تعديل السعر «محتاجين خصم أكبر على البساتم.» / فريق المبيعات «ده أقل سعر متاح للكميات دي.»
## D6 1680:103377 cart from quote — coupon applied
Cart page same as C1 (Alert "وافقت على عرض السعر Q-1045" with X; same 5 lines). Summary: المجموع الفرعي (5 منتجات) 24,180.00; مصاريف الشحن 0 ج.م (مجانا); "خصم عرض السعر Q-1045" - 2,228.00 ج.م; NEW "كوبون Q1045-EXTRA5" - 1,097.60 ج.م (success color); المجموع الكلي 20,854.40 ج.م.
Promo code container 1680:103907 (existing cart coupon block, now pre-filled): "كوبون الخصم" 20 bold; "كوبون فريق المبيعات اتطبق على طلبك — وفّرت 1,097.60 ج.م." 16 secondary; input 48h border default with value "Q1045-EXTRA5" + icon "Sale, Discount, Promotion" 20px (1680:103931, 4e13d.svg); button "إزالة" bg action/inverse #0c0a20.
=> coupon carried from quote into cart as a normal Magento coupon code (applied automatically after accept) and removable.

## MOBILE (440 frames). Sections: A 1669:122984 (5 frames), B 1669:122987 (10 frames), C 1669:122990 (2 frames). **NO mobile section for D (negotiation)** — D mobile not designed.
Each mobile frame = Navbar instance (440x241.5, global mobile header) + Content + Footer instance; popups add Overlay 440x1024.
### A0 m 1669:123640 (Content 1669:123642): no sidebar; account header + green status band + quick-link card "طلب عرض سعر" (icon right, chevron left, body wraps 2 lines) ; business details table becomes stacked label (secondary) over value (bold) rows, zebra bg; documents rows show label above filename; cancel block stacked with button "الغي حساب الأعمال" below text. Container has 16px side gutters.
### A1 m 1669:124014 (Content 1669:124016): Page title bar 1669:124262 408w at x16, bg/surface-subtle, px46 py22, title 16px regular lh1.3 (desktop 20px lh1) + 40px arrow button (b4572.svg). Card 408w (x16) p16 pt26 gap26; title text height 23 (smaller); dropzone height 176 (desktop 200); Excel icon 34; same copy; textarea placeholder wraps; footnote wraps 3 lines.
### A2 m 1669:124365 / A2·e m 1669:124716: same states as desktop (green dashed / red dashed + hint error row).
### A3 m 1669:125067: Overlay 440x1024 (blurred page behind); modal 1669:125135 408w at x16,y200 (top-aligned, not centered), pt40 px20 pb24 gap32; title 20px bold (desktop 28); same desc/button.
