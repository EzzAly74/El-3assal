<?php
/**
 * Spartrak_B2bPricing — WHAT a business customer pays.
 *
 * Tiers, their discounts, who is in them, and (from phase 3) the business prices
 * per product and the price-index integration that makes them cost nothing to
 * render.
 *
 * It knows nothing about applications or approval. Spartrak_B2b owns those and
 * asks this module one question through
 * Spartrak\B2b\Model\Group\TierGroupResolverInterface: "does this approved
 * customer have a tier group?" Model\Tier\TierGroupResolver is this module's
 * answer, and it is the only place the two meet.
 *
 * See .claude/b2b-implementation-plan.md for the full architecture.
 */

\Magento\Framework\Component\ComponentRegistrar::register(
    \Magento\Framework\Component\ComponentRegistrar::MODULE,
    'Spartrak_B2bPricing',
    __DIR__
);
