<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\Tier;

use Magento\Framework\Exception\LocalizedException;
use Spartrak\B2bPricing\Model\Config;
use Spartrak\B2bPricing\Model\Price\AudienceGroups;
use Spartrak\B2bPricing\Model\ResourceModel\CustomerMetric;
use Spartrak\B2bPricing\Model\ResourceModel\Tier\CollectionFactory;
use Spartrak\B2bPricing\Model\ResourceModel\TierAssignment;
use Spartrak\B2bPricing\Model\Customer\GroupSync;
use Spartrak\B2bPricing\Model\Tier;

/**
 * Moves business customers between the automatic tiers, from what they have
 * actually bought.
 *
 * THE RUN IS A HANDFUL OF QUERIES, WHATEVER THE SIZE OF THE SHOP
 * ==============================================================
 *   1. the active automatic tiers              (a few rows)
 *   2. every B2B customer's metric             (one aggregate)
 *   3. every current assignment                (a few thousand rows)
 *   … matching happens in PHP, over data already in memory …
 *   4. one upsert per destination tier
 *   5. one delete for everybody leaving
 *   6. the group sync: one prime, one read, one UPDATE per destination group
 *
 * No per-customer load, no per-customer save. That is the difference between
 * a cron that finishes and a cron somebody eventually disables.
 *
 * IT REFUSES RATHER THAN GUESSES
 * ==============================
 * Three conditions stop the run instead of letting it act on nothing: no
 * automatic tiers, no qualifying order states, no B2B groups. Each would
 * produce a mathematically valid result — every customer measures zero and
 * is therefore demoted out of every tier — and that result would be a shop
 * silently losing all of its negotiated pricing overnight. A run that
 * explains why it did nothing is the only safe behaviour.
 */
class Recalculator
{
    public function __construct(
        private readonly CollectionFactory $tierCollectionFactory,
        private readonly Config $config,
        private readonly AudienceGroups $audienceGroups,
        private readonly CustomerMetric $customerMetric,
        private readonly TierAssignment $assignments,
        private readonly GroupSync $groupSync
    ) {
    }

    /**
     * @throws LocalizedException
     */
    public function run(): RecalculationSummary
    {
        $tiers = $this->automaticTiers();

        if ($tiers === []) {
            return RecalculationSummary::skipped(
                __('Nothing to do: no tier is set to assign customers automatically.')
            );
        }

        $states = $this->config->qualifyingOrderStates();

        if ($states === []) {
            return RecalculationSummary::skipped(
                __(
                    'Nothing to do: no qualifying order states are configured, so every customer '
                    . 'would measure zero and lose their tier.'
                )
            );
        }

        $groupIds = array_keys($this->audienceGroups->map());

        if ($groupIds === []) {
            return RecalculationSummary::skipped(
                __('Nothing to do: there are no B2B customer groups yet.')
            );
        }

        $metrics = $this->customerMetric->forGroups(
            $groupIds,
            $this->config->metric(),
            $this->config->windowMonths(),
            $states
        );

        if ($metrics === []) {
            return RecalculationSummary::skipped(
                __('Nothing to do: no customers are in a B2B group.')
            );
        }

        return $this->apply($tiers, $metrics);
    }

    /**
     * @param Tier[] $tiers
     * @param array<int, float> $metrics
     * @throws LocalizedException
     */
    private function apply(array $tiers, array $metrics): RecalculationSummary
    {
        $current = $this->assignments->all();

        /** @var array<int, int[]> $toAssign tier id => customer ids */
        $toAssign = [];
        $toUnassign = [];
        $keptManual = 0;

        foreach ($metrics as $customerId => $value) {
            $existing = $current[$customerId] ?? null;

            if ($existing !== null && $existing['is_manual']) {
                // An admin's decision. The cron never overrules it.
                $keptManual++;
                continue;
            }

            $targetTierId = $this->bandFor($tiers, $value);
            $currentTierId = $existing['tier_id'] ?? null;

            if ($targetTierId === $currentTierId) {
                continue;
            }

            if ($targetTierId === null) {
                $toUnassign[] = $customerId;
            } else {
                $toAssign[$targetTierId][] = $customerId;
            }
        }

        $touched = $toUnassign;
        $promoted = 0;

        foreach ($toAssign as $tierId => $customerIds) {
            $this->assignments->assign($tierId, $customerIds, false, null);
            $touched = array_merge($touched, $customerIds);
            $promoted += count($customerIds);
        }

        if ($toUnassign !== []) {
            $this->assignments->unassign($toUnassign);
        }

        return new RecalculationSummary(
            measured: count($metrics),
            promoted: $promoted,
            removed: count($toUnassign),
            keptManual: $keptManual,
            groupsChanged: $touched === [] ? 0 : $this->groupSync->sync($touched)
        );
    }

    /**
     * The first band this value falls in.
     *
     * Bands are half-open, [from, to), and the validator guarantees they do
     * not overlap — so "the first match" is "the only match", and a customer
     * on exactly 100,000 lands in the band that starts there rather than the
     * one that ends there.
     *
     * @param Tier[] $tiers ordered by qualify_from ascending
     */
    private function bandFor(array $tiers, float $value): ?int
    {
        foreach ($tiers as $tier) {
            $from = $tier->getQualifyFrom();

            if ($from === null || $value < $from) {
                continue;
            }

            $to = $tier->getQualifyTo();

            if ($to === null || $value < $to) {
                return (int) $tier->getTierId();
            }
        }

        return null;
    }

    /**
     * @return Tier[]
     */
    private function automaticTiers(): array
    {
        $collection = $this->tierCollectionFactory->create();
        $collection->addAutomaticFilter();

        return array_values($collection->getItems());
    }
}
