Home Page (CMS) & HEADER & FOOTER

VERIFIED (read off the file 2026-09-08 via the Figma MCP):
  595-15067  desktop CATEGORY TILES stage ("الفئات الأكثر بحثا").
  595-15115  desktop "Flash Deals Section" — the best-sellers RAIL. OWNS the
             blueprint backdrop, as its first child 595:15116 ("Screenshot
             2026-06-16 at 4.02.07 PM 2", x=-3 y=228, 1444x800). The frame
             clips, so the plate shows only in the band below the rail panel.
  595-15329  desktop "Top Products Container" — the split/promo section
             (.spartrak-home-split--has-promo). Does NOT have the blueprint.
             Its only decorations are the two ellipses (595:15464/15465) and
             the promo photograph (595:15472). The plate's absolute box does
             overlap this section, which is what makes it LOOK like it owns
             it — it does not.
  647-57295  MOBILE category tiles. 647-57296 is its stage, i.e. the two are
             parent and child, not two sections. Renders as header + card
             rail on the navy+blueprint stage; the eyebrow (647:57298 at
             x=781), the 70px headline (647:57303 at x=606) and the product
             artwork are OUTSIDE the 440 frame, which is overflow-clip, so
             the design does not show them.
  647-57337  MOBILE "Trending Products Section" — the rail after the tiles.
             Also no blueprint child, on either breakpoint.
  647-57783  MOBILE video showcase list. 647-57785 is one card's media frame
             and 647-57787 its overlay. NOTE: get_metadata returns 647:57785
             as an EMPTY frame — use get_design_context on it instead, which
             returns the full overlay structure. The overlay is metrically
             identical to desktop (p-20, three 48px controls, gap 12, 179px
             text column) and carries margin-right:-159px, i.e. the design
             resolves 159px of overflow by overlapping the caption with the
             buttons. That overlap IS the "video text disappears" defect.

DESKTOP
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=595-14462&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=473-2531&m=dev

MOBILE (RESPONSIVE)
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=647-57253&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=645-38346&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=645-39265&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=645-39359&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=645-39293&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=647-52093&m=dev


Category & Product & Cart Page

VERIFIED (read off the file 2026-08-30 via the Figma MCP):
  553-4663   "Cart"  — the CART page, desktop 1440x1524. Navbar 223.42 tall,
                       i.e. it KEEPS the mega-menu row, unlike Checkout.
  817-22551  the mobile cart companion to the above.
Both were previously filed under Checkout, which is what made 553-4663 read as
a checkout step. Checkout's own first frame is 549-2753.

DESKTOP
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=553-4663&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=488-10810&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=526-21854&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=532-15187&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=534-9322&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=536-2336&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=538-6446&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=538-8496&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=675-16941&m=dev

MOBILE (RESPONSIVE)
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=817-22551&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=647-53990&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=659-24948&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=659-27251&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=647-58591&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=650-19497&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=650-32798&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=657-20157&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=657-20648&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=659-22127&m=dev


Login & Register (only popup no login or register pages)

DESKTOP
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=561-9654&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=561-10118&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=569-9964&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=569-10889&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=569-11692&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=569-11921&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=572-14639&m=dev

MOBILE (RESPONSIVE)
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=688-22491&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=688-22981&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=688-23435&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=688-23886&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=688-24337&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=688-24800&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=688-25250&m=dev


My Account

DESKTOP
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=562-10229&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=562-17237&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=562-17527&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=562-18903&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=562-19640&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=572-15611&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=573-20993&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=562-18126&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=821-17158&m=dev

MOBILE (RESPONSIVE)
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=689-19897&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=689-33229&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=689-33541&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=690-34858&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=690-36711&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=690-37809&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=690-39059&m=dev


Checkout

DESKTOP
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=552-11748&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=549-2753&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=551-10038&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=554-10780&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=554-11651&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=554-11231&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=554-12084&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=554-13119&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=554-13750&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=557-4731&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=572-15198&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=586-7352&m=dev

MOBILE (RESPONSIVE)
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=669-13034&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=675-17510&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=675-21226&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=687-15189&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=687-16474&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=687-17805&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=687-18104&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=687-18468&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=687-18900&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=687-20856&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=687-21319&m=dev
https://www.figma.com/design/6FRlQfPIncVUvNiJLn2kbT/Elassal-e-commerce?node-id=687-21691&m=dev