<?php
/**
 * Spartrak_Rfq — "طلب عرض سعر": an approved business account uploads an
 * Excel list of the parts it needs, the sales team prices it in the admin,
 * the customer accepts (the priced lines go to the cart at the quoted
 * prices), declines, or asks once for a better price.
 *
 * Who may ask (an approved business account) is Spartrak_B2b's answer; this
 * module owns the request, its lines, files and timeline, and the cart link.
 * Figma: section A/B/C/D of the B2B file; readings in
 * .claude/b2b-figma/03-rfq-quotations.md.
 */

\Magento\Framework\Component\ComponentRegistrar::register(
    \Magento\Framework\Component\ComponentRegistrar::MODULE,
    'Spartrak_Rfq',
    __DIR__
);
