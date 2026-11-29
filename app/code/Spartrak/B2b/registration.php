<?php
/**
 * Spartrak_B2b — WHO a business customer is.
 *
 * This module owns identity and paperwork: the account type (company or
 * distributor), the application a prospect submits, the admin review that
 * approves or rejects it, and the ONE rule that turns those two facts into a
 * Magento customer group.
 *
 * It owns no prices. Spartrak_B2bPricing owns those, and the only question it
 * ever asks this module is "what type is this customer, and are they
 * approved?" — see Model\Group\TierGroupResolverInterface for the single seam
 * between the two. Identity has no opinion about money; pricing has no opinion
 * about paperwork.
 *
 * See .claude/b2b-implementation-plan.md for the full architecture.
 */

\Magento\Framework\Component\ComponentRegistrar::register(
    \Magento\Framework\Component\ComponentRegistrar::MODULE,
    'Spartrak_B2b',
    __DIR__
);
