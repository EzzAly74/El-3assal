<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\Tier;

use Magento\Framework\Exception\LocalizedException;
use Spartrak\B2b\Model\Group\GroupCode;
use Spartrak\B2bPricing\Model\AssignmentMode;
use Spartrak\B2bPricing\Model\ResourceModel\Tier\Collection;
use Spartrak\B2bPricing\Model\ResourceModel\Tier\CollectionFactory;
use Spartrak\B2bPricing\Model\Tier;

/**
 * Everything that must be true of a tier before it is allowed to exist.
 *
 * THE RULE THAT EARNS ITS KEEP: NON-OVERLAPPING RANGES
 * ====================================================
 * If two automatic tiers could both claim a customer who spent 150,000, the
 * nightly recalculation would have to pick one — by id, by sort order, by
 * whatever the collection happened to return first — and the customer's
 * discount would depend on an implementation detail nobody wrote down.
 * Refusing the overlap at save time means the question never arises: the
 * first matching band is the only matching band, and the admin is told which
 * existing tier they collided with while they still have the form open.
 *
 * Bands are half-open, [from, to). So 50,000–100,000 and 100,000–200,000 do
 * NOT overlap, and a customer on exactly 100,000 lands in the higher tier —
 * which is what anyone reading "100,000 to 200,000" expects.
 */
class Validator
{
    private const CODE_PATTERN = '/^[a-z0-9][a-z0-9_-]*$/';

    private const MAX_DISCOUNT_PERCENT = 100.0;

    public function __construct(
        private readonly CollectionFactory $collectionFactory
    ) {
    }

    /**
     * @throws LocalizedException
     */
    public function validate(Tier $tier): void
    {
        $this->validateCode($tier);
        $this->validateNames($tier);
        $this->validateDiscount($tier);
        $this->validateAssignment($tier);
    }

    /**
     * @throws LocalizedException
     */
    private function validateCode(Tier $tier): void
    {
        $code = trim((string) $tier->getCode());

        if ($code === '') {
            throw new LocalizedException(__('A tier code is required.'));
        }

        if (!preg_match(self::CODE_PATTERN, $code)) {
            throw new LocalizedException(
                __(
                    'The tier code may only contain lowercase letters, numbers, underscores and hyphens, '
                    . 'and must start with a letter or a number.'
                )
            );
        }

        // Checked here and not only by the database's UNIQUE index, because
        // the code also becomes part of two customer group codes — and the
        // error an admin should read is "gold is already taken", not an
        // integrity-constraint message.
        if (strlen($code) > GroupCode::MAX_TIER_CODE_LENGTH) {
            throw new LocalizedException(
                __(
                    'The tier code may be at most %1 characters, because it becomes part of the customer '
                    . 'group code and Magento allows only 32 there.',
                    GroupCode::MAX_TIER_CODE_LENGTH
                )
            );
        }

        $existing = $this->others($tier);
        $existing->addFieldToFilter('code', $code);

        if ($existing->getSize() > 0) {
            throw new LocalizedException(__('Another tier already uses the code "%1".', $code));
        }

        $tier->setCode($code);
    }

    /**
     * @throws LocalizedException
     */
    private function validateNames(Tier $tier): void
    {
        foreach (['name_en' => __('English name'), 'name_ar' => __('Arabic name')] as $field => $label) {
            if (trim((string) $tier->getData($field)) === '') {
                // Both languages are required rather than optional-with-a-
                // fallback: the storefront serves Arabic first, and a tier
                // whose Arabic name silently falls back to English is a
                // defect an Arabic-reading customer sees and the admin who
                // created it never does.
                throw new LocalizedException(__('The %1 is required.', $label));
            }
        }
    }

    /**
     * @throws LocalizedException
     */
    private function validateDiscount(Tier $tier): void
    {
        $raw = $tier->getData('discount_percent');

        if ($raw === null || $raw === '' || !is_numeric($raw)) {
            throw new LocalizedException(__('Enter the tier discount as a number.'));
        }

        $percent = (float) $raw;

        if ($percent < 0 || $percent > self::MAX_DISCOUNT_PERCENT) {
            throw new LocalizedException(
                __('The tier discount must be between 0 and %1 percent.', self::MAX_DISCOUNT_PERCENT)
            );
        }
    }

    /**
     * @throws LocalizedException
     */
    private function validateAssignment(Tier $tier): void
    {
        if (!AssignmentMode::isValid($tier->getData('assignment_mode'))) {
            throw new LocalizedException(__('Choose how customers are assigned to this tier.'));
        }

        if (!$tier->isAutomatic()) {
            return;
        }

        $from = $tier->getQualifyFrom();
        $to = $tier->getQualifyTo();

        if ($from === null) {
            throw new LocalizedException(
                __('An automatic tier needs a lower bound for the qualifying amount.')
            );
        }

        if ($from < 0) {
            throw new LocalizedException(__('The qualifying amount cannot be negative.'));
        }

        if ($to !== null && $to <= $from) {
            throw new LocalizedException(
                __('The upper bound must be greater than the lower bound. Leave it empty for the top tier.')
            );
        }

        if (!$tier->isActive()) {
            // An inactive tier claims nobody, so it cannot conflict with
            // anything. Validating its range against live ones would block an
            // admin from parking a draft band while they rework the ladder.
            return;
        }

        $this->refuseOverlaps($tier, $from, $to);
    }

    /**
     * @throws LocalizedException
     */
    private function refuseOverlaps(Tier $tier, float $from, ?float $to): void
    {
        $collection = $this->others($tier);
        $collection->addAutomaticFilter();

        /** @var Tier $other */
        foreach ($collection as $other) {
            $otherFrom = $other->getQualifyFrom();
            if ($otherFrom === null) {
                continue;
            }

            if ($this->rangesOverlap($from, $to, $otherFrom, $other->getQualifyTo())) {
                throw new LocalizedException(
                    __(
                        'This range overlaps the "%1" tier. Two automatic tiers cannot both claim the '
                        . 'same customer.',
                        $other->getCode()
                    )
                );
            }
        }
    }

    /**
     * Half-open [from, to) comparison, with null meaning "no upper bound".
     */
    private function rangesOverlap(float $aFrom, ?float $aTo, float $bFrom, ?float $bTo): bool
    {
        $aEnd = $aTo ?? INF;
        $bEnd = $bTo ?? INF;

        return $aFrom < $bEnd && $bFrom < $aEnd;
    }

    /**
     * Every tier but this one — so a saved tier never conflicts with itself.
     */
    private function others(Tier $tier): Collection
    {
        $collection = $this->collectionFactory->create();
        $collection->addExcludeTierFilter($tier->getTierId());

        return $collection;
    }
}
